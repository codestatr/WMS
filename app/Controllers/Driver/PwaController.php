<?php

declare(strict_types=1);

namespace App\Controllers\Driver;

use App\Core\{Database, Request, Response, Session};
use App\Models\{CollectionTaskModel, DriverModel};

/**
 * PwaController — serves the Driver/Collector PWA pages and JSON task API.
 *
 * All state-changing endpoints accept both JSON (fetch from SW) and form POST,
 * enabling offline-sync replay when connectivity is restored.
 *
 * Security: all routes require 'auth' middleware; driver is resolved from
 * the logged-in user's linked driver record.
 */
class PwaController
{
    // ── Pages ─────────────────────────────────────────────────────────────────

    public function jobs(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $driver   = $this->resolveDriver($request);
        $date     = $this->validJobDate((string)$request->input('date', date('Y-m-d')));
        $tasks    = $driver
            ? CollectionTaskModel::forDriver((int) $driver['id'], $tenantId, $date)
            : [];

        if ($request->expectsJson()) {
            return $response->json(['tasks' => $tasks, 'date' => $date]);
        }

        return $this->pwaView($response, $request, 'driver/jobs', [
            'title'  => 'My Jobs — ' . $date,
            'tasks'  => $tasks,
            'date'   => $date,
            'driver' => $driver,
        ]);
    }

    public function jobDetail(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $driver   = $this->resolveDriver($request);
        $collector = $this->resolveCollector($request);
        $taskId   = (int) $request->route('id');
        $task     = CollectionTaskModel::findBy(['id' => $taskId, 'tenant_id' => $tenantId]);

        if (!$task || !$this->canAccessTask($request, $task, $tenantId)) {
            $returnTo = (($request->get('user')['role_slug'] ?? '') === 'community_collector')
                ? '/collector/jobs' : '/driver/jobs';
            return $request->expectsJson()
                ? $response->status(404)->json(['error' => 'Task not found'])
                : $response->redirect($returnTo);
        }

        $task = Database::getInstance()->selectOne(
            "SELECT ct.*, sl.plus_code, sl.label AS location_label, sl.lat, sl.lng,
                    p.building_name, p.plot_number, p.landmark, p.caretaker_name,
                    p.caretaker_phone, p.gate_notes,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN properties p ON p.id = sl.property_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             WHERE ct.id = ? AND ct.tenant_id = ? LIMIT 1",
            [$taskId, $tenantId]
        );

        return $this->pwaView($response, $request, 'driver/task', [
            'title'     => 'Stop #' . $taskId,
            'task'      => $task,
            'driver'    => $driver,
            'collector' => $collector,
        ]);
    }

    public function summary(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $driver   = $this->resolveDriver($request);
        $date     = $request->input('date', date('Y-m-d'));
        $summary  = $driver
            ? CollectionTaskModel::daySummary((int) $driver['id'], $tenantId, $date)
            : [];

        if ($request->expectsJson()) {
            return $response->json(['summary' => $summary, 'date' => $date]);
        }

        return $this->pwaView($response, $request, 'driver/summary', [
            'title'   => 'End of Day Summary',
            'summary' => $summary,
            'date'    => $date,
            'driver'  => $driver,
        ]);
    }

    // ── Task actions (JSON API consumed by PWA + offline queue replay) ────────

