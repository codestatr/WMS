<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\Ussd\{AfricasTalkingUssdAdapter, GenericUssdAdapter, UssdProviderInterface};
use App\Core\{Database, Request, Response, Translator};
use App\Services\{UssdMenuService, UssdSessionService};

/**
 * UssdController — main USSD POST endpoint.
 *
 * Route: POST /ussd/{provider}  (e.g. /ussd/africas_talking, /ussd/generic)
 *
 * Resolves the tenant from the service_code (or a per-tenant URL secret),
 * loads/creates the USSD session, dispatches to UssdMenuService, returns
 * the CON/END response immediately.
 *
 * Throttle: max 60 requests/minute per MSISDN (config/app.php throttle.ussd).
 * Non-blocking: responds in < 3 seconds (AT gateway timeout is 3–5 s).
 */
class UssdController
{
    public function handle(Request $request, Response $response): Response
    {
        $providerSlug = $request->route('provider') ?? 'africas_talking';
        $adapter      = $this->resolveAdapter($providerSlug);

        // Parse the inbound request
        $inbound = $adapter->parseRequest(array_merge($_POST, $request->json()));

        $sessionId   = $inbound['session_id'];
        $msisdn      = $inbound['msisdn'];
        $serviceCode = $inbound['service_code'];
        $text        = $inbound['text'];
        $lastInput   = $inbound['last_input'];

        // Resolve tenant from service_code
        $db       = Database::getInstance();
        $tenantId = $this->resolveTenant($db, $serviceCode, $request);

        if (!$tenantId) {
            return $response->status(200)->text($adapter->formatResponse('Service unavailable. Please try again later.', false));
        }

        // Feature flag check
        $iotEnabled = $db->scalar(
            "SELECT enabled FROM feature_flags WHERE (tenant_id = ? OR tenant_id IS NULL) AND flag = 'iot_enabled' ORDER BY tenant_id DESC LIMIT 1",
            [$tenantId]
        );
        // USSD is always enabled — no feature flag gate

        // Throttle (count session requests for this MSISDN in last 60s)
        $recentCount = (int) $db->scalar(
            "SELECT COUNT(*) FROM ussd_sessions WHERE tenant_id = ? AND msisdn = ? AND updated_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)",
            [$tenantId, $msisdn]
        );
        $throttleMax = (int) (config('app.throttle.ussd.max', 60));
        if ($recentCount > $throttleMax) {
            return $response->status(200)->text($adapter->formatResponse('Too many requests. Please wait.', false));
        }

        // Load or create session
        $sessions = new UssdSessionService($db);
        $session  = $sessions->loadOrCreate($sessionId, $tenantId, $msisdn, $serviceCode);

        // Resolve translator for this session's locale
        $translator = new Translator(base_path('lang'), $session['locale'] ?? 'en', $db);

        // Dispatch to menu service
        $menu   = new UssdMenuService($db, $sessions, $translator, $tenantId);
        $result = $menu->dispatch($session, $lastInput);

        // Transition session state
        $nextState = $result['next_state'] ?? $session['state'];
        $continue  = boolish($result['continue'] ?? true, true);

        if (!$continue || $nextState === 'end') {
            $sessions->end($session);
        } else {
            $sessions->transition($session, $nextState, [], $lastInput);
        }

        // Enforce USSD text length (AT limit: 182 chars for CON, 164 for END)
        $text = mb_substr($result['text'] ?? '', 0, 180, 'UTF-8');

        // Log to ussd_sessions.input_history (already handled in transition)
        // Response
        return $response->status(200)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            ->text($adapter->formatResponse($text, $continue && $nextState !== 'end'));
    }

    // ── Adapter resolution ────────────────────────────────────────────────────

    private function resolveAdapter(string $slug): UssdProviderInterface
    {
        return match ($slug) {
            'africas_talking', 'at' => new AfricasTalkingUssdAdapter(),
            default                 => new GenericUssdAdapter(),
        };
    }

    // ── Tenant resolution ─────────────────────────────────────────────────────

    private function resolveTenant(Database $db, string $serviceCode, Request $request): ?int
    {
        // 1. Exact service_code match in tenant_settings
        if ($serviceCode) {
            $row = $db->selectOne(
                "SELECT ts.tenant_id FROM tenant_settings ts
                 JOIN tenants t ON t.id = ts.tenant_id
                 WHERE ts.key = 'ussd_service_code' AND ts.value = ?
                   AND t.status = 'active' AND t.deleted_at IS NULL LIMIT 1",
                [$serviceCode]
            );
            if ($row) return (int) $row['tenant_id'];
        }

        // 2. Secret in URL path (/ussd/at/{secret})
        $secret = $request->route('secret');
        if ($secret) {
            $row = $db->selectOne(
                "SELECT ts.tenant_id FROM tenant_settings ts
                 JOIN tenants t ON t.id = ts.tenant_id
                 WHERE ts.key = 'ussd_callback_secret' AND ts.value = ?
                   AND t.status = 'active' LIMIT 1",
                [$secret]
            );
            if ($row) return (int) $row['tenant_id'];
        }

        // 3. Fall back to first active tenant (single-tenant installs)
        $row = $db->selectOne("SELECT id FROM tenants WHERE status = 'active' AND deleted_at IS NULL ORDER BY id LIMIT 1", []);
        return $row ? (int) $row['id'] : null;
    }
}
