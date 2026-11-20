<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\{Database, Request, Response, Session};

/**
 * PublicController — unauthenticated public-facing pages.
 *
 * All methods resolve tenant + locale via middleware (already injected into $request).
 * No auth required. CSRF only on POST (dumping report).
 *
 * Pages:
 *   GET  /calendar          — next 30 days' scheduled collections (by zone/route)
 *   GET  /sorting-guide     — waste category guide from sorting_guide_items
 *   GET  /report-dumping    — illegal dumping report form
 *   POST /report-dumping    — submit report → dumping_reports table
 *   GET  /faq               — tenant FAQ list from faqs table
 *   GET  /privacy           — static privacy policy (tenant-configurable text)
 *   GET  /terms             — static terms of service
 *   GET  /announcements     — public announcements feed
 */
class PublicController
{
    // ── Collection calendar ───────────────────────────────────────────────────

    public function calendar(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        // Optional filter by zone
        $zoneId = (int) $request->input('zone_id', 0);

        $where    = 's.tenant_id = ? AND s.scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND s.status = ?';
        $bindings = [$tenantId, 'scheduled'];

        if ($zoneId) {
            $where    .= ' AND r.zone_id = ?';
            $bindings[] = $zoneId;
        }

        $schedules = $db->select(
            "SELECT s.scheduled_date, s.status,
                    r.id AS route_id, r.name AS route_name,
                    z.id AS zone_id, z.name AS zone_name
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             LEFT JOIN zones z ON z.id = r.zone_id
             WHERE {$where}
             ORDER BY s.scheduled_date ASC, z.name ASC, r.name ASC",
            $bindings
        );

        // Group by date for calendar display
        $byDate = [];
        foreach ($schedules as $s) {
            $byDate[$s['scheduled_date']][] = $s;
        }

        $zones = $db->select(
            "SELECT id, name FROM zones WHERE tenant_id = ? AND is_active = 1 ORDER BY name",
            [$tenantId]
        );

        return $this->publicView($response, $request, 'public/calendar', [
            'title'     => te('public.calendar_title'),
            'byDate'    => $byDate,
            'zones'     => $zones,
            'zoneId'    => $zoneId,
            'today'     => date('Y-m-d'),
        ]);
    }

    // ── Sorting guide ─────────────────────────────────────────────────────────

    public function sortingGuide(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $locale   = $request->get('locale', 'en');
        $db       = Database::getInstance();

        $items = $db->select(
            "SELECT sg.id, sg.tenant_id, sg.locale_code, sg.waste_category_id, sg.item_name, sg.translations, sg.synonyms, sg.pictogram_key, sg.how_to_dispose, sg.is_recyclable, sg.is_hazardous, sg.sort_order, sg.is_active, sg.created_at, sg.updated_at,
                    wc.name AS category_name, wc.color AS color_hex, wc.icon
             FROM sorting_guide_items sg
             LEFT JOIN waste_categories wc ON wc.id = sg.waste_category_id
             WHERE sg.tenant_id = ? AND sg.is_active = 1
             ORDER BY sg.sort_order ASC, sg.id ASC",
            [$tenantId]
        );

        foreach ($items as &$item) {
            $trans = json_decode($item['translations'] ?? '{}', true) ?? [];
            $item['name']        = !empty($trans[$locale]['name']) ? $trans[$locale]['name'] : ($item['item_name'] ?? '');
            $item['description'] = !empty($trans[$locale]['description']) ? $trans[$locale]['description'] : ($item['how_to_dispose'] ?? '');
            $item['tips']        = $trans[$locale]['tips'] ?? null;
            $item['examples']    = $trans[$locale]['examples'] ?? null;
        }
        unset($item);

        // Group by category
        $byCategory = [];
        foreach ($items as $item) {
            $byCategory[$item['category_name'] ?? 'General'][] = $item;
        }

        return $this->publicView($response, $request, 'public/sorting_guide', [
            'title'      => te('public.sorting_guide_title'),
            'byCategory' => $byCategory,
        ]);
    }

    // ── Dumping report ────────────────────────────────────────────────────────

    public function dumpingReport(Request $request, Response $response): Response
    {
        return $this->publicView($response, $request, 'public/dumping_report', [
            'title'  => te('public.report_dumping_title'),
            'errors' => [],
            'old'    => [],
            'done'   => false,
        ]);
    }

