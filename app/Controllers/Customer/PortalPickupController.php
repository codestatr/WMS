<?php

declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\{Database, Request, Response, Session};

/**
 * PortalPickupController — customer portal pickup request management.
 * Session-guarded (portal_customer_id).
 */
class PortalPickupController
{
    public function index(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);

        $requests = $db->select(
            "SELECT id, type, description, preferred_date, status, origin, created_at, updated_at
             FROM pickup_requests
             WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL
             ORDER BY created_at DESC LIMIT 20",
            [$tenantId, $customer['id']]
        );
        $locations = $db->select("SELECT id, label FROM service_locations WHERE tenant_id=? AND customer_id=? ORDER BY is_primary DESC, id", [$tenantId, $customer['id']]);

        return $this->view($response, $request, $customer, 'portal/pickup_form', [
            'title'    => 'Pickup Requests',
            'requests' => $requests,
            'locations' => $locations,
            'errors'   => [],
            'old'      => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);

        $type     = trim((string)$request->input('type', 'other'));
        $desc     = mb_substr(trim((string)$request->input('description', '')), 0, 500);
        $prefDate = $request->input('preferred_date') ?: null;
        $locationId = (int)$request->input('service_location_id', 0);
        $locationLabel = mb_substr(trim((string)$request->input('location_label', '')), 0, 150);
        $locationAddress = mb_substr(trim((string)$request->input('location_address', '')), 0, 1000);

        $validTypes = ['bulky','e_waste','garden','other','hazardous'];
        if (!in_array($type, $validTypes, true)) $type = 'other';

        $errors = [];
        if (mb_strlen($desc) < 3) $errors['description'] = ['Please describe the items to be collected.'];
        if ($prefDate !== null) {
            $parsedDate = \DateTime::createFromFormat('!Y-m-d', (string)$prefDate);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $prefDate || $prefDate < date('Y-m-d')) {
                $errors['preferred_date'] = ['Choose a valid date that is today or later.'];
            }
        }
        $customerLocations = $db->select("SELECT id, label FROM service_locations WHERE tenant_id=? AND customer_id=? ORDER BY is_primary DESC, id", [$tenantId, $customer['id']]);
        if ($locationId) {
            $validLocation = $db->scalar("SELECT id FROM service_locations WHERE id=? AND tenant_id=? AND customer_id=? LIMIT 1", [$locationId, $tenantId, $customer['id']]);
            if (!$validLocation) $errors['service_location_id'] = ['Choose one of your registered collection locations.'];
        } elseif (mb_strlen($locationAddress) < 5) {
            $errors['location_address'] = ['Enter the collection address, or choose a saved location.'];
        }

        if ($errors) {
            $requests = $db->select(
                "SELECT id, type, description, status, preferred_date, origin, created_at, updated_at
                 FROM pickup_requests WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL
                 ORDER BY created_at DESC LIMIT 20",
                [$tenantId, $customer['id']]
            );
            return $this->view($response, $request, $customer, 'portal/pickup_form', [
                'title'    => 'Pickup Requests',
                'requests' => $requests,
                'locations' => $customerLocations,
                'errors'   => $errors,
                'old'      => ['type' => $type, 'desc' => $desc, 'prefDate' => $prefDate, 'locationId' => $locationId,
                    'locationLabel' => $locationLabel, 'locationAddress' => $locationAddress],
            ]);
        }

        if (!$locationId) {
            $locationId = $db->insert(
                "INSERT INTO service_locations (tenant_id, customer_id, label, notes, is_primary, created_at, updated_at)
                 VALUES (?,?,?,?,?,NOW(),NOW())",
                [$tenantId, $customer['id'], $locationLabel !== '' ? $locationLabel : 'Pickup address', $locationAddress, $customerLocations ? 0 : 1]
            );
        }

        $currency = $db->scalar("SELECT currency_code FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'KES';

        $db->insert(
            "INSERT INTO pickup_requests
                (tenant_id, customer_id, service_location_id, type, description, preferred_date,
                 status, origin, currency_code, created_at, updated_at)
             VALUES (?,?,?,?,?,?, 'requested','web',?,NOW(),NOW())",
            [$tenantId, $customer['id'], $locationId ?: null, $type, $desc, $prefDate, $currency]
        );

        Session::flash('success', 'Pickup request submitted. We will contact you to confirm the date.');
        return $response->redirect('/portal/pickups');
    }

