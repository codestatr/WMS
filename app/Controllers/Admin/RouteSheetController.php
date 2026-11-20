<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response};
use App\Models\{RouteModel, ScheduleModel};

/**
 * RouteSheetController
 *
 * Generates a printable route sheet PDF (or HTML for screen).
 * Includes:
 *  - Route and schedule metadata
 *  - Each stop with: customer name, Plus Code, landmark, gate notes,
 *    caretaker name and phone
 *  - Sorted by stop order (sort_order ASC)
 *
 * PDF headers: brand-800 green with tenant logo.
 * QR codes: plain text code (no lib dependency for route sheets).
 * Print-safe: greyscale-legible, no meaning from colour alone.
 */
class RouteSheetController
{
    /** GET /routes/{id}/sheet[?schedule_id=NNN&format=pdf|html] */
    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.view');

        $routeId    = (int) $request->route('id');
        $scheduleId = $request->input('schedule_id') ? (int) $request->input('schedule_id') : null;
        $format     = $request->input('format', 'pdf');
        $tenant     = $request->get('tenant');
        $locale     = $request->get('locale', 'en');

        $tenantId = $tenant->id();
        $route = RouteModel::findBy(['id' => $routeId, 'tenant_id' => $tenantId]);
        if (!$route) {
            return $response->status(404)->view('errors/404');
        }

        $stops    = RouteModel::stops($routeId);
        $schedule = $scheduleId
            ? ScheduleModel::findBy(['id' => $scheduleId, 'route_id' => $routeId, 'tenant_id' => $tenantId])
            : null;
        if ($scheduleId && !$schedule) {
            return $response->status(404)->view('errors/404');
        }
        $tasks = $schedule ? ScheduleModel::tasks($scheduleId, $tenantId) : [];

        // Build task lookup by service_location_id for status overlay
        $taskByLocation = [];
        foreach ($tasks as $task) {
            $taskByLocation[$task['service_location_id']] = $task;
        }

        $appName   = wms_brand_name($tenant);
        $tenantName = $tenant->get('name') ?? $appName;

        $html = $this->buildHtml(
            $route, $stops, $schedule, $taskByLocation,
            $appName, $tenantName, $locale
        );

        if ($format === 'html') {
            return $response->html($html);
        }

        $html = \App\Services\PdfBranding::decorate($html, $request->get('tenant'), 'Route Sheet');

        // Render PDF
        $dompdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $filename = 'route_sheet_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $route['name'])
                  . '_' . date('Ymd') . '.pdf';

        return $response
            ->header('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->binary($dompdf->output(), 'application/pdf');
    }

    // ── HTML template ─────────────────────────────────────────────────────────