    public function submitDumpingReport(Request $request, Response $response): Response
    {
        $tenantId   = $request->get('tenant')->id();
        $db         = Database::getInstance();

        $description = mb_substr(trim((string) $request->input('description', '')), 0, 1000);
        $landmark    = mb_substr(trim((string) $request->input('landmark', '')), 0, 300);
        $phone       = mb_substr(trim((string) $request->input('phone', '')), 0, 30);
        $lat         = (float) $request->input('lat', 0);
        $lng         = (float) $request->input('lng', 0);

        $errors = [];
        if (strlen($description) < 5) {
            $errors['description'] = ['Please describe what you observed (min 5 characters).'];
        }
        if (strlen($landmark) < 2) {
            $errors['landmark'] = ['Please enter a location or landmark.'];
        }

        if ($errors) {
            return $this->publicView($response, $request, 'public/dumping_report', [
                'title'  => te('public.report_dumping_title'),
                'errors' => $errors,
                'old'    => compact('description', 'landmark', 'phone'),
                'done'   => false,
            ]);
        }

        // Simple rate-limit: max 3 reports per IP per hour
        $ip      = $request->ip();
        $recent  = (int) $db->scalar(
            "SELECT COUNT(*) FROM dumping_reports WHERE tenant_id=? AND reporter_ip=? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$tenantId, $ip]
        );
        if ($recent >= 3) {
            return $this->publicView($response, $request, 'public/dumping_report', [
                'title'  => te('public.report_dumping_title'),
                'errors' => ['_global' => ['Too many reports from this connection. Please try again later.']],
                'old'    => compact('description', 'landmark', 'phone'),
                'done'   => false,
            ]);
        }

        $reference = 'DUMP-' . strtoupper(bin2hex(random_bytes(3)));

        $db->insert(
            "INSERT INTO dumping_reports
                (tenant_id, reference, reported_by_phone, reporter_ip,
                 description, landmark, lat, lng, status, origin, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,'reported','web',NOW(),NOW())",
            [$tenantId, $reference, $phone ?: null, $ip,
             $description, $landmark,
             $lat ?: null, $lng ?: null]
        );

        // Queue notification to admin if configured
        $adminNotify = $db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='dumping_alert_email' LIMIT 1",
            [$tenantId]
        );
        if ($adminNotify) {
            $db->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,'pending','dumping_report',0,NOW(),NOW())",
                [$tenantId, 'email', $adminNotify, 'en',
                 'New dumping report: ' . $reference,
                 "Location: {$landmark}\n\n{$description}"]
            );
        }

        return $this->publicView($response, $request, 'public/dumping_report', [
            'title'     => te('public.report_dumping_title'),
            'errors'    => [],
            'old'       => [],
            'done'      => true,
            'reference' => $reference,
        ]);
    }

    // ── FAQ ───────────────────────────────────────────────────────────────────

    public function faq(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $locale   = $request->get('locale', 'en');
        $db       = Database::getInstance();

        $faqs = $db->select(
            "SELECT id, tenant_id, locale_code, question, answer, translations, category, sort_order, is_active, created_at, updated_at
             FROM faqs
             WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1
             ORDER BY sort_order ASC, id ASC",
            [$tenantId]
        );

        foreach ($faqs as &$faq) {
            $trans = json_decode($faq['translations'] ?? '{}', true) ?? [];
            $faqLocale = $locale ?: ($faq['locale_code'] ?? 'en');
            if (!empty($trans[$faqLocale]['question'])) {
                $faq['question'] = $trans[$faqLocale]['question'];
            }
            if (!empty($trans[$faqLocale]['answer'])) {
                $faq['answer'] = $trans[$faqLocale]['answer'];
            }
        }
        unset($faq);

        // Group by category
        $byCategory = [];
        foreach ($faqs as $faq) {
            $byCategory[$faq['category'] ?? 'General'][] = $faq;
        }

        return $this->publicView($response, $request, 'public/faq', [
            'title'      => te('public.faq_title'),
            'byCategory' => $byCategory,
        ]);
    }

    // ── Announcements ─────────────────────────────────────────────────────────

    public function announcements(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $locale   = $request->get('locale', 'en');
        $db       = Database::getInstance();

        $items = $db->select(
            "SELECT * FROM announcements
             WHERE (tenant_id=? OR tenant_id IS NULL)
               AND published_at IS NOT NULL
               AND published_at <= NOW()
               AND (expires_at IS NULL OR expires_at >= NOW())
             ORDER BY is_pinned DESC, published_at DESC LIMIT 20",
            [$tenantId]
        );

        foreach ($items as &$a) {
            $trans = json_decode($a['translations'] ?? '{}', true) ?? [];
            if (!empty($trans[$locale]['title']))   $a['title']   = $trans[$locale]['title'];
            if (!empty($trans[$locale]['body']))     $a['body']    = $trans[$locale]['body'];
        }
        unset($a);

        return $this->publicView($response, $request, 'public/announcements', [
            'title' => te('public.announcements_title'),
            'items' => $items,
        ]);
    }

    // ── Static pages ──────────────────────────────────────────────────────────

    public function privacy(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $content  = $db->scalar(
            "SELECT `value` FROM tenant_settings WHERE tenant_id=? AND `key`='privacy_policy_html' LIMIT 1",
            [$tenantId]
        ) ?? '<p>Privacy policy coming soon.</p>';

        return $this->publicView($response, $request, 'public/static_page', [
            'title'   => te('public.privacy_title'),
            'content' => $content,
        ]);
    }

    public function terms(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $content  = $db->scalar(
            "SELECT `value` FROM tenant_settings WHERE tenant_id=? AND `key`='terms_html' LIMIT 1",
            [$tenantId]
        ) ?? '<p>Terms of service coming soon.</p>';

        return $this->publicView($response, $request, 'public/static_page', [
            'title'   => te('public.terms_title'),
            'content' => $content,
        ]);
    }

    // ── Private helper ────────────────────────────────────────────────────────

    private function publicView(Response $res, Request $req, string $view, array $data): Response
    {
        $templatePath = dirname(__DIR__, 2) . '/Views/' . str_replace('.', '/', $view) . '.php';

        if (!file_exists($templatePath)) {
            return $res->view('layouts/public', array_merge($data, [
                'locale'  => $req->get('locale', 'en'),
                'isRtl'   => $req->get('is_rtl', false),
                'tenant'  => $req->get('tenant'),
                'user'    => null,
                'gate'    => null,
                'content' => '<div class="card p-4">View not found: ' . e($view) . '</div>',
            ]));
        }

        ob_start();
        extract($data, EXTR_SKIP);
        include $templatePath;
        $content = ob_get_clean();

        return $res->view('layouts/public', array_merge($data, [
            'locale'  => $req->get('locale', 'en'),
            'isRtl'   => $req->get('is_rtl', false),
            'tenant'  => $req->get('tenant'),
            'user'    => null,
            'gate'    => null,
            'content' => $content,
        ]));
    }
}
