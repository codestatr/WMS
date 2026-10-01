<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * SmsKeywordRouter — routes inbound SMS to actions via keyword_aliases table.
 *
 * Matching rules (applied in order):
 *  1. Exact case-insensitive match after ASCII-folding and whitespace normalisation
 *  2. Match against keyword_aliases (tenant-specific first, then global NULL)
 *
 * Supported actions (mirror the USSD menu tree):
 *   pay       → trigger STK push prompt with remaining balance
 *   balance   → reply with outstanding balance
 *   missed    → create missed-collection pickup request
 *   stop      → opt-out (mark as opted_out in sms_outbox, no future SMS)
 *   help      → reply with help text
 *   register  → start simple registration flow (respond with USSD shortcode)
 *   report    → create dumping report (body after keyword = landmark)
 *   jobs      → collector: list today's jobs
 *   confirm   → collector: confirm collection by task ID (e.g. "CONFIRM 42")
 *   earnings  → collector: reply with pending earnings
 *
 * The router returns an action descriptor; the caller executes it.
 */
class SmsKeywordRouter
{
    private Database $db;

    /** Default keyword map (slug → action). Override via keyword_aliases table. */
    private const DEFAULTS = [
        // English
        'pay'      => 'pay',      'balance'    => 'balance',
        'missed'   => 'missed',   'stop'       => 'stop',
        'help'     => 'help',     'register'   => 'register',
        'report'   => 'report',   'jobs'       => 'jobs',
        'confirm'  => 'confirm',  'earnings'   => 'earnings',
        // Swahili
        'lipa'     => 'pay',      'salio'      => 'balance',
        'kosekana' => 'missed',   'acha'       => 'stop',
        'msaada'   => 'help',     'jisajili'   => 'register',
        'ripoti'   => 'report',   'kazi'       => 'jobs',
        'thibitisha' => 'confirm','mapato'     => 'earnings',
    ];

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Route an inbound SMS.
     *
     * @param  int    $tenantId
     * @param  string $msisdn   E.164
     * @param  string $body     Raw SMS body
     * @return array{
     *   action:   string,             // e.g. 'pay', 'balance', 'stop', 'unknown'
     *   param:    string,             // everything after the keyword
     *   keyword:  string,             // matched keyword (lowercase)
     *   locale:   string,             // resolved locale for response
     * }
     */
    public function route(int $tenantId, string $msisdn, string $body): array
    {
        $normalised = $this->normalise($body);
        $parts      = explode(' ', $normalised, 2);
        $keyword    = $parts[0] ?? '';
        $param      = $parts[1] ?? '';

        $action = $this->resolveAction($tenantId, $keyword);
        $locale = $this->resolveLocale($tenantId, $msisdn);

        return [
            'action'  => $action,
            'param'   => $param,
            'keyword' => $keyword,
            'locale'  => $locale,
        ];
    }

    /**
     * Execute the routed action and return an optional SMS reply.
     *
     * @return string|null  Reply message, or null for no reply
     */
    public function execute(int $tenantId, string $msisdn, array $routed): ?string
    {
        $action = $routed['action'];
        $param  = $routed['param'];
        $locale = $routed['locale'];

        return match ($action) {
            'stop'      => $this->handleStop($tenantId, $msisdn, $locale),
            'balance'   => $this->handleBalance($tenantId, $msisdn, $locale),
            'pay'       => $this->handlePay($tenantId, $msisdn, $locale),
            'missed'    => $this->handleMissed($tenantId, $msisdn, $locale),
            'report'    => $this->handleReport($tenantId, $msisdn, $param, $locale),
            'help'      => $this->handleHelp($tenantId, $locale),
            'jobs'      => $this->handleCollectorJobs($tenantId, $msisdn, $locale),
            'confirm'   => $this->handleCollectorConfirm($tenantId, $msisdn, $param, $locale),
            'earnings'  => $this->handleCollectorEarnings($tenantId, $msisdn, $locale),
            'register'  => $this->handleRegister($tenantId, $locale),
            default     => null,   // Unknown keyword — no reply
        };
    }

    // ── Action handlers ───────────────────────────────────────────────────────

    private function handleStop(int $tenantId, string $msisdn, string $locale): string
    {
        // Mark all future outbound SMS as opted-out
        $this->db->statement(
            "UPDATE sms_outbox SET status = 'opted_out' WHERE tenant_id = ? AND msisdn = ? AND status = 'pending'",
            [$tenantId, $msisdn]
        );
        // Log consent withdrawal
        $customer = $this->findCustomer($tenantId, $msisdn);
        if ($customer) {
            $this->db->insert(
                "INSERT INTO consents (tenant_id, customer_id, purpose, granted, locale, version, channel, created_at)
                 VALUES (?,?,'sms',0,?,'1.0','sms',NOW())",
                [$tenantId, $customer['id'], $locale]
            );
        }
        return $this->msg($locale, 'You have been unsubscribed from SMS notifications. Reply START to re-subscribe.', 'Umefutwa kwenye arifa za SMS.');
    }

