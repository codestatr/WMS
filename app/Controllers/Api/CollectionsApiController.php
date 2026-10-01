<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\{Database, Request, Response};
use App\Core\Exceptions\AuthorizationException;
use App\Models\CollectorModel;

/**
 * CollectionsApiController — driver/collector mobile app API.
 *
 * Required scope: driver:app  OR  collections:read/write
 *
 * Used by:
 *   - Driver PWA (existing web app already has routes; this is for native mobile)
 *   - Collector mobile app (Android/iOS)
 *   - Third-party integration systems
 */
class CollectionsApiController
{
    // ── Schedules ─────────────────────────────────────────────────────────────

    public function schedules(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'collections:read');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $from = $request->input('from', date('Y-m-d'));
        $to   = $request->input('to',   date('Y-m-d', strtotime('+7 days')));

        $schedules = $db->select(
            "SELECT s.id, s.scheduled_date, s.status,
                    r.id AS route_id, r.name AS route_name,
                    z.name AS zone_name,
                    COUNT(ct.id) AS task_count,
                    SUM(ct.status='completed') AS completed_count
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             LEFT JOIN zones z ON z.id = r.zone_id
             LEFT JOIN collection_tasks ct ON ct.schedule_id = s.id AND ct.tenant_id = s.tenant_id
             WHERE s.tenant_id=? AND s.scheduled_date BETWEEN ? AND ?
             GROUP BY s.id, s.scheduled_date, s.status, r.id, r.name, z.name
             ORDER BY s.scheduled_date ASC, r.name ASC",
            [$tenantId, $from, $to]
        );

