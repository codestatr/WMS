<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Money};
use App\Models\{InvoiceModel, SubscriptionModel};

/**
 * InvoiceService — auto and manual invoice generation.
 *
 * All amounts are in minor currency units (integers).
 * Tax rules are resolved from the tenant's tax_rates table with
 * effective-date filtering so rate changes don't retroactively affect
 * existing invoices.
 */
class InvoiceService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Auto-generate from subscriptions ─────────────────────────────────────

    /**
     * Generate invoices for all subscriptions due today for a tenant.
     * Idempotent: skips subscriptions that already have an invoice for this period.
     *
     * @return array{created: int, skipped: int}
     */
    public function generateDue(int $tenantId, string $asOf = ''): array
    {
        $asOf = $asOf ?: date('Y-m-d');
        $subs = SubscriptionModel::dueForBilling($tenantId, $asOf);

        $created = 0;
        $skipped = 0;

        foreach ($subs as $sub) {
            // Skip if an invoice already covers this billing period
            $exists = $this->db->scalar(
                "SELECT COUNT(*) FROM invoices
                 WHERE tenant_id = ? AND subscription_id = ?
                   AND billing_period_start = ? AND status != 'void' AND deleted_at IS NULL",
                [$tenantId, $sub['id'], $asOf]
            );

            if ((int) $exists > 0) {
                $skipped++;
                continue;
            }

            $priceMinor = (int) ($sub['price_override_minor'] ?? $sub['price_minor'] ?? 0);
            $currency   = $sub['currency_code'] ?? 'KES';

            $taxLines   = $this->resolveTax($tenantId, $priceMinor);
            $taxMinor   = array_sum(array_column($taxLines, 'tax_minor'));
            $totalMinor = $priceMinor + $taxMinor;
            $dueDate    = date('Y-m-d', strtotime($asOf . ' +14 days'));

            $invoiceId = $this->createInvoice([
                'tenant_id'             => $tenantId,
                'customer_id'           => $sub['customer_id'],
                'subscription_id'       => $sub['id'],
                'currency_code'         => $currency,
                'subtotal_minor'        => $priceMinor,
                'tax_minor'             => $taxMinor,
                'total_minor'           => $totalMinor,
                'due_date'              => $dueDate,
                'billing_period_start'  => $asOf,
                'billing_period_end'    => $sub['next_billing'] ?? $asOf,
                'status'                => 'sent',
                'issued_at'             => date('Y-m-d H:i:s'),
                'locale'                => $sub['preferred_locale'] ?? 'en',
            ]);

            // Add line item: subscription fee
            InvoiceModel::addItem([
                'tenant_id'       => $tenantId,
                'invoice_id'      => $invoiceId,
                'description'     => $sub['plan_name'] . ' — ' . ucfirst($sub['billing_cycle']),
                'quantity'        => 1,
                'unit_price_minor'=> $priceMinor,
                'total_minor'     => $priceMinor,
            ]);

            // Add tax lines
            foreach ($taxLines as $i => $tax) {
                InvoiceModel::addItem([
                    'tenant_id'       => $tenantId,
                    'invoice_id'      => $invoiceId,
                    'description'     => $tax['name'] . ' (' . $tax['rate_pct'] . '%)',
                    'quantity'        => 1,
                    'unit_price_minor'=> $tax['tax_minor'],
                    'tax_rate_id'     => $tax['id'],
                    'tax_minor'       => $tax['tax_minor'],
                    'total_minor'     => $tax['tax_minor'],
                    'sort_order'      => $i + 10,
                ]);
            }

            // Advance next_billing on subscription
            $this->advanceNextBilling((int) $sub['id'], $tenantId, $sub['billing_cycle']);

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    // ── Manual invoice creation ───────────────────────────────────────────────

    /**
     * Create a draft invoice manually.
     * @param array $lines  [['description', 'quantity', 'unit_price_minor', 'tax_rate_id'?], ...]
     */
    public function createManual(
        int    $tenantId,
        int    $customerId,
        string $currency,
        array  $lines,
        ?string $dueDate = null,
        ?int   $subscriptionId = null,
        ?string $locale = 'en'
    ): int {
        $subtotal = 0;
        $tax      = 0;

        foreach ($lines as &$line) {
            $lineTotal      = (int) round((float) $line['unit_price_minor'] * (float) ($line['quantity'] ?? 1));
            $lineTax        = 0;

            if (!empty($line['tax_rate_id'])) {
                $rate    = $this->db->selectOne("SELECT rate_pct FROM tax_rates WHERE id = ? LIMIT 1", [$line['tax_rate_id']]);
                $lineTax = $rate ? (int) round($lineTotal * (float) $rate['rate_pct'] / 100) : 0;
            }

            $line['total_minor'] = $lineTotal;
            $line['tax_minor']   = $lineTax;
            $subtotal += $lineTotal;
            $tax      += $lineTax;
        }
        unset($line);

        $invoiceId = $this->createInvoice([
            'tenant_id'       => $tenantId,
            'customer_id'     => $customerId,
            'subscription_id' => $subscriptionId,
            'currency_code'   => $currency,
            'subtotal_minor'  => $subtotal,
            'tax_minor'       => $tax,
            'total_minor'     => $subtotal + $tax,
            'due_date'        => $dueDate,
            'status'          => 'draft',
            'locale'          => $locale,
        ]);

        foreach ($lines as $i => $line) {
            InvoiceModel::addItem(array_merge($line, [
                'tenant_id'  => $tenantId,
                'invoice_id' => $invoiceId,
                'sort_order' => $i,
            ]));
        }

        return $invoiceId;
    }

    // ── Late fee ──────────────────────────────────────────────────────────────

    public function applyLateFee(int $invoiceId, int $tenantId, int $feeMinor, string $description = 'Late payment fee'): void
    {
        $inv = InvoiceModel::findOrFail($invoiceId);

        InvoiceModel::addItem([
            'tenant_id'        => $tenantId,
            'invoice_id'       => $invoiceId,
            'description'      => $description,
            'quantity'         => 1,
            'unit_price_minor' => $feeMinor,
            'total_minor'      => $feeMinor,
            'sort_order'       => 999,
        ]);

        $this->db->statement(
            "UPDATE invoices SET total_minor = total_minor + ?, updated_at = NOW() WHERE id = ?",
            [$feeMinor, $invoiceId]
        );
    }

    // ── Credit notes ──────────────────────────────────────────────────────────

    public function createCreditNote(int $invoiceId, int $tenantId, int $amountMinor, string $reason, int $issuedBy): int
    {
        return $this->db->insert(
            "INSERT INTO credit_notes (tenant_id, uuid, invoice_id, amount_minor, currency_code, reason, issued_by, issued_at)
             VALUES (?, ?, ?, ?, (SELECT currency_code FROM invoices WHERE id = ? LIMIT 1), ?, ?, NOW())",
            [
                $tenantId,
                \App\Core\BaseModel::generateUuid(),
                $invoiceId,
                $amountMinor,
                $invoiceId,
                $reason,
                $issuedBy,
            ]
        );
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function createInvoice(array $data): int
    {
        $number = InvoiceModel::nextNumber($data['tenant_id']);
        return $this->db->insert(
            "INSERT INTO invoices
                (tenant_id, uuid, invoice_number, customer_id, subscription_id,
                 currency_code, subtotal_minor, tax_minor, discount_minor, total_minor, paid_minor,
                 status, due_date, issued_at, billing_period_start, billing_period_end, locale,
                 tax_invoice_status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,0,?,0,?,?,?,?,?,?,'not_applicable',NOW(),NOW())",
            [
                $data['tenant_id'],
                \App\Core\BaseModel::generateUuid(),
                $number,
                $data['customer_id'],
                $data['subscription_id'] ?? null,
                $data['currency_code'],
                $data['subtotal_minor'],
                $data['tax_minor'] ?? 0,
                $data['total_minor'],
                $data['status'] ?? 'draft',
                $data['due_date'] ?? null,
                $data['issued_at'] ?? null,
                $data['billing_period_start'] ?? null,
                $data['billing_period_end']   ?? null,
                $data['locale'] ?? 'en',
            ]
        );
    }

    /** Resolve applicable tax rates for today. */
    private function resolveTax(int $tenantId, int $amountMinor): array
    {
        $today = date('Y-m-d');
        $rates = $this->db->select(
            "SELECT id, name, rate_pct FROM tax_rates
             WHERE tenant_id = ? AND effective_from <= ? AND (effective_until IS NULL OR effective_until >= ?)
             ORDER BY id",
            [$tenantId, $today, $today]
        );

        return array_map(fn($r) => array_merge($r, [
            'tax_minor' => (int) round($amountMinor * (float) $r['rate_pct'] / 100),
        ]), $rates);
    }

    private function advanceNextBilling(int $subscriptionId, int $tenantId, string $cycle): void
    {
        $sub = $this->db->selectOne("SELECT next_billing FROM subscriptions WHERE id = ? LIMIT 1", [$subscriptionId]);
        if (!$sub || !$sub['next_billing']) return;

        $d = new \DateTime($sub['next_billing']);
        match ($cycle) {
            'daily'  => $d->modify('+1 day'),
            'weekly' => $d->modify('+1 week'),
            default  => $d->modify('+1 month'),
        };

        $this->db->statement(
            "UPDATE subscriptions SET next_billing = ?, updated_at = NOW() WHERE id = ? AND tenant_id = ?",
            [$d->format('Y-m-d'), $subscriptionId, $tenantId]
        );
    }
}
