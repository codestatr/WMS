<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * InvoiceModel — wraps `invoices` and `invoice_items`.
 */
class InvoiceModel extends BaseModel
{
    protected static string $table     = 'invoices';
    protected static bool   $softDelete = true;

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function forTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $bindings = [$tenantId];
        $where    = 'i.tenant_id = ? AND i.deleted_at IS NULL';

        if (!empty($filters['status']))      { $where .= ' AND i.status = ?';      $bindings[] = $filters['status']; }
        if (!empty($filters['customer_id'])) { $where .= ' AND i.customer_id = ?'; $bindings[] = (int)$filters['customer_id']; }
        if (!empty($filters['from']))        { $where .= ' AND i.issued_at >= ?';  $bindings[] = $filters['from']; }
        if (!empty($filters['to']))          { $where .= ' AND i.issued_at <= ?';  $bindings[] = $filters['to']; }
        if (!empty($filters['q'])) {
            $q = '%' . $filters['q'] . '%';
            $where .= ' AND (i.invoice_number LIKE ? OR c.name LIKE ?)';
            array_push($bindings, $q, $q);
        }

        $total  = (int) static::db()->scalar(
            "SELECT COUNT(*) FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE {$where}",
            $bindings
        );
        $offset = ($page - 1) * $perPage;
        $data   = static::db()->select(
            "SELECT i.*, c.name AS customer_name, c.phone AS customer_phone
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE {$where} ORDER BY i.issued_at DESC, i.id DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );
        return ['data'=>$data,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    public static function forCustomer(int $customerId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT * FROM invoices WHERE tenant_id = ? AND customer_id = ? AND deleted_at IS NULL ORDER BY issued_at DESC",
            [$tenantId, $customerId]
        );
    }

    /** Overdue invoices beyond their due date. */
    public static function overdue(int $tenantId): array
    {
        return static::db()->select(
            "SELECT i.*, c.name AS customer_name, c.phone, c.email, c.language
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE i.tenant_id = ? AND i.status IN ('sent','partially_paid')
               AND i.due_date < CURDATE() AND i.deleted_at IS NULL
             ORDER BY i.due_date ASC",
            [$tenantId]
        );
    }

    // ── Line items ────────────────────────────────────────────────────────────

    public static function items(int $invoiceId): array
    {
        return static::db()->select(
            "SELECT ii.*, tr.name AS tax_name, tr.rate_pct
             FROM invoice_items ii
             LEFT JOIN tax_rates tr ON tr.id = ii.tax_rate_id
             WHERE ii.invoice_id = ? ORDER BY ii.sort_order",
            [$invoiceId]
        );
    }

    public static function addItem(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO invoice_items
                (tenant_id, invoice_id, description, quantity, unit_price_minor,
                 discount_minor, tax_rate_id, tax_minor, total_minor, sort_order, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,NOW())",
            [
                $data['tenant_id'], $data['invoice_id'], $data['description'],
                $data['quantity'] ?? 1, $data['unit_price_minor'],
                $data['discount_minor'] ?? 0, $data['tax_rate_id'] ?? null,
                $data['tax_minor'] ?? 0,
                $data['total_minor'],
                $data['sort_order'] ?? 0,
            ]
        );
    }

    // ── Status transitions ────────────────────────────────────────────────────

    public static function markSent(int $invoiceId, int $tenantId): void
    {
        static::update(['status'=>'sent','issued_at'=>date('Y-m-d H:i:s')], ['id'=>$invoiceId,'tenant_id'=>$tenantId]);
    }

    public static function markPaid(int $invoiceId, int $tenantId): void
    {
        static::update(['status'=>'paid','paid_at'=>date('Y-m-d H:i:s')], ['id'=>$invoiceId,'tenant_id'=>$tenantId]);
    }

    public static function void(int $invoiceId, int $tenantId, string $reason): void
    {
        static::update(['status'=>'void','voided_at'=>date('Y-m-d H:i:s'),'void_reason'=>$reason],
                       ['id'=>$invoiceId,'tenant_id'=>$tenantId]);
    }

    /** Recompute paid_minor and update status based on total payments. */
    public static function refreshPaidStatus(int $invoiceId, int $tenantId): void
    {
        $paid = (int) static::db()->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM payments
             WHERE invoice_id = ? AND tenant_id = ? AND status = 'completed'",
            [$invoiceId, $tenantId]
        );

        $inv = static::findBy(['id'=>$invoiceId,'tenant_id'=>$tenantId]);
        if (!$inv) return;

        $total  = (int) $inv['total_minor'];
        $status = match (true) {
            $paid <= 0           => $inv['status'],
            $paid >= $total      => 'paid',
            default              => 'partially_paid',
        };

        static::db()->statement(
            "UPDATE invoices SET paid_minor = ?, status = ?, updated_at = NOW() WHERE id = ?",
            [$paid, $status, $invoiceId]
        );

        if ($status === 'paid') {
            static::db()->statement(
                "UPDATE invoices SET paid_at = NOW() WHERE id = ? AND paid_at IS NULL",
                [$invoiceId]
            );
        }
    }

    // ── Number generation ─────────────────────────────────────────────────────

    public static function nextNumber(int $tenantId): string
    {
        $tenant = static::db()->selectOne(
            "SELECT invoice_prefix, invoice_next_seq FROM tenants WHERE id = ? LIMIT 1", [$tenantId]
        );
        $prefix = $tenant['invoice_prefix'] ?? 'INV';
        $seq    = (int) ($tenant['invoice_next_seq'] ?? 1);
        $number = $prefix . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);

        // Increment sequence atomically
        static::db()->statement(
            "UPDATE tenants SET invoice_next_seq = invoice_next_seq + 1 WHERE id = ?", [$tenantId]
        );

        return $number;
    }
}
