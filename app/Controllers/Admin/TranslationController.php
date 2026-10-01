<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Services\{CountryPackService, TranslationManager};

/**
 * TranslationController — admin UI for managing translation strings.
 *
 * Permissions:
 *   translations.view   → read strings and stats
 *   translations.edit   → save/update translations
 *   translations.approve → approve or bulk-approve machine drafts
 */
class TranslationController
{
    private const DOMAINS = [
        'common', 'auth', 'billing', 'driver', 'ussd', 'sms',
        'email', 'pdf', 'errors', 'sorting_guide', 'public',
    ];

    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        // Locale list
        $locales = $db->select(
            "SELECT code, name_en, tier, enabled FROM locales WHERE enabled=1 ORDER BY tier, name_en",
            []
        );

        $locale   = $request->input('locale', 'sw');
        $tm       = $this->tm($db, $tenantId, $locale);
        $stats    = $tm->domainStats();

        // Completion % per domain
        $summary = [];
        foreach ($stats as $row) {
            $total = (int)$row['total_strings'];
            $done  = (int)$row['approved'] + (int)$row['machine_draft'];
            $summary[] = array_merge($row, [
                'completion_pct' => $total > 0 ? round($done / $total * 100) : 0,
            ]);
        }

        // Missing log count
        $missingCount = (int)$db->scalar(
            "SELECT COUNT(*) FROM translations_missing_log WHERE locale_code=?", [$locale]
        );

        $cps  = new CountryPackService($db);
        $countries = $cps->available();

