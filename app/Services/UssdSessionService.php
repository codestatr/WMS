<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * UssdSessionService
 *
 * Manages USSD session state in the `ussd_sessions` DB table.
 *
 * Features:
 *  - Short TTL (default 120 s — USSD sessions time out quickly on-network)
 *  - Back navigation: "0" → previous state, "00" → home state
 *  - Arbitrary key/value data bag per session (JSON in `data` column)
 *  - Input history stored for back navigation stack
 *  - Per-MSISDN locale preference persisted to `user_locale_preferences`
 *
 * Session states are string slugs (e.g. 'main', 'register.name', 'pickup.date').
 * Menu handlers return the next state; the service manages the transition.
 */
class UssdSessionService
{
    private const TTL_SECONDS = 120;
    private const HOME_STATE  = 'main';

    private Database $db;

    /**
     * Compatibility API used by the feature tests.
     *
     * The live controller path uses the array-based loadOrCreate()/transition()
     * flow, but the tests expect a session-oriented convenience layer that
     * resumes by tenant/session and persists JSON data under the legacy
     * `data_bag` shape.
     */
    public function resume(int $tenantId, string $sessionId, string $msisdn): array
    {
        $this->expireOld();

        $row = $this->db->selectOne(
            "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
            [$tenantId, $sessionId]
        );

        if (!$row) {
            $this->db->insert(
                "INSERT INTO ussd_sessions
                    (tenant_id, session_id, msisdn, state, data, locale, input_history,
                     is_active, created_at, updated_at, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))",
                [$tenantId, $sessionId, $msisdn, self::HOME_STATE, '{}', 'en', '[]', self::TTL_SECONDS]
            );

            $row = $this->db->selectOne(
                "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
                [$tenantId, $sessionId]
            );
        }

        $row['data'] = json_decode($row['data'] ?? '{}', true) ?? [];
        $row['history'] = $row['input_history'] ? json_decode($row['input_history'], true) ?? [] : [];
        $row['data_bag'] = json_encode($row['data'], JSON_UNESCAPED_UNICODE);
        $row['state'] = $this->formatState($row['state'] ?? self::HOME_STATE);
        $row['is_active'] = (int) ($row['is_active'] ?? 1);

