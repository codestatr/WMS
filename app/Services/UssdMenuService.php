<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Translator};
use App\Models\{CustomerModel, InvoiceModel};

/**
 * UssdMenuService — data-driven multilingual USSD menu handler.
 *
 * Each public method represents a named state.
 * A method receives the session array and the raw input, and returns:
 *   ['text' => '...', 'next_state' => '...', 'continue' => true/false]
 *
 * The WMS USSD menu tree (customer):
 *   main            → 1 My Balance  2 Pay Bill  3 Pickup Request  4 Report Dumping
 *                     5 Schedule    6 Register  9 Language        0 Exit
 *   balance         → shows outstanding balance + last payment
 *   pay.amount      → enter amount
 *   pay.confirm     → confirm before STK push
 *   pickup.type     → select waste type
 *   pickup.confirm  → confirm & submit
 *   missed          → report missed collection with date
 *   dumping         → report illegal dumping with landmark
 *   register.name   → enter name
 *   register.done   → confirm registration
 *   language        → pick preferred language
 *   schedule        → next 3 scheduled collections
 *
 * Collector sub-tree:
 *   collector.main  → 1 My Jobs  2 Confirm Collection  3 Earnings
 *   collector.jobs  → paginated job list
 *   collector.earn  → pending earnings balance
 */
class UssdMenuService
{
    private Database          $db;
    private UssdSessionService $sessions;
    private Translator        $translator;
    private int               $tenantId;

    public function __construct(Database $db, UssdSessionService $sessions, Translator $translator, int $tenantId)
    {
        $this->db         = $db;
        $this->sessions   = $sessions;
        $this->translator = $translator;
        $this->tenantId   = $tenantId;
    }

    /**
     * Dispatch: route the current state + input to the correct handler.
     * Returns ['text', 'next_state', 'continue'].
     */
    public function dispatch(array $session, string $input): array
    {
        $state = $session['state'];

        // Universal navigation shortcuts
        if ($input === '0'  && !in_array($state, ['main', 'collector.main'])) {
            $nav = $this->sessions->navigate($session, $input);
            return $this->render($nav['state'], $session, $input);
        }
        if ($input === '00') {
            return $this->render('main', $session, $input);
        }

        return $this->render($state, $session, $input);
    }

    // ── State renderers ───────────────────────────────────────────────────────

    private function render(string $state, array $session, string $input): array
    {
        $locale = $session['locale'] ?? 'en';
        $this->translator->setLocale($locale);

        return match (true) {
            $state === 'main'                                  => $this->stateMain($session, $input),
            $state === 'balance'                               => $this->stateBalance($session, $input),
            $state === 'pay.amount'                            => $this->statePayAmount($session, $input),
            $state === 'pay.confirm'                           => $this->statePayConfirm($session, $input),
            $state === 'pickup.type'                           => $this->statePickupType($session, $input),
            $state === 'pickup.date'                           => $this->statePickupDate($session, $input),
            $state === 'pickup.confirm'                        => $this->statePickupConfirm($session, $input),
            $state === 'missed'                                => $this->stateMissed($session, $input),
            $state === 'dumping'                               => $this->stateDumping($session, $input),
            $state === 'register.name'                         => $this->stateRegisterName($session, $input),
            $state === 'register.done'                         => $this->stateRegisterDone($session, $input),
            $state === 'language'                              => $this->stateLanguage($session, $input),
            $state === 'schedule'                              => $this->stateSchedule($session, $input),
            str_starts_with($state, 'collector.')              => $this->stateCollector($state, $session, $input),
            default                                            => $this->stateMain($session, $input),
        };
    }

    // ── Customer: Main menu ───────────────────────────────────────────────────

