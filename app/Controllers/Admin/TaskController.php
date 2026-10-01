<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{CollectionTaskModel, DriverModel};

/**
 * TaskController — admin view and management of collection tasks.
 */
class TaskController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collection_tasks.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','driver_id','date']);
        $page     = max(1, (int) $request->input('page', 1));
        $result   = CollectionTaskModel::adminList($tenantId, $filters, $page);
        $drivers  = DriverModel::active($tenantId);

        if ($request->expectsJson()) return $response->json($result);

        return $this->layout($response, $request, 'admin/tasks/index', [
            'title'    => 'Collection Tasks',
            'result'   => $result,
            'filters'  => $filters,
            'drivers'  => $drivers,
            'statuses' => ['pending','in_progress','completed','skipped','problem','missed'],
        ]);
    }

    /** Assign or reassign driver/collector to a task. */
    public function assign(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collection_tasks.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $driverId = $request->input('driver_id') ? (int) $request->input('driver_id') : null;

        CollectionTaskModel::update(
            ['driver_id' => $driverId],
            ['id' => $id, 'tenant_id' => $tenantId]
        );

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
