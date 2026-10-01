<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Money};
use App\Models\{InvoiceModel, PaymentModel};

/**
 * ReconciliationService
 *
 * Matches incoming mobile-money payments to customers and invoices by:
 *  1. Provider transaction ID (de-duplicate first)
 *  2. Account reference (CUSTOMERNO, PLOTCODE-UNIT, INVOICENO — configurable)
 *  3. Sender MSISDN → customer phone
 *
 * Unmatched payments go to the `unallocated_payments` queue.
 * Overpayment → wallet credit.
 * Partial payment → applied to oldest open invoice first.
 *
 * All DB writes are wrapped in a transaction so a crash leaves no
 * half-reconciled state.
 */
class ReconciliationService
{
    private Database       $db;
    private WalletLedger   $ledger;
    private PaymentService $payments;

    public function __construct(Database $db)
    {
        $this->db       = $db;
        $this->ledger   = new WalletLedger($db);
        $this->payments = new PaymentService($db);
    }

    /**
     * Reconcile a single inbound payment event (from callback or manual import).
     *
     * @param array $event {
     *   tenant_id, amount_minor, currency_code, provider, provider_ref,
     *   account_ref?, sender_msisdn?, raw_payload?
     * }
     * @return array{status: 'matched'|'unallocated'|'duplicate', payment_id?: int, invoice_id?: int}
     */
    public function reconcile(array $event): array
    {
        $tenantId    = (int)   $event['tenant_id'];
        $amountMinor = (int)   $event['amount_minor'];
        $currency    = (string)($event['currency_code'] ?? 'KES');
        $provider    = (string)($event['provider'] ?? 'unknown');
        $providerRef = (string)($event['provider_ref'] ?? '');
        $accountRef  = trim((string)($event['account_ref'] ?? ''));
        $msisdn      = trim((string)($event['sender_msisdn'] ?? ''));

        // ── 1. Duplicate check ────────────────────────────────────────────────
        if ($providerRef && PaymentModel::findByProviderRef($provider, $providerRef, $tenantId)) {
            return ['status' => 'duplicate'];
        }

        return $this->db->transaction(function () use (
            $tenantId, $amountMinor, $currency, $provider, $providerRef,
            $accountRef, $msisdn, $event
        ) {
            // ── 2. Match customer ─────────────────────────────────────────────
            $customerId = $this->matchCustomer($tenantId, $accountRef, $msisdn);

            if (!$customerId) {
                return $this->sendToUnallocated($tenantId, $amountMinor, $currency, $provider, $providerRef, $accountRef, $msisdn, 'no_match');
            }

            // ── 3. Match invoice by account ref ───────────────────────────────
            $invoiceId = $this->matchInvoice($tenantId, $customerId, $accountRef);

            // ── 4. Record payment ─────────────────────────────────────────────
            $paymentId = PaymentModel::record([
                'tenant_id'    => $tenantId,
                'customer_id'  => $customerId,
                'invoice_id'   => $invoiceId,
                'amount_minor' => $amountMinor,
                'currency_code'=> $currency,
                'method'       => $provider,
                'provider'     => $provider,
                'provider_ref' => $providerRef ?: null,
                'account_ref'  => $accountRef  ?: null,
                'status'       => 'completed',
                'received_at'  => date('Y-m-d H:i:s'),
                'notes'        => 'Auto-reconciled',
            ]);

            if ($invoiceId) {
                // ── 5. Apply to invoice ───────────────────────────────────────
                InvoiceModel::refreshPaidStatus($invoiceId, $tenantId);
                $this->handleOverpaymentOrPartial($tenantId, $customerId, $invoiceId, $amountMinor, $currency, $paymentId);
            } else {
                // ── 6. No invoice — apply oldest-first ────────────────────────
                $remaining = $this->applyOldestFirst($tenantId, $customerId, $amountMinor, $currency, $paymentId);

                if ($remaining > 0) {
                    // Still leftover — credit wallet
                    $wallet = $this->ledger->ensureWallet($tenantId, $customerId, $currency);
                    $this->ledger->credit(
                        (int) $wallet['id'],
                        Money::ofMinor($remaining, $currency),
                        'credit',
                        "Reconciled payment credit (ref:{$providerRef})",
                        'payment',
                        $paymentId
                    );
                }
            }

            return ['status' => 'matched', 'payment_id' => $paymentId, 'invoice_id' => $invoiceId, 'customer_id' => $customerId];
        });
    }

