<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * TicketModel — wraps `tickets` and `ticket_replies`.
 */
class TicketModel extends BaseModel
{
    protected static string $table     = 'tickets';
    protected static bool   $softDelete = true;

    /** SLA deadlines in hours by priority. Override per tenant via tenant_settings. */
    private const SLA_HOURS = [
        'urgent' => 4,
        'high'   => 24,
        'medium' => 72,
        'low'    => 168,
    ];

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function forTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $bindings = [$tenantId];
        $where    = 't.tenant_id = ? AND t.deleted_at IS NULL';

        if (!empty($filters['status']))      { $where .= ' AND t.status = ?';      $bindings[] = $filters['status']; }
        if (!empty($filters['priority']))    { $where .= ' AND t.priority = ?';    $bindings[] = $filters['priority']; }
        if (!empty($filters['assigned_to'])) { $where .= ' AND t.assigned_to = ?'; $bindings[] = (int)$filters['assigned_to']; }
        if (!empty($filters['q'])) {
            $q = '%' . $filters['q'] . '%';
            $where .= ' AND (t.reference LIKE ? OR t.subject LIKE ? OR c.name LIKE ?)';
            array_push($bindings, $q, $q, $q);
        }

        $total  = (int) static::db()->scalar(
            "SELECT COUNT(*) FROM tickets t LEFT JOIN customers c ON c.id = t.customer_id WHERE {$where}", $bindings
        );
        $offset = ($page - 1) * $perPage;
        $data   = static::db()->select(
            "SELECT t.*,
                    c.name AS customer_name, c.phone AS customer_phone,
                    u.name AS assignee_name,
                    TIMESTAMPDIFF(MINUTE, NOW(), t.sla_deadline) AS sla_minutes_left
             FROM tickets t
             LEFT JOIN customers c ON c.id = t.customer_id
             LEFT JOIN users     u ON u.id = t.assigned_to
             WHERE {$where}
             ORDER BY
               CASE t.priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END,
               t.created_at DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );
        return ['data'=>$data,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    // ── Create ────────────────────────────────────────────────────────────────

    public static function open(array $data): int
    {
        $priority   = $data['priority'] ?? 'medium';
        $slaHours   = self::SLA_HOURS[$priority] ?? 72;
        $slaDeadline = date('Y-m-d H:i:s', strtotime("+{$slaHours} hours"));

        $reference = static::generateReference($data['tenant_id']);

        return static::create([
            'tenant_id'    => $data['tenant_id'],
            'reference'    => $reference,
            'customer_id'  => $data['customer_id']  ?? null,
            'user_id'      => $data['user_id']       ?? null,
            'category'     => $data['category']      ?? 'general',
            'priority'     => $priority,
            'subject'      => $data['subject'],
            'status'       => 'open',
            'assigned_to'  => $data['assigned_to']   ?? null,
            'sla_deadline' => $slaDeadline,
            'origin'       => $data['origin']        ?? 'web',
            'locale'       => $data['locale']        ?? 'en',
        ]);
    }

    // ── Replies ───────────────────────────────────────────────────────────────

    public static function replies(int $ticketId): array
    {
        return static::db()->select(
            "SELECT tr.*,
                    u.name AS user_name,
                    c.name AS customer_name
             FROM ticket_replies tr
             LEFT JOIN users     u ON u.id = tr.user_id
             LEFT JOIN customers c ON c.id = tr.customer_id
             WHERE tr.ticket_id = ?
             ORDER BY tr.created_at ASC",
            [$ticketId]
        );
    }

    public static function addReply(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO ticket_replies (tenant_id, ticket_id, user_id, customer_id, body, is_internal, created_at)
             VALUES (?,?,?,?,?,?,NOW())",
            [
                $data['tenant_id'],
                $data['ticket_id'],
                $data['user_id']     ?? null,
                $data['customer_id'] ?? null,
                $data['body'],
                boolish($data['is_internal'] ?? false, false) ? 1 : 0,
            ]
        );
    }

    // ── Status transitions ────────────────────────────────────────────────────

    public static function resolve(int $ticketId, int $tenantId): void
    {
        static::update(['status'=>'resolved','resolved_at'=>date('Y-m-d H:i:s')], ['id'=>$ticketId,'tenant_id'=>$tenantId]);
    }

    public static function close(int $ticketId, int $tenantId, ?int $rating = null): void
    {
        $data = ['status'=>'closed','closed_at'=>date('Y-m-d H:i:s')];
        if ($rating !== null) $data['satisfaction'] = max(1, min(5, $rating));
        static::update($data, ['id'=>$ticketId,'tenant_id'=>$tenantId]);
    }

    public static function assign(int $ticketId, int $tenantId, int $assignedTo): void
    {
        static::update(['status'=>'in_progress','assigned_to'=>$assignedTo], ['id'=>$ticketId,'tenant_id'=>$tenantId]);
    }

    // ── SLA ───────────────────────────────────────────────────────────────────

    /** Tickets breaching SLA (deadline has passed, not yet resolved). */
    public static function slaBreach(int $tenantId): array
    {
        return static::db()->select(
            "SELECT t.*, c.name AS customer_name
             FROM tickets t
             LEFT JOIN customers c ON c.id = t.customer_id
             WHERE t.tenant_id = ? AND t.status IN ('open','in_progress')
               AND t.sla_deadline < NOW() AND t.deleted_at IS NULL
             ORDER BY t.sla_deadline ASC",
            [$tenantId]
        );
    }

    // ── Reference number ──────────────────────────────────────────────────────

    private static function generateReference(int $tenantId): string
    {
        $year = date('Y');
        $seq  = (int) static::db()->scalar(
            "SELECT COUNT(*) + 1 FROM tickets WHERE tenant_id = ? AND YEAR(created_at) = ?",
            [$tenantId, $year]
        );
        return 'TKT-' . $year . '-' . str_pad((string)$seq, 5, '0', STR_PAD_LEFT);
    }
}