    private function stateMain(array $session, string $input): array
    {
        $t = fn(string $k) => $this->translator->t($k);

        // Detect if user is a collector
        $isCollector = $this->isCollector($session['msisdn']);

        if ($isCollector && $input === '') {
            return $this->collectorMain($session);
        }

        if ($input !== '' && $session['state'] === 'main') {
            return match ($input) {
                '1' => $this->stateBalance($session, ''),
                '2' => ['text' => $this->buildPayAmountPrompt(), 'next_state' => 'pay.amount', 'continue' => true],
                '3' => ['text' => $this->buildPickupTypeMenu(), 'next_state' => 'pickup.type', 'continue' => true],
                '4' => ['text' => $this->buildDumpingPrompt(), 'next_state' => 'dumping', 'continue' => true],
                '5' => $this->stateSchedule($session, ''),
                '6' => ['text' => $this->buildRegisterNamePrompt(), 'next_state' => 'register.name', 'continue' => true],
                '9' => ['text' => $this->buildLanguageMenu(), 'next_state' => 'language', 'continue' => true],
                '0' => ['text' => $this->t('ussd.goodbye'), 'next_state' => 'end', 'continue' => false],
                default => ['text' => $this->buildMainMenu() . "\n" . $this->t('ussd.invalid_choice'), 'next_state' => 'main', 'continue' => true],
            };
        }

        return ['text' => $this->buildMainMenu(), 'next_state' => 'main', 'continue' => true];
    }

    private function buildMainMenu(): string
    {
        $appName = $this->db->scalar("SELECT product_name FROM tenants WHERE id = ? LIMIT 1", [$this->tenantId]) ?? 'WMS';
        return implode("\n", [
            $appName,
            '1. ' . $this->t('ussd.my_balance'),
            '2. ' . $this->t('ussd.pay_bill'),
            '3. ' . $this->t('ussd.request_pickup'),
            '4. ' . $this->t('ussd.report_dumping'),
            '5. ' . $this->t('ussd.my_schedule'),
            '6. ' . $this->t('ussd.register'),
            '9. ' . $this->t('ussd.language'),
            '0. ' . $this->t('ussd.exit'),
        ]);
    }

    // ── Customer: Balance ─────────────────────────────────────────────────────

    private function stateBalance(array $session, string $input): array
    {
        $customer = $this->findCustomer($session['msisdn']);

        if (!$customer) {
            return ['text' => $this->t('ussd.not_registered') . "\n0. " . $this->t('ussd.back'), 'next_state' => 'main', 'continue' => true];
        }

        $currency = $this->db->scalar("SELECT currency_code FROM tenants WHERE id = ? LIMIT 1", [$this->tenantId]) ?? 'KES';

        $outstanding = (int) $this->db->scalar(
            "SELECT COALESCE(SUM(total_minor - paid_minor), 0) FROM invoices
             WHERE tenant_id = ? AND customer_id = ? AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
            [$this->tenantId, $customer['id']]
        );

        $lastPayment = $this->db->selectOne(
            "SELECT amount_minor, received_at FROM payments
             WHERE tenant_id = ? AND customer_id = ? AND status = 'completed'
             ORDER BY received_at DESC LIMIT 1",
            [$this->tenantId, $customer['id']]
        );

        $balanceLine = $this->t('ussd.balance_outstanding') . ': ' . format_money($outstanding, $currency);
        $payLine     = $lastPayment
            ? $this->t('ussd.last_payment') . ': ' . format_money((int) $lastPayment['amount_minor'], $currency)
              . ' (' . substr($lastPayment['received_at'] ?? '', 0, 10) . ')'
            : $this->t('ussd.no_payments_yet');

        return [
            'text'       => $balanceLine . "\n" . $payLine . "\n0. " . $this->t('ussd.back'),
            'next_state' => 'balance',
            'continue'   => true,
        ];
    }

    // ── Customer: Pay bill ────────────────────────────────────────────────────

    private function buildPayAmountPrompt(): string
    {
        return $this->t('ussd.enter_amount') . "\n0. " . $this->t('ussd.back');
    }

    private function statePayAmount(array $session, string $input): array
    {
        if (!is_numeric($input) || (float) $input <= 0) {
            return ['text' => $this->buildPayAmountPrompt() . "\n" . $this->t('ussd.invalid_amount'), 'next_state' => 'pay.amount', 'continue' => true];
        }

        $amountMinor = (int) round((float) $input * 100);
        $this->sessions->set($session, 'pay_amount_minor', $amountMinor);
        $currency    = $this->db->scalar("SELECT currency_code FROM tenants WHERE id = ? LIMIT 1", [$this->tenantId]) ?? 'KES';

        $text = $this->t('ussd.confirm_payment') . ': ' . format_money($amountMinor, $currency) . "\n1. " . $this->t('ussd.confirm') . "\n2. " . $this->t('ussd.cancel');
        return ['text' => $text, 'next_state' => 'pay.confirm', 'continue' => true];
    }