        return $this->view($response, $request, 'admin/translations/index', [
            'title'        => 'Translations',
            'locales'      => $locales,
            'locale'       => $locale,
            'summary'      => $summary,
            'missingCount' => $missingCount,
            'domains'      => self::DOMAINS,
            'countries'    => $countries,
        ]);
    }

    // ── String list ───────────────────────────────────────────────────────────

    public function strings(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.view');
        $tenantId  = $request->get('tenant')->id();
        $db        = Database::getInstance();
        $locale    = $request->input('locale', 'sw');
        $domain    = $request->input('domain', 'common');
        $search    = $request->input('search', '');
        $status    = $request->input('status', '');
        $page      = max(1, (int)$request->input('page', 1));

        $tm     = $this->tm($db, $tenantId, $locale);
        $result = $tm->listStrings($domain, $search, $status, $page, 40);

        $locales = $db->select("SELECT code, name_en FROM locales WHERE enabled=1 ORDER BY tier, name_en", []);

        return $this->view($response, $request, 'admin/translations/strings', [
            'title'    => "Translations — {$domain} ({$locale})",
            'result'   => $result,
            'locale'   => $locale,
            'domain'   => $domain,
            'search'   => $search,
            'status'   => $status,
            'locales'  => $locales,
            'domains'  => self::DOMAINS,
            'statuses' => ['missing', 'machine_draft', 'needs_review', 'approved', 'outdated'],
        ]);
    }

    // ── Save a single string ──────────────────────────────────────────────────

    public function save(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.edit');
        $tenantId  = $request->get('tenant')->id();
        $db        = Database::getInstance();
        $stringId  = (int)$request->input('string_id', 0);
        $value     = trim((string)$request->input('value', ''));
        $locale    = $request->input('locale', 'sw');
        $status    = $request->input('status', 'needs_review');
        $isTenant  = $request->bool('tenant_override', false);
        $domain    = $request->input('domain', 'common');

        $allowed = ['machine_draft', 'needs_review', 'approved'];
        if (!in_array($status, $allowed, true)) $status = 'needs_review';

        if (!$stringId || strlen($value) === 0) {
            return $response->status(422)->json(['error' => 'string_id and value required']);
        }

        $tm = $this->tm($db, $tenantId, $locale);
        $tm->save($stringId, $value, $status, Session::userId(), $isTenant);

        if ($request->expectsJson()) {
            return $response->json(['ok' => true, 'status' => $status]);
        }

        Session::flash('success', 'Translation saved.');
        return $response->redirect("/translations/strings?locale={$locale}&domain={$domain}");
    }

    // ── Bulk approve ──────────────────────────────────────────────────────────

    public function bulkApprove(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.approve');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $locale   = $request->input('locale', 'sw');
        $domain   = $request->input('domain', 'common');

        $tm    = $this->tm($db, $tenantId, $locale);
        $count = $tm->bulkApprove($domain, Session::userId());

        Session::flash('success', "Bulk approved {$count} machine-draft strings in {$domain}/{$locale}.");
        return $response->redirect("/translations/strings?locale={$locale}&domain={$domain}&status=approved");
    }

    // ── Import from lang/ file ────────────────────────────────────────────────

    public function importFile(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.edit');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $locale   = (string)$request->input('locale', 'en');
        $domain   = (string)$request->input('domain', 'common');

        $langRoot = realpath(base_path('lang'));
        $path = preg_match('/^[A-Za-z0-9_-]+$/', $locale)
            && in_array($domain, self::DOMAINS, true)
            ? realpath(base_path("lang/{$locale}/{$domain}.php"))
            : false;
        $rootPrefix = $langRoot === false ? '' : rtrim($langRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $withinLang = $path !== false && $rootPrefix !== '' && (
            DIRECTORY_SEPARATOR === '\\'
                ? str_starts_with(strtolower($path), strtolower($rootPrefix))
                : str_starts_with($path, $rootPrefix)
        );
        if (!$withinLang || !is_file($path)) {
            Session::flash('error', "File lang/{$locale}/{$domain}.php not found.");
            return $response->redirect('/translations');
        }

        $translations = require $path;
        if (!is_array($translations)) {
            Session::flash('error', 'File did not return an array.');
            return $response->redirect('/translations');
        }

        $tm     = $this->tm($db, $tenantId, $locale);
        $result = $tm->importFromArray($domain, $translations, Session::userId());

        Session::flash('success', "Import {$locale}/{$domain}: {$result['imported']} imported, {$result['skipped']} skipped.");
        return $response->redirect("/translations/strings?locale={$locale}&domain={$domain}");
    }

    // ── Missing log ───────────────────────────────────────────────────────────

    public function missingLog(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.view');
        $locale = $request->input('locale', 'sw');
        $db     = Database::getInstance();

        $rows = $db->select(
            "SELECT * FROM translations_missing_log WHERE locale_code=?
             ORDER BY logged_at DESC LIMIT 200",
            [$locale]
        );

        return $this->view($response, $request, 'admin/translations/missing', [
            'title'  => "Missing Translations ({$locale})",
            'rows'   => $rows,
            'locale' => $locale,
        ]);
    }

    // ── Glossary ──────────────────────────────────────────────────────────────

    public function glossary(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.view');
        $tenantId = $request->get('tenant')->id();
        $locale   = $request->input('locale', 'sw');
        $db       = Database::getInstance();

        $terms = $db->select(
            "SELECT * FROM translation_glossary
             WHERE locale_code=? AND (tenant_id=? OR tenant_id IS NULL)
             ORDER BY term",
            [$locale, $tenantId]
        );

        return $this->view($response, $request, 'admin/translations/glossary', [
            'title'  => "Glossary ({$locale})",
            'terms'  => $terms,
            'locale' => $locale,
        ]);
    }

    public function storeGlossaryTerm(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('translations.edit');
        $tenantId   = $request->get('tenant')->id();
        $locale     = $request->input('locale', 'sw');
        $term       = mb_substr(trim((string)$request->input('term', '')), 0, 150);
        $definition = mb_substr(trim((string)$request->input('definition', '')), 0, 2000);

        if (!$term || !$definition) {
            Session::flash('error', 'Term and definition required.');
            return $response->redirect("/translations/glossary?locale={$locale}");
        }

        Database::getInstance()->insert(
            "INSERT INTO translation_glossary (locale_code, tenant_id, term, definition, created_at)
             VALUES (?,?,?,?,NOW())",
            [$locale, $tenantId, $term, $definition]
        );

        Session::flash('success', 'Term added to glossary.');
        return $response->redirect("/translations/glossary?locale={$locale}");
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function tm(Database $db, int $tenantId, string $locale): TranslationManager
    {
        return new TranslationManager($db, $tenantId, $locale);
    }

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }
}
