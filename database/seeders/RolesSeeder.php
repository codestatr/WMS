<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds global system roles (tenant_id = NULL, is_system = 1).
 * Per-tenant custom roles are created through the admin UI.
 */
class RolesSeeder extends BaseSeeder
{
    public function run(): void
    {
        // [slug, name, description]
        $roles = [
            ['platform_owner',     'Platform Owner',      'Manages all tenants; global access'],
            ['county_officer',     'County Officer',      'Regulatory view of licensed operators in their county'],
            ['super_admin',        'Super Admin',         'Full access within their tenant'],
            ['manager',            'Manager / Admin',     'Tenant operations manager'],
            ['dispatcher',         'Dispatcher',          'Assigns drivers and schedules routes'],
            ['driver',             'Driver / Collector',  'Executes collection tasks via PWA'],
            ['community_collector','Community Collector', 'Field collector; PWA and USSD access'],
            ['finance_officer',    'Finance Officer',     'Billing, invoices, payments'],
            ['hr_officer',         'HR Officer',          'Manages driver and collector personnel records'],
            ['receptionist',       'Receptionist',        'Handles customer records, pickup requests, and support tickets'],
            ['aggregation_clerk',  'Aggregation Centre Clerk', 'Buy-back and stock management'],
            ['translator',         'Translator',          'Translates UI strings'],
            ['language_reviewer',  'Language Reviewer',   'Reviews and approves translations'],
            ['iot_technician',     'IoT Technician',      'Manages IoT devices (active only when iot_enabled)'],
            ['customer',           'Customer',            'Household, business, or institution customer'],
        ];

        foreach ($roles as [$slug, $name, $desc]) {
            $this->upsert('roles', [
                'tenant_id'   => null,
                'name'        => $name,
                'slug'        => $slug,
                'description' => $desc,
                'is_system'   => 1,
            ], ['slug']);
        }

        $this->info('Seeded ' . count($roles) . ' system roles.');
    }
}
