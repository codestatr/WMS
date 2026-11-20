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

    public function map(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $date = $this->validJobDate((string)$request->input('date', date('Y-m-d')));
        $isCollector = ($request->get('user')['role_slug'] ?? '') === 'community_collector';

        if ($isCollector) {
            $worker = $this->resolveCollector($request);
            if (!$worker) return $response->redirect('/collector/jobs');
            $tasks = CollectionTaskModel::forCollector((int)$worker['id'], $tenantId, $date);
            $mapPath = '/collector/map';
        } else {
            $worker = $this->resolveDriver($request);
            if (!$worker) return $response->redirect('/driver/jobs');
            $tasks = CollectionTaskModel::forDriver((int)$worker['id'], $tenantId, $date);
            $mapPath = '/driver/map';
        }

        $mapTasks = array_values(array_filter($tasks, static fn(array $task): bool =>
            is_numeric($task['lat'] ?? null) && is_numeric($task['lng'] ?? null)
            && (float)$task['lat'] >= -90 && (float)$task['lat'] <= 90
            && (float)$task['lng'] >= -180 && (float)$task['lng'] <= 180
        ));

        return $this->pwaView($response, $request, 'driver/map', [
            'title' => 'Stops on Map',
            'date' => $date,
            'tasks' => $tasks,
            'mapTasks' => $mapTasks,
            'mapPath' => $mapPath,
            'isCollector' => $isCollector,
            'driver' => $isCollector ? null : $worker,
            'collector' => $isCollector ? $worker : null,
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

    public function profile(Request $request, Response $response): Response
    {
        $driver = $this->resolveDriver($request);
        if (!$driver) return $response->redirect('/driver/jobs');
        return $this->pwaView($response, $request, 'driver/profile', [
            'title' => 'My Profile', 'driver' => $driver,
        ]);
    }

    public function updateProfile(Request $request, Response $response): Response
    {
        $driver = $this->resolveDriver($request);
        if (!$driver) return $response->redirect('/driver/jobs');
        $name = mb_substr(trim((string)$request->input('name', '')), 0, 150);
        $email = trim((string)$request->input('email', ''));
        if (mb_strlen($name) < 2 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            Session::flash('error', 'Enter a valid name and email address.');
            return $response->redirect('/driver/profile');
        }
        $db = Database::getInstance();
        $db->statement('UPDATE users SET name=?, email=?, updated_at=NOW() WHERE id=? AND tenant_id=?',
            [$name, $email ?: null, Session::userId(), $request->get('tenant')->id()]);
        Session::flash('success', 'Profile updated.');
        return $response->redirect('/driver/profile');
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
                'proof_confirmed_by' => mb_substr(trim((string)($input['proof_confirmed_by'] ?? '')), 0, 150) ?: null,
                'proof_confirmed_role' => in_array(($input['proof_confirmed_role'] ?? 'not_present'), ['customer','caretaker','site_manager','other','not_present'], true) ? $input['proof_confirmed_role'] : 'not_present',
                'lat'             => isset($input['lat'])   && $input['lat']   !== '' ? (float) $input['lat']   : null,
                'lng'             => isset($input['lng'])   && $input['lng']   !== '' ? (float) $input['lng']   : null,
                'notes'           => $input['notes']        ?? null,
                'collected_at'    => $input['collected_at'] ?? date('Y-m-d H:i:s'),
                'source'          => 'pwa',
            ]);

            if ($req->hasFile('photo')) {
                $path = $this->storeUploadedPhoto($req->file('photo'), $tenantId, $taskId, 'proof');
                CollectionTaskModel::update(['proof_photo_path' => $path], ['id' => $taskId, 'tenant_id' => $tenantId]);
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

            $photoPath = $req->hasFile('photo')
                ? $this->storeUploadedPhoto($req->file('photo'), $tenantId, $taskId, 'problem')
                : null;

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
                $photoPath = $this->storeQueuedPhoto((string)($data['offline_photo'] ?? ''), $tenantId, $taskId, $type === 'problem' ? 'problem' : 'proof');
                unset($data['offline_photo']);
                if ($type === 'complete') {
                    $data['proof_photo_path'] = $photoPath;
                    $data['proof_confirmed_by'] = mb_substr(trim((string)($data['proof_confirmed_by'] ?? '')), 0, 150) ?: null;
                    $role = (string)($data['proof_confirmed_role'] ?? 'not_present');
                    $data['proof_confirmed_role'] = in_array($role, ['customer','caretaker','site_manager','other','not_present'], true) ? $role : 'not_present';
                    CollectionTaskModel::complete($taskId, $tenantId, array_merge($data, ['source' => 'pwa']));
                } elseif ($type === 'skip') {
                    CollectionTaskModel::skip($taskId, $tenantId, $data['reason'] ?? 'offline', $data['notes'] ?? null);
                } elseif ($type === 'problem') {
                    CollectionTaskModel::markProblem($taskId, $tenantId, $data['note'] ?? 'Problem reported', $photoPath);
                } else {
                    throw new \InvalidArgumentException("Unknown action type: {$type}");
                }
                $results[] = ['id' => $localId, 'success' => true];
            } catch (\Throwable $e) {
                $results[] = ['id' => $localId, 'success' => false, 'error' => $e->getMessage()];
            }
        }

        return $response->json(['results' => $results]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** Store a validated online image upload outside the public web root. */
    private function storeUploadedPhoto(array $file, int $tenantId, int $taskId, string $prefix): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new \InvalidArgumentException('Photo upload failed.');
        }
        if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new \InvalidArgumentException('Photo must be 5 MB or smaller.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime]) || @getimagesize($file['tmp_name']) === false) {
            throw new \InvalidArgumentException('Use a JPEG, PNG, or WebP image.');
        }
        $dir = storage_path("uploads/photos/{$tenantId}");
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create photo storage.');
        }
        $name = $prefix . '_' . $taskId . '_' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
            throw new \RuntimeException('Could not save photo.');
        }
        return "uploads/photos/{$tenantId}/{$name}";
    }

    /** Decode and store a small image queued by the offline PWA. */
    private function storeQueuedPhoto(string $dataUrl, int $tenantId, int $taskId, string $prefix): ?string
    {
        if ($dataUrl === '') return null;
        if (strlen($dataUrl) > 3_000_000 || !preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $match)) {
            throw new \InvalidArgumentException('Offline photo must be a JPEG, PNG, or WebP image under 2 MB.');
        }
        $bytes = base64_decode($match[2], true);
        if ($bytes === false || strlen($bytes) > 2 * 1024 * 1024) {
            throw new \InvalidArgumentException('Offline photo must be 2 MB or smaller.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime]) || @getimagesizefromstring($bytes) === false) {
            throw new \InvalidArgumentException('Offline photo is not a supported image.');
        }
        $dir = storage_path("uploads/photos/{$tenantId}");
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create photo storage.');
        }
        $name = $prefix . '_' . $taskId . '_' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
        if (file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Could not save offline photo.');
        }
        return "uploads/photos/{$tenantId}/{$name}";
    }

    private function resolveDriver(Request $request): ?array
    {
        $userId   = Session::userId();
        $tenantId = $request->get('tenant')->id();
        if (!$userId) return null;
        $db = Database::getInstance();
        $driver = $db->selectOne(
            "SELECT d.*, u.name, u.email, u.phone AS user_phone FROM drivers d
             JOIN users u ON u.id = d.user_id
             WHERE d.user_id = ? AND d.tenant_id = ? AND d.status = 'active' LIMIT 1",
            [$userId, $tenantId]
        );
        // Link legacy staff-created driver accounts that predate the drivers row.
        if (!$driver && (($request->get('user')['role_slug'] ?? '') === 'driver')) {
            $db->statement(
                "INSERT INTO drivers (tenant_id,user_id,phone,status,created_at,updated_at)
                 SELECT tenant_id,id,phone,'active',NOW(),NOW() FROM users
                 WHERE id=? AND tenant_id=? AND deleted_at IS NULL
                   AND NOT EXISTS (SELECT 1 FROM drivers WHERE user_id=? AND tenant_id=?)",
                [$userId, $tenantId, $userId, $tenantId]
            );
            $driver = $db->selectOne(
                "SELECT d.*, u.name, u.email, u.phone AS user_phone FROM drivers d
                 JOIN users u ON u.id = d.user_id
                 WHERE d.user_id = ? AND d.tenant_id = ? AND d.status = 'active' LIMIT 1",
                [$userId, $tenantId]
            );
        }
        return $driver;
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