    private function buildHtml(
        array  $route,
        array  $stops,
        ?array $schedule,
        array  $taskByLocation,
        string $appName,
        string $tenantName,
        string $locale
    ): string {
        $brand = \theme_color('sidebar-active-bg');
        $bodyText = \theme_color('text');
        $surface = \theme_color('surface');
        $surfaceBorder = \theme_color('surface-border');
        $surfaceTint = \theme_color('surface-tint');
        $muted = \theme_color('text-muted');
        $successBg = \theme_color('success-bg');
        $successBorder = \theme_color('success-border');
        $routeName    = htmlspecialchars($route['name'] ?? '', ENT_QUOTES, 'UTF-8');
        $zoneName     = htmlspecialchars($route['zone_name'] ?? '', ENT_QUOTES, 'UTF-8');
        $vehicleReg   = htmlspecialchars($route['vehicle_reg'] ?? '—', ENT_QUOTES, 'UTF-8');
        $driverName   = htmlspecialchars($route['driver_name'] ?? '—', ENT_QUOTES, 'UTF-8');
        $scheduleDate = $schedule ? htmlspecialchars(substr($schedule['scheduled_date'] ?? '', 0, 10)) : htmlspecialchars(date('Y-m-d'));
        $printDate    = date('d/m/Y H:i');
        $labelRouteSheet = e(t('common.auto.route_sheet'));
        $labelPlusCode = e(t('common.auto.plus_code'));
        $stopCount    = count($stops);
        $tenantSafe   = htmlspecialchars($tenantName, ENT_QUOTES, 'UTF-8');
        $appSafe      = htmlspecialchars($appName, ENT_QUOTES, 'UTF-8');

        $stopRows = '';
        foreach ($stops as $i => $stop) {
            $num          = $i + 1;
            $customer     = htmlspecialchars($stop['customer_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $plusCode     = htmlspecialchars($stop['plus_code'] ?? '—', ENT_QUOTES, 'UTF-8');
            $building     = htmlspecialchars($stop['building_name'] ?? $stop['plot_number'] ?? '', ENT_QUOTES, 'UTF-8');
            $landmark     = htmlspecialchars($stop['landmark'] ?? '', ENT_QUOTES, 'UTF-8');
            $caretaker    = htmlspecialchars($stop['caretaker_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $caretakerTel = htmlspecialchars($stop['caretaker_phone'] ?? '', ENT_QUOTES, 'UTF-8');
            $locationLabel= htmlspecialchars($stop['location_label'] ?? '', ENT_QUOTES, 'UTF-8');

            // Task status overlay (if schedule provided)
            $task       = $taskByLocation[$stop['service_location_id']] ?? null;
            $taskStatus = $task ? htmlspecialchars(ucfirst($task['status']), ENT_QUOTES, 'UTF-8') : '';
            $statusCell = $task
                ? "<td style='width:60px;text-align:center;font-size:10px'>{$taskStatus}</td>"
                : "<td style='width:60px;border:1px solid {$surfaceBorder}'>&nbsp;</td>"; // blank tick box

            $stopRows .= "
            <tr style='border-bottom:1px solid {$surfaceBorder}; page-break-inside:avoid'>
              <td style='width:28px;font-weight:700;color:{$brand};font-size:13px;padding:6px 4px'>{$num}</td>
              <td style='padding:6px 8px'>
                <strong style='font-size:11px'>{$customer}</strong>
                " . ($building ? "<br><span style='font-size:10px;color:{$muted}'>{$building}</span>" : '') . "
                " . ($locationLabel ? "<br><span style='font-size:10px;color:{$muted}'>{$locationLabel}</span>" : '') . "
                " . ($landmark ? "<br><span style='font-size:10px;color:{$muted};font-style:italic'>{$landmark}</span>" : '') . "
                " . ($caretaker || $caretakerTel ? "<br><span style='font-size:10px'>👤 {$caretaker}" . ($caretakerTel ? " · 📞 {$caretakerTel}" : '') . "</span>" : '') . "
              </td>
              <td style='width:110px;font-family:monospace;font-size:11px;padding:6px 4px'>{$plusCode}</td>
              {$statusCell}
            </tr>";
        }
        if ($stopCount === 0) {
            $stopRows = "<tr><td colspan='4' style='padding:12px 8px;color:{$muted}'>No stops are assigned to this route.</td></tr>";
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="{$locale}">
<head>
<meta charset="UTF-8">
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: {$bodyText}; background: {$surface}; }

  /* PDF header — green bar with tenant name */
  .pdf-header {
    border-bottom: 2px solid {$brand};
    padding-bottom: 8px;
    margin-bottom: 12px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
  }
  .pdf-header h1 { font-size: 16px; color: {$brand}; font-weight: 700; }
  .pdf-header .meta { font-size: 10px; color: {$muted}; text-align: right; }

  /* Summary box */
  .summary {
    background: {$successBg};
    border: 1px solid {$successBorder};
    border-radius: 4px;
    padding: 8px 12px;
    margin-bottom: 12px;
    display: flex;
    gap: 24px;
    flex-wrap: wrap;
    font-size: 11px;
  }
  .summary strong { color: {$brand}; }

  /* Stops table */
  table { width: 100%; border-collapse: collapse; }
  thead th {
    background: {$brand};
    color: {$surface};
    padding: 5px 8px;
    font-size: 10px;
    text-align: left;
  }
  tbody tr:nth-child(even) { background: {$surfaceTint}; }

  /* Watermark (very faint diagonal — print-safe) */
  .watermark {
    position: fixed;
    top: 40%;
    left: 10%;
    font-size: 64px;
    color: {$brand};
    opacity: .04;
    transform: rotate(-30deg);
    pointer-events: none;
    white-space: nowrap;
  }

  /* Footer */
  .pdf-footer {
    position: fixed;
    bottom: 12px;
    left: 0; right: 0;
    font-size: 9px;
    color: {$muted};
    text-align: center;
    border-top: 1px solid {$surfaceBorder};
    padding-top: 4px;
  }

  @media print {
    .pdf-footer { position: fixed; }
  }
</style>
</head>
<body>

<div class="watermark">{$tenantSafe}</div>

<div class="pdf-header">
  <div>
    <h1>{$appSafe}</h1>
    <p style="font-size:10px;color:{$muted}">{$tenantSafe}</p>
  </div>
  <div class="meta">
    <p>{$labelRouteSheet}</p>
    <p>Printed: {$printDate}</p>
    <p>Date: <strong>{$scheduleDate}</strong></p>
  </div>
</div>

<div class="summary">
  <div><strong>Route:</strong> {$routeName}</div>
  <div><strong>Zone:</strong> {$zoneName}</div>
  <div><strong>Vehicle:</strong> {$vehicleReg}</div>
  <div><strong>Driver:</strong> {$driverName}</div>
  <div><strong>Stops:</strong> {$stopCount}</div>
</div>

<table>
  <thead>
    <tr>
      <th style="width:28px">#</th>
      <th>Customer / Location</th>
      <th style="width:110px">{$labelPlusCode}</th>
      <th style="width:60px">✓ Done</th>
    </tr>
  </thead>
  <tbody>
    {$stopRows}
  </tbody>
</table>

<div style="margin-top:20px;font-size:10px;color:{$muted}">
  <strong>Driver signature:</strong>
  <span style="display:inline-block;width:200px;border-bottom:1px solid {$muted};margin-left:8px">&nbsp;</span>
  &nbsp;&nbsp;&nbsp;
  <strong>Date/Time:</strong>
  <span style="display:inline-block;width:100px;border-bottom:1px solid {$muted};margin-left:8px">&nbsp;</span>
</div>

<div class="pdf-footer">
  {$appSafe} · {$tenantSafe} · Route: {$routeName} · {$scheduleDate}
</div>

</body>
</html>
HTML;
    }
}
