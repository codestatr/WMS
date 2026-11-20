<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\WasteRecordModel;
use App\Services\Validator;

/**
 * WasteRecordController — trip disposal records and hazard manifests.
 */
class WasteRecordController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['category_id','from','to','driver_id']);
        $page     = max(1, (int) $request->input('page', 1));
        $result   = WasteRecordModel::forTenant($tenantId, $filters, $page);

        $from = $filters['from'] ?? date('Y-m-01');
        $to   = $filters['to']   ?? date('Y-m-d');
        $summary = WasteRecordModel::tonnageSummary($tenantId, $from, $to);

        $categories = \App\Core\Database::getInstance()->select(
            "SELECT id, name FROM waste_categories WHERE (tenant_id = ? OR tenant_id IS NULL) AND is_active = 1 ORDER BY name",
            [$tenantId]
        );

        return $this->layout($response, $request, 'admin/waste/index', [
            'title'      => 'Waste Records',
            'result'     => $result,
            'filters'    => $filters,
            'summary'    => $summary,
            'categories' => $categories,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.manage');
        $tenantId = $request->get('tenant')->id();
        return $this->layout($response, $request, 'admin/waste/form', [
            'title'      => 'New Waste Record',
            'record'     => null,
            'categories' => $this->categories($tenantId),
            'facilities' => $this->facilities($tenantId),
            'errors'     => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $user     = $request->get('user');
        $input    = $request->only([
            'waste_category_id','facility_id','trip_date','vehicle_id','driver_id',
            'weight_kg','weighbridge_slip_no','notes',
        ]);

        $v = new Validator($input, $trans);
        $v->required('waste_category_id')->integer('waste_category_id')
          ->required('trip_date')->date('trip_date');

        if (!empty($input['weight_kg'])) $v->numeric('weight_kg')->min('weight_kg', 0);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/waste/form', [
                'title' => 'New Waste Record', 'record' => null,
                'categories' => $this->categories($tenantId),
                'facilities' => $this->facilities($tenantId),
                'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        // Handle weighbridge slip photo
        $slipPath = null;
        if ($request->hasFile('slip_photo')) {
            $file = $request->file('slip_photo');
            $dir  = storage_path("uploads/photos/{$tenantId}");
            if (!is_dir($dir)) mkdir($dir, 0750, true);
            $name = 'slip_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
            move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");
            $slipPath = "uploads/photos/{$tenantId}/{$name}";
        }

        $weightKg   = $v->float('weight_kg');
        $categoryId = $v->int('waste_category_id');
        $co2e       = $weightKg ? WasteRecordModel::calculateCo2e($weightKg, $categoryId) : null;

        WasteRecordModel::create([
            'tenant_id'             => $tenantId,
            'waste_category_id'     => $categoryId,
            'facility_id'           => $v->int('facility_id'),
            'trip_date'             => $input['trip_date'],
            'vehicle_id'            => $v->int('vehicle_id'),
            'driver_id'             => $v->int('driver_id'),
            'weight_kg'             => $weightKg,
            'weight_source'         => 'manual',
            'weighbridge_slip_no'   => $v->string('weighbridge_slip_no'),
            'slip_photo_path'       => $slipPath,
            'co2e_diverted_kg'      => $co2e,
            'notes'                 => $v->string('notes'),
            'source'                => 'manual',
            'created_by'            => $user['id'] ?? null,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/waste');
    }

    // ── Hazard manifests ──────────────────────────────────────────────────────

    public function manifests(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.view');
        $tenantId  = $request->get('tenant')->id();
        $manifests = WasteRecordModel::manifests($tenantId, $request->only(['status']));

        return $this->layout($response, $request, 'admin/waste/manifests', [
            'title'     => 'Hazard Manifests',
            'manifests' => $manifests,
        ]);
    }

    public function createManifest(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.manage');
        $tenantId = $request->get('tenant')->id();
        return $this->layout($response, $request, 'admin/waste/manifest_form', [
            'title'      => 'New Hazard Manifest',
            'manifest'   => null,
            'categories' => $this->categories($tenantId),
            'facilities' => $this->facilities($tenantId),
            'errors'     => [], 'old' => [],
        ]);
    }

    public function storeManifest(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $input    = $request->only([
            'generator_name','generator_address','waste_category_id',
            'description','quantity_kg','manifest_date','transporter_id','facility_id',
        ]);

        $v = new Validator($input, $trans);
        $v->required('generator_name')->required('waste_category_id')
          ->required('description')->required('quantity_kg')->numeric('quantity_kg')
          ->required('manifest_date')->date('manifest_date');

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/waste/manifest_form', [
                'title' => 'New Hazard Manifest', 'manifest' => null,
                'categories' => $this->categories($tenantId), 'facilities' => $this->facilities($tenantId),
                'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        // Generate consignment number
        $consignmentNo = strtoupper(substr($tenant->get('name') ?? 'WMS', 0, 3))
                       . '-' . date('Ymd') . '-' . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);

        $id = WasteRecordModel::createManifest([
            'tenant_id'        => $tenantId,
            'consignment_no'   => $consignmentNo,
            'generator_name'   => $v->string('generator_name'),
            'generator_address'=> $v->string('generator_address'),
            'waste_category_id'=> $v->int('waste_category_id'),
            'description'      => $v->string('description'),
            'quantity_kg'      => $v->float('quantity_kg'),
            'manifest_date'    => $input['manifest_date'],
            'transporter_id'   => $v->int('transporter_id'),
            'facility_id'      => $v->int('facility_id'),
        ]);

        Session::flash('success', "Manifest created: {$consignmentNo}");
        return $response->redirect("/waste/manifests/{$id}/pdf");
    }

    public function manifestPdf(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('waste.view');
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();

        $manifest = \App\Core\Database::getInstance()->selectOne(
            "SELECT hm.*, wc.name AS category_name, df.name AS facility_name,
                    u.name AS driver_name
             FROM hazard_manifests hm
             LEFT JOIN waste_categories wc ON wc.id = hm.waste_category_id
             LEFT JOIN disposal_facilities df ON df.id = hm.facility_id
             LEFT JOIN drivers d ON d.id = hm.transporter_id
             LEFT JOIN users   u ON u.id = d.user_id
             WHERE hm.id = ? AND hm.tenant_id = ? LIMIT 1",
            [$id, $tid]
        );

        if (!$manifest) return $response->status(404)->text('Not found.');

        $tenant  = $request->get('tenant');
        $appName = wms_brand_name($tenant);

        $html    = $this->buildManifestHtml($manifest, $appName, $tenant->get('name') ?? $appName);

        $html = \App\Services\PdfBranding::decorate($html, $request->get('tenant'), 'Waste Manifest');
        $dompdf  = new \Dompdf\Dompdf(['enable_remote' => false]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $response
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="manifest_' . $manifest['consignment_no'] . '.pdf"')
            ->binary($dompdf->output(), 'application/pdf');
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function categories(int $tenantId): array
    {
        return \App\Core\Database::getInstance()->select(
            "SELECT id, name, color, icon FROM waste_categories
             WHERE (tenant_id = ? OR tenant_id IS NULL) AND is_active = 1 ORDER BY sort_order, name",
            [$tenantId]
        );
    }

    private function facilities(int $tenantId): array
    {
        return \App\Core\Database::getInstance()->select(
            "SELECT id, name, type FROM disposal_facilities
             WHERE (tenant_id = ? OR tenant_id IS NULL) AND is_active = 1 ORDER BY name",
            [$tenantId]
        );
    }

    private function buildManifestHtml(array $m, string $appName, string $tenantName): string
    {
        $brand = \theme_color('sidebar-active-bg');
        $bodyText = \theme_color('text');
        $surface = \theme_color('surface');
        $surfaceBorder = \theme_color('surface-border');
        $muted = \theme_color('text-muted');
        $dangerBg = \theme_color('danger-bg');
        $dangerBorder = \theme_color('danger-border');
        $dangerText = \theme_color('danger-text');
        $cn   = htmlspecialchars($m['consignment_no'], ENT_QUOTES, 'UTF-8');
        $gen  = htmlspecialchars($m['generator_name'], ENT_QUOTES, 'UTF-8');
        $addr = htmlspecialchars($m['generator_address'] ?? '', ENT_QUOTES, 'UTF-8');
        $cat  = htmlspecialchars($m['category_name'] ?? '', ENT_QUOTES, 'UTF-8');
        $desc = htmlspecialchars($m['description'] ?? '', ENT_QUOTES, 'UTF-8');
        $qty  = number_format((float)($m['quantity_kg'] ?? 0), 2) . ' kg';
        $date = htmlspecialchars(substr($m['manifest_date'] ?? '', 0, 10), ENT_QUOTES, 'UTF-8');
        $drv  = htmlspecialchars($m['driver_name'] ?? '—', ENT_QUOTES, 'UTF-8');
        $fac  = htmlspecialchars($m['facility_name'] ?? '—', ENT_QUOTES, 'UTF-8');
        $app  = htmlspecialchars($appName, ENT_QUOTES, 'UTF-8');
        $ten  = htmlspecialchars($tenantName, ENT_QUOTES, 'UTF-8');
        $status = htmlspecialchars(ucfirst($m['status'] ?? ''), ENT_QUOTES, 'UTF-8');
        $labels = [];
        foreach (['hazardous','generator_information','generator_name','waste_details','waste_category','description','transporter','disposal_facility'] as $label) {
            $labels[$label] = htmlspecialchars(t('common.auto.' . $label), ENT_QUOTES, 'UTF-8');
        }

        return <<<HTML
<!DOCTYPE html><html><head><meta charset="UTF-8">
<style>
  body { font-family: Arial, sans-serif; font-size: 12px; color: {$bodyText}; }
  .header { border-bottom: 2px solid {$brand}; padding-bottom: 8px; margin-bottom: 16px; display: flex; justify-content: space-between; }
  .header h1 { font-size: 16px; color: {$brand}; }
  .badge { background: {$dangerBg}; border: 1px solid {$dangerBorder}; color: {$dangerText}; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 11px; }
  table { width: 100%; border-collapse: collapse; margin-top: 12px; }
  th { background: {$brand}; color: {$surface}; padding: 6px 10px; text-align: left; font-size: 11px; }
  td { padding: 6px 10px; border-bottom: 1px solid {$surfaceBorder}; }
  .sig-row { margin-top: 40px; display: flex; gap: 40px; }
  .sig-line { flex: 1; border-top: 1px solid {$muted}; padding-top: 4px; font-size: 10px; color: {$muted}; }
  .footer { position: fixed; bottom: 12px; font-size: 9px; color: {$muted}; text-align: center; width: 100%; border-top: 1px solid {$surfaceBorder}; padding-top: 4px; }
  /* Greyscale-safe: all critical info in text, not colour alone */
</style>
</head><body>
<div class="header">
  <div><h1>⚠ Hazardous Waste Manifest</h1><p>{$app} · {$ten}</p></div>
  <div><span class="badge">{$labels['hazardous']}</span><p style="font-size:11px;margin-top:4px">Consignment: <strong>{$cn}</strong></p><p style="font-size:11px">Date: {$date}</p></div>
</div>
<table>
  <tr><th colspan="2">{$labels['generator_information']}</th></tr>
  <tr><td style="width:30%"><strong>{$labels['generator_name']}</strong></td><td>{$gen}</td></tr>
  <tr><td><strong>Address</strong></td><td>{$addr}</td></tr>
  <tr><th colspan="2" style="margin-top:8px">{$labels['waste_details']}</th></tr>
  <tr><td><strong>{$labels['waste_category']}</strong></td><td>{$cat}</td></tr>
  <tr><td><strong>{$labels['description']}</strong></td><td>{$desc}</td></tr>
  <tr><td><strong>Quantity</strong></td><td><strong>{$qty}</strong></td></tr>
  <tr><th colspan="2">Transport &amp; Disposal</th></tr>
  <tr><td><strong>{$labels['transporter']}</strong></td><td>{$drv}</td></tr>
  <tr><td><strong>{$labels['disposal_facility']}</strong></td><td>{$fac}</td></tr>
  <tr><td><strong>Status</strong></td><td>{$status}</td></tr>
</table>
<div class="sig-row">
  <div class="sig-line">Generator signature &amp; date</div>
  <div class="sig-line">Transporter signature &amp; date</div>
  <div class="sig-line">Facility acceptance signature &amp; date</div>
</div>
<div class="footer">{$app} · Hazardous Waste Manifest · Consignment: {$cn} · {$date}</div>
</body></html>
HTML;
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
