<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Services\IoTService;

/**
 * IoTController — admin management of IoT devices, gateways, alerts, firmware.
 *
 * All routes are feature-flag gated (iot_enabled).
 * Permissions: iot.view, iot.manage, iot.acknowledge_alerts
 */
class IoTController
{
    private function svc(): IoTService
    {
        return new IoTService(Database::getInstance());
    }

    // ── Devices ───────────────────────────────────────────────────────────────

    public function devices(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = 30;
        $filter   = $request->input('status', '');

        $where    = 'd.tenant_id=?';
        $bindings = [$tenantId];
        if ($filter) { $where .= ' AND d.status=?'; $bindings[] = $filter; }

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM iot_devices d WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $devices = $db->select(
            "SELECT d.*,
                    dt.name AS type_name, dt.icon,
                    g.name  AS gateway_name,
                    ls.fill_level_pct, ls.battery_pct, ls.last_ts,
                    (SELECT COUNT(*) FROM iot_alerts
                     WHERE device_id=d.id AND tenant_id=d.tenant_id AND status='open') AS open_alerts
             FROM iot_devices d
             LEFT JOIN iot_device_types  dt ON dt.id = d.device_type_id
             LEFT JOIN iot_gateways      g  ON g.id  = d.gateway_id
             LEFT JOIN iot_latest_state  ls ON ls.device_id = d.id AND ls.tenant_id = d.tenant_id
             WHERE {$where}
             ORDER BY open_alerts DESC, d.name ASC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return $this->view($response, $request, 'admin/iot/devices/index', [
            'title'    => 'IoT Devices',
            'devices'  => $devices,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'last_page'=> (int)ceil($total / $perPage) ?: 1,
            'filter'   => $filter,
            'statuses' => ['active','inactive','maintenance','decommissioned'],
        ]);
    }

    public function showDevice(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $db       = Database::getInstance();
        $svc      = $this->svc();

        $device = $db->selectOne(
            "SELECT d.*, dt.name AS type_name, g.name AS gateway_name
             FROM iot_devices d
             LEFT JOIN iot_device_types dt ON dt.id = d.device_type_id
             LEFT JOIN iot_gateways     g  ON g.id  = d.gateway_id
             WHERE d.id=? AND d.tenant_id=? AND d.deleted_at IS NULL LIMIT 1",
            [$id, $tenantId]
        );
        if (!$device) return $response->status(404)->view('errors/404');

        $latestState = $svc->latestState($tenantId, $id);
        $hourlyTrend = $svc->hourlyTrend($tenantId, $id, 24);
        $recent      = $svc->recentTelemetry($tenantId, $id, 10);

        $openAlerts = $db->select(
            "SELECT a.*, r.name AS rule_name FROM iot_alerts a
             LEFT JOIN iot_alert_rules r ON r.id=a.rule_id
             WHERE a.device_id=? AND a.tenant_id=? AND a.status='open'
             ORDER BY a.created_at DESC LIMIT 10",
            [$id, $tenantId]
        );

        $pendingCmds = $db->select(
            "SELECT * FROM iot_commands WHERE device_id=? AND tenant_id=? AND status='pending'
             ORDER BY created_at DESC LIMIT 5",
            [$id, $tenantId]
        );

        return $this->view($response, $request, 'admin/iot/devices/show', [
            'title'       => $device['name'],
            'device'      => $device,
            'latestState' => $latestState,
            'hourlyTrend' => $hourlyTrend,
            'recent'      => $recent,
            'openAlerts'  => $openAlerts,
            'pendingCmds' => $pendingCmds,
        ]);
    }

    public function chartData(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.view');
        $tenantId = $request->get('tenant')->id();
        $deviceId = (int)$request->route('id');
        $exists = Database::getInstance()->scalar(
            'SELECT 1 FROM iot_devices WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1',
            [$deviceId, $tenantId]
        );
        if (!$exists) return $response->status(404)->json(['error' => 'Device not found.']);

        $hours = min(168, max(1, (int)$request->input('hours', 24)));
        $trend = $this->svc()->hourlyTrend($tenantId, $deviceId, $hours);
        return $response->json([
            'labels' => array_map(static fn(array $row): string => substr((string)$row['hour'], 11, 5), $trend),
            'values' => array_map(static fn(array $row): float => round((float)($row['avg_fill_level_pct'] ?? 0), 1), $trend),
            'metric' => 'fill_level_pct',
        ]);
    }

    public function registerDevice(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $name      = mb_substr(trim((string)$request->input('name', '')), 0, 150);
        $uid       = mb_substr(trim((string)$request->input('device_uid', '')), 0, 100);
        $typeId    = $request->input('device_type_id') ? (int)$request->input('device_type_id') : null;
        $gatewayId = $request->input('gateway_id')    ? (int)$request->input('gateway_id')    : null;

        if (!$name || !$uid) {
            Session::flash('error', 'Device name and UID are required.');
            return $response->redirect('/iot/devices');
        }

        // Check duplicate UID
        $exists = $db->scalar("SELECT id FROM iot_devices WHERE device_uid=? AND tenant_id=? LIMIT 1", [$uid, $tenantId]);
        if ($exists) {
            Session::flash('error', 'A device with this UID is already registered.');
            return $response->redirect('/iot/devices');
        }

        $id = $db->insert(
            "INSERT INTO iot_devices
                (tenant_id, device_uid, name, device_type_id, gateway_id, status, registered_at, created_at, updated_at)
             VALUES (?,?,?,?,?,'active',NOW(),NOW(),NOW())",
            [$tenantId, $uid, $name, $typeId, $gatewayId]
        );

        // Generate PSK credential
        $psk  = 'iot_' . bin2hex(random_bytes(24));
        $hash = hash('sha256', $psk);
        $db->insert(
            "INSERT INTO iot_device_credentials (device_id, tenant_id, key_hash, created_at)
             VALUES (?,?,?,NOW())",
            [$id, $tenantId, $hash]
        );

        Session::flash('success', 'Device registered. PSK: ' . $psk . ' — copy now, not stored.');
        Session::flash('new_psk', $psk);
        return $response->redirect("/iot/devices/{$id}");
    }

    public function updateDeviceStatus(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $status   = $request->input('status', 'active');

        if (!in_array($status, ['active','inactive','maintenance','decommissioned'], true)) {
            $status = 'inactive';
        }

        Database::getInstance()->statement(
            "UPDATE iot_devices SET status=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$status, $id, $tenantId]
        );

        Session::flash('success', 'Device status updated to ' . $status . '.');
        return $response->redirect("/iot/devices/{$id}");
    }

    public function sendCommand(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId    = $request->get('tenant')->id();
        $deviceId    = (int)$request->route('id');
        $commandType = mb_substr(trim((string)$request->input('command_type', 'reboot')), 0, 50);
        $payload     = mb_substr(trim((string)$request->input('payload', '')), 0, 2000);

        Database::getInstance()->insert(
            "INSERT INTO iot_commands
                (tenant_id, device_id, command_type, payload, status, created_at, updated_at)
             VALUES (?,?,?,?,'pending',NOW(),NOW())",
            [$tenantId, $deviceId, $commandType, $payload ?: null]
        );

        Session::flash('success', 'Command queued. Device will receive it on next poll.');
        return $response->redirect("/iot/devices/{$deviceId}");
    }

    // ── Alerts ────────────────────────────────────────────────────────────────

    public function alerts(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = 30;
        $filter   = $request->input('status', 'open');

        $where    = 'a.tenant_id=?';
        $bindings = [$tenantId];
        if ($filter) { $where .= ' AND a.status=?'; $bindings[] = $filter; }

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM iot_alerts a WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
            "SELECT a.*, d.name AS device_name, d.device_uid, r.name AS rule_name
             FROM iot_alerts a
             LEFT JOIN iot_devices     d ON d.id = a.device_id
             LEFT JOIN iot_alert_rules r ON r.id = a.rule_id
             WHERE {$where}
             ORDER BY a.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        $openCount = (int)$db->scalar(
            "SELECT COUNT(*) FROM iot_alerts WHERE tenant_id=? AND status='open'", [$tenantId]
        );

        return $this->view($response, $request, 'admin/iot/alerts/index', [
            'title'     => 'IoT Alerts',
            'rows'      => $rows,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int)ceil($total / $perPage) ?: 1,
            'filter'    => $filter,
            'openCount' => $openCount,
        ]);
    }