    private function handleBalance(int $tenantId, string $msisdn, string $locale): string
    {
        $customer = $this->findCustomer($tenantId, $msisdn);
        if (!$customer) return $this->msg($locale, 'Not registered. Dial *XXX# to register.', 'Hujasajiliwa. Piga *XXX#.');

        $currency    = $this->tenantCurrency($tenantId);
        $outstanding = (int) $this->db->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE tenant_id=? AND customer_id=? AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
            [$tenantId, $customer['id']]
        );

        return $this->msg(
            $locale,
            'WMS Balance: ' . format_money($outstanding, $currency) . ' outstanding. Reply PAY to initiate payment.',
            'WMS Salio: ' . format_money($outstanding, $currency) . ' deni. Jibu LIPA kulipa.'
        );
    }

    private function handlePay(int $tenantId, string $msisdn, string $locale): string
    {
        $customer = $this->findCustomer($tenantId, $msisdn);
        if (!$customer) return $this->msg($locale, 'Not registered. Dial *XXX# to register.', 'Hujasajiliwa.');

        $currency    = $this->tenantCurrency($tenantId);
        $outstanding = (int) $this->db->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE tenant_id=? AND customer_id=? AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
            [$tenantId, $customer['id']]
        );

        if ($outstanding <= 0) {
            return $this->msg($locale, 'No outstanding balance. Your account is up to date.', 'Hakuna deni. Akaunti yako iko sawa.');
        }

        // Queue STK push
        $this->db->insert(
            "INSERT INTO momo_requests (tenant_id, provider, type, msisdn, amount_minor, currency_code, account_ref, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'SMS-PAY','pending',NOW(),NOW())",
            [$tenantId, 'auto', 'stk_push', $msisdn, $outstanding, $currency]
        );

        return $this->msg(
            $locale,
            'Payment prompt of ' . format_money($outstanding, $currency) . ' sent. Enter PIN to complete.',
            'Ombi la malipo la ' . format_money($outstanding, $currency) . ' limetumwa. Ingiza PIN.'
        );
    }

    private function handleMissed(int $tenantId, string $msisdn, string $locale): string
    {
        $customer = $this->findCustomer($tenantId, $msisdn);
        if (!$customer) return $this->msg($locale, 'Not registered.', 'Hujasajiliwa.');

        $this->db->insert(
            "INSERT INTO pickup_requests (tenant_id, uuid, customer_id, type, description, status, origin, currency_code, created_at, updated_at)
             VALUES (?,?,?,'missed_collection','Reported via SMS','requested','sms',(SELECT currency_code FROM tenants WHERE id=? LIMIT 1),NOW(),NOW())",
            [$tenantId, \App\Core\BaseModel::generateUuid(), $customer['id'], $tenantId]
        );

        return $this->msg($locale, 'Missed collection reported. We will reschedule shortly.', 'Ukusanyaji uliokosekana umeripotiwa.');
    }

    private function handleReport(int $tenantId, string $msisdn, string $landmark, string $locale): string
    {
        if (strlen($landmark) < 2) {
            return $this->msg($locale, 'Reply: REPORT <location>  e.g. REPORT Westlands near Total petrol station', 'Jibu: RIPOTI <eneo>');
        }

        $this->db->insert(
            "INSERT INTO dumping_reports (tenant_id, reference, reported_by_phone, description, status, origin, created_at, updated_at)
             VALUES (?,?,?,?,'reported','sms',NOW(),NOW())",
            [$tenantId, 'DUMP-' . strtoupper(bin2hex(random_bytes(3))), $msisdn, substr($landmark, 0, 300)]
        );

        return $this->msg($locale, 'Dumping report received. Thank you.', 'Ripoti ya utupaji imepokelewa. Asante.');
    }

    private function handleHelp(int $tenantId, string $locale): string
    {
        $sc = $this->db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='ussd_service_code' LIMIT 1", [$tenantId]) ?? '*XXX#';
        return $this->msg(
            $locale,
            "WMS Help:\nBALANCE - check balance\nPAY - pay bill\nMISSED - missed collection\nREPORT <place> - report dumping\nSTOP - unsubscribe\nDial {$sc} for USSD menu",
            "Msaada WMS:\nSALIO - angalia salio\nLIPA - lipa\nKOSEKANA - ukusanyaji\nRIPOTI <eneo> - utupaji\nACHA - jiondoe"
        );
    }

    private function handleRegister(int $tenantId, string $locale): string
    {
        $sc = $this->db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='ussd_service_code' LIMIT 1", [$tenantId]) ?? '*XXX#';
        return $this->msg($locale, "Dial {$sc} to register via USSD.", "Piga {$sc} kujisajili kupitia USSD.");
    }

    private function handleCollectorJobs(int $tenantId, string $msisdn, string $locale): string
    {
        $collector = $this->db->selectOne("SELECT id FROM collectors WHERE phone=? AND tenant_id=? AND status='active' LIMIT 1", [$msisdn, $tenantId]);
        if (!$collector) return $this->msg($locale, 'Not registered as collector.', 'Hujasajiliwa kama mkusanyaji.');

        $tasks = $this->db->select(
            "SELECT ct.id, c.name FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             LEFT JOIN collector_assignments ca ON ca.collection_task_id = ct.id
             WHERE ca.collector_id=? AND ct.tenant_id=? AND ct.status='pending' AND DATE(ct.created_at)=CURDATE()
             ORDER BY ct.id LIMIT 5",
            [$collector['id'], $tenantId]
        );

        if (empty($tasks)) return $this->msg($locale, 'No jobs today.', 'Hakuna kazi leo.');
        $lines = ['Jobs:'];
        foreach ($tasks as $t) { $lines[] = $t['id'] . '. ' . substr($t['name'] ?? '', 0, 20); }
        $lines[] = 'Reply: CONFIRM <ID>';
        return implode("\n", $lines);
    }

    private function handleCollectorConfirm(int $tenantId, string $msisdn, string $taskIdStr, string $locale): string
    {
        $taskId = (int) trim($taskIdStr);
        if (!$taskId) return $this->msg($locale, 'Reply: CONFIRM <task number>', 'Jibu: THIBITISHA <nambari>');

        $task = $this->db->selectOne("SELECT id FROM collection_tasks WHERE id=? AND tenant_id=? AND status='pending' LIMIT 1", [$taskId, $tenantId]);
        if (!$task) return $this->msg($locale, 'Task not found or already completed.', 'Kazi haipatikani.');

        $this->db->statement(
            "UPDATE collection_tasks SET status='completed', collected_at=NOW(), source='sms', updated_at=NOW() WHERE id=?",
            [$taskId]
        );
        return $this->msg($locale, 'Collection #' . $taskId . ' confirmed. Thank you.', 'Ukusanyaji #' . $taskId . ' umethibitishwa. Asante.');
    }

    private function handleCollectorEarnings(int $tenantId, string $msisdn, string $locale): string
    {
        $collector = $this->db->selectOne("SELECT id FROM collectors WHERE phone=? AND tenant_id=? LIMIT 1", [$msisdn, $tenantId]);
        if (!$collector) return $this->msg($locale, 'Not registered.', 'Hujasajiliwa.');
        $currency = $this->tenantCurrency($tenantId);
        $pending  = (int) $this->db->scalar("SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings WHERE collector_id=? AND tenant_id=? AND status='pending'", [$collector['id'], $tenantId]);
        return $this->msg($locale, 'Pending earnings: ' . format_money($pending, $currency), 'Mapato yanayosubiri: ' . format_money($pending, $currency));
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function resolveAction(int $tenantId, string $keyword): string
    {
        if (!$keyword) return 'unknown';

        // Check DB aliases (tenant-specific first)
        $alias = $this->db->selectOne(
            "SELECT action FROM keyword_aliases
             WHERE (tenant_id = ? OR tenant_id IS NULL) AND LOWER(keyword) = LOWER(?)
             ORDER BY tenant_id DESC LIMIT 1",
            [$tenantId, $keyword]
        );
        if ($alias) return $alias['action'];

        return self::DEFAULTS[$keyword] ?? 'unknown';
    }

    private function normalise(string $text): string
    {
        // Lowercase, trim, collapse whitespace, strip diacritics where simple
        $t = mb_strtolower(trim($text), 'UTF-8');
        $t = preg_replace('/\s+/', ' ', $t);
        return $t ?? '';
    }

    private function resolveLocale(int $tenantId, string $msisdn): string
    {
        $pref = $this->db->scalar(
            "SELECT locale FROM user_locale_preferences WHERE tenant_id=? AND msisdn=? LIMIT 1",
            [$tenantId, $msisdn]
        );
        return $pref ?: ($this->db->scalar("SELECT default_locale FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'en');
    }

    private function findCustomer(int $tenantId, string $msisdn): ?array
    {
        return $this->db->selectOne("SELECT * FROM customers WHERE tenant_id=? AND phone=? AND deleted_at IS NULL LIMIT 1", [$tenantId, $msisdn]);
    }

    private function tenantCurrency(int $tenantId): string
    {
        return (string) ($this->db->scalar("SELECT currency_code FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'KES');
    }

    /** Bilingual helper: returns en text or sw text based on locale prefix. */
    private function msg(string $locale, string $en, string $sw): string
    {
        return str_starts_with($locale, 'sw') ? $sw : $en;
    }
}