    public function reportMissed(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $locationId = (int)$request->input('service_location_id', 0);
        $missedDate = trim((string)$request->input('missed_date', ''));
        $description = mb_substr(trim((string)$request->input('missed_description', '')), 0, 500);
        $errors = [];
        $date = \DateTime::createFromFormat('!Y-m-d', $missedDate);
        if (!$date || $date->format('Y-m-d') !== $missedDate || $missedDate > date('Y-m-d')) $errors['missed_date'] = ['Enter a valid date that has already passed or is today.'];
        $location = $db->selectOne("SELECT id FROM service_locations WHERE id=? AND tenant_id=? AND customer_id=? LIMIT 1", [$locationId, $tenantId, $customer['id']]);
        if (!$location) $errors['service_location_id'] = ['Choose one of your registered collection locations.'];
        if (mb_strlen($description) < 5) $errors['missed_description'] = ['Please describe what was missed.'];

        if ($errors) {
            $requests = $db->select("SELECT id, type, description, preferred_date, status, origin, created_at, updated_at FROM pickup_requests WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 20", [$tenantId, $customer['id']]);
            $locations = $db->select("SELECT id, label FROM service_locations WHERE tenant_id=? AND customer_id=? ORDER BY is_primary DESC, id", [$tenantId, $customer['id']]);
            return $this->view($response, $request, $customer, 'portal/pickup_form', ['title'=>'Pickup Requests','requests'=>$requests,'locations'=>$locations,'errors'=>$errors,'old'=>['locationId'=>$locationId,'missedDate'=>$missedDate,'missedDescription'=>$description]]);
        }

        $currency = $db->scalar("SELECT currency_code FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'KES';
        $id = $db->insert("INSERT INTO pickup_requests (tenant_id, customer_id, service_location_id, type, description, preferred_date, status, origin, currency_code, created_at, updated_at) VALUES (?,?,?,?,?,?,'requested','web',?,NOW(),NOW())", [$tenantId, $customer['id'], $locationId, 'missed_collection', "Missed on {$missedDate}: {$description}", $missedDate, $currency]);
        \App\Services\PickupUpdateNotifier::queuePickupRequestStatus($tenantId, $id, 'reported');
        Session::flash('success', 'Missed collection report submitted. Our team will review it.');
        return $response->redirect('/portal/pickups');
    }

    public function cancel(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $id = (int)$request->route('id');

        $db->statement(
            "UPDATE pickup_requests
             SET status='cancelled', updated_at=NOW()
             WHERE id=? AND tenant_id=? AND customer_id=? AND status='requested'",
            [$id, $tenantId, $customer['id']]
        );

        Session::flash('success', 'Request cancelled.');
        return $response->redirect('/portal/pickups');
    }

    // ── Guard + view ──────────────────────────────────────────────────────────

    private function guard(Request $request, Response $response): array
    {
        $customerId = (int)Session::get('portal_customer_id');
        $tenantId   = (int)Session::get('portal_tenant_id');
        $requestTenantId = (int)($request->get('tenant')?->id() ?? 0);
        if (!$customerId || !$tenantId || $tenantId !== $requestTenantId) {
            Session::remove('portal_customer_id');
            Session::remove('portal_tenant_id');
            throw new \App\Core\Exceptions\AuthorizationException('portal_login_required');
        }
        $db       = Database::getInstance();
        $customer = $db->selectOne(
            "SELECT * FROM customers WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [$customerId, $tenantId]
        );
        if (!$customer) {
            Session::remove('portal_customer_id');
            Session::remove('portal_tenant_id');
            throw new \App\Core\Exceptions\AuthorizationException('portal_login_required');
        }
        return [$customer, $tenantId, $db];
    }

    private function view(Response $res, Request $req, array $customer, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'customer' => $customer,
            'locale'   => $req->get('locale', 'en'),
            'isRtl'    => $req->get('is_rtl', false),
            'tenant'   => $req->get('tenant'),
        ]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();

        return $res->view('layouts/portal', array_merge($data, [
            'content'  => $content,
            'locale'   => $req->get('locale', 'en'),
            'isRtl'    => $req->get('is_rtl', false),
            'tenant'   => $req->get('tenant'),
            'customer' => $customer,
        ]));
    }
}
