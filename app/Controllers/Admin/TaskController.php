<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{CollectionTaskModel, CollectorModel, DriverModel};

/**
 * TaskController — admin view and management of collection tasks.
 */
class TaskController
{
    public function index(Request $request, Response $response): Response
    {
        $role = (string)($request->get('user')['role_slug'] ?? '');
        if ($role === 'community_collector') {
            return $response->redirect('/collector/jobs');
        }
        if ($role === 'driver') {
            return $response->redirect('/driver/jobs');
        }
        $request->get('gate')?->authorize('collection_tasks.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','driver_id','date']);
        $page     = max(1, (int) $request->input('page', 1));
        $result   = CollectionTaskModel::adminList($tenantId, $filters, $page);
        $drivers  = DriverModel::active($tenantId);
        $collectors = CollectorModel::active($tenantId);

        if ($request->expectsJson()) return $response->json($result);

        return $this->layout($response, $request, 'admin/tasks/index', [
            'title'    => 'Collection Tasks',
            'result'   => $result,
            'filters'  => $filters,
            'drivers'  => $drivers,
            'collectors' => $collectors,
            'statuses' => ['pending','in_progress','completed','skipped','problem','missed'],
        ]);
    }

    /** Stream a stored proof image to authorized tenant staff. */
    public function proofPhoto(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collection_tasks.view');
        $task = CollectionTaskModel::findBy([
            'id' => (int)$request->route('id'),
            'tenant_id' => $request->get('tenant')->id(),
        ]);
        $path = (string)($task['proof_photo_path'] ?? '');
        $prefix = 'uploads/photos/' . $request->get('tenant')->id() . '/proof_';
        if (!$task || !str_starts_with($path, $prefix) || str_contains($path, '..')) {
            return $response->status(404)->text('Proof image not found.');
        }
        $file = storage_path($path);
        $mime = is_file($file) ? (new \finfo(FILEINFO_MIME_TYPE))->file($file) : '';
        if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) {
            return $response->status(404)->text('Proof image not found.');
        }
        return $response->inlineFile($file, 'collection-proof');
    }

    /** Assign or reassign driver/collector to a task. */
    public function assign(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collection_tasks.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $driverId = $request->input('driver_id') ? (int) $request->input('driver_id') : null;
        $collectorId = $request->input('collector_id') ? (int) $request->input('collector_id') : null;

        $db = \App\Core\Database::getInstance();
        $db->transaction(static function (\App\Core\Database $db) use ($tenantId, $id, $driverId, $collectorId): void {
            if ($collectorId !== null && !$db->scalar(
                "SELECT c.id FROM collectors c JOIN users u ON u.id = c.user_id
                 WHERE c.id = ? AND c.tenant_id = ? AND c.status = 'active' AND c.deleted_at IS NULL
                   AND u.status = 'active' AND u.deleted_at IS NULL",
                [$collectorId, $tenantId]
            )) {
                throw new \InvalidArgumentException('Select an active collector.');
            }
            $db->statement(
                'UPDATE collection_tasks SET driver_id = ?, collector_id = ? WHERE id = ? AND tenant_id = ?',
                [$driverId, $collectorId, $id, $tenantId]
            );
            $db->statement(
                "UPDATE collector_assignments SET status = 'cancelled'
                 WHERE tenant_id = ? AND collection_task_id = ? AND status IN ('assigned','accepted')",
                [$tenantId, $id]
            );
            if ($collectorId !== null) {
                $db->insert(
                    "INSERT INTO collector_assignments (tenant_id, collector_id, collection_task_id, status)
                     VALUES (?, ?, ?, 'assigned')",
                    [$tenantId, $collectorId, $id]
                );
            }
        });

        Session::flash('success', t('general.saved'));
        return $response->redirect('/tasks');
    }

    /** Process missed pickups: auto-create re-collection requests for all missed tasks. */
    public function processMissed(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collection_tasks.manage');
        $tenantId = $request->get('tenant')->id();

        $missed = \App\Models\PickupRequestModel::missedWithoutReschedule($tenantId);
        $count  = 0;

        foreach ($missed as $task) {
            if (CollectionTaskModel::createMissedCollectionRequest((int) $task['id'], $tenantId)) {
                $count++;
            }
        }

        Session::flash('success', "Created {$count} re-collection request(s) for missed pickups.");
        return $response->redirect('/tasks');
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),
            'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content'=>$content,
            'locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),
            'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
    }
}