    private function statePayConfirm(array $session, string $input): array
    {
        if ($input === '1') {
            $customer = $this->findCustomer($session['msisdn']);
            if (!$customer) {
                return ['text' => $this->t('ussd.not_registered'), 'next_state' => 'end', 'continue' => false];
            }

            $amountMinor = (int) $this->sessions->get($session, 'pay_amount_minor', 0);
            $currency    = $this->db->scalar("SELECT currency_code FROM tenants WHERE id = ? LIMIT 1", [$this->tenantId]) ?? 'KES';

            // Throttle check: max 3 push prompts per phone per hour
            $recent = (int) $this->db->scalar(
                "SELECT COUNT(*) FROM momo_requests WHERE tenant_id = ? AND msisdn = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR) AND type = 'stk_push'",
                [$this->tenantId, $session['msisdn']]
            );

            if ($recent >= 3) {
                return ['text' => $this->t('ussd.too_many_prompts'), 'next_state' => 'end', 'continue' => false];
            }

            // Queue push prompt (dispatch via momo_requests; actual send by cron or immediate)
            $this->db->insert(
                "INSERT INTO momo_requests (tenant_id, provider, type, msisdn, amount_minor, currency_code, account_ref, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,  'pending',NOW(),NOW())",
                [$this->tenantId, 'auto', 'stk_push', $session['msisdn'], $amountMinor, $currency,
                 'ACC-' . ($customer['id'] ?? 0)]
            );

            return ['text' => $this->t('ussd.payment_prompt_sent') . ' ' . $this->maskMsisdn($session['msisdn']), 'next_state' => 'end', 'continue' => false];
        }

        return $this->stateMain($session, '');
    }

    // ── Customer: Pickup request ──────────────────────────────────────────────

    private function buildPickupTypeMenu(): string
    {
        return $this->t('ussd.select_waste_type') . "\n"
            . '1. ' . $this->t('ussd.waste.bulky') . "\n"
            . '2. ' . $this->t('ussd.waste.e_waste') . "\n"
            . '3. ' . $this->t('ussd.waste.garden') . "\n"
            . '4. ' . $this->t('ussd.waste.other') . "\n"
            . '0. ' . $this->t('ussd.back');
    }

    private function statePickupType(array $session, string $input): array
    {
        $types = ['1' => 'bulky', '2' => 'e_waste', '3' => 'garden', '4' => 'other'];
        if (!isset($types[$input])) {
            return ['text' => $this->buildPickupTypeMenu() . "\n" . $this->t('ussd.invalid_choice'), 'next_state' => 'pickup.type', 'continue' => true];
        }
        $this->sessions->set($session, 'pickup_type', $types[$input]);
        return ['text' => $this->t('ussd.enter_preferred_date') . " (DDMMYY):\n0. " . $this->t('ussd.back'), 'next_state' => 'pickup.date', 'continue' => true];
    }

    private function statePickupDate(array $session, string $input): array
    {
        if ($input === '0') return $this->stateMain($session, '');

        // Accept DDMMYY or just press # to skip
        $date = null;
        if (preg_match('/^(\d{2})(\d{2})(\d{2})$/', $input, $m)) {
            $date = '20' . $m[3] . '-' . $m[2] . '-' . $m[1];
        }

        $this->sessions->set($session, 'pickup_date', $date);

        $type = $this->sessions->get($session, 'pickup_type', 'other');
        $text = $this->t('ussd.confirm') . ":\n"
            . $this->t('ussd.type') . ': ' . $this->t("ussd.waste.{$type}") . "\n"
            . ($date ? $this->t('ussd.date') . ': ' . $date . "\n" : '')
            . '1. ' . $this->t('ussd.confirm') . "\n0. " . $this->t('ussd.cancel');
        return ['text' => $text, 'next_state' => 'pickup.confirm', 'continue' => true];
    }

