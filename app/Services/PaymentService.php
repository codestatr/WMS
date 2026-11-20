<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Money};
use App\Models\{InvoiceModel, PaymentModel};

/**
 * PaymentService — record payments, generate receipts, handle wallet auto-debit.
 */
class PaymentService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Record a manual payment (cash, bank transfer, or already-processed mobile money).
     * Updates invoice paid status and credits wallet on overpayment.
     *
     * @return int  Payment ID
     */
    public function record(
        int    $tenantId,
        int    $customerId,
        int    $amountMinor,
        string $currency,
        string $method,
        ?int   $invoiceId  = null,
        ?string $providerRef = null,
        ?string $accountRef  = null,
        ?int   $recordedBy  = null,
        ?string $notes      = null
    ): int {
        // Duplicate check
        if ($providerRef && PaymentModel::findByProviderRef($method, $providerRef, $tenantId)) {
            throw new \RuntimeException("Duplicate payment: provider_ref={$providerRef} already recorded.");
        }

        $paymentId = PaymentModel::record([
            'tenant_id'    => $tenantId,
            'customer_id'  => $customerId,
            'invoice_id'   => $invoiceId,
            'amount_minor' => $amountMinor,
            'currency_code'=> $currency,
            'method'       => $method,
            'provider'     => $method,
            'provider_ref' => $providerRef,
            'account_ref'  => $accountRef,
            'status'       => 'completed',
            'received_at'  => date('Y-m-d H:i:s'),
            'recorded_by'  => $recordedBy,
            'notes'        => $notes,
        ]);

        if ($invoiceId) {
            InvoiceModel::refreshPaidStatus($invoiceId, $tenantId);
            $this->handleOverpayment($tenantId, $customerId, $invoiceId, $amountMinor, $currency, $paymentId);
        } else {
            // No invoice — credit wallet directly
            $wallet = (new WalletLedger($this->db))->ensureWallet($tenantId, $customerId, $currency);
            (new WalletLedger($this->db))->credit(
                (int) $wallet['id'],
                Money::ofMinor($amountMinor, $currency),
                'credit',
                "Payment recorded (no invoice): ref={$providerRef}",
                'payment',
                $paymentId,
                $recordedBy
            );
        }

        return $paymentId;
    }

    /**
     * Auto-debit wallet for a completed collection (prepaid_wallet payment model).
     */
    public function autoDebitForCollection(int $tenantId, int $customerId, int $subscriptionId): bool
    {
        $sub = $this->db->selectOne(
            "SELECT s.*, sp.price_minor, sp.currency_code, sp.name AS plan_name
             FROM subscriptions s JOIN service_plans sp ON sp.id = s.plan_id
             WHERE s.id = ? AND s.tenant_id = ? AND sp.payment_model = 'prepaid_wallet' LIMIT 1",
            [$subscriptionId, $tenantId]
        );

        if (!$sub) return false;

        $amount = (int) ($sub['price_override_minor'] ?? $sub['price_minor'] ?? 0);
        $currency = $sub['currency_code'] ?? 'KES';

        $wallet = (new WalletLedger($this->db))->getWallet($tenantId, $customerId, $currency);
        if (!$wallet || (int)$wallet['balance_minor'] < $amount) {
            return false; // Insufficient funds — caller can notify
        }

        $ledger = new WalletLedger($this->db);
        $ledger->debit(
            (int) $wallet['id'],
            Money::ofMinor($amount, $currency),
            'debit',
            "Collection fee: {$sub['plan_name']}",
            'subscription',
            $subscriptionId
        );

        // Create a payment record for audit trail
        PaymentModel::record([
            'tenant_id'    => $tenantId,
            'customer_id'  => $customerId,
            'amount_minor' => $amount,
            'currency_code'=> $currency,
            'method'       => 'wallet',
            'status'       => 'completed',
            'notes'        => "Auto-debit: {$sub['plan_name']}",
        ]);

        return true;
    }

    /**
     * Generate a receipt PDF for a payment.
     */
    public function receiptPdf(int $paymentId, int $tenantId): string
    {
        $payment = $this->db->selectOne(
            "SELECT p.*, c.name AS customer_name, c.phone, c.email, i.invoice_number
             FROM payments p
             LEFT JOIN customers c ON c.id = p.customer_id
             LEFT JOIN invoices  i ON i.id = p.invoice_id
             WHERE p.id = ? AND p.tenant_id = ? LIMIT 1",
            [$paymentId, $tenantId]
        );

        if (!$payment) throw new \InvalidArgumentException("Payment #{$paymentId} not found.");

        $tenant  = $this->db->selectOne("SELECT * FROM tenants WHERE id = ? LIMIT 1", [$tenantId]);
        $appName = $tenant['product_name'] ?? config('app.product_name', 'WMS');
        $currency = $payment['currency_code'] ?? 'KES';

        $amount  = format_money((int) $payment['amount_minor'], $currency);
        $date    = substr($payment['received_at'] ?? '', 0, 10);
        $method  = ucfirst(str_replace('_', ' ', $payment['method'] ?? ''));
        $ref     = htmlspecialchars($payment['provider_ref'] ?? $payment['uuid'] ?? '', ENT_QUOTES, 'UTF-8');
        $cust    = htmlspecialchars($payment['customer_name'] ?? '', ENT_QUOTES, 'UTF-8');
        $inv     = htmlspecialchars($payment['invoice_number'] ?? '—', ENT_QUOTES, 'UTF-8');
        $appSafe = htmlspecialchars($appName, ENT_QUOTES, 'UTF-8');
        $pdfText = \theme_color('text');
        $brand = \theme_color('sidebar-active-bg');
        $surface = \theme_color('surface');
        $surfaceTint = \theme_color('surface-tint');
        $surfaceBorder = \theme_color('surface-border');
        $muted = \theme_color('text-muted');
        $successBg = \theme_color('success-bg');
        $successBorder = \theme_color('success-border');
        $labelPaymentReceipt = e(t('common.auto.payment_receipt'));
        $labelPaymentMethod = e(t('common.auto.payment_method'));
        $labelReference = e(t('common.auto.reference'));

        $html = <<<HTML
<!DOCTYPE html><html><head><meta charset="UTF-8">
<style>
  body{font-family:Arial,sans-serif;font-size:12px;color:{$pdfText}}
  .header{border-bottom:2px solid {$brand};padding-bottom:8px;margin-bottom:16px;display:flex;justify-content:space-between}
  .header h1{font-size:18px;color:{$brand}}
  .amount{font-size:28px;font-weight:700;color:{$brand};text-align:center;margin:16px 0;padding:12px;background:{$successBg};border:1px solid {$successBorder};border-radius:6px}
  table{width:100%;border-collapse:collapse;margin-top:12px}
  td{padding:5px 0;border-bottom:1px solid {$surfaceBorder};font-size:11px}
  td:first-child{color:{$muted};width:40%}
  .footer{position:fixed;bottom:12px;font-size:9px;color:{$muted};text-align:center;width:100%;border-top:1px solid {$surfaceBorder};padding-top:4px}
  /* QR area placeholder */
  .qr-area{text-align:center;margin-top:16px;font-size:10px;color:{$muted};background:{$surface}}
</style>
</head><body>
<div class="header">
  <div><h1>{$labelPaymentReceipt}</h1><p style="font-size:10px;color:{$muted}">{$appSafe}</p></div>
  <div style="text-align:right;font-size:10px"><p>Date: {$date}</p><p>Receipt #{$ref}</p></div>
</div>
<div class="amount">{$amount}</div>
<table>
  <tr><td>Customer</td><td><strong>{$cust}</strong></td></tr>
  <tr><td>{$labelPaymentMethod}</td><td>{$method}</td></tr>
  <tr><td>Invoice</td><td>{$inv}</td></tr>
  <tr><td>{$labelReference}</td><td style="font-family:monospace">{$ref}</td></tr>
  <tr><td>Status</td><td>✓ Completed</td></tr>
</table>
<div class="qr-area">Present this receipt as proof of payment.</div>
<div class="footer">{$appSafe} · Payment Receipt · {$date}</div>
</body></html>
HTML;

        $html = PdfBranding::decorate($html, $tenant, 'Payment Receipt');
        $dompdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper([0, 0, 300, 450]); // receipt-size paper (approx A7 landscape)
        $dompdf->render();
        return $dompdf->output();
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function handleOverpayment(
        int $tenantId, int $customerId, int $invoiceId,
        int $amountMinor, string $currency, int $paymentId
    ): void {
        $inv     = InvoiceModel::findBy(['id' => $invoiceId, 'tenant_id' => $tenantId]);
        if (!$inv) return;

        $overpaid = $amountMinor - (int)$inv['total_minor'];
        if ($overpaid <= 0) return;

        // Credit overpayment to wallet
        $ledger = new WalletLedger($this->db);
        $wallet = $ledger->ensureWallet($tenantId, $customerId, $currency);
        $ledger->credit(
            (int) $wallet['id'],
            Money::ofMinor($overpaid, $currency),
            'credit',
            "Overpayment credit from invoice #{$inv['invoice_number']}",
            'payment',
            $paymentId
        );
    }
}
