<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{DriverModel, PickupRequestModel};
use App\Services\Validator;

/**
 * PickupRequestController — on-demand pickup requests (bulky, e-waste, garden, etc.)
 * Handles full workflow from request through quote to completion.
 */
class PickupRequestController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('pickups.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status', 'type', 'q']);
        $page     = max(1, (int) $request->input('page', 1));
        $result   = PickupRequestModel::forTenant($tenantId, $filters, $page);

        if ($request->expectsJson()) return $response->json($result);

        return $this->layout($response, $request, 'admin/pickup_requests/index', [
            'title'    => t('nav.pickups'),
            'result'   => $result,
            'filters'  => $filters,
            'statuses' => PickupRequestModel::STATUSES,
            'types'    => ['bulky','e_waste','garden','construction','missed_collection','other'],
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('pickups.view');
        $pr = $this->findOrFail($request);
        $locations = \App\Core\Database::getInstance()->select(
            "SELECT id, label, plus_code, notes FROM service_locations WHERE tenant_id=? AND customer_id=? ORDER BY is_primary DESC, id",
            [$request->get('tenant')->id(), $pr['customer_id']]
        );
        $drivers = DriverModel::active((int)$request->get('tenant')->id());
        $collectors = \App\Core\Database::getInstance()->select(
            "SELECT c.id, u.name, c.phone FROM collectors c JOIN users u ON u.id=c.user_id
             WHERE c.tenant_id=? AND c.status='active' AND c.deleted_at IS NULL AND u.status='active' AND u.deleted_at IS NULL
             ORDER BY u.name",
            [$request->get('tenant')->id()]
        );
        foreach ($locations as $location) {
            if ((int)$location['id'] === (int)($pr['service_location_id'] ?? 0)) {
                $pr['location_label'] = $location['label'];
                $pr['location_address'] = $location['notes'];
                $pr['plus_code'] = $location['plus_code'];
                break;
            }
        }
        $assignment = null;
        if (!empty($pr['collection_task_id'])) {
            $assignment = \App\Core\Database::getInstance()->selectOne(
                "SELECT ct.id AS task_id, du.name AS driver_name, cu.name AS collector_name
                 FROM collection_tasks ct
                 LEFT JOIN drivers d ON d.id=ct.driver_id
                 LEFT JOIN users du ON du.id=d.user_id
                 LEFT JOIN collectors c ON c.id=ct.collector_id
                 LEFT JOIN users cu ON cu.id=c.user_id
                 WHERE ct.id=? AND ct.tenant_id=? LIMIT 1",
                [$pr['collection_task_id'], $request->get('tenant')->id()]
            );
        }
        return $this->layout($response, $request, 'admin/pickup_requests/show', [
            'title'   => 'Pickup Request #' . $pr['id'],
            'request' => $pr,
            'locations' => $locations,
            'drivers' => $drivers,
            'collectors' => $collectors,
            'assignment' => $assignment,
            'transitions' => PickupRequestModel::VALID_TRANSITIONS[$pr['status']] ?? [],
        ]);
    }

    // ── Quote ─────────────────────────────────────────────────────────────────

    public function quote(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('pickups.manage');
        $pr       = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['quote_minor', 'notes']);

        $v = new Validator($input, $trans);
        $v->required('quote_minor')->integer('quote_minor')->min('quote_minor', 0);

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/pickup-requests/{$pr['id']}");
        }

        PickupRequestModel::transition((int) $pr['id'], $tenantId, 'quoted', [
            'quote_minor' => (int) $input['quote_minor'],
            'notes'       => $input['notes'] ?? null,
        ]);

        Session::flash('success', 'Quote sent.');
        return $response->redirect("/pickup-requests/{$pr['id']}");
    }

    // ── Approve ───────────────────────────────────────────────────────────────

    public function approve(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('pickups.manage');
        $pr = $this->findOrFail($request);
        PickupRequestModel::transition((int) $pr['id'], $request->get('tenant')->id(), 'approved');
        Session::flash('success', 'Request approved.');
        return $response->redirect("/pickup-requests/{$pr['id']}");
    }

    // ── Schedule (link to a collection task) ──────────────────────────────────

    public function schedule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('pickups.manage');
        $pr       = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();

        $date    = $request->input('scheduled_date', date('Y-m-d'));
        $driverId = $request->input('driver_id') ? (int) $request->input('driver_id') : null;
        $collectorId = $request->input('collector_id') ? (int)$request->input('collector_id') : null;
        $db = \App\Core\Database::getInstance();

        if ($driverId && !$db->scalar("SELECT d.id FROM drivers d JOIN users u ON u.id=d.user_id WHERE d.id=? AND d.tenant_id=? AND d.status='active' AND d.deleted_at IS NULL AND u.status='active' AND u.deleted_at IS NULL", [$driverId, $tenantId])) {
            Session::flash('error', 'Choose an active driver from this tenant.');
            return $response->redirect("/pickup-requests/{$pr['id']}");
        }
        if ($collectorId && !$db->scalar("SELECT c.id FROM collectors c JOIN users u ON u.id=c.user_id WHERE c.id=? AND c.tenant_id=? AND c.status='active' AND c.deleted_at IS NULL AND u.status='active' AND u.deleted_at IS NULL", [$collectorId, $tenantId])) {
            Session::flash('error', 'Choose an active collector from this tenant.');
            return $response->redirect("/pickup-requests/{$pr['id']}");
        }

        // Create a collection task for this request
        $locationId = (int) $request->input('service_location_id', $pr['service_location_id'] ?? 0);
        $newAddress = mb_substr(trim((string)$request->input('new_location_address', '')), 0, 1000);
        if ($newAddress !== '') {
            $label = mb_substr(trim((string)$request->input('new_location_label', '')), 0, 150) ?: 'Pickup address';
            $locationId = \App\Core\Database::getInstance()->insert(
                "INSERT INTO service_locations (tenant_id, customer_id, label, notes, is_primary, created_at, updated_at)
                 VALUES (?,?,?,?,0,NOW(),NOW())",
                [$tenantId, $pr['customer_id'], $label, $newAddress]
            );
        } elseif ($locationId) {
            $validLocation = \App\Core\Database::getInstance()->scalar(
                "SELECT id FROM service_locations WHERE id=? AND tenant_id=? AND customer_id=? LIMIT 1",
                [$locationId, $tenantId, $pr['customer_id']]
            );
            if (!$validLocation) $locationId = 0;
        }
        if (!$locationId) {
            Session::flash('error', 'A service location is required to schedule.');
            return $response->redirect("/pickup-requests/{$pr['id']}");
        }

        $taskId = $db->insert(
            "INSERT INTO collection_tasks
                (tenant_id, service_location_id, driver_id, collector_id, status, source, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'pending', 'manual', ?, NOW(), NOW())",
            [$tenantId, $locationId, $driverId, $collectorId, 'Pickup request #' . $pr['id']]
        );

        if ($collectorId) {
            \App\Models\CollectorModel::assign($collectorId, $taskId, $tenantId);
        }

        PickupRequestModel::transition((int) $pr['id'], $tenantId, 'scheduled', [
            'collection_task_id' => $taskId,
            'preferred_date' => $date,
            'service_location_id' => $locationId,
        ]);
        \App\Services\PickupUpdateNotifier::queuePickupRequestStatus($tenantId, (int)$pr['id'], 'scheduled');

        Session::flash('success', 'Pickup scheduled.');
        return $response->redirect("/pickup-requests/{$pr['id']}");
    }

    // ── Cancel ────────────────────────────────────────────────────────────────

    public function cancel(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('pickups.manage');
        $pr = $this->findOrFail($request);
        PickupRequestModel::transition((int) $pr['id'], $request->get('tenant')->id(), 'cancelled');
        Session::flash('success', t('status.cancelled'));
        return $response->redirect('/pickup-requests');
    }

    // ── Customer portal: create request ──────────────────────────────────────

    public function createPortal(Request $request, Response $response): Response
    {
        $tenant = $request->get('tenant');
        return $response->view('portal/pickup_request', [
            'title'  => 'Request a Pickup',
            'locale' => $request->get('locale', 'en'),
            'isRtl'  => $request->get('is_rtl', false),
            'tenant' => $tenant,
            'user'   => $request->get('user'),
            'errors' => [],
            'old'    => [],
        ]);
    }

    public function storePortal(Request $request, Response $response): Response
    {
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $user     = $request->get('user');
        $trans    = $request->get('translator');

        // Resolve customer from logged-in user
        $customer = \App\Core\Database::getInstance()->selectOne(
            "SELECT * FROM customers WHERE user_id = ? AND tenant_id = ? LIMIT 1",
            [$user['id'], $tenantId]
        );

        if (!$customer) {
            Session::flash('error', 'No customer profile found for your account.');
            return $response->redirect('/portal/pickup-request');
        }

        $input = $request->only(['type','description','preferred_date','service_location_id']);
        $v     = new Validator($input, $trans);
        $v->required('type')
          ->in('type', ['bulky','e_waste','garden','construction','other']);

        if ($v->fails()) {
            return $response->view('portal/pickup_request', [
                'title' => 'Request a Pickup', 'locale' => $request->get('locale','en'),
                'isRtl' => $request->get('is_rtl', false), 'tenant' => $tenant,
                'user' => $user, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        // Handle photo upload
        $photoPath = null;
        if ($request->hasFile('photo')) {
            $file    = $request->file('photo');
            $allowed = ['image/jpeg','image/png','image/webp'];
            if (in_array(mime_content_type($file['tmp_name']), $allowed)) {
                $dir  = storage_path("uploads/photos/{$tenantId}");
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $name = 'pickup_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
                move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");
                $photoPath = "uploads/photos/{$tenantId}/{$name}";
            }
        }

        $id = PickupRequestModel::create([
            'tenant_id'           => $tenantId,
            'uuid'                => \App\Core\BaseModel::generateUuid(),
            'customer_id'         => $customer['id'],
            'service_location_id' => $v->int('service_location_id'),
            'type'                => $input['type'],
            'description'         => $v->string('description'),
            'photo_path'          => $photoPath,
            'preferred_date'      => $v->string('preferred_date') ?: null,
            'status'              => 'requested',
            'currency_code'       => $tenant->currencyCode(),
            'origin'              => 'web',
        ]);

        Session::flash('success', 'Your pickup request has been submitted. We will contact you shortly.');
        return $response->redirect("/portal/pickup-request/{$id}");
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = PickupRequestModel::findBy(['id' => $id, 'tenant_id' => $tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Pickup request #{$id} not found.");
        return $row;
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