    /**
     * Manually allocate an unallocated payment to a customer/invoice.
     * Creates an audit log entry.
     */
    public function allocate(
        int    $unallocatedId,
        int    $tenantId,
        int    $customerId,
        ?int   $invoiceId,
        int    $allocatedBy,
        string $notes = ''
    ): void {
        $row = $this->db->selectOne(
            "SELECT * FROM unallocated_payments WHERE id = ? AND tenant_id = ? LIMIT 1",
            [$unallocatedId, $tenantId]
        );
        if (!$row) throw new \InvalidArgumentException("Unallocated payment #{$unallocatedId} not found.");
        if ($row['allocated_at']) throw new \LogicException("Already allocated.");

        $payment = PaymentModel::findBy(['id' => $row['payment_id'], 'tenant_id' => $tenantId]);
        if (!$payment) throw new \InvalidArgumentException("Payment not found.");

        $this->db->transaction(function () use (
            $unallocatedId, $tenantId, $customerId, $invoiceId, $allocatedBy, $notes, $row, $payment
        ) {
            // Update payment with customer+invoice
            $this->db->statement(
                "UPDATE payments SET customer_id = ?, invoice_id = ?, updated_at = NOW() WHERE id = ? AND tenant_id = ?",
                [$customerId, $invoiceId, $payment['id'], $tenantId]
            );

            if ($invoiceId) {
                InvoiceModel::refreshPaidStatus($invoiceId, $tenantId);
            }

            // Mark allocated
            $this->db->statement(
                "UPDATE unallocated_payments
                 SET allocated_at = NOW(), allocated_by = ?, allocated_to_invoice_id = ?,
                     allocated_to_customer_id = ?, allocation_notes = ?, updated_at = NOW()
                 WHERE id = ?",
                [$allocatedBy, $invoiceId, $customerId, $notes, $unallocatedId]
            );

            // Audit log
            $this->db->insert(
                "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, subject_type, subject_id, notes, created_at)
                 VALUES (?, ?, '0.0.0.0', 'payment.allocated', 'unallocated_payment', ?, ?, NOW())",
                [$tenantId, $allocatedBy, $unallocatedId, $notes]
            );
        });
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function matchCustomer(int $tenantId, string $accountRef, string $msisdn): ?int
    {
        // Try account reference formats: CUSTOMERNO, INV-XXXXX, PLOTCODE-UNIT
        if ($accountRef) {
            // Invoice number
            $inv = $this->db->selectOne(
                "SELECT customer_id FROM invoices WHERE tenant_id = ? AND invoice_number = ? AND deleted_at IS NULL LIMIT 1",
                [$tenantId, $accountRef]
            );
            if ($inv) return (int) $inv['customer_id'];

            // Customer ID numeric
            if (ctype_digit($accountRef)) {
                $cust = $this->db->selectOne(
                    "SELECT id FROM customers WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL LIMIT 1",
                    [$tenantId, (int) $accountRef]
                );
                if ($cust) return (int) $cust['id'];
            }

            // Plot code: format PLOT-UNIT — try to find property → customer
            if (preg_match('/^([A-Z0-9-]+)-(\d+)$/i', $accountRef, $m)) {
                $prop = $this->db->selectOne(
                    "SELECT customer_id FROM properties WHERE tenant_id = ? AND plot_number = ? AND deleted_at IS NULL LIMIT 1",
                    [$tenantId, $m[1]]
                );
                if ($prop) return (int) $prop['customer_id'];
            }
        }

        // Fall back to MSISDN match
        if ($msisdn) {
            $cust = $this->db->selectOne(
                "SELECT id FROM customers WHERE tenant_id = ? AND phone = ? AND deleted_at IS NULL LIMIT 1",
                [$tenantId, $msisdn]
            );
            if ($cust) return (int) $cust['id'];
        }

        return null;
    }

    private function matchInvoice(int $tenantId, int $customerId, string $accountRef): ?int
    {
        // Exact invoice number match
        if ($accountRef) {
            $inv = $this->db->selectOne(
                "SELECT id FROM invoices WHERE tenant_id = ? AND invoice_number = ? AND customer_id = ? AND deleted_at IS NULL LIMIT 1",
                [$tenantId, $accountRef, $customerId]
            );
            if ($inv) return (int) $inv['id'];
        }

        return null; // Will apply oldest-first below
    }

    /** Apply $amountMinor to oldest open invoices. Returns remaining unspent amount. */
    private function applyOldestFirst(int $tenantId, int $customerId, int $amountMinor, string $currency, int $paymentId): int
    {
        $openInvoices = $this->db->select(
            "SELECT id, total_minor, paid_minor FROM invoices
             WHERE tenant_id = ? AND customer_id = ?
               AND status IN ('sent','partially_paid','overdue')
               AND deleted_at IS NULL
             ORDER BY due_date ASC, id ASC",
            [$tenantId, $customerId]
        );

        $remaining = $amountMinor;

        foreach ($openInvoices as $inv) {
            if ($remaining <= 0) break;
            $outstanding = (int)$inv['total_minor'] - (int)$inv['paid_minor'];
            if ($outstanding <= 0) continue;

            $apply = min($remaining, $outstanding);

            // Record partial payment against this invoice
            $this->db->statement(
                "UPDATE payments SET invoice_id = ? WHERE id = ? AND invoice_id IS NULL",
                [$inv['id'], $paymentId]
            );
            // If already has an invoice (first iteration), create a new payment row
            if ($inv !== reset($openInvoices)) {
                PaymentModel::record([
                    'tenant_id'    => $tenantId,
                    'customer_id'  => $customerId,
                    'invoice_id'   => (int) $inv['id'],
                    'amount_minor' => $apply,
                    'currency_code'=> $currency,
                    'method'       => 'allocation',
                    'status'       => 'completed',
                    'notes'        => "Auto-applied from reconciliation",
                ]);
            }

            InvoiceModel::refreshPaidStatus((int) $inv['id'], $tenantId);
            $remaining -= $apply;
        }

        return max(0, $remaining);
    }

    private function handleOverpaymentOrPartial(int $tenantId, int $customerId, int $invoiceId, int $amountMinor, string $currency, int $paymentId): void
    {
        $inv     = InvoiceModel::findBy(['id' => $invoiceId, 'tenant_id' => $tenantId]);
        if (!$inv) return;

        $overpaid = $amountMinor - (int) $inv['total_minor'];
        if ($overpaid <= 0) return;

        $wallet = $this->ledger->ensureWallet($tenantId, $customerId, $currency);
        $this->ledger->credit(
            (int) $wallet['id'],
            Money::ofMinor($overpaid, $currency),
            'credit',
            "Overpayment on invoice #{$inv['invoice_number']}",
            'payment',
            $paymentId
        );
    }

    private function sendToUnallocated(
        int $tenantId, int $amountMinor, string $currency,
        string $provider, string $ref, string $accountRef, string $msisdn, string $reason
    ): array {
        // Record unmatched payment
        $paymentId = PaymentModel::record([
            'tenant_id'    => $tenantId,
            'customer_id'  => 0,  // unknown — will be set on allocation
            'amount_minor' => $amountMinor,
            'currency_code'=> $currency,
            'method'       => $provider,
            'provider'     => $provider,
            'provider_ref' => $ref ?: null,
            'account_ref'  => $accountRef ?: null,
            'status'       => 'completed',
            'notes'        => "Unallocated: {$reason}",
        ]);

        $this->db->insert(
            "INSERT INTO unallocated_payments
                (tenant_id, payment_id, reason, raw_account_ref, sender_msisdn, created_at, updated_at)
             VALUES (?,?,?,?,?,NOW(),NOW())",
            [$tenantId, $paymentId, $reason, $accountRef ?: null, $msisdn ?: null]
        );

        return ['status' => 'unallocated', 'payment_id' => $paymentId];
    }
}
