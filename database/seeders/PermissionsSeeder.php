<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds all permission slugs and assigns them to roles.
 */
class PermissionsSeeder extends BaseSeeder
{
    // [group, slug, label]
    private const PERMISSIONS = [
        // ── Customers ─────────────────────────────────────────────────────
        ['customers', 'customers.view',    'View customers'],
        ['customers', 'customers.create',  'Create customers'],
        ['customers', 'customers.edit',    'Edit customers'],
        ['customers', 'customers.delete',  'Delete customers'],
        ['customers', 'customers.export',  'Export customer data'],

        // ── Properties ────────────────────────────────────────────────────
        ['properties', 'properties.view',   'View properties'],
        ['properties', 'properties.create', 'Create properties'],
        ['properties', 'properties.edit',   'Edit properties'],
        ['properties', 'properties.delete', 'Delete properties'],

        // ── Plans / Subscriptions ──────────────────────────────────────────
        ['plans', 'plans.view',          'View plans'],
        ['plans', 'plans.manage',        'Create and edit plans'],
        ['plans', 'subscriptions.view',  'View subscriptions'],
        ['plans', 'subscriptions.manage','Manage subscriptions'],

        // ── Routes / Scheduling ────────────────────────────────────────────
        ['routes', 'routes.view',        'View routes'],
        ['routes', 'routes.manage',      'Create and edit routes'],
        ['routes', 'schedules.view',     'View schedules'],
        ['routes', 'schedules.manage',   'Manage schedules'],

        // ── Collection ────────────────────────────────────────────────────
        ['collection', 'pickups.view',   'View pickup requests'],
        ['collection', 'pickups.manage', 'Manage pickup requests'],
        ['collection', 'tasks.view',     'View collection tasks'],
        ['collection', 'tasks.complete', 'Complete collection tasks'],
        ['collection', 'collection_tasks.view', 'View the staff-wide collection task queue'],
        ['collection', 'collection_tasks.manage', 'Assign and process collection tasks'],

        // ── Vehicles / Drivers ────────────────────────────────────────────
        ['fleet', 'vehicles.view',     'View vehicles'],
        ['fleet', 'vehicles.manage',   'Manage vehicles'],
        ['fleet', 'drivers.view',      'View drivers'],
        ['fleet', 'drivers.manage',    'Manage drivers'],
        ['fleet', 'bins.view',         'View bins'],
        ['fleet', 'bins.manage',       'Manage bins'],
        ['fleet', 'inventory.view',   'View equipment inventory'],
        ['fleet', 'inventory.manage', 'Manage equipment stock and assignments'],

        // ── Waste / Compliance ────────────────────────────────────────────
        ['waste', 'waste.view',        'View waste records'],
        ['waste', 'waste.manage',      'Create and edit waste records'],
        ['waste', 'compliance.view',   'View compliance register'],
        ['waste', 'compliance.manage', 'Manage compliance instances'],
        ['waste', 'incidents.view',    'View incidents'],
        ['waste', 'incidents.manage',  'Manage incidents'],

        // ── Billing ───────────────────────────────────────────────────────
        ['billing', 'invoices.view',    'View invoices'],
        ['billing', 'invoices.create',  'Create invoices'],
        ['billing', 'invoices.void',    'Void invoices'],
        ['billing', 'payments.view',    'View payments'],
        ['billing', 'payments.record',  'Record manual payments'],
        ['billing', 'payments.refund',  'Issue refunds'],
        ['billing', 'wallet.view',      'View customer wallets'],
        ['billing', 'wallet.adjust',    'Manually adjust wallet balance'],
        ['billing', 'payouts.view',     'View payout batches'],
        ['billing', 'payouts.create',   'Create payout batches'],
        ['billing', 'payouts.approve',  'Approve payout batches (maker-checker)'],

        // ── Collectors ────────────────────────────────────────────────────
        ['collectors', 'collectors.view',    'View collectors'],
        ['collectors', 'collectors.manage',  'Manage collectors'],
        ['collectors', 'collectors.approve', 'Approve collector registration'],
        ['collectors', 'aggregation.view',   'View aggregation centres'],
        ['collectors', 'aggregation.manage', 'Manage aggregation centres and buy-back'],

        // ── EPR / Custody ──────────────────────────────────────────────────
        ['epr', 'epr.view',    'View EPR reports and certificates'],
        ['epr', 'epr.manage',  'Create and submit EPR reports'],
        ['epr', 'custody.view','View custody chain records'],

        // ── Support ───────────────────────────────────────────────────────
        ['support', 'tickets.view',    'View support tickets'],
        ['support', 'tickets.manage',  'Manage and reply to tickets'],
        ['support', 'dumping.view',    'View dumping reports'],
        ['support', 'dumping.manage',  'Manage dumping reports'],

        // ── Reports ───────────────────────────────────────────────────────
        ['reports', 'reports.view',    'View reports and dashboards'],
        ['reports', 'reports.export',  'Export reports'],

        // ── Translations ──────────────────────────────────────────────────
        ['i18n', 'translations.view',    'View translations'],
        ['i18n', 'translations.edit',    'Edit and save translation drafts'],
        ['i18n', 'translations.approve', 'Approve translations for production'],

        // ── Settings ──────────────────────────────────────────────────────
        ['settings', 'settings.view',    'View system settings'],
        ['settings', 'settings.manage',  'Change system settings'],
        ['settings', 'users.view',       'View users'],
        ['settings', 'users.manage',     'Create and edit users'],

        ['hr', 'hr.employees.view', 'View employee records'],
        ['hr', 'hr.employees.manage', 'Manage employee records'],
        ['hr', 'hr.attendance.view', 'View attendance'],
        ['hr', 'hr.attendance.manage', 'Record attendance'],
        ['hr', 'hr.leave.view', 'View leave requests'],
        ['hr', 'hr.leave.manage', 'Review leave requests'],
        ['payroll', 'payroll.view', 'View payroll runs'],
        ['payroll', 'payroll.manage', 'Prepare payroll runs'],
        ['payroll', 'payroll.approve', 'Approve payroll runs'],
        ['payroll', 'payroll.pay', 'Mark payroll as paid'],

        // ── Phase 7: Collectors, Payouts, Cash ────────────────────────────
        ['collectors', 'collectors.view',   'View collectors'],
        ['collectors', 'collectors.manage', 'Create and manage collectors'],
        ['payouts',    'payouts.view',      'View payout batches'],
        ['payouts',    'payouts.manage',    'Create payout batches'],
        ['payouts',    'payouts.approve',   'Approve and disburse payouts'],
        ['cash',       'cash.view',         'View cash handovers'],
        ['cash',       'cash.confirm',      'Confirm or reject cash handovers'],

        // ── Phase 8: Announcements, Rewards ───────────────────────────────
        ['announcements', 'announcements.view',   'View announcements'],
        ['announcements', 'announcements.manage', 'Create and publish announcements'],
        ['rewards',       'rewards.view',         'View rewards programme'],
        ['rewards',       'rewards.manage',       'Manage reward rules and catalogue'],
        ['rewards',       'rewards.fulfil',       'Fulfil and cancel redemptions'],

        // ── Phase 9: Permits, Levies ───────────────────────────────────────
        ['permits',       'permits.view',         'View permits and licences'],
        ['permits',       'permits.manage',       'Create and renew permits'],
        ['levies',        'levies.view',          'View county levy reports'],
        ['levies',        'levies.manage',        'Manage levy rules and recalculate'],

        // ── Phase 10: Reports ──────────────────────────────────────────────
        ['reports',       'reports.view',         'View analytics reports'],

        // ── Phase 11: API tokens, Webhooks ────────────────────────────────
        ['api',           'api_tokens.view',       'View API tokens and webhooks'],
        ['api',           'api_tokens.manage',     'Create and revoke API tokens and webhooks'],

        // ── Phase 13: IoT ──────────────────────────────────────────────────
        ['iot',           'iot.view',              'View IoT devices and telemetry'],
        ['iot',           'iot.manage',            'Register and configure IoT devices and alert rules'],
        ['iot',           'iot.acknowledge_alerts','Acknowledge and resolve IoT alerts'],

        // ── Phase 14: Audit, Privacy ───────────────────────────────────────
        ['audit',         'audit.view',            'View audit log'],
        ['privacy',       'privacy.view',          'View privacy data requests and consent log'],
        ['privacy',       'privacy.manage',        'Process data export and erasure requests'],

        // ── Remaining modules ──────────────────────────────────────────────
        ['translations',  'translations.view',     'View translation strings'],
        ['translations',  'translations.edit',     'Edit translation strings'],
        ['translations',  'translations.approve',  'Approve translations'],
        ['aggregation',   'aggregation.view',      'View aggregation centres'],
        ['aggregation',   'aggregation.manage',    'Manage aggregation centres and buybacks'],
        ['custody',       'custody.view',          'View chain of custody records'],
        ['custody',       'custody.manage',        'Create custody records'],
        ['custody',       'custody.dispose',       'Mark custody records as disposed'],
        ['epr',           'epr.view',              'View EPR producers and reports'],
        ['epr',           'epr.manage',            'Create EPR reports and manage producers'],
        ['epr',           'epr.verify',            'Verify EPR reports and issue certificates'],
        ['county',        'county.view',           'View county-level aggregate dashboard'],
        ['platform',      'platform.admin',        'Platform super-admin access'],
        ['settings', 'roles.manage',     'Manage roles and permissions'],
        ['settings', 'api_tokens.manage','Manage API tokens'],
        ['settings', 'webhooks.manage',  'Manage webhooks'],
        ['settings', 'audit.view',       'View audit log'],

        // ── County / Regulator ────────────────────────────────────────────
        ['county', 'county.dashboard',  'View county dashboard'],
        ['county', 'county.permits',    'Issue and manage permits'],
        ['county', 'county.levy',       'Configure county levies'],

        // ── Platform ──────────────────────────────────────────────────────
        ['platform', 'platform.tenants', 'Manage tenants (platform owner only)'],

        // ── IoT ───────────────────────────────────────────────────────────
        ['iot', 'iot.view',              'View IoT devices and telemetry'],
        ['iot', 'iot.manage_devices',    'Create and configure IoT devices'],
        ['iot', 'iot.provision',         'Provision device credentials'],
        ['iot', 'iot.manage_rules',      'Manage alert rules'],
        ['iot', 'iot.acknowledge_alerts','Acknowledge IoT alerts'],
        ['iot', 'iot.send_commands',     'Send commands to devices'],
        ['iot', 'iot.manage_firmware',   'Manage firmware releases'],
    ];

