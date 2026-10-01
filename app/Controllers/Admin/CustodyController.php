<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Models\CustodyRecordModel;

/**
 * CustodyController — waste chain-of-custody management.
 *
 * A "manifest" groups all records for one consignment (e.g. truck load).
 * Workflow: create record → transporter confirms receipt → facility disposes.
 *
 * Permissions: custody.view, custody.manage, custody.dispose
 */
class CustodyController
{
    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','manifest','from','to']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = CustodyRecordModel::paginateForTenant($tenantId, $filters, $page);

        return $this->view($response, $request, 'admin/custody/index', [
            'title'    => 'Chain of Custody',
            'result'   => $result,
            'filters'  => $filters,
            'statuses' => ['in_transit','received','disposed'],
        ]);
    }

    // ── Show chain ────────────────────────────────────────────────────────────

    public function chain(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.view');
        $tenantId    = $request->get('tenant')->id();
        $manifestRef = $request->route('manifest') ?? '';

        $chain = CustodyRecordModel::chain($manifestRef, $tenantId);
        if (empty($chain)) return $response->status(404)->view('errors/404');

        return $this->view($response, $request, 'admin/custody/chain', [
            'title'       => 'Manifest ' . $manifestRef,
            'manifestRef' => $manifestRef,
            'chain'       => $chain,
            'currency'    => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Create record ─────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.manage');
        $tenantId   = $request->get('tenant')->id();
        $db         = Database::getInstance();
        $newManifest = CustodyRecordModel::generateManifestRef($tenantId);
        $categories  = $db->select(
            "SELECT id,name FROM waste_categories WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1 ORDER BY name",
            [$tenantId]
        );
        $facilities = $db->select(
            "SELECT id,name FROM disposal_facilities WHERE (tenant_id=? OR tenant_id IS NULL) ORDER BY name",
            [$tenantId]
        );

        return $this->view($response, $request, 'admin/custody/form', [
            'title'       => 'Create Custody Record',
            'newManifest' => $newManifest,
            'categories'  => $categories,
            'facilities'  => $facilities,
            'errors'      => [],
            'old'         => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.manage');
        $tenantId = $request->get('tenant')->id();

        $data = $request->only([
            'manifest_reference','waste_category_id','weight_kg','description','unit',
            'from_type','from_id','from_name','from_user_id',
            'to_type','to_id','to_name','to_user_id',
            'transfer_location','transfer_notes',
        ]);

        if (empty($data['manifest_reference']) || (float)($data['weight_kg']??0) <= 0) {
            Session::flash('error', 'Manifest reference and weight required.');
            return $response->redirect('/custody/create');
        }

        $id = CustodyRecordModel::createForTenant($tenantId, $data);
        Session::flash('success', 'Custody record created.');
        return $response->redirect('/custody/chain/' . urlencode($data['manifest_reference']));
    }

    // ── Confirm receipt ───────────────────────────────────────────────────────

    public function confirm(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $notes    = mb_substr(trim((string)$request->input('notes','')),0,500);

        CustodyRecordModel::confirm($id, $tenantId, Session::userId(), $notes);

        $record = CustodyRecordModel::findById($id, $tenantId);
        Session::flash('success', 'Receipt confirmed.');

        $ref = $record ? $record['manifest_reference'] : '';
        return $response->redirect('/custody/chain/' . urlencode($ref));
    }

    // ── Dispose ───────────────────────────────────────────────────────────────

    public function dispose(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.dispose');
        $tenantId    = $request->get('tenant')->id();
        $id          = (int)$request->route('id');
        $facility    = mb_substr(trim((string)$request->input('facility','')),0,200);
        $notes       = mb_substr(trim((string)$request->input('notes','')),0,500);

        CustodyRecordModel::dispose($id, $tenantId, Session::userId(), $facility, $notes);

        $record = CustodyRecordModel::findById($id, $tenantId);
        Session::flash('success', 'Disposal recorded.');

        $ref = $record ? $record['manifest_reference'] : '';
        return $response->redirect('/custody/chain/' . urlencode($ref));
    }

    // ── Printable custody manifest PDF ────────────────────────────────────────

    public function manifest(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('custody.view');
        $tenantId    = $request->get('tenant')->id();
        $manifestRef = $request->route('manifest') ?? '';
        $db          = Database::getInstance();

        $chain   = CustodyRecordModel::chain($manifestRef, $tenantId);
        if (empty($chain)) return $response->status(404)->view('errors/404');

        $tenant  = $db->selectOne("SELECT name,product_name FROM tenants WHERE id=? LIMIT 1", [$tenantId]);
        $orgName = $tenant['product_name'] ?? $tenant['name'] ?? 'WMS';

        ob_start();
        include base_path('app/Views/admin/custody/manifest_pdf.php');
        $html = (string) ob_get_clean();
        $html = \App\Services\PdfBranding::decorate($html, $request->get('tenant'), 'Waste Transfer Manifest');

        $pdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        $safeRef = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $manifestRef);
        $filename = 'manifest-' . trim((string) $safeRef, '-') . '.pdf';
        return $response
            ->header('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->header('X-Content-Type-Options', 'nosniff')
            ->binary($pdf->output(), 'application/pdf');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]), EXTR_SKIP);
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content'=>$content,'locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
    }
}
