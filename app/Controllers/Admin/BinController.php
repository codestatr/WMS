<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\BinModel;
use App\Services\Validator;

/**
 * BinController — registry, QR label PDF, lifecycle, fill-level.
 */
class BinController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status', 'q']);
        $bins     = BinModel::allForTenant($tenantId, $filters);

        if ($request->expectsJson()) return $response->json($bins);

        return $this->layout($response, $request, 'admin/bins/index', [
            'title'    => t('nav.bins') ?: 'Bins',
            'bins'     => $bins,
            'filters'  => $filters,
            'statuses' => ['in_stock','deployed','damaged','under_repair','retired'],
            'highFill' => BinModel::highFill($tenantId, 80),
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.view');
        $bin = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/bins/show', [
            'title' => 'Bin: ' . e($bin['code']),
            'bin'   => $bin,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.manage');
        $tenantId = (int) $request->get('tenant')->id();
        return $this->layout($response, $request, 'admin/bins/form', [
            'title' => 'Register Bin', 'bin' => null, 'errors' => [], 'old' => [],
            'suggestedCode' => BinModel::generateCode(),
            'locations' => \App\Models\ServiceLocationModel::forTenant($tenantId),
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['code','type','size_litres','material','color',
                                     'condition','service_location_id','notes']);
        $db = \App\Core\Database::getInstance();

        $v = new Validator($input, $trans, $db);
        $v->required('code')->maxLength('code', 50)
          ->unique('code', 'bins', 'code', null, $tenantId);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/bins/form', [
                'title' => 'Register Bin', 'bin' => null, 'errors' => $v->errors(), 'old' => $input,
                'suggestedCode' => BinModel::generateCode(),
                'locations' => \App\Models\ServiceLocationModel::forTenant($tenantId),
            ]);
        }

        $rawLocationId = trim((string) ($input['service_location_id'] ?? ''));
        $locationId = $rawLocationId === '' ? null : filter_var($rawLocationId, FILTER_VALIDATE_INT);
        if ($rawLocationId !== '' && ($locationId === false || !$db->selectOne(
            "SELECT id FROM service_locations WHERE id=? AND tenant_id=? LIMIT 1",
            [(int) $locationId, $tenantId]
        ))) {
            Session::flash('error', 'Choose a valid service location for this tenant, or leave it unassigned.');
            return $response->redirect('/bins/create');
        }
        $locationId = $locationId === null ? null : (int) $locationId;
        $deployedAt  = $locationId ? date('Y-m-d H:i:s') : null;

        $id = BinModel::create([
            'tenant_id'           => $tenantId,
            'code'                => strtoupper(trim($input['code'])),
            'type'                => $v->string('type') ?? 'wheelie_bin',
            'size_litres'         => $v->float('size_litres'),
            'material'            => $v->string('material'),
            'color'               => $v->string('color'),
            'condition'           => $v->string('condition') ?? 'new',
            'status'              => $locationId ? 'deployed' : 'in_stock',
            'service_location_id' => $locationId,
            'deployed_at'         => $deployedAt,
            'notes'               => $v->string('notes'),
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/bins/{$id}");
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.manage');
        $bin = $this->findOrFail($request);
        $tenantId = (int) $request->get('tenant')->id();
        return $this->layout($response, $request, 'admin/bins/form', [
            'title' => 'Edit Bin: ' . e($bin['code']),
            'bin' => $bin, 'errors' => [], 'old' => $bin,
            'suggestedCode' => $bin['code'],
            'locations' => \App\Models\ServiceLocationModel::forTenant($tenantId),
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.manage');
        $tenant = $request->get('tenant');
        $bin    = $this->findOrFail($request);
        $tenantId = (int) $tenant->id();
        $trans  = $request->get('translator');
        $input  = $request->only(['type','size_litres','material','color',
                                   'condition','status','service_location_id','notes']);
        $rawLocationId = trim((string) ($input['service_location_id'] ?? ''));
        $locationId = $rawLocationId === '' ? null : filter_var($rawLocationId, FILTER_VALIDATE_INT);
        if ($rawLocationId !== '' && ($locationId === false || !\App\Core\Database::getInstance()->selectOne(
            "SELECT id FROM service_locations WHERE id=? AND tenant_id=? LIMIT 1",
            [(int) $locationId, $tenantId]
        ))) {
            Session::flash('error', 'Choose a valid service location for this tenant, or leave it unassigned.');
            return $response->redirect('/bins/' . (int) $bin['id'] . '/edit');
        }

        BinModel::update([
            'type'                => $input['type'] ?? 'wheelie_bin',
            'size_litres'         => isset($input['size_litres']) && $input['size_litres'] !== '' ? (float) $input['size_litres'] : null,
            'material'            => $input['material'] ?? null,
            'color'               => $input['color'] ?? null,
            'condition'           => $input['condition'] ?? 'good',
            'status'              => $input['status'] ?? 'in_stock',
            'service_location_id' => $locationId === null ? null : (int) $locationId,
            'notes'               => $input['notes'] ?? null,
        ], ['id' => $bin['id'], 'tenant_id' => $tenant->id()]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/bins/' . $bin['id']);
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.manage');
        $bin = $this->findOrFail($request);
        BinModel::delete(['id' => $bin['id'], 'tenant_id' => $request->get('tenant')->id()]);
        Session::flash('success', t('general.deleted'));
        return $response->redirect('/bins');
    }

    /** Update fill level (manual entry). */
    public function updateFill(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.manage');
        $bin      = $this->findOrFail($request);
        $pct      = (int) $request->input('fill_pct', 0);
        BinModel::updateFillLevel((int) $bin['id'], $request->get('tenant')->id(), $pct, 'manual');

        if ($request->expectsJson()) {
            return $response->json(['success' => true, 'fill_pct' => $pct]);
        }
        Session::flash('success', t('general.saved'));
        return $response->redirect('/bins/' . $bin['id']);
    }

    /**
     * Generate a printable QR label sheet as PDF.
     * Uses Dompdf to render an HTML template with QR codes.
     */
    public function printLabel(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('bins.view');
        $bin = $this->findOrFail($request);

        // Keep library output and PHP 8.4 dependency deprecations out of the PDF
        // response body. Some supported QR library versions declare nullable
        // optional parameters in the pre-8.4 style.
        $bufferLevel = ob_get_level();
        ob_start();
        set_error_handler(static function (int $severity): bool {
            return ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0;
        });
        try {
            // Use a PNG data URI because Dompdf can omit inline SVG elements.
            $qrImage = $this->generateQrPngDataUri($bin['code']);

            $tenant = $request->get('tenant');
            $html = $this->buildLabelHtml($bin, $qrImage, $tenant);
            $html = \App\Services\PdfBranding::decorate($html, $tenant, 'Bin Label');

            $dompdf = new \Dompdf\Dompdf(['enable_remote' => false]);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $pdf = $dompdf->output();
            if (!str_starts_with($pdf, '%PDF-')) {
                throw new \RuntimeException('PDF renderer returned an invalid document.');
            }
        } catch (\Throwable $e) {
            error_log('Bin QR label generation failed: ' . $e->getMessage());
            return $response->status(503)->text('The QR label could not be generated. Please check the QR code and GD extensions are installed.');
        } finally {
            restore_error_handler();
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
        }

        return $response
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="bin_label_' . $bin['code'] . '.pdf"')
            ->binary($pdf, 'application/pdf');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function generateQrPngDataUri(string $code): string
    {
        $qrCode = \Endroid\QrCode\QrCode::create($code)
            ->setSize(320)
            ->setMargin(12)
            ->setForegroundColor(new \Endroid\QrCode\Color\Color(0, 0, 0))
            ->setBackgroundColor(new \Endroid\QrCode\Color\Color(255, 255, 255));

        $writer = new \Endroid\QrCode\Writer\PngWriter();
        return $writer->write($qrCode)->getDataUri();
    }

    private function buildLabelHtml(array $bin, string $qrImage, $tenant): string
    {
        $appName = wms_brand_name($tenant);
        $type    = ucwords(str_replace('_', ' ', $bin['type'] ?? 'Bin'));
        $size    = $bin['size_litres'] ? $bin['size_litres'] . 'L' : '';
        $code    = htmlspecialchars($bin['code']);
        $color   = htmlspecialchars($bin['color'] ?? \theme_color('sidebar-active-bg'));
        $bodyText = \theme_color('text');
        $muted = \theme_color('text-muted');

        return <<<HTML
<!DOCTYPE html><html><head>
<meta charset="UTF-8">
<style>
  body { font-family: Arial, sans-serif; margin: 0; padding: 20px; }
  .label { width: 180px; border: 3px solid {$color}; border-radius: 8px;
           padding: 12px; text-align: center; display: inline-block; margin: 10px; }
  .label-header { background: {$color}; color: white; margin: -12px -12px 10px;
                  padding: 6px; border-radius: 5px 5px 0 0; font-weight: bold; font-size: 12px; }
  .bin-code { font-family: monospace; font-size: 18px; font-weight: bold;
              letter-spacing: 2px; margin: 6px 0; color: {$bodyText}; }
  .bin-type { font-size: 11px; color: {$muted}; }
  .qr-wrap  { width: 100%; margin: 8px auto; text-align: center; }
  .qr-wrap img { width: 140px; height: 140px; vertical-align: middle; }
</style>
</head><body>
<div class="label">
  <div class="label-header">{$appName}</div>
  <div class="qr-wrap"><img src="{$qrImage}" alt="QR code for bin {$code}" width="140" height="140"></div>
  <div class="bin-code">{$code}</div>
  <div class="bin-type">{$type} {$size}</div>
</div>
</body></html>
HTML;
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = BinModel::findBy(['id' => $id, 'tenant_id' => $tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Bin #{$id} not found.");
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