        return $response->json(['data' => $schedules]);
    }

    // ── My tasks (driver/collector) ───────────────────────────────────────────

    public function myTasks(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'driver:app');
        $tenantId    = $request->get('tenant')->id();
        $db          = Database::getInstance();
        $date        = $request->input('date', date('Y-m-d'));
        $token       = $request->get('api_token');
        $collectorId = $this->resolveCollectorId($request, $db, $tenantId);

        if (!$collectorId) {
            return $response->status(403)->json(['error' => 'not_a_collector']);
        }

        $tasks = $db->select(
            "SELECT ct.id, ct.status, ct.collected_at, ct.notes,
                    sl.plus_code, sl.address_json, sl.lat, sl.lng,
                    c.name AS customer_name, c.phone AS customer_phone,
                    ca.id AS sort_order
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             LEFT JOIN collector_assignments ca ON ca.collection_task_id = ct.id
                 AND ca.collector_id = ?
             WHERE ct.tenant_id=? AND ca.collector_id=?
               AND DATE(ct.created_at) = ?
             ORDER BY ca.assigned_at ASC, ca.id ASC, ct.id ASC",
            [$collectorId, $tenantId, $collectorId, $date]
        );

        return $response->json(['data' => $tasks, 'date' => $date, 'collector_id' => $collectorId]);
    }

    // ── Complete task ─────────────────────────────────────────────────────────

    public function complete(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'collections:write');
        $tenantId  = $request->get('tenant')->id();
        $taskId    = (int)$request->route('id');
        $db        = Database::getInstance();

        $task = $db->selectOne(
            "SELECT * FROM collection_tasks WHERE id=? AND tenant_id=? AND status='pending' LIMIT 1",
            [$taskId, $tenantId]
        );

        if (!$task) {
            return $response->status(404)->json(['error' => 'task_not_found_or_already_processed']);
        }

        $notes     = mb_substr(trim((string)$request->input('notes', '')), 0, 500);
        $wasteKg   = (float)$request->input('waste_kg', 0);
        $photoPath = null; // Photo upload handled via separate /upload endpoint

        $db->statement(
            "UPDATE collection_tasks
             SET status='completed', collected_at=NOW(), notes=?, source='api',
                 waste_kg_actual=NULLIF(?,0), updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$notes, $wasteKg, $taskId, $tenantId]
        );
        \App\Services\PickupUpdateNotifier::queueTaskStatus($tenantId, $taskId, 'completed');

        // Auto-credit collector earnings if a rule applies
        $collectorId = $this->resolveCollectorId($request, $db, $tenantId);
        if ($collectorId) {
            $earnRate = (int)($db->scalar(
                "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='earnings_per_collection_minor' LIMIT 1",
                [$tenantId]
            ) ?? 0);
            if ($earnRate > 0) {
                CollectorModel::creditEarning($collectorId, $tenantId, $taskId, $earnRate, 'collection');
            }
        }

        // Fire webhook event
        $this->fireWebhook($tenantId, 'collection.completed', ['task_id' => $taskId]);

        return $response->json(['id' => $taskId, 'status' => 'completed']);
    }

    // ── Skip task ─────────────────────────────────────────────────────────────

    public function skip(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'collections:write');
        $tenantId = $request->get('tenant')->id();
        $taskId   = (int)$request->route('id');
        $db       = Database::getInstance();
        $reason   = mb_substr(trim((string)$request->input('reason', '')), 0, 300);

        $db->statement(
            "UPDATE collection_tasks
             SET status='skipped', skip_reason=?, source='api', updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='pending'",
            [$reason, $taskId, $tenantId]
        );

        return $response->json(['id' => $taskId, 'status' => 'skipped']);
    }

    // ── Problem report ────────────────────────────────────────────────────────

    public function problem(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'collections:write');
        $tenantId   = $request->get('tenant')->id();
        $taskId     = (int)$request->route('id');
        $db         = Database::getInstance();
        $problemType = mb_substr(trim((string)$request->input('problem_type', 'access_issue')), 0, 50);
        $description = mb_substr(trim((string)$request->input('description', '')), 0, 500);

        $db->statement(
            "UPDATE collection_tasks
             SET status='missed', skip_reason=?, source='api', updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='pending'",
            [$problemType . ': ' . $description, $taskId, $tenantId]
        );
        \App\Services\PickupUpdateNotifier::queueTaskStatus($tenantId, $taskId, 'missed');

        return $response->json(['id' => $taskId, 'status' => 'missed', 'problem_type' => $problemType]);
    }

    // ── Offline sync batch ────────────────────────────────────────────────────

    public function sync(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'driver:app');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $actions  = (array)$request->input('actions', []);

        if (empty($actions) || count($actions) > 100) {
            return $response->status(422)->json(['error' => 'actions must be 1–100 items']);
        }

        $results = [];
        foreach ($actions as $action) {
            $taskId = (int)($action['task_id'] ?? 0);
            $type   = $action['type'] ?? '';
            $notes  = mb_substr(trim((string)($action['notes'] ?? '')), 0, 500);

            if (!$taskId || !in_array($type, ['complete','skip','problem'], true)) {
                $results[] = ['task_id' => $taskId, 'status' => 'error', 'message' => 'invalid'];
                continue;
            }

            $task = $db->selectOne(
                "SELECT id, status FROM collection_tasks WHERE id=? AND tenant_id=? LIMIT 1",
                [$taskId, $tenantId]
            );

            if (!$task || $task['status'] !== 'pending') {
                $results[] = ['task_id' => $taskId, 'status' => 'skipped', 'message' => 'already_processed'];
                continue;
            }

            $newStatus = match ($type) {
                'complete' => 'completed',
                'skip'     => 'skipped',
                default    => 'missed',
            };

            $collectedAt = $type === 'complete' ? ($action['collected_at'] ?? date('Y-m-d H:i:s')) : null;

            $db->statement(
                "UPDATE collection_tasks
                 SET status=?, notes=?, collected_at=?, source='api_sync', updated_at=NOW()
                 WHERE id=? AND tenant_id=?",
                [$newStatus, $notes, $collectedAt, $taskId, $tenantId]
            );

            $results[] = ['task_id' => $taskId, 'status' => 'ok', 'new_status' => $newStatus];
        }

        return $response->json(['results' => $results, 'synced' => count($results)]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveCollectorId(Request $request, Database $db, int $tenantId): ?int
    {
        $token = $request->get('api_token');
        if (empty($token['user_id'])) return null;

        $col = $db->selectOne(
            "SELECT id FROM collectors WHERE user_id=? AND tenant_id=? AND status='active' LIMIT 1",
            [$token['user_id'], $tenantId]
        );
        return $col ? (int)$col['id'] : null;
    }

    private function requireScope(Request $request, string $scope): void
    {
        $token  = $request->get('api_token') ?? [];
        $scopes = json_decode($token['scopes'] ?? '[]', true) ?? [];
        if (!in_array($scope, $scopes, true) && !in_array('admin:full', $scopes, true)) {
            throw new AuthorizationException("Missing scope: {$scope}");
        }
    }

    private function fireWebhook(int $tenantId, string $event, array $payload): void
    {
        try {
            $db  = Database::getInstance();
            $svc = new \App\Services\WebhookService($db);
            $svc->dispatch($tenantId, $event, $payload);
        } catch (\Throwable) {
            // Non-fatal — log silently
        }
    }
}
