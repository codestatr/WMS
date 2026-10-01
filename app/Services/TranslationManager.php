<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * TranslationManager — DB-driven translation layer.
 *
 * Reads from translation_strings + translations tables.
 * Falls back: tenant override → global approved → global any → source_text (English).
 *
 * Usage:
 *   $tm = new TranslationManager($db, $tenantId, 'sw');
 *   echo $tm->t('common', 'nav.dashboard');        // "Dashibodi"
 *   echo $tm->t('billing', 'invoice.sent', ['number' => 'INV-001']);
 *
 * The file-based lang/ arrays are used as a fast first-pass cache.
 * DB translations override file translations when present and approved.
 *
 * Missing keys are logged to translations_missing_log (once per request).
 */
class TranslationManager
{
    /** In-memory cache: [domain][key] => value */
    private array $cache = [];

    /** Keys already logged as missing this request */
    private array $missingLogged = [];

    public function __construct(
        private Database $db,
        private int      $tenantId,
        private string   $locale,
        private string   $fallbackLocale = 'en'
    ) {}

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Translate a key.
     *
     * @param  string $domain   e.g. 'common', 'billing', 'ussd', 'sms'
     * @param  string $key      e.g. 'nav.dashboard'
     * @param  array  $params   Replacement params: ['name' => 'John']
     * @return string
     */
    public function t(string $domain, string $key, array $params = []): string
    {
        $value = $this->resolve($domain, $key);
        return $this->interpolate($value, $params);
    }

    /**
     * Return all keys for a domain+locale (for bulk operations).
     */
    public function allForDomain(string $domain): array
    {
        $rows = $this->db->select(
            "SELECT ts.key, COALESCE(t_tenant.value, t_global.value, ts.source_text) AS value
             FROM translation_strings ts
             LEFT JOIN translations t_global ON t_global.string_id=ts.id
                 AND t_global.locale_code=? AND t_global.tenant_id IS NULL
                 AND t_global.status IN ('approved','needs_review','machine_draft')
             LEFT JOIN translations t_tenant ON t_tenant.string_id=ts.id
                 AND t_tenant.locale_code=? AND t_tenant.tenant_id=?
                 AND t_tenant.status IN ('approved','needs_review','machine_draft')
             WHERE ts.domain=?
             ORDER BY ts.key",
            [$this->locale, $this->locale, $this->tenantId, $domain]
        );

        $result = [];
        foreach ($rows as $row) {
            $result[$row['key']] = $row['value'];
        }
        return $result;
    }