    /**
     * POST /driver/tasks/{id}/complete
     * Accepts: weight_kg, volume_l, bag_count, sorting_quality,
     *          sorting_notes, lat, lng, notes, collected_at, source
     */
    public function complete(Request $request, Response $response): Response
    {
        $result = $this->doTaskAction($request, function (int $taskId, int $tenantId, Request $req) {
            $input = $req->all();
            CollectionTaskModel::complete($taskId, $tenantId, [
                'weight_kg'       => isset($input['weight_kg'])   && $input['weight_kg']   !== '' ? (float) $input['weight_kg']   : null,
                'volume_l'        => isset($input['volume_l'])    && $input['volume_l']    !== '' ? (float) $input['volume_l']    : null,
                'bag_count'       => isset($input['bag_count'])   && $input['bag_count']   !== '' ? (int)   $input['bag_count']   : null,
                'sorting_quality' => $input['sorting_quality'] ?? 'not_checked',
                'sorting_notes'   => $input['sorting_notes']  ?? null,
                'lat'             => isset($input['lat'])   && $input['lat']   !== '' ? (float) $input['lat']   : null,
                'lng'             => isset($input['lng'])   && $input['lng']   !== '' ? (float) $input['lng']   : null,
                'notes'           => $input['notes']        ?? null,
                'collected_at'    => $input['collected_at'] ?? date('Y-m-d H:i:s'),
                'source'          => 'pwa',
            ]);

            // Handle problem photo upload
            if ($req->hasFile('photo')) {
                $file = $req->file('photo');
                $tid  = (int) $req->get('tenant')->id();
                $dir  = storage_path("uploads/photos/{$tid}");
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $name = 'task_' . $taskId . '_' . time() . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
                move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");
                Database::getInstance()->statement(
                    "UPDATE collection_tasks SET problem_photo_path = ? WHERE id = ?",
                    ["uploads/photos/{$tid}/{$name}", $taskId]
                );
            }
        });

        return $this->finishTaskAction($request, $response, $result, 'Collection recorded.');
    }

    public function start(Request $request, Response $response): Response
    {
        $result = $this->doTaskAction($request, function (int $taskId, int $tenantId): void {
            if (!CollectionTaskModel::start($taskId, $tenantId)) {
                throw new \InvalidArgumentException('This task cannot be started.');
            }
        });
        return $this->finishTaskAction($request, $response, $result, 'Customer notified that the crew is on the way.');
    }

    /**
     * POST /driver/tasks/{id}/skip
     * Requires: reason (mandatory per spec)
     */
    public function skip(Request $request, Response $response): Response
    {
        $result = $this->doTaskAction($request, function (int $taskId, int $tenantId, Request $req) {
            $reason = trim((string) ($req->input('reason') ?? $req->json()['reason'] ?? ''));
            if (!$reason) throw new \InvalidArgumentException('Skip reason is required.');
            CollectionTaskModel::skip($taskId, $tenantId, $reason, $req->input('notes'));
        });
        return $this->finishTaskAction($request, $response, $result, 'Stop marked as skipped.');
    }

    /**
     * POST /driver/tasks/{id}/problem
     * Requires: note; optional: photo
     */
    public function problem(Request $request, Response $response): Response
    {
        $result = $this->doTaskAction($request, function (int $taskId, int $tenantId, Request $req) {
            $note = trim((string) ($req->input('note') ?? $req->json()['note'] ?? ''));
            if (!$note) throw new \InvalidArgumentException('Problem description is required.');

            $photoPath = null;
            if ($req->hasFile('photo')) {
                $file = $req->file('photo');
                $tid  = (int) $req->get('tenant')->id();
                $dir  = storage_path("uploads/photos/{$tid}");
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $name = 'prob_' . $taskId . '_' . time() . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
                move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");
                $photoPath = "uploads/photos/{$tid}/{$name}";
            }

            CollectionTaskModel::markProblem($taskId, $tenantId, $note, $photoPath);
        });
        return $this->finishTaskAction($request, $response, $result, 'Problem report submitted.');
    }

    private function finishTaskAction(Request $request, Response $response, ?Response $result, string $message): Response
    {
        if ($result !== null) {
            return $result;
        }
        if ($request->expectsJson()) {
            return $response->json(['success' => true]);
        }

        Session::flash('success', $message);
        return $response->redirect('/driver/tasks/' . (int) $request->route('id'));
    }

    // ── Collector-specific ────────────────────────────────────────────────────

