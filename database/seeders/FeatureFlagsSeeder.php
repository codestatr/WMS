<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds global default feature flags (tenant_id = NULL).
 * Individual tenants override via the admin UI.
 */
class FeatureFlagsSeeder extends BaseSeeder
{
    public function run(): void
    {
        $flags = [
            // IoT is DISABLED by default; enabled per-tenant by Super Admin only
            ['iot_enabled',      0],
            ['webpush_enabled',  0],
            ['whatsapp_enabled', 0],
            ['simple_mode',      1],  // low-literacy mode available
            ['low_data_mode',    1],  // low-data toggle available
            ['rewards_enabled',  1],
            ['epr_enabled',      1],
            ['county_mode',      0],
        ];

        foreach ($flags as [$flag, $enabled]) {
            $this->upsert('feature_flags', [
                'tenant_id' => null,
                'flag'      => $flag,
                'enabled'   => $enabled,
            ], ['flag']);
        }

        $this->info('Seeded ' . count($flags) . ' global feature flags.');
    }
}