    /**
     * List strings for admin UI (paginated, filterable).
     */
    public function listStrings(
        string  $domain,
        string  $search = '',
        string  $status = '',
        int     $page   = 1,
        int     $perPage = 40
    ): array {
        $where    = 'ts.domain = ?';
        $bindings = [$domain];

        if ($search) {
            $where    .= ' AND (ts.key LIKE ? OR ts.source_text LIKE ?)';
            $s         = '%' . $search . '%';
            $bindings  = array_merge($bindings, [$s, $s]);
        }

        // Join translations for this locale+tenant
        $rows = $this->db->select(
            "SELECT ts.id, ts.key, ts.source_text, ts.context_note,
                    t.id AS trans_id, t.value AS translated,
                    t.status, t.updated_at AS trans_updated
             FROM translation_strings ts
             LEFT JOIN translations t ON t.string_id=ts.id
                 AND t.locale_code=? AND (t.tenant_id=? OR t.tenant_id IS NULL)
             WHERE {$where}
             ORDER BY ts.key ASC",
            array_merge([$this->locale, $this->tenantId], $bindings)
        );

        // Filter by status client-side (simpler than complex SQL)
        if ($status) {
            $rows = array_values(array_filter($rows, function ($r) use ($status) {
                $s = $r['status'] ?? 'missing';
                if ($status === 'missing') return $s === null || $s === 'missing';
                return $s === $status;
            }));
        }

        $total    = count($rows);
        $offset   = ($page - 1) * $perPage;
        $paginated = array_slice($rows, $offset, $perPage);

        return [
            'data'      => $paginated,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int)ceil($total / $perPage) ?: 1,
        ];
    }

    /**
     * Save a translation (create or update).
     */
    public function save(
        int    $stringId,
        string $value,
        string $status,
        int    $userId,
        bool   $isTenantOverride = false
    ): void {
        $tenantId = $isTenantOverride ? $this->tenantId : null;

        $existing = $this->db->selectOne(
            "SELECT id, value, status FROM translations
             WHERE string_id=? AND locale_code=? AND tenant_id <=> ?
             LIMIT 1",
            [$stringId, $this->locale, $tenantId]
        );

        if ($existing) {
            // Log history
            $this->db->insert(
                "INSERT INTO translation_history
                    (string_id, locale_code, tenant_id, old_value, new_value,
                     old_status, new_status, changed_by, changed_at)
                 VALUES (?,?,?,?,?,?,?,?,NOW())",
                [
                    $stringId, $this->locale, $tenantId,
                    $existing['value'], $value,
                    $existing['status'], $status,
                    $userId,
                ]
            );

            $this->db->statement(
                "UPDATE translations
                 SET value=?, status=?, translator_id=?,
                     approved_at=IF(?='approved',NOW(),NULL), updated_at=NOW()
                 WHERE id=?",
                [$value, $status, $userId, $status, $existing['id']]
            );
        } else {
            $this->db->insert(
                "INSERT INTO translations
                    (string_id, locale_code, tenant_id, value, status, translator_id, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,NOW(),NOW())",
                [$stringId, $this->locale, $tenantId, $value, $status, $userId]
            );
        }

        // Invalidate cache
        unset($this->cache);
        $this->cache = [];
    }

    /**
     * Bulk-approve all machine_draft strings for this locale.
     */
    public function bulkApprove(string $domain, int $userId): int
    {
        return $this->db->statement(
            "UPDATE translations t
             JOIN translation_strings ts ON ts.id=t.string_id
             SET t.status='approved', t.reviewed_by=?, t.approved_at=NOW(), t.updated_at=NOW()
             WHERE ts.domain=? AND t.locale_code=? AND t.status='machine_draft'",
            [$userId, $domain, $this->locale]
        );
    }

    /**
     * Import translations from a flat key=>value array (e.g. from a lang/ file).
     */
    public function importFromArray(string $domain, array $translations, int $userId): array
    {
        $imported = 0;
        $skipped  = 0;

        foreach ($translations as $key => $value) {
            if (!is_string($value)) { $skipped++; continue; }

            // Upsert translation_strings
            $string = $this->db->selectOne(
                "SELECT id FROM translation_strings WHERE domain=? AND `key`=? LIMIT 1",
                [$domain, $key]
            );

            if (!$string) {
                $stringId = $this->db->insert(
                    "INSERT INTO translation_strings (domain, `key`, source_text, updated_at)
                     VALUES (?,?,?,NOW())",
                    [$domain, $key, $value]
                );
            } else {
                $stringId = (int)$string['id'];
            }

            // Check if translation already approved — don't overwrite
            $existing = $this->db->selectOne(
                "SELECT id, status FROM translations
                 WHERE string_id=? AND locale_code=? AND tenant_id IS NULL LIMIT 1",
                [$stringId, $this->locale]
            );

            if ($existing && $existing['status'] === 'approved') {
                $skipped++;
                continue;
            }

            if ($existing) {
                $this->db->statement(
                    "UPDATE translations SET value=?, status='machine_draft', translator_id=?, updated_at=NOW()
                     WHERE id=?",
                    [$value, $userId, $existing['id']]
                );
            } else {
                $this->db->insert(
                    "INSERT INTO translations
                        (string_id, locale_code, tenant_id, value, status, translator_id, created_at, updated_at)
                     VALUES (?,?,NULL,?,'machine_draft',?,NOW(),NOW())",
                    [$stringId, $this->locale, $value, $userId]
                );
            }

            $imported++;
        }

        return compact('imported', 'skipped');
    }

    /**
     * Domains list with completion stats for admin landing.
     */
    public function domainStats(): array
    {
        return $this->db->select(
            "SELECT ts.domain,
                    COUNT(ts.id)                              AS total_strings,
                    SUM(t.status='approved')                  AS approved,
                    SUM(t.status='machine_draft')             AS machine_draft,
                    SUM(t.status='needs_review')              AS needs_review,
                    SUM(t.id IS NULL OR t.status='outdated')  AS missing
             FROM translation_strings ts
             LEFT JOIN translations t ON t.string_id=ts.id
                 AND t.locale_code=? AND (t.tenant_id=? OR t.tenant_id IS NULL)
             GROUP BY ts.domain
             ORDER BY ts.domain",
            [$this->locale, $this->tenantId]
        );
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function resolve(string $domain, string $key): string
    {
        $cacheKey = "{$domain}:{$key}";
        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }

        $value = $this->dbTranslation($domain, $key);

        if ($value === null) {
            $value = $this->fileTranslation($domain, $key);
        }

        if ($value === null) {
            $value = $key;
            $this->logMissing($domain, $key);
        }

        $this->cache[$cacheKey] = $value;
        return $value;
    }

    private function dbTranslation(string $domain, string $key): ?string
    {
        $locales = array_values(array_unique(array_merge(
            [$this->locale],
            $this->fallbackChains[$this->locale] ?? ['en'],
            [$this->fallbackLocale, 'en']
        )));

        $orderCases = [];
        foreach ($locales as $index => $locale) {
            $orderCases[] = "WHEN t.locale_code = ? THEN {$index}";
        }

        $params = [$domain, $key, $this->tenantId, $this->locale];
        foreach ($locales as $locale) {
            $params[] = $locale;
        }

        $orderBy = implode(' ', $orderCases);

        $row = $this->db->selectOne(
            "SELECT t.value
             FROM translations t
             JOIN translation_strings ts ON ts.id=t.string_id
             WHERE ts.domain=?
               AND ts.key=?
               AND t.status IN ('approved','machine_draft','needs_review')
               AND (
                   (t.tenant_id = ? AND t.locale_code = ?) OR
                   (t.tenant_id IS NULL AND t.locale_code IN (?" . str_repeat(', ?', count($locales) - 1) . "))
               )
             ORDER BY CASE {$orderBy} ELSE 999 END ASC,
                      t.updated_at DESC
             LIMIT 1",
            $params
        );

        return $row ? $row['value'] : null;
    }

    private function fileTranslation(string $domain, string $key): ?string
    {
        static $fileCache = [];
        $cacheKey = "{$this->locale}/{$domain}";

        if (!array_key_exists($cacheKey, $fileCache)) {
            $path = base_path("lang/{$this->locale}/{$domain}.php");
            $fileCache[$cacheKey] = file_exists($path) ? (require $path) : [];
        }

        return $fileCache[$cacheKey][$key] ?? null;
    }

    private function sourceText(string $domain, string $key): ?string
    {
        $row = $this->db->selectOne(
            "SELECT source_text FROM translation_strings WHERE domain=? AND `key`=? LIMIT 1",
            [$domain, $key]
        );
        return $row ? $row['source_text'] : null;
    }

    private function interpolate(string $value, array $params): string
    {
        foreach ($params as $k => $v) {
            $value = str_replace(':' . $k, (string)$v, $value);
        }
        return $value;
    }

    private function logMissing(string $domain, string $key): void
    {
        $logKey = "{$this->locale}:{$domain}:{$key}";
        if (isset($this->missingLogged[$logKey])) return;
        $this->missingLogged[$logKey] = true;

        try {
            $this->db->insert(
                "INSERT IGNORE INTO translations_missing_log (locale_code, domain, key, logged_at)
                 VALUES (?,?,?,NOW())",
                [$this->locale, $domain, $key]
            );
        } catch (\Throwable) {}
    }
}
