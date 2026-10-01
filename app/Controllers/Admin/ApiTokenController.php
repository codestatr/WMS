<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * ApiTokenController — manage API tokens for staff and integrations.
 *
 * Tokens are generated once and shown to the user exactly once.
 * Only the SHA-256 hash is stored. If the user loses a token, revoke and create new.
 *
 * Permissions:
 *   api_tokens.view   → list tokens
 *   api_tokens.manage → create / revoke
 */
class ApiTokenController
{
    /** Available scopes and their descriptions. */
    public const SCOPES = [
        'customers:read'        => 'Read customer records',
        'customers:write'       => 'Create and update customers',
        'invoices:read'         => 'Read invoices and payments',
        'invoices:write'        => 'Create invoices and record payments',
        'collections:read'      => 'Read schedules and collection tasks',
        'collections:write'     => 'Update collection task status',
        'waste:read'            => 'Read waste records',
        'waste:write'           => 'Create waste records',
        'tickets:read'          => 'Read support tickets',
        'tickets:write'         => 'Create and reply to tickets',
        'collectors:read'       => 'Read collector records',
        'collectors:write'      => 'Update collector status and assignments',
        'reports:read'          => 'Access analytics and reports',
        'webhooks:manage'       => 'Manage webhook subscriptions',
        'portal:customer'       => 'Customer portal (self-service)',
        'driver:app'            => 'Driver/collector mobile app',
        'admin:full'            => 'Full administrative access (all scopes)',
    ];

    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $tokens = $db->select(
            "SELECT t.id, t.name, t.scopes, t.last_used_at, t.expires_at, t.revoked_at,
                    t.created_at, u.name AS user_name
             FROM api_tokens t
             LEFT JOIN users u ON u.id = t.user_id
             WHERE t.tenant_id=?
             ORDER BY t.created_at DESC",
            [$tenantId]
        );

        // Decode scopes JSON
        foreach ($tokens as &$tok) {
            $tok['scopes_arr'] = json_decode($tok['scopes'] ?? '[]', true) ?? [];
            $tok['is_revoked'] = $tok['revoked_at'] !== null;
            $tok['is_expired'] = $tok['expires_at'] && $tok['expires_at'] < date('Y-m-d H:i:s');
        }
        unset($tok);

        return $this->view($response, $request, 'admin/api_tokens/index', [
            'title'  => 'API Tokens',
            'tokens' => $tokens,
            'scopes' => self::SCOPES,
            'newToken' => Session::flash('new_token'),   // shown once after creation
        ]);
    }

    // ── Create ────────────────────────────────────────────────────────────────

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        $tenantId = $request->get('tenant')->id();
        $userId   = Session::userId();
        $db       = Database::getInstance();

        $name     = mb_substr(trim((string)$request->input('name', '')), 0, 100);
        $scopes   = (array)$request->input('scopes', []);
        $expDays  = (int)$request->input('expires_days', 0);
        $expiresAt = $expDays > 0 ? date('Y-m-d H:i:s', strtotime("+{$expDays} days")) : null;

        // Validate scope list
        $validScopes = array_keys(self::SCOPES);
        $scopes = array_values(array_filter($scopes, fn($s) => in_array($s, $validScopes, true)));

        if (!$name) {
            Session::flash('error', 'Token name is required.');
            return $response->redirect('/api-tokens');
        }
        if (empty($scopes)) {
            Session::flash('error', 'At least one scope must be selected.');
            return $response->redirect('/api-tokens');
        }

        // Generate a cryptographically secure token
        $raw  = 'wms_' . bin2hex(random_bytes(32));   // 68-char string
        $hash = hash('sha256', $raw);

        $db->insert(
            "INSERT INTO api_tokens
                (tenant_id, user_id, name, token_hash, scopes, expires_at, created_at)
             VALUES (?,?,?,?,?,?,NOW())",
            [$tenantId, $userId, $name, $hash, json_encode($scopes), $expiresAt]
        );

        // Show token exactly once via session flash
        Session::flash('new_token', $raw);
        Session::flash('success', 'API token created. Copy it now — it will not be shown again.');
        return $response->redirect('/api-tokens');
    }

    // ── Revoke ────────────────────────────────────────────────────────────────

    public function revoke(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');

        Database::getInstance()->statement(
            "UPDATE api_tokens SET revoked_at=NOW() WHERE id=? AND tenant_id=? AND revoked_at IS NULL",
            [$id, $tenantId]
        );

        Session::flash('success', 'Token revoked. Any in-flight requests using this token will now fail.');
        return $response->redirect('/api-tokens');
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