    public function collectorJobs(Request $request, Response $response): Response
    {
        $tenantId  = $request->get('tenant')->id();
        $collector = $this->resolveCollector($request);
        $date      = $this->validJobDate((string)$request->input('date', date('Y-m-d')));
        $tasks     = $collector
            ? CollectionTaskModel::forCollector((int) $collector['id'], $tenantId, $date)
            : [];

        // Collector earnings summary
        $earnings = $collector ? Database::getInstance()->selectOne(
            "SELECT COALESCE(SUM(amount_minor),0) AS pending_minor
             FROM collector_earnings
             WHERE tenant_id = ? AND collector_id = ? AND status = 'pending'",
            [$tenantId, $collector['id']]
        ) : ['pending_minor' => 0];

        if ($request->expectsJson()) {
            return $response->json(['tasks' => $tasks, 'earnings' => $earnings, 'date' => $date]);
        }

        return $this->pwaView($response, $request, 'driver/collector_jobs', [
            'title'     => 'My Jobs',
            'tasks'     => $tasks,
            'date'      => $date,
            'collector' => $collector,
            'earnings'  => $earnings,
        ]);
    }

    public function collectorProfile(Request $request, Response $response): Response
    {
        $collector = $this->resolveCollector($request);
        if (!$collector) {
            return $response->redirect('/collector/jobs');
        }

        return $this->pwaView($response, $request, 'driver/collector_profile', [
            'title'     => 'My Profile',
            'collector' => $collector,
        ]);
    }

    // ── Offline queue sync endpoint ───────────────────────────────────────────