    /**
     * Role → permission slugs mapping.
     * super_admin and platform_owner get ALL permissions (handled in Gate).
     */
    private const ROLE_PERMISSIONS = [
        'manager' => [
            'customers.*', 'properties.*', 'plans.*',
            'routes.*', 'schedules.*', 'pickups.*', 'tasks.*', 'collection_tasks.*',
            'vehicles.*', 'drivers.*', 'bins.*', 'inventory.*', 'waste.*',
            'invoices.*', 'payments.*', 'wallet.*', 'payouts.*',
            'subscriptions.*', 'collectors.*', 'tickets.*', 'reports.*',
            'settings.view', 'settings.manage', 'users.view', 'users.manage',
            'audit.view',
            'hr.employees.*', 'hr.attendance.*', 'hr.leave.*', 'payroll.*',
            'aggregation.*', 'compliance.*', 'epr.*', 'custody.*',
            'announcements.*', 'rewards.*', 'permits.*', 'levies.*',
        ],
        'dispatcher' => [
            'customers.view', 'properties.view',
            'routes.*', 'schedules.*', 'pickups.*', 'tasks.*', 'collection_tasks.*',
            'vehicles.view', 'drivers.view', 'bins.view', 'inventory.view',
        ],
        'driver' => [
            'tasks.view', 'tasks.complete',
            'waste.view', 'waste.manage',
        ],
        'community_collector' => [
            'tasks.view', 'tasks.complete',
            'waste.view', 'waste.manage',
        ],
        'finance_officer' => [
            'customers.view', 'invoices.*', 'payments.*',
            'wallet.*', 'payouts.*',
            'reports.view', 'reports.export',
            'payroll.view', 'payroll.approve', 'payroll.pay',
        ],
        'hr_officer' => [
            'drivers.*', 'collectors.*',
            'hr.employees.*', 'hr.attendance.*', 'hr.leave.*', 'payroll.view', 'payroll.manage',
        ],
        'receptionist' => [
            'customers.view', 'customers.create', 'customers.edit',
            'pickups.view', 'pickups.manage',
            'tickets.view', 'tickets.manage',
        ],
        'aggregation_clerk' => [
            'aggregation.view', 'aggregation.manage',
            'collectors.view', 'waste.view',
        ],
        'translator' => [
            'translations.view', 'translations.edit',
        ],
        'language_reviewer' => [
            'translations.view', 'translations.edit', 'translations.approve',
        ],
        'iot_technician' => [
            'iot.*',
        ],
        'county_officer' => [
            'county.*', 'reports.view', 'reports.export',
            'customers.view', 'waste.view', 'compliance.view',
        ],
        'customer' => [],  // customers use portal — no admin permissions
    ];

