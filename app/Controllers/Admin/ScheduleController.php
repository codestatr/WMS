<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{RouteModel, ScheduleModel};
use App\Services\ScheduleService;

/**
 * ScheduleController — view upcoming schedules, reschedule, generate on demand.
 */
class ScheduleController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('schedules.view');

        $tenantId = $request->get('tenant')->id();
        $from     = $request->input('from', date('Y-m-d'));
        $to       = $request->input('to',   date('Y-m-d', strtotime('+30 days')));
        $routeId  = $request->input('route_id') ? (int) $request->input('route_id') : null;

        $schedules = ScheduleModel::upcoming($tenantId, $from, $to, $routeId);
        $routes    = RouteModel::forTenant($tenantId);

        return $this->layout($response, $request, 'admin/schedules/index', [
            'title'     => t('nav.schedules'),
            'schedules' => $schedules,
            'routes'    => $routes,
            'from'      => $from,
            'to'        => $to,
            'routeId'   => $routeId,
        ]);
    }

    /** Generate rolling 30-day schedules for all routes on demand. */
    public function generate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('schedules.manage');

        $tenantId = $request->get('tenant')->id();
        $routeId  = $request->input('route_id') ? (int) $request->input('route_id') : null;
        $days     = min(90, max(7, (int) $request->input('days', 30)));

        $service = new ScheduleService(\App\Core\Database::getInstance());

        if ($routeId) {
            $result = $service->generateForRoute($tenantId, $routeId, '', $days);
        } else {
            $result = $service->generateForTenant($tenantId, '', $days);
        }

        Session::flash('success',
            "Generated {$result['created']} schedule(s). Skipped {$result['skipped']} (already exist)."
        );

        return $response->redirect('/schedules');
    }

    /** Cancel a schedule (marks it cancelled, does not delete). */
    public function cancel(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('schedules.manage');

        $id       = (int) $request->route('id');
        $tenantId = $request->get('tenant')->id();
        $reason   = trim((string) $request->input('reason', 'Cancelled by admin'));

        ScheduleModel::update(
            ['status' => 'cancelled'],
            ['id' => $id, 'tenant_id' => $tenantId]
        );

        Session::flash('success', 'Schedule cancelled.');
        return $response->redirect('/schedules');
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
