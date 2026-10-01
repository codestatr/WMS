<?php

declare(strict_types=1);

/**
 * Migration 0001: Full schema
 *
 * up()   — executes database/schema.sql
 * down() — drops all application tables in reverse FK order
 */
return new class {
    public function up(\PDO $pdo): void
    {
        $schemaFile = dirname(__DIR__) . '/schema.sql';

        if (!file_exists($schemaFile)) {
            throw new \RuntimeException("schema.sql not found at {$schemaFile}");
        }

        $sql = file_get_contents($schemaFile);

        // Split only on semicolons outside SQL strings and comments. A plain
        // explode(';', ...) corrupts COMMENT text such as "NULL = default; ...".
        $statements = $this->splitStatements($sql);

        foreach ($statements as $statement) {
            if (trim($statement) === '') {
                continue;
            }
            $pdo->exec($statement);
        }
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $i++;
                }
                continue;
            }

            if ($quote !== null) {
                $buffer .= $char;
                if (ord($char) === 92 && $quote !== '`' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($char === '#' || ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2])))) {
                $lineComment = true;
                if ($char === '-') $i++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') $statements[] = $statement;
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }

        $statement = trim($buffer);
        if ($statement !== '') $statements[] = $statement;
        return $statements;
    }

    public function down(\PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        $tables = [
            // IoT
            'iot_dead_letter', 'iot_ingest_log', 'iot_firmware_releases',
            'iot_commands', 'iot_alerts', 'iot_alert_rules', 'iot_events',
            'iot_telemetry_hourly', 'iot_latest_state', 'iot_telemetry',
            'iot_device_credentials', 'iot_devices', 'iot_device_types', 'iot_gateways',
            // Privacy / audit / misc
            'audit_logs', 'webhook_deliveries', 'webhooks', 'attachments',
            'data_requests', 'consents', 'settings', 'exchange_rates',
            // EPR / custody / county
            'county_levies', 'permits', 'epr_certificates', 'epr_reports',
            'producers', 'custody_records', 'recycler_sales',
            // Collectors / aggregation
            'buyback_transactions', 'material_stock', 'material_price_lists',
            'aggregation_centres', 'collector_scores', 'collector_earnings',
            'collector_assignments', 'collectors',
            // Rewards / community
            'redemptions', 'reward_catalogue', 'reward_points', 'reward_rules',
            'sorting_guide_items', 'faqs', 'announcements',
            // Notifications / comms
            'dumping_reports', 'ticket_replies', 'tickets',
            'keyword_aliases', 'ussd_menus', 'ussd_sessions',
            'sms_delivery_reports', 'sms_inbox', 'sms_outbox',
            'notification_queue', 'notifications', 'notification_templates',
            // Billing / payments
            'tax_invoice_queue', 'payout_items', 'payout_batches',
            'cash_handovers', 'unallocated_payments', 'momo_callbacks_log',
            'momo_requests', 'payments', 'wallet_ledger', 'wallets',
            'credit_notes', 'invoice_items', 'invoices', 'tax_rates',
            'exchange_rates',
            // Compliance / waste
            'incidents', 'compliance_documents', 'compliance_instances',
            'compliance_templates', 'hazard_manifests', 'waste_records',
            'disposal_facilities', 'waste_categories',
            // Vehicles / bins
            'driver_safety_records', 'fuel_logs', 'vehicle_maintenance',
            'bin_assignments', 'bins', 'drivers', 'vehicles',
            // Scheduling
            'pickup_requests', 'collection_tasks', 'schedules',
            'route_stops', 'routes', 'zones',
            // Plans / subscriptions
            'subscription_addons', 'plan_addons', 'contracts', 'subscriptions', 'service_plans',
            // Locations / customers
            'service_locations', 'unit_occupancies', 'property_units',
            'properties', 'estates', 'customers',
            // Geography
            'holidays_by_country', 'admin_areas', 'admin_area_levels', 'country_settings',
            // I18n
            'user_locale_preferences', 'translations_missing_log',
            'translation_glossary', 'translation_history', 'translations',
            'translation_strings', 'locales',
            // Auth / users
            'api_tokens', 'password_resets', 'login_attempts', 'sessions',
            'users', 'role_permissions', 'permissions', 'roles',
            // Tenancy
            'feature_flags', 'tenant_secrets', 'tenant_settings', 'tenants',
            // Meta
            'migrations',
        ];

        foreach ($tables as $table) {
            $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
};
