<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;
use App\Services\PickupUpdateNotifier;

/**
 * CollectionTaskModel — wraps the `collection_tasks` table.
 * Tasks are the atomic work items for drivers and collectors.
 */
class CollectionTaskModel extends BaseModel
{
    protected static string $table    = 'collection_tasks';
    protected static bool $softDelete = false;

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function forDriver(int $driverId, int $tenantId, string $date = ''): array
    {
        $date = $date ?: date('Y-m-d');
        return static::db()->select(
            "SELECT ct.*,
                    sl.plus_code, sl.label AS location_label, sl.lat, sl.lng,
                    p.building_name, p.plot_number, p.landmark,
                    p.caretaker_name, p.caretaker_phone, p.gate_notes,
                    c.name AS customer_name, c.phone AS customer_phone,
                    s.scheduled_date
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN properties    p  ON p.id = sl.property_id
             LEFT JOIN customers     c  ON c.id = sl.customer_id
             LEFT JOIN schedules     s  ON s.id = ct.schedule_id
             WHERE ct.tenant_id = ? AND ct.driver_id = ?
               AND (s.scheduled_date = ? OR (ct.schedule_id IS NULL AND DATE(ct.created_at) = ?))
               AND ct.status IN ('pending','in_progress')
             ORDER BY ct.id ASC",
            [$tenantId, $driverId, $date, $date]
        );
    }

    public static function forCollector(int $collectorId, int $tenantId, string $date = ''): array
    {
        $date = $date ?: date('Y-m-d');
        return static::db()->select(
            "SELECT ct.*,
                    sl.plus_code, sl.label AS location_label, sl.lat, sl.lng,
                    p.building_name, p.plot_number, p.landmark,
                    p.caretaker_name, p.caretaker_phone,
                    c.name AS customer_name, c.phone AS customer_phone,
                    s.scheduled_date
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN properties p ON p.id = sl.property_id
             LEFT JOIN customers  c ON c.id = sl.customer_id
             LEFT JOIN collector_assignments ca ON ca.collection_task_id = ct.id
             LEFT JOIN schedules s ON s.id = ct.schedule_id
             WHERE ct.tenant_id = ? AND ca.collector_id = ?
               AND ca.tenant_id = ct.tenant_id
               AND ca.status IN ('assigned','accepted','completed')
               AND (s.scheduled_date = ? OR (ct.schedule_id IS NULL
                    AND (DATE(ct.created_at) = ? OR DATE(ct.collected_at) = ?))
                    OR ct.status IN ('pending','in_progress'))
             ORDER BY ct.id ASC",
            [$tenantId, $collectorId, $date, $date, $date]
        );
    }