    private function statePickupConfirm(array $session, string $input): array
    {
        if ($input !== '1') return $this->stateMain($session, '');

        $customer = $this->findCustomer($session['msisdn']);
        if (!$customer) {
            return ['text' => $this->t('ussd.not_registered'), 'next_state' => 'end', 'continue' => false];
        }

        $type = $this->sessions->get($session, 'pickup_type', 'other');
        $date = $this->sessions->get($session, 'pickup_date');

        $this->db->insert(
            "INSERT INTO pickup_requests
                (tenant_id, uuid, customer_id, type, description, preferred_date, status, origin, currency_code, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'requested','ussd',(SELECT currency_code FROM tenants WHERE id = ? LIMIT 1),NOW(),NOW())",
            [
                $this->tenantId, \App\Core\BaseModel::generateUuid(),
                $customer['id'], $type,
                'Requested via USSD', $date,
                $this->tenantId,
            ]
        );

        return ['text' => $this->t('ussd.pickup_submitted'), 'next_state' => 'end', 'continue' => false];
    }

    // ── Customer: Missed collection ───────────────────────────────────────────

    private function buildDumpingPrompt(): string
    {
        return $this->t('ussd.enter_landmark') . "\n0. " . $this->t('ussd.back');
    }

    private function stateMissed(array $session, string $input): array
    {
        if ($input === '' || $input === '0') {
            return ['text' => $this->t('ussd.enter_missed_date') . " (DDMMYY):\n0. " . $this->t('ussd.back'), 'next_state' => 'missed', 'continue' => true];
        }

        $customer = $this->findCustomer($session['msisdn']);
        if (!$customer) {
            return ['text' => $this->t('ussd.not_registered'), 'next_state' => 'end', 'continue' => false];
        }

        $this->db->insert(
            "INSERT INTO pickup_requests
                (tenant_id, uuid, customer_id, type, description, status, origin, currency_code, created_at, updated_at)
             VALUES (?,?,?,'missed_collection',?,  'requested','ussd',(SELECT currency_code FROM tenants WHERE id = ? LIMIT 1),NOW(),NOW())",
            [$this->tenantId, \App\Core\BaseModel::generateUuid(), $customer['id'],
             'Missed collection reported: ' . $input, $this->tenantId]
        );

        return ['text' => $this->t('ussd.missed_submitted'), 'next_state' => 'end', 'continue' => false];
    }

    private function stateDumping(array $session, string $input): array
    {
        if ($input === '' || strlen($input) < 2) {
            return ['text' => $this->buildDumpingPrompt(), 'next_state' => 'dumping', 'continue' => true];
        }

        $this->db->insert(
            "INSERT INTO dumping_reports
                (tenant_id, reference, reported_by_phone, description, status, origin, created_at, updated_at)
             VALUES (?,?,?,?,'reported','ussd',NOW(),NOW())",
            [
                $this->tenantId,
                'DUMP-' . strtoupper(bin2hex(random_bytes(3))),
                $session['msisdn'],
                substr($input, 0, 300),
            ]
        );

        return ['text' => $this->t('ussd.dumping_submitted'), 'next_state' => 'end', 'continue' => false];
    }

    // ── Customer: Schedule ────────────────────────────────────────────────────

    private function stateSchedule(array $session, string $input): array
    {
        $customer = $this->findCustomer($session['msisdn']);
        if (!$customer) {
            return ['text' => $this->t('ussd.not_registered') . "\n0. " . $this->t('ussd.back'), 'next_state' => 'main', 'continue' => true];
        }

        $schedules = $this->db->select(
            "SELECT s.scheduled_date, r.name AS route_name
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             JOIN route_stops rs ON rs.route_id = r.id
             JOIN service_locations sl ON sl.id = rs.service_location_id
             WHERE sl.customer_id = ? AND s.tenant_id = ?
               AND s.scheduled_date >= CURDATE() AND s.status = 'scheduled'
             ORDER BY s.scheduled_date ASC LIMIT 3",
            [$customer['id'], $this->tenantId]
        );

        if (empty($schedules)) {
            return ['text' => $this->t('ussd.no_schedules') . "\n0. " . $this->t('ussd.back'), 'next_state' => 'main', 'continue' => true];
        }

        $lines = [$this->t('ussd.next_collections') . ':'];
        foreach ($schedules as $i => $s) {
            $d = new \DateTime($s['scheduled_date']);
            $lines[] = ($i + 1) . '. ' . $d->format('d/m/Y');
        }
        $lines[] = '0. ' . $this->t('ussd.back');

        return ['text' => implode("\n", $lines), 'next_state' => 'schedule', 'continue' => true];
    }

