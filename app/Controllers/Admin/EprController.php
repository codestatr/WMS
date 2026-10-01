<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Models\{EprReportModel, ProducerModel};

/**
 * EprController — Extended Producer Responsibility management.
 *
 * Permissions:
 *   epr.view    → read producers, reports, certificates
 *   epr.manage  → create/edit producers and reports
 *   epr.verify  → verify reports and issue certificates
 */
class EprController
{
    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.view');
        $tenantId = $request->get('tenant')->id();
        $year     = (int)$request->input('year', date('Y'));

        $summary   = EprReportModel::complianceSummary($tenantId, $year);
        $producers = ProducerModel::paginateForTenant($tenantId, [], 1, 5);
        $recent    = EprReportModel::paginateForTenant($tenantId, ['year'=>$year], 1, 10);

        return $this->view($response, $request, 'admin/epr/index', [
            'title'     => 'EPR — Extended Producer Responsibility',
            'year'      => $year,
            'summary'   => $summary,
            'producers' => $producers['data'],
            'recent'    => $recent['data'],
        ]);
    }

    // ── Producers ─────────────────────────────────────────────────────────────

    public function producers(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','search']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = ProducerModel::paginateForTenant($tenantId, $filters, $page);

        return $this->view($response, $request, 'admin/epr/producers', [
            'title'    => 'Producers',
            'result'   => $result,
            'filters'  => $filters,
            'statuses' => ['pending','active'],
        ]);
    }

    public function createProducer(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        return $this->view($response, $request, 'admin/epr/producer_form', [
            'title' => 'Register Producer', 'producer' => null, 'errors' => [], 'old' => [],
        ]);
    }

    public function storeProducer(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        $tenantId = $request->get('tenant')->id();
        $data     = $request->only(['name','registration_number','tax_id','contact_name',
                                     'contact_email','contact_phone','address','notes']);
        $data['product_categories'] = $request->input('product_categories', '');

        if (empty($data['name'])) {
            return $this->view($response, $request, 'admin/epr/producer_form', [
                'title' => 'Register Producer', 'producer' => null,
                'errors' => ['name'=>['Name required.']], 'old' => $data,
            ]);
        }

        $id = ProducerModel::createForTenant($tenantId, $data);
        Session::flash('success', 'Producer registered.');
        return $response->redirect("/epr/producers/{$id}");
    }

    public function showProducer(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $producer = ProducerModel::findById($id, $tenantId);
        if (!$producer) return $response->status(404)->view('errors/404');

        $reports  = EprReportModel::paginateForTenant($tenantId, ['producer_id'=>$id], 1, 20);
        $certs    = EprReportModel::certificates($tenantId, $id);

        return $this->view($response, $request, 'admin/epr/producer_show', [
            'title'    => $producer['name'],
            'producer' => $producer,
            'reports'  => $reports['data'],
            'certs'    => $certs,
        ]);
    }

    public function editProducer(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        $tenantId = $request->get('tenant')->id();
        $producer = ProducerModel::findById((int)$request->route('id'), $tenantId);
        if (!$producer) return $response->status(404)->view('errors/404');
        return $this->view($response, $request, 'admin/epr/producer_form', [
            'title' => 'Edit Producer', 'producer' => $producer, 'errors' => [], 'old' => $producer,
        ]);
    }

    public function updateProducer(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $data     = $request->only(['name','registration_number','tax_id','contact_name',
                                     'contact_email','contact_phone','address','status','notes']);
        $data['product_categories'] = $request->input('product_categories','');
        ProducerModel::updateForTenant($id, $tenantId, $data);
        Session::flash('success', 'Producer updated.');
        return $response->redirect("/epr/producers/{$id}");
    }

    // ── Reports ───────────────────────────────────────────────────────────────

    public function reports(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['producer_id','status','year']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = EprReportModel::paginateForTenant($tenantId, $filters, $page);
        $db       = Database::getInstance();
        $producers = $db->select("SELECT id,name FROM producers WHERE tenant_id=? AND is_active=1 ORDER BY name",[$tenantId]);

        return $this->view($response, $request, 'admin/epr/reports', [
            'title'     => 'EPR Reports',
            'result'    => $result,
            'filters'   => $filters,
            'producers' => $producers,
            'statuses'  => ['draft','submitted','accepted','rejected'],
            'years'     => range(date('Y'), date('Y')-4),
        ]);
    }

    public function createReport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $producers = $db->select("SELECT id,name FROM producers WHERE tenant_id=? AND is_active=1 ORDER BY name",[$tenantId]);
        $categories = $db->select("SELECT id,name FROM waste_categories WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1 ORDER BY name",[$tenantId]);
        $preProducerId = (int)$request->input('producer_id',0);

        return $this->view($response, $request, 'admin/epr/report_form', [
            'title'      => 'New EPR Report',
            'report'     => null,
            'producers'  => $producers,
            'categories' => $categories,
            'preProducerId' => $preProducerId,
            'errors'     => [], 'old' => [],
        ]);
    }

    public function storeReport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        $tenantId = $request->get('tenant')->id();
        $data     = $request->only(['producer_id','reporting_year','reporting_period',
                                     'obligation_tonnes','collected_tonnes','recycled_tonnes',
                                     'recovered_tonnes','notes']);
        $data['waste_categories'] = $request->input('waste_categories','');

        if (empty($data['producer_id']) || empty($data['reporting_year'])) {
            Session::flash('error', 'Producer and year are required.');
            return $response->redirect('/epr/reports/create');
        }

        $id = EprReportModel::createForTenant($tenantId, $data);
        Session::flash('success', 'EPR report created as draft.');
        return $response->redirect("/epr/reports/{$id}");
    }

    public function showReport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $report   = EprReportModel::findById($id, $tenantId);
        if (!$report) return $response->status(404)->view('errors/404');

        $certs = EprReportModel::certificates($tenantId, (int)$report['producer_id']);

        return $this->view($response, $request, 'admin/epr/report_show', [
            'title'  => 'EPR Report — '.$report['producer_name'].' '.$report['reporting_year'],
            'report' => $report,
            'certs'  => $certs,
        ]);
    }

    public function submitReport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        EprReportModel::submit($id, $tenantId);
        Session::flash('success', 'Report submitted for verification.');
        return $response->redirect("/epr/reports/{$id}");
    }

    public function verifyReport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.verify');
        $tenantId  = $request->get('tenant')->id();
        $id        = (int)$request->route('id');
        $compliant = $request->input('verdict') === 'compliant';
        $notes     = mb_substr(trim((string)$request->input('notes','')),0,1000);

        EprReportModel::verify($id, $tenantId, Session::userId(), $compliant, $notes);
        Session::flash('success', 'Report marked as '.($compliant?'compliant':'non-compliant').'.');
        return $response->redirect("/epr/reports/{$id}");
    }

    public function issueCertificate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('epr.verify');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');

        try {
            EprReportModel::issueCertificate($id, $tenantId, Session::userId());
            Session::flash('success', 'EPR certificate issued.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect("/epr/reports/{$id}");
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale','en'),
            'isRtl'  => $req->get('is_rtl',false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]), EXTR_SKIP);
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale' => $req->get('locale','en'), 'isRtl' => $req->get('is_rtl',false),
            'tenant' => $req->get('tenant'), 'user' => $req->get('user'), 'gate' => $req->get('gate'),
        ]));
    }
}