    public function run(): void
    {
        // 1. Insert all permissions
        foreach (self::PERMISSIONS as [$group, $slug, $label]) {
            $this->upsert('permissions', [
                'slug'  => $slug,
                'group' => $group,
                'label' => $label,
            ], ['slug']);
        }
        $this->info('Seeded ' . count(self::PERMISSIONS) . ' permissions.');

        // 2. Build slug → id map
        $permMap = [];
        $rows    = $this->db->select("SELECT id, slug FROM permissions", []);
        foreach ($rows as $row) {
            $permMap[$row['slug']] = (int) $row['id'];
        }

        // 3. Build role slug → id map
        $roleMap = [];
        $roles   = $this->db->select("SELECT id, slug FROM roles WHERE tenant_id IS NULL", []);
        foreach ($roles as $row) {
            $roleMap[$row['slug']] = (int) $row['id'];
        }

        // 4. Assign permissions to roles
        $assigned = 0;
        foreach (self::ROLE_PERMISSIONS as $roleSlug => $permPatterns) {
            $roleId = $roleMap[$roleSlug] ?? null;
            if (!$roleId) continue;

            foreach ($permPatterns as $pattern) {
                // Expand wildcards: 'billing.*' → all billing.* slugs
                $matchedPerms = $this->expandPattern($pattern, array_keys($permMap));

                foreach ($matchedPerms as $permSlug) {
                    $permId = $permMap[$permSlug] ?? null;
                    if (!$permId) continue;

                    $exists = $this->db->scalar(
                        "SELECT COUNT(*) FROM role_permissions WHERE role_id = ? AND permission_id = ?",
                        [$roleId, $permId]
                    );
                    if ($exists) continue;

                    $this->db->insert(
                        "INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)",
                        [$roleId, $permId]
                    );
                    $assigned++;
                }
            }
        }

        $this->info("Assigned {$assigned} role-permission rows.");
    }

    /**
     * Expand a pattern like 'billing.*' or 'customers.view' against a slug list.
     *
     * @param  string   $pattern
     * @param  string[] $allSlugs
     * @return string[]
     */
    private function expandPattern(string $pattern, array $allSlugs): array
    {
        if (!str_contains($pattern, '*')) {
            return [$pattern];
        }

        $prefix = str_replace('.*', '.', $pattern);
        return array_filter($allSlugs, fn($s) => str_starts_with($s, $prefix));
    }
}