    public static function adminList(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $bindings = [$tenantId];
        $where    = 'ct.tenant_id = ?';

        if (!empty($filters['status'])) { $where .= ' AND ct.status = ?'; $bindings[] = $filters['status']; }
        if (!empty($filters['driver_id'])) { $where .= ' AND ct.driver_id = ?'; $bindings[] = (int)$filters['driver_id']; }
        if (!empty($filters['date'])) {
            $where .= ' AND s.scheduled_date = ?'; $bindings[] = $filters['date'];
        }

        $total  = (int) static::db()->scalar(
            "SELECT COUNT(*) FROM collection_tasks ct
             LEFT JOIN schedules s ON s.id = ct.schedule_id
             WHERE {$where}", $bindings
        );
        $offset = ($page - 1) * $perPage;
        $data   = static::db()->select(
            "SELECT ct.*,
                    sl.plus_code, c.name AS customer_name,
                    u.name AS driver_name,
                    s.scheduled_date
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN customers  c ON c.id = sl.customer_id
             LEFT JOIN drivers    d ON d.id = ct.driver_id
             LEFT JOIN users      u ON u.id = d.user_id
             LEFT JOIN schedules  s ON s.id = ct.schedule_id
             WHERE {$where}
             ORDER BY ct.id DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return ['data'=>$data,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    // ── Complete a task ───────────────────────────────────────────────────────

    public static function complete(
        int     $taskId,
        int     $tenantId,
        array   $data
    ): void {
        static::update([
            'status'          => 'completed',
            'weight_kg'       => $data['weight_kg']    ?? null,
            'volume_l'        => $data['volume_l']     ?? null,
            'bag_count'       => $data['bag_count']    ?? null,
            'sorting_quality' => $data['sorting_quality'] ?? 'not_checked',
            'sorting_notes'   => $data['sorting_notes'] ?? null,
            'proof_photo_path' => $data['proof_photo_path'] ?? null,
            'proof_confirmed_by' => $data['proof_confirmed_by'] ?? null,
            'proof_confirmed_role' => $data['proof_confirmed_role'] ?? 'not_present',
            'collected_at'    => $data['collected_at']  ?? date('Y-m-d H:i:s'),
            'lat'             => $data['lat']           ?? null,
            'lng'             => $data['lng']           ?? null,
            'source'          => $data['source']        ?? 'pwa',
            'notes'           => $data['notes']         ?? null,
        ], ['id' => $taskId, 'tenant_id' => $tenantId]);
        PickupUpdateNotifier::queueTaskStatus($tenantId, $taskId, 'completed');
    }

    public static function start(int $taskId, int $tenantId): bool
    {
        $task = static::findBy(['id' => $taskId, 'tenant_id' => $tenantId]);
        if (!$task) return false;
        if ($task['status'] === 'in_progress') return true;
        if ($task['status'] !== 'pending') return false;
        static::update(['status' => 'in_progress'], ['id' => $taskId, 'tenant_id' => $tenantId, 'status' => 'pending']);
        $updated = static::findBy(['id' => $taskId, 'tenant_id' => $tenantId]);
        if (!$updated || $updated['status'] !== 'in_progress') return false;
        PickupUpdateNotifier::queueTaskStatus($tenantId, $taskId, 'on_way');
        return true;
    }

    // ── Skip a task (mandatory reason) ───────────────────────────────────────

    public static function skip(int $taskId, int $tenantId, string $reason, ?string $notes = null): void
    {
        if (empty($reason)) {
            throw new \InvalidArgumentException('Skip reason is required.');
        }
        static::update([
            'status'      => 'skipped',
            'skip_reason' => $reason,
            'notes'       => $notes,
            'source'      => 'pwa',
        ], ['id' => $taskId, 'tenant_id' => $tenantId]);
    }

    // ── Mark problem ──────────────────────────────────────────────────────────

    public static function markProblem(int $taskId, int $tenantId, string $note, ?string $photoPath = null): void
    {
        static::update([
            'status'            => 'problem',
            'problem_note'      => $note,
            'problem_photo_path'=> $photoPath,
            'source'            => 'pwa',
        ], ['id' => $taskId, 'tenant_id' => $tenantId]);
        PickupUpdateNotifier::queueTaskStatus($tenantId, $taskId, 'problem');
    }

    // ── Mark missed → trigger re-collection pickup request ────────────────────

    public static function markMissed(int $taskId, int $tenantId): void
    {
        static::update(['status' => 'missed'], ['id' => $taskId, 'tenant_id' => $tenantId]);
        PickupUpdateNotifier::queueTaskStatus($tenantId, $taskId, 'missed');

        static::createMissedCollectionRequest($taskId, $tenantId);
    }

    /** Create a re-collection request for an already-missed task without changing its status. */
    public static function createMissedCollectionRequest(int $taskId, int $tenantId): bool
    {
        $task = static::db()->selectOne(
            "SELECT * FROM collection_tasks WHERE id = ? AND tenant_id = ? AND status = 'missed' LIMIT 1",
            [$taskId, $tenantId]
        );
        if (!$task) return false;

        $existing = static::db()->selectOne(
            "SELECT pr.id
             FROM pickup_requests pr
             JOIN service_locations sl ON sl.customer_id = pr.customer_id
             WHERE pr.tenant_id = ? AND sl.id = ? AND pr.type = 'missed_collection'
               AND pr.status NOT IN ('cancelled','completed')
             LIMIT 1",
            [$tenantId, $task['service_location_id']]
        );
        if ($existing) return false;

        $location = static::db()->selectOne(
            "SELECT * FROM service_locations WHERE id = ? AND tenant_id = ? LIMIT 1",
            [$task['service_location_id'], $tenantId]
        );
        if (!$location) return false;

        static::db()->insert(
            "INSERT INTO pickup_requests
                (tenant_id, customer_id, service_location_id, type, description,
                 status, origin, currency_code, created_at, updated_at)
             VALUES (?, ?, ?, 'missed_collection', 'Auto-created from missed collection task',
                     'requested', 'web', (SELECT currency_code FROM tenants WHERE id = ? LIMIT 1), NOW(), NOW())",
            [
                $tenantId,
                $location['customer_id'],
                $task['service_location_id'],
                $tenantId,
            ]
        );
        return true;
    }

    // ── Day summary for driver end-of-day ─────────────────────────────────────

    public static function daySummary(int $driverId, int $tenantId, string $date = ''): array
    {
        $date = $date ?: date('Y-m-d');
        return static::db()->selectOne(
            "SELECT
                COUNT(*) AS total,
                SUM(status = 'completed') AS completed,
                SUM(status = 'skipped')   AS skipped,
                SUM(status = 'problem')   AS problems,
                SUM(status = 'missed')    AS missed,
                COALESCE(SUM(weight_kg), 0) AS total_weight_kg
             FROM collection_tasks ct
             LEFT JOIN schedules s ON s.id = ct.schedule_id
             WHERE ct.tenant_id = ? AND ct.driver_id = ?
               AND (s.scheduled_date = ? OR DATE(ct.created_at) = ?)",
            [$tenantId, $driverId, $date, $date]
        ) ?? ['total'=>0,'completed'=>0,'skipped'=>0,'problems'=>0,'missed'=>0,'total_weight_kg'=>0];
    }
}