    public function acknowledgeAlert(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.acknowledge_alerts');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $note     = mb_substr(trim((string)$request->input('note', '')), 0, 500);

        Database::getInstance()->statement(
            "UPDATE iot_alerts
             SET status='acknowledged', acknowledged_at=NOW(), acknowledge_note=?
             WHERE id=? AND tenant_id=? AND status='open'",
            [$note, $id, $tenantId]
        );

        Session::flash('success', 'Alert acknowledged.');
        return $response->redirect('/iot/alerts');
    }

    public function resolveAlert(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.acknowledge_alerts');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');

        Database::getInstance()->statement(
            "UPDATE iot_alerts SET status='resolved', resolved_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$id, $tenantId]
        );

        Session::flash('success', 'Alert resolved.');
        return $response->redirect('/iot/alerts');
    }

    // ── Alert rules ───────────────────────────────────────────────────────────

    public function alertRules(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $rules    = $db->select(
            "SELECT r.*, d.name AS device_name
             FROM iot_alert_rules r LEFT JOIN iot_devices d ON d.id=r.device_id
             WHERE r.tenant_id=? ORDER BY r.name ASC",
            [$tenantId]
        );
        $devices = $db->select("SELECT id, name FROM iot_devices WHERE tenant_id=? AND status='active' ORDER BY name", [$tenantId]);

        return $this->view($response, $request, 'admin/iot/alert_rules', [
            'title'    => 'Alert Rules',
            'rules'    => $rules,
            'devices'  => $devices,
            'metrics'  => \App\Services\IoTService::KNOWN_FIELDS ?? [],
            'severities'=> ['info','warning','critical'],
        ]);
    }

    public function storeAlertRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $db->insert(
            "INSERT INTO iot_alert_rules
                (tenant_id, device_id, name, metric_field, condition_operator,
                 threshold_value, severity, cooldown_minutes, notify_email, is_active, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,1,NOW(),NOW())",
            [
                $tenantId,
                $request->input('device_id') ? (int)$request->input('device_id') : null,
                mb_substr(trim((string)$request->input('name', '')), 0, 150),
                $request->input('metric_field', 'fill_level_pct'),
                $request->input('condition_operator', '>'),
                (float)$request->input('threshold_value', 80),
                $request->input('severity', 'warning'),
                (int)$request->input('cooldown_minutes', 60),
                $request->input('notify_email') ?: null,
            ]
        );

        Session::flash('success', 'Alert rule created.');
        return $response->redirect('/iot/alert-rules');
    }

    public function deleteAlertRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        Database::getInstance()->statement(
            "DELETE FROM iot_alert_rules WHERE id=? AND tenant_id=?",
            [(int)$request->route('id'), $request->get('tenant')->id()]
        );
        Session::flash('success', 'Rule deleted.');
        return $response->redirect('/iot/alert-rules');
    }

    // ── Firmware ──────────────────────────────────────────────────────────────

    public function firmware(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $releases = $db->select(
            "SELECT fr.*, dt.name AS device_type_name
             FROM iot_firmware_releases fr
             LEFT JOIN iot_device_types dt ON dt.id = fr.device_type_id
             WHERE fr.tenant_id=? OR fr.tenant_id IS NULL
             ORDER BY fr.released_at DESC LIMIT 30",
            [$tenantId]
        );

        $deviceTypes = $db->select("SELECT id, name FROM iot_device_types ORDER BY name", []);

        return $this->view($response, $request, 'admin/iot/firmware/index', [
            'title'       => 'Firmware Releases',
            'releases'    => $releases,
            'deviceTypes' => $deviceTypes,
        ]);
    }

    public function storeFirmware(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $version    = mb_substr(trim((string)$request->input('version', '')), 0, 30);
        $typeId     = $request->input('device_type_id') ? (int)$request->input('device_type_id') : null;
        $downloadUrl = mb_substr(trim((string)$request->input('download_url', '')), 0, 500);
        $changelog  = mb_substr(trim((string)$request->input('changelog', '')), 0, 5000);
        $isCritical = $request->bool('is_critical', false) ? 1 : 0;

        if (!$version || !$downloadUrl) {
            Session::flash('error', 'Version and download URL are required.');
            return $response->redirect('/iot/firmware');
        }

        $db->insert(
            "INSERT INTO iot_firmware_releases
                (tenant_id, device_type_id, version, download_url, changelog,
                 is_critical, released_at, created_at)
             VALUES (?,?,?,?,?,?,NOW(),NOW())",
            [$tenantId, $typeId, $version, $downloadUrl, $changelog, $isCritical]
        );

        Session::flash('success', 'Firmware release ' . $version . ' published.');
        return $response->redirect('/iot/firmware');
    }

    // ── Dead-letter ───────────────────────────────────────────────────────────

    public function deadLetters(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = 30;

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM iot_dead_letter WHERE tenant_id=?", [$tenantId]);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
            "SELECT dl.*, d.name AS device_name, d.device_uid
             FROM iot_dead_letter dl
             LEFT JOIN iot_devices d ON d.id = dl.device_id
             WHERE dl.tenant_id=?
             ORDER BY dl.created_at DESC LIMIT ? OFFSET ?",
            [$tenantId, $perPage, $offset]
        );

        return $this->view($response, $request, 'admin/iot/dead_letters/index', [
            'title'     => 'IoT Dead Letters',
            'rows'      => $rows,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int)ceil($total / $perPage) ?: 1,
        ]);
    }

    public function retryDeadLetter(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $svc      = $this->svc();

        $ok = $svc->retryDeadLetter($id, $tenantId);
        Session::flash($ok ? 'success' : 'error', $ok ? 'Reprocessed successfully.' : 'Retry failed — check error message.');
        return $response->redirect('/iot/dead-letters');
    }

    // ── Hourly roll-up trigger ────────────────────────────────────────────────

    public function triggerRollup(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('iot.manage');
        $tenantId = $request->get('tenant')->id();
        $rows     = $this->svc()->rollupHourly($tenantId);
        Session::flash('success', "Roll-up complete: {$rows} hour bucket(s) updated.");
        return $response->redirect('/iot/devices');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        return $res->view('layouts/app', array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }
}