    // ── Customer: Register ────────────────────────────────────────────────────

    private function buildRegisterNamePrompt(): string
    {
        return $this->t('ussd.enter_name') . "\n0. " . $this->t('ussd.back');
    }

    private function stateRegisterName(array $session, string $input): array
    {
        if ($input === '' || strlen($input) < 2) {
            return ['text' => $this->buildRegisterNamePrompt(), 'next_state' => 'register.name', 'continue' => true];
        }

        $name = substr(trim($input), 0, 100);
        $this->sessions->set($session, 'register_name', $name);

        return ['text' => $this->t('ussd.confirm') . ': ' . $name . "\n1. " . $this->t('ussd.confirm') . "\n0. " . $this->t('ussd.cancel'),
                'next_state' => 'register.done', 'continue' => true];
    }

    private function stateRegisterDone(array $session, string $input): array
    {
        if ($input !== '1') return $this->stateMain($session, '');

        $existing = $this->findCustomer($session['msisdn']);
        if ($existing) {
            return ['text' => $this->t('ussd.already_registered'), 'next_state' => 'end', 'continue' => false];
        }

        $name = $this->sessions->get($session, 'register_name', 'USSD User');

        // Create customer record
        $this->db->insert(
            "INSERT INTO customers
                (tenant_id, uuid, type, name, phone, status, language, registered_via, source, created_at, updated_at)
             VALUES (?,?,  'household',?,?,  'pending',?,'ussd','ussd',NOW(),NOW())",
            [
                $this->tenantId,
                \App\Core\BaseModel::generateUuid(),
                $name,
                $session['msisdn'],
                $session['locale'] ?? 'en',
            ]
        );

        return ['text' => $this->t('ussd.registration_complete'), 'next_state' => 'end', 'continue' => false];
    }

    // ── Language selection ────────────────────────────────────────────────────

    private function buildLanguageMenu(): string
    {
        $supported = config('app.supported_locales', ['en', 'sw']);
        $lines     = [$this->t('ussd.select_language') . ':'];
        foreach ($supported as $i => $code) {
            $lines[] = ($i + 1) . '. ' . strtoupper($code);
        }
        $lines[] = '0. ' . $this->t('ussd.back');
        return implode("\n", $lines);
    }

    private function stateLanguage(array $session, string $input): array
    {
        $supported = config('app.supported_locales', ['en', 'sw']);
        $idx       = (int) $input - 1;

        if (isset($supported[$idx])) {
            $locale = $supported[$idx];
            $this->sessions->setLocale($session, $this->tenantId, $locale);
            $this->translator->setLocale($locale);
            return ['text' => $this->t('ussd.language_set') . ': ' . strtoupper($locale), 'next_state' => 'main', 'continue' => true];
        }

        return ['text' => $this->buildLanguageMenu() . "\n" . $this->t('ussd.invalid_choice'), 'next_state' => 'language', 'continue' => true];
    }

    // ── Collector sub-tree ────────────────────────────────────────────────────

    private function collectorMain(array $session): array
    {
        $text = $this->t('ussd.collector.welcome') . "\n"
            . '1. ' . $this->t('ussd.collector.my_jobs') . "\n"
            . '2. ' . $this->t('ussd.collector.confirm_collection') . "\n"
            . '3. ' . $this->t('ussd.collector.my_earnings') . "\n"
            . '0. ' . $this->t('ussd.exit');
        return ['text' => $text, 'next_state' => 'collector.main', 'continue' => true];
    }

    private function stateCollector(string $state, array $session, string $input): array
    {
        if ($state === 'collector.main') {
            return match ($input) {
                '1' => $this->collectorJobs($session),
                '2' => $this->collectorConfirmPrompt($session),
                '3' => $this->collectorEarnings($session),
                '0' => ['text' => $this->t('ussd.goodbye'), 'next_state' => 'end', 'continue' => false],
                default => $this->collectorMain($session),
            };
        }

        if ($state === 'collector.confirm_id') {
            return $this->collectorConfirmById($session, $input);
        }

        return $this->collectorMain($session);
    }

