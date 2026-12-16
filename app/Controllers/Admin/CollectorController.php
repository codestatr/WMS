<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Money, Request, Response, Session};
use App\Models\CollectorModel;
use App\Services\{CollectorScoringService, UserService, Validator};

/**
 * CollectorController — admin management of collectors (field workers).
 *
 * Permission map:
 *   index / show       → collectors.view
 *   create / store     → collectors.manage
 *   edit / update      → collectors.manage
 *   approve / suspend  → collectors.manage
 *   destroy            → collectors.manage
 */
class CollectorController
{
    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.view');
        $tenantId = $request->get('tenant')->id();

        $filters  = $request->only(['status', 'search', 'zone_id']);
        $page     = max(1, (int) $request->input('page', 1));
        $result   = CollectorModel::paginateForTenant($tenantId, $filters, $page);

        $db     = Database::getInstance();
        $zones  = $db->select(
            "SELECT id, name FROM zones WHERE tenant_id=? AND is_active=1 ORDER BY name",
            [$tenantId]
        );
        $currency = $request->get('tenant')->currencyCode();

        return $this->view($response, $request, 'admin/collectors/index', [
            'title'    => 'Collectors',
            'result'   => $result,
            'filters'  => $filters,
            'zones'    => $zones,
            'currency' => $currency,
            'statuses' => ['pending','active','suspended','inactive'],
        ]);
    }

    // ── Create / Store ────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $zones    = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND is_active=1 ORDER BY name", [$tenantId]);

        return $this->view($response, $request, 'admin/collectors/form', [
            'title'     => 'Add Collector',
            'collector' => null,
            'zones'     => $zones,
            'errors'    => [],
            'old'       => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();

        $data = $request->only(['name','phone','alt_phone','national_id','email','zone_id','password','notes']);
        $data['name']  = trim((string) ($data['name'] ?? ''));
        $data['phone'] = trim((string) ($data['phone'] ?? ''));
        $data['email'] = trim((string) ($data['email'] ?? '')) ?: null;
        $db   = Database::getInstance();
        $v    = new Validator($data, $request->get('translator'), $db, $tenantId);
        $v->required('name')->maxLength('name', 150)
          ->required('phone')->phone('phone', $request->get('tenant')->country())
          ->required('password')->password('password')
          ->email('email')->unique('email', 'users', 'email', null, $tenantId)
          ->unique('phone', 'users', 'phone', null, $tenantId);
        $errors = $v->errors();

        if ($errors) {
            $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND is_active=1 ORDER BY name", [$tenantId]);
            return $this->view($response, $request, 'admin/collectors/form', [
                'title' => 'Add Collector', 'collector' => null,
                'zones' => $zones, 'errors' => $errors, 'old' => $data,
            ]);
        }

        // Duplicate phone check
        if (CollectorModel::findByPhone($data['phone'], $tenantId)) {
            $db    = Database::getInstance();
            $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND is_active=1 ORDER BY name", [$tenantId]);
            return $this->view($response, $request, 'admin/collectors/form', [
                'title' => 'Add Collector', 'collector' => null,
                'zones' => $zones,
                'errors' => ['phone' => ['A collector with this phone number already exists.']],
                'old' => $data,
            ]);
        }

        $role = $db->selectOne(
            "SELECT id FROM roles WHERE slug='community_collector' AND tenant_id IS NULL LIMIT 1"
        );
        if (!$role) {
            throw new \RuntimeException('Community Collector role is missing. Run the role seeder before adding collectors.');
        }

        $id = $db->transaction(function (Database $db) use ($tenantId, $data, $role): int {
            $user = (new UserService($db))->create([
                'tenant_id' => $tenantId,
                'name'      => $data['name'],
                'email'     => $data['email'],
                'phone'     => $data['phone'],
                'password'  => $data['password'],
                'role_id'   => (int) $role['id'],
                'status'    => 'pending',
            ]);
            return CollectorModel::createForTenant($tenantId, (int) $user['id'], $data);
        });
        Session::flash('success', 'Collector added. Status: pending — approve to activate.');
        return $response->redirect("/collectors/{$id}");
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.view');
        $tenantId    = $request->get('tenant')->id();
        $id          = (int) $request->route('id');
        $collector   = CollectorModel::findById($id, $tenantId);

        if (!$collector) return $response->status(404)->view('errors/404');

        $db       = Database::getInstance();
        $stats    = CollectorModel::stats($id, $tenantId);
        $earnings = CollectorModel::earnings($id, $tenantId, 20);
        $scores   = CollectorModel::scoreHistory($id, $tenantId, 6);
        $today    = CollectorModel::todayAssignments($id, $tenantId);
        $availableTasks = [];
        if (($collector['status'] ?? '') === 'active' && $request->get('gate')?->allows('collectors.manage')) {
            $availableTasks = $db->select(
                "SELECT ct.id, ct.status, s.scheduled_date,
                        COALESCE(c.name, sl.label, CONCAT('Task #', ct.id)) AS task_label,
                        sl.plus_code
                 FROM collection_tasks ct
                 JOIN service_locations sl ON sl.id = ct.service_location_id
                 LEFT JOIN customers c ON c.id = sl.customer_id
                 LEFT JOIN schedules s ON s.id = ct.schedule_id
                 WHERE ct.tenant_id = ? AND ct.status IN ('pending','in_progress')
                   AND ct.collector_id IS NULL
                   AND NOT EXISTS (
                       SELECT 1 FROM collector_assignments ca
                       WHERE ca.collection_task_id = ct.id AND ca.tenant_id = ct.tenant_id
                   )
                 ORDER BY COALESCE(s.scheduled_date, DATE(ct.created_at)), ct.id
                 LIMIT 200",
                [$tenantId]
            );
        }
        $currency = $request->get('tenant')->currencyCode();

        // Recent payouts
        $payouts = $db->select(
            "SELECT pb.id AS batch_id, pb.created_at, pb.status,
                    pi.amount_minor, pi.status AS item_status
             FROM payout_items pi
             JOIN payout_batches pb ON pb.id = pi.batch_id
             WHERE pi.collector_id=? AND pi.tenant_id=?
             ORDER BY pb.created_at DESC, pb.id DESC LIMIT 10",
            [$id, $tenantId]
        );

        return $this->view($response, $request, 'admin/collectors/show', [
            'title'     => $collector['name'],
            'collector' => $collector,
            'stats'     => $stats,
            'earnings'  => $earnings,
            'scores'    => $scores,
            'today'     => $today,
            'availableTasks' => $availableTasks,
            'payouts'   => $payouts,
            'currency'  => $currency,
        ]);
    }

    public function recordEarning(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenant = $request->get('tenant');
        $tenantId = $tenant->id();
        $collectorId = (int) $request->route('id');
        $collector = CollectorModel::findById($collectorId, $tenantId);
        if (!$collector) {
            return $response->status(404)->view('errors/404');
        }

        $amount = trim((string) $request->input('amount', ''));
        $currency = strtoupper($tenant->currencyCode());
        $zeroDecimalCurrencies = ['UGX', 'TZS', 'RWF', 'BIF'];
        $pattern = in_array($currency, $zeroDecimalCurrencies, true)
            ? '/^\d{1,12}$/D'
            : '/^\d{1,10}(?:\.\d{1,2})?$/D';
        $type = (string) $request->input('type', '');
        $description = trim((string) $request->input('description', ''));
        $allowedTypes = ['bonus', 'quality_bonus', 'per_pickup', 'per_kg', 'per_material'];

        if (!preg_match($pattern, $amount) || !in_array($type, $allowedTypes, true)
            || mb_strlen($description) < 3 || mb_strlen($description) > 255) {
            Session::flash('error', 'Enter a valid amount, earning type, and description.');
            return $response->redirect("/collectors/{$collectorId}");
        }

        $amountMinor = Money::of($amount, $currency)->minor();
        if ($amountMinor <= 0) {
            Session::flash('error', 'Earning amount must be greater than zero.');
            return $response->redirect("/collectors/{$collectorId}");
        }

        CollectorModel::recordManualEarning(
            $collectorId, $tenantId, $amountMinor, $currency, $type, $description
        );
        Session::flash('success', 'Earning recorded as pending. It is now listed in Finance > Payouts; create and submit a payout batch for approval and disbursement.');
        return $response->redirect("/collectors/{$collectorId}");
    }

    // ── Edit / Update ─────────────────────────────────────────────────────────

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId  = $request->get('tenant')->id();
        $id        = (int) $request->route('id');
        $collector = CollectorModel::findById($id, $tenantId);

        if (!$collector) return $response->status(404)->view('errors/404');

        $db    = Database::getInstance();
        $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND is_active=1 ORDER BY name", [$tenantId]);

        return $this->view($response, $request, 'admin/collectors/form', [
            'title'     => 'Edit Collector',
            'collector' => $collector,
            'zones'     => $zones,
            'errors'    => [],
            'old'       => $collector,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId  = $request->get('tenant')->id();
        $id        = (int) $request->route('id');
        $collector = CollectorModel::findById($id, $tenantId);

        if (!$collector) return $response->status(404)->view('errors/404');

        $data = $request->only(['name','phone','alt_phone','national_id','email','zone_id','notes']);
        $data['name']  = trim((string) ($data['name'] ?? ''));
        $data['phone'] = trim((string) ($data['phone'] ?? ''));
        $data['email'] = trim((string) ($data['email'] ?? '')) ?: null;
        $db   = Database::getInstance();
        $v    = new Validator($data, $request->get('translator'), $db);
        $v->required('name')->maxLength('name', 150)
          ->required('phone')->phone('phone', $request->get('tenant')->country())
          ->email('email')->unique('email', 'users', 'email', (int) $collector['user_id'], $tenantId)
          ->unique('phone', 'users', 'phone', (int) $collector['user_id'], $tenantId);
        $errors = $v->errors();

        if ($errors) {
            $db    = Database::getInstance();
            $zones = $db->select("SELECT id, name FROM zones WHERE tenant_id=? AND is_active=1 ORDER BY name", [$tenantId]);
            return $this->view($response, $request, 'admin/collectors/form', [
                'title' => 'Edit Collector', 'collector' => $collector,
                'zones' => $zones, 'errors' => $errors, 'old' => $data,
            ]);
        }

        CollectorModel::updateForTenant($id, $tenantId, $data);
        Session::flash('success', 'Collector updated.');
        return $response->redirect("/collectors/{$id}");
    }

    // ── Status transitions ────────────────────────────────────────────────────

    public function approve(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        CollectorModel::setStatus($id, $tenantId, 'active');
        Session::flash('success', 'Collector approved and activated.');
        return $response->redirect("/collectors/{$id}");
    }

    public function suspend(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        CollectorModel::setStatus($id, $tenantId, 'suspended');
        Session::flash('warning', 'Collector suspended.');
        return $response->redirect("/collectors/{$id}");
    }

    public function reactivate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        CollectorModel::setStatus($id, $tenantId, 'active');
        Session::flash('success', 'Collector reactivated.');
        return $response->redirect("/collectors/{$id}");
    }

    // ── Destroy ───────────────────────────────────────────────────────────────

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        // Block delete if there are unpaid earnings
        $pending = CollectorModel::pendingEarningsTotal($id, $tenantId);
        if ($pending > 0) {
            Session::flash('error', 'Cannot delete: collector has unpaid earnings. Process payout first.');
            return $response->redirect("/collectors/{$id}");
        }

        CollectorModel::softDelete($id, $tenantId);
        Session::flash('success', 'Collector removed.');
        return $response->redirect('/collectors');
    }

    // ── Manual assignment ─────────────────────────────────────────────────────

    public function assign(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId    = $request->get('tenant')->id();
        $id          = (int) $request->route('id');
        $taskId      = (int) $request->input('task_id', 0);

        if (!$taskId) {
            Session::flash('error', 'Choose a task to assign.');
            return $response->redirect("/collectors/{$id}");
        }

        $eligible = Database::getInstance()->selectOne(
            "SELECT ct.id
             FROM collection_tasks ct
             JOIN collectors c ON c.id = ? AND c.tenant_id = ct.tenant_id AND c.status = 'active'
             WHERE ct.id = ? AND ct.tenant_id = ?
               AND ct.status IN ('pending','in_progress') AND ct.collector_id IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM collector_assignments ca
                   WHERE ca.collection_task_id = ct.id AND ca.tenant_id = ct.tenant_id
               )
             LIMIT 1",
            [$id, $taskId, $tenantId]
        );
        if (!$eligible) {
            Session::flash('error', 'That task is unavailable or already assigned.');
            return $response->redirect("/collectors/{$id}");
        }

        CollectorModel::assign($id, $taskId, $tenantId);

        if ($request->expectsJson()) {
            return $response->json(['ok' => true]);
        }

        Session::flash('success', 'Task assigned.');
        return $response->redirect("/collectors/{$id}");
    }

    // ── Recompute score ───────────────────────────────────────────────────────

    public function recomputeScore(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('collectors.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        $db      = Database::getInstance();
        $scoring = new CollectorScoringService($db);
        $scoring->computeForCollector($id, $tenantId);

        Session::flash('success', 'Score recomputed.');
        return $response->redirect("/collectors/{$id}");
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) {
            include $file;
        }
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }
}