    /**
     * POST /driver/sync
     * Accepts a JSON batch of queued actions and replays them in order.
     * Returns per-action results so the SW can clear successfully processed items.
     *
     * Body: { "actions": [{ "id": "local-uuid", "type": "complete|skip|problem", "task_id": N, "data": {} }] }
     */
    public function sync(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $actions  = $request->json()['actions'] ?? [];

        if (!is_array($actions) || empty($actions)) {
            return $response->json(['results' => []]);
        }

        $results = [];

        foreach ($actions as $action) {
            $localId = $action['id']      ?? null;
            $type    = $action['type']    ?? '';
            $taskId  = (int) ($action['task_id'] ?? 0);
            $data    = $action['data']    ?? [];

            if (!$localId || !$taskId) {
                $results[] = ['id' => $localId, 'success' => false, 'error' => 'Missing id or task_id'];
                continue;
            }

            // Verify task belongs to this tenant
            $task = CollectionTaskModel::findBy(['id' => $taskId, 'tenant_id' => $tenantId]);
            if (!$task || !$this->canAccessTask($request, $task, $tenantId)) {
                $results[] = ['id' => $localId, 'success' => false, 'error' => 'Task not found or not assigned to you'];
                continue;
            }
            if (!in_array($task['status'], ['pending', 'in_progress'], true)) {
                $results[] = ['id' => $localId, 'success' => false, 'error' => 'Task is no longer open'];
                continue;
            }

            try {
                match ($type) {
                    'complete' => CollectionTaskModel::complete($taskId, $tenantId, array_merge($data, ['source' => 'pwa'])),
                    'skip'     => CollectionTaskModel::skip($taskId, $tenantId, $data['reason'] ?? 'offline', $data['notes'] ?? null),
                    'problem'  => CollectionTaskModel::markProblem($taskId, $tenantId, $data['note'] ?? 'Problem reported', null),
                    default    => throw new \InvalidArgumentException("Unknown action type: {$type}"),
                };
                $results[] = ['id' => $localId, 'success' => true];
            } catch (\Throwable $e) {
                $results[] = ['id' => $localId, 'success' => false, 'error' => $e->getMessage()];
            }
        }

        return $response->json(['results' => $results]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveDriver(Request $request): ?array
    {
        $userId   = Session::userId();
        $tenantId = $request->get('tenant')->id();
        if (!$userId) return null;
        return Database::getInstance()->selectOne(
            "SELECT d.*, u.name, u.phone AS user_phone FROM drivers d
             JOIN users u ON u.id = d.user_id
             WHERE d.user_id = ? AND d.tenant_id = ? AND d.status = 'active' LIMIT 1",
            [$userId, $tenantId]
        );
    }

    private function resolveCollector(Request $request): ?array
    {
        $userId   = Session::userId();
        $tenantId = $request->get('tenant')->id();
        if (!$userId) return null;
        return Database::getInstance()->selectOne(
            "SELECT c.*, u.name, u.email
             FROM collectors c
             JOIN users u ON u.id = c.user_id
             WHERE c.user_id = ? AND c.tenant_id = ? AND c.status = 'active' LIMIT 1",
            [$userId, $tenantId]
        );
    }

    /**
     * Shared wrapper that resolves the task, verifies ownership, runs the action,
     * and returns a JSON error response on failure (or null on success).
     */
    private function doTaskAction(Request $request, callable $action): ?Response
    {
        $tenantId = $request->get('tenant')->id();
        $taskId   = (int) $request->route('id');

        $task = CollectionTaskModel::findBy(['id' => $taskId, 'tenant_id' => $tenantId]);
        if (!$task || !$this->canAccessTask($request, $task, $tenantId)) {
            if (!$request->expectsJson()) {
                return app()->make(\App\Core\Response::class)->status(404)->view('errors/404');
            }
            return app()->make(\App\Core\Response::class)
                ->status(404)->json(['error' => 'Task not found']);
        }
        if (!in_array($task['status'], ['pending', 'in_progress'], true)) {
            if (!$request->expectsJson()) {
                Session::flash('warning', 'This task is no longer open.');
                return app()->make(\App\Core\Response::class)->redirect('/driver/tasks/' . $taskId);
            }
            return app()->make(\App\Core\Response::class)
                ->status(409)->json(['error' => 'Task is no longer open']);
        }

        try {
            $action($taskId, $tenantId, $request);
        } catch (\InvalidArgumentException $e) {
            if (!$request->expectsJson()) {
                Session::flash('error', $e->getMessage());
                return app()->make(\App\Core\Response::class)->redirect('/driver/tasks/' . $taskId);
            }
            return app()->make(\App\Core\Response::class)
                ->status(422)->json(['error' => $e->getMessage()]);
        }

        return null;
    }

    /** Ensure field users can view and change only their own assigned tasks. */
    private function canAccessTask(Request $request, array $task, int $tenantId): bool
    {
        $role = (string) (($request->get('user')['role_slug'] ?? ''));
        if ($role === 'driver') {
            $driver = $this->resolveDriver($request);
            return $driver !== null && (int) ($task['driver_id'] ?? 0) === (int) $driver['id'];
        }

        if ($role === 'community_collector') {
            $collector = $this->resolveCollector($request);
            if (!$collector) return false;
            return (bool) Database::getInstance()->scalar(
                "SELECT 1 FROM collector_assignments
                 WHERE tenant_id = ? AND collector_id = ? AND collection_task_id = ?
                   AND status IN ('assigned','accepted','completed') LIMIT 1",
                [$tenantId, $collector['id'], $task['id']]
            );
        }

        return false;
    }

    private function validJobDate(string $date): string
    {
        if (!preg_match('/^(\\d{4})-(\\d{2})-(\\d{2})$/', $date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            return date('Y-m-d');
        }
        return $date;
    }

    private function pwaView(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
        ]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();

        return $res->view('layouts/driver', array_merge($data, [
            'content' => $content,
            'locale'  => $req->get('locale', 'en'),
            'isRtl'   => $req->get('is_rtl', false),
            'tenant'  => $req->get('tenant'),
            'user'    => $req->get('user'),
        ]));
    }
}