    private function collectorJobs(array $session): array
    {
        $collector = $this->db->selectOne(
            "SELECT id FROM collectors WHERE phone = ? AND tenant_id = ? AND status = 'active' LIMIT 1",
            [$session['msisdn'], $this->tenantId]
        );

        if (!$collector) {
            return ['text' => $this->t('ussd.not_registered'), 'next_state' => 'end', 'continue' => false];
        }

        $tasks = $this->db->select(
            "SELECT ct.id, c.name AS customer_name, sl.plus_code
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             LEFT JOIN collector_assignments ca ON ca.collection_task_id = ct.id
             WHERE ca.collector_id = ? AND ct.tenant_id = ?
               AND ct.status = 'pending' AND DATE(ct.created_at) = CURDATE()
             ORDER BY ct.id ASC LIMIT 5",
            [$collector['id'], $this->tenantId]
        );

        if (empty($tasks)) {
            return ['text' => $this->t('ussd.no_jobs_today') . "\n0. " . $this->t('ussd.back'), 'next_state' => 'collector.main', 'continue' => true];
        }

        $lines = [$this->t('ussd.collector.todays_jobs') . ':'];
        foreach ($tasks as $t) {
            $lines[] = $t['id'] . '. ' . substr($t['customer_name'] ?? $t['plus_code'] ?? '', 0, 20);
        }
        $lines[] = '0. ' . $this->t('ussd.back');

        return ['text' => implode("\n", $lines), 'next_state' => 'collector.jobs', 'continue' => true];
    }

    private function collectorConfirmPrompt(array $session): array
    {
        return ['text' => $this->t('ussd.collector.enter_task_id') . "\n0. " . $this->t('ussd.back'),
                'next_state' => 'collector.confirm_id', 'continue' => true];
    }

    private function collectorConfirmById(array $session, string $input): array
    {
        $taskId = (int) $input;
        if (!$taskId) return $this->collectorMain($session);

        $task = $this->db->selectOne(
            "SELECT * FROM collection_tasks WHERE id = ? AND tenant_id = ? AND status = 'pending' LIMIT 1",
            [$taskId, $this->tenantId]
        );

        if (!$task) {
            return ['text' => $this->t('ussd.invalid_task'), 'next_state' => 'collector.main', 'continue' => true];
        }

        $this->db->statement(
            "UPDATE collection_tasks SET status = 'completed', collected_at = NOW(), source = 'ussd', updated_at = NOW() WHERE id = ? AND tenant_id = ?",
            [$taskId, $this->tenantId]
        );

        return ['text' => $this->t('ussd.collector.confirmed') . ' #' . $taskId, 'next_state' => 'end', 'continue' => false];
    }

    private function collectorEarnings(array $session): array
    {
        $collector = $this->db->selectOne(
            "SELECT id FROM collectors WHERE phone = ? AND tenant_id = ? LIMIT 1",
            [$session['msisdn'], $this->tenantId]
        );

        if (!$collector) {
            return ['text' => $this->t('ussd.not_registered'), 'next_state' => 'end', 'continue' => false];
        }

        $currency = $this->db->scalar("SELECT currency_code FROM tenants WHERE id = ? LIMIT 1", [$this->tenantId]) ?? 'KES';
        $pending  = (int) $this->db->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings WHERE collector_id = ? AND tenant_id = ? AND status = 'pending'",
            [$collector['id'], $this->tenantId]
        );

        return ['text' => $this->t('ussd.collector.earnings') . ': ' . format_money($pending, $currency) . "\n0. " . $this->t('ussd.back'),
                'next_state' => 'collector.main', 'continue' => true];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function t(string $key): string
    {
        return $this->translator->t($key);
    }

    private function findCustomer(string $msisdn): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM customers WHERE tenant_id = ? AND phone = ? AND deleted_at IS NULL LIMIT 1",
            [$this->tenantId, $msisdn]
        );
    }

    private function isCollector(string $msisdn): bool
    {
        return boolish(
            $this->db->scalar(
                "SELECT COUNT(*) FROM collectors WHERE tenant_id = ? AND phone = ? AND status = 'active' LIMIT 1",
                [$this->tenantId, $msisdn]
            ),
            false
        );
    }

    private function maskMsisdn(string $msisdn): string
    {
        return substr($msisdn, 0, 4) . '****' . substr($msisdn, -3);
    }
}
