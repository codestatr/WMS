<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * PaymentModel — wraps the `payments` table.
 */
class PaymentModel extends BaseModel
{
    protected static string $table    = 'payments';
    protected static bool $softDelete = false;

    public static function forTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $bindings = [$tenantId];
        $where    = 'p.tenant_id = ?';

        if (!empty($filters['customer_id'])) { $where .= ' AND p.customer_id = ?';  $bindings[] = (int)$filters['customer_id']; }
        if (!empty($filters['method']))      { $where .= ' AND p.method = ?';        $bindings[] = $filters['method']; }
        if (!empty($filters['status']))      { $where .= ' AND p.status = ?';        $bindings[] = $filters['status']; }
        if (!empty($filters['from']))        { $where .= ' AND p.received_at >= ?';  $bindings[] = $filters['from']; }
        if (!empty($filters['to']))          { $where .= ' AND p.received_at <= ?';  $bindings[] = $filters['to']; }

        $total  = (int) static::db()->scalar("SELECT COUNT(*) FROM payments p WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;
        $data   = static::db()->select(
            "SELECT p.*, c.name AS customer_name, i.invoice_number
             FROM payments p
             LEFT JOIN customers c ON c.id = p.customer_id
             LEFT JOIN invoices  i ON i.id = p.invoice_id
             WHERE {$where} ORDER BY p.received_at DESC, p.id DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );
        return ['data'=>$data,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    /** Check for duplicate by provider transaction ID. */
    public static function findByProviderRef(string $provider, string $ref, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM payments WHERE tenant_id = ? AND provider = ? AND provider_ref = ? LIMIT 1",
            [$tenantId, $provider, $ref]
        );
    }

    /** Record a payment and update the invoice. Returns new payment ID. */
    public static function record(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO payments
                (tenant_id, uuid, customer_id, invoice_id, amount_minor, currency_code,
                 method, provider, provider_ref, account_ref, status, received_at,
                 recorded_by, notes, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
            [
                $data['tenant_id'],
                \App\Core\BaseModel::generateUuid(),
                $data['customer_id'],
                $data['invoice_id']   ?? null,
                $data['amount_minor'],
                $data['currency_code'] ?? 'KES',
                $data['method'],
                $data['provider']     ?? null,
                $data['provider_ref'] ?? null,
                $data['account_ref']  ?? null,
                $data['status']       ?? 'completed',
                $data['received_at']  ?? date('Y-m-d H:i:s'),
                $data['recorded_by']  ?? null,
                $data['notes']        ?? null,
            ]
        );
    }
}