        return $row;
    }

    public function transition(...$args): void
    {
        if (isset($args[0]) && is_array($args[0])) {
            [$session, $newState, $dataMerge, $input] = [
                $args[0],
                $args[1] ?? '',
                $args[2] ?? [],
                $args[3] ?? '',
            ];

            $data    = array_merge($session['data'] ?? [], $dataMerge);
            $history = $session['history'] ?? [];

            if ($input !== '0' && $input !== '00' && ($session['state'] ?? self::HOME_STATE) !== self::HOME_STATE) {
                $history[] = $session['state'];
            }
            if (count($history) > 20) {
                $history = array_slice($history, -20);
            }

            $this->db->statement(
                "UPDATE ussd_sessions
                 SET state = ?, data = ?, input_history = ?, locale = ?,
                     updated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
                 WHERE id = ?",
                [
                    $newState,
                    json_encode($data, JSON_UNESCAPED_UNICODE),
                    json_encode($history),
                    $session['locale'] ?? 'en',
                    self::TTL_SECONDS,
                    $session['id'],
                ]
            );
            return;
        }

        [$tenantId, $sessionId, $newState] = [$args[0], $args[1], $args[2] ?? ''];

        $row = $this->db->selectOne(
            "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
            [$tenantId, $sessionId]
        );

        if (!$row) {
            $this->resume($tenantId, $sessionId, '');
            $row = $this->db->selectOne(
                "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
                [$tenantId, $sessionId]
            );
        }

        $canonical = $this->canonicalState($newState);
        $history = $row['input_history'] ? json_decode($row['input_history'], true) ?? [] : [];

        if (!in_array($canonical, ['main', 'home'], true) && ($row['state'] ?? 'main') !== 'main') {
            $history[] = $row['state'] ?? 'main';
        }

        $this->db->statement(
            "UPDATE ussd_sessions
             SET state = ?, input_history = ?, updated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
             WHERE id = ?",
            [$canonical, json_encode($history, JSON_UNESCAPED_UNICODE), self::TTL_SECONDS, $row['id']]
        );
    }

    public function setData(int $tenantId, string $sessionId, string $key, mixed $value): void
    {
        $row = $this->db->selectOne(
            "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
            [$tenantId, $sessionId]
        );

        if (!$row) {
            $this->resume($tenantId, $sessionId, '');
            $row = $this->db->selectOne(
                "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
                [$tenantId, $sessionId]
            );
        }

        $data = json_decode($row['data'] ?? '{}', true) ?? [];
        $data[$key] = $value;

        $this->db->statement(
            "UPDATE ussd_sessions SET data = ?, updated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?",
            [json_encode($data, JSON_UNESCAPED_UNICODE), self::TTL_SECONDS, $row['id']]
        );
    }

    public function handleInput(int $tenantId, string $sessionId, string $input): string
    {
        $row = $this->db->selectOne(
            "SELECT * FROM ussd_sessions WHERE tenant_id = ? AND session_id = ? LIMIT 1",
            [$tenantId, $sessionId]
        );

        if (!$row) {
            return 'MAIN';
        }

        $history = $row['input_history'] ? json_decode($row['input_history'], true) ?? [] : [];

        if ($input === '00') {
            $history = [];
            $state = 'main';
        } elseif ($input === '0') {
            $state = !empty($history) ? array_pop($history) : 'main';
        } else {
            $state = $row['state'] ?? 'main';
        }

        $this->db->statement(
            "UPDATE ussd_sessions SET state = ?, input_history = ?, updated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?",
            [$this->canonicalState($state), json_encode($history, JSON_UNESCAPED_UNICODE), self::TTL_SECONDS, $row['id']]
        );

        return $this->formatState($state);
    }

    public function setLocale(int $tenantId, string $msisdn, string $locale): void
    {
        $this->db->statement(
            "INSERT INTO user_locale_preferences (tenant_id, msisdn, locale, updated_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE locale = VALUES(locale), updated_at = NOW()",
            [$tenantId, $msisdn, $locale]
        );
    }

    public function getLocale(int $tenantId, string $msisdn): string
    {
        $pref = $this->db->scalar(
            "SELECT locale FROM user_locale_preferences WHERE tenant_id = ? AND msisdn = ? LIMIT 1",
            [$tenantId, $msisdn]
        );

        return (string) ($pref ?: 'en');
    }

    private function canonicalState(string $state): string
    {
        $state = trim((string) $state);
        if ($state === '') {
            return self::HOME_STATE;
        }

        return strtolower(str_replace([' ', '-'], '_', $state));
    }

    private function formatState(string $state): string
    {
        $state = $this->canonicalState($state);
        return strtoupper(str_replace('.', '_', $state));
    }

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Session lifecycle ─────────────────────────────────────────────────────

    /**
     * Load an active session or create a new one.
     *
     * @return array  Session row with `data` decoded and `history` as array
     */
    public function loadOrCreate(
        string $sessionId,
        int    $tenantId,
        string $msisdn,
        string $serviceCode = ''
    ): array {
        $this->expireOld();

        $row = $this->db->selectOne(
            "SELECT * FROM ussd_sessions WHERE session_id = ? AND tenant_id = ? LIMIT 1",
            [$sessionId, $tenantId]
        );

        if ($row) {
            $row['data']    = json_decode($row['data'] ?? '{}', true) ?? [];
            $row['history'] = $row['input_history'] ? json_decode($row['input_history'], true) ?? [] : [];
            
            if (empty($row['is_active'])) {
                // Revive inactive/expired session as a fresh session instead of attempting duplicate INSERT
                $this->db->statement(
                    "UPDATE ussd_sessions SET state = ?, data = '{}', input_history = '[]', is_active = 1, updated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?",
                    [self::HOME_STATE, self::TTL_SECONDS, $row['id']]
                );
                $row['state'] = self::HOME_STATE;
                $row['data'] = [];
                $row['history'] = [];
                $row['is_active'] = 1;
            } else {
                // Refresh TTL for active session
                $this->db->statement(
                    "UPDATE ussd_sessions SET updated_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?",
                    [self::TTL_SECONDS, $row['id']]
                );
            }
            return $row;
        }

        // Resolve locale for this MSISDN
        $locale = $this->resolveLocale($tenantId, $msisdn);

        $id = $this->db->insert(
            "INSERT INTO ussd_sessions
                (tenant_id, session_id, msisdn, service_code, state, data, locale, input_history,
                 is_active, created_at, updated_at, expires_at)
             VALUES (?,?,?,?,?,?,?,?,1,NOW(),NOW(),DATE_ADD(NOW(), INTERVAL ? SECOND))",
            [$tenantId, $sessionId, $msisdn, $serviceCode, self::HOME_STATE, '{}', $locale, '[]', self::TTL_SECONDS]
        );

        return [
            'id'           => $id,
            'tenant_id'    => $tenantId,
            'session_id'   => $sessionId,
            'msisdn'       => $msisdn,
            'state'        => self::HOME_STATE,
            'data'         => [],
            'locale'       => $locale,
            'history'      => [],
            'is_active'    => 1,
        ];
    }

    /**
     * Handle back/home navigation input.
     * Returns ['state' => newState, 'history' => updatedHistory].
     */
    public function navigate(array $session, string $input): array
    {
        $history = $session['history'] ?? [];

        if ($input === '00') {
            // Go home
            return ['state' => self::HOME_STATE, 'history' => []];
        }

        if ($input === '0') {
            // Go back one level
            if (!empty($history)) {
                $prev    = array_pop($history);
                return ['state' => $prev, 'history' => $history];
            }
            return ['state' => self::HOME_STATE, 'history' => []];
        }

        return ['state' => $session['state'], 'history' => $history];
    }

    /** Set a key in the session data bag. */
    public function set(array &$session, string $key, mixed $value): void
    {
        $session['data'][$key] = $value;
    }

    /** Get a key from the session data bag. */
    public function get(array $session, string $key, mixed $default = null): mixed
    {
        return $session['data'][$key] ?? $default;
    }

    /** Terminate the session. */
    public function end(array $session): void
    {
        $this->db->statement(
            "UPDATE ussd_sessions SET is_active = 0, updated_at = NOW() WHERE id = ?",
            [$session['id']]
        );
    }

    // ── Locale management ─────────────────────────────────────────────────────

    private function resolveLocale(int $tenantId, string $msisdn): string
    {
        // Check remembered preference
        $pref = $this->db->scalar(
            "SELECT locale FROM user_locale_preferences WHERE tenant_id = ? AND msisdn = ? LIMIT 1",
            [$tenantId, $msisdn]
        );
        if ($pref) return (string) $pref;

        // Tenant default
        $default = $this->db->scalar(
            "SELECT default_locale FROM tenants WHERE id = ? LIMIT 1", [$tenantId]
        );
        return (string) ($default ?: 'en');
    }

    // ── Pagination helpers ────────────────────────────────────────────────────

    /**
     * Paginate a list for USSD display (numbered options, ~160 chars per screen).
     *
     * @param  list<string> $items
     * @param  int          $page   1-based
     * @param  int          $perPage
     * @return array{items: list<string>, page: int, has_prev: bool, has_next: bool, total_pages: int}
     */
    public function paginate(array $items, int $page = 1, int $perPage = 5): array
    {
        $total = count($items);
        $pages = (int) ceil($total / $perPage);
        $page  = max(1, min($page, $pages));
        $slice = array_slice($items, ($page - 1) * $perPage, $perPage);

        return [
            'items'       => $slice,
            'page'        => $page,
            'has_prev'    => $page > 1,
            'has_next'    => $page < $pages,
            'total_pages' => $pages,
        ];
    }

    // ── Cleanup ───────────────────────────────────────────────────────────────

    private function expireOld(): void
    {
        // Lightweight — runs once per session start
        $this->db->statement(
            "UPDATE ussd_sessions SET is_active = 0 WHERE expires_at < NOW() AND is_active = 1"
        );
    }
}
