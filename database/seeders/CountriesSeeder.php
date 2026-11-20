<?php

declare(strict_types=1);

namespace Database\Seeders;

class CountriesSeeder extends BaseSeeder
{
    public function run(): void
    {
        $countries = [
            ['KE', 'Kenya',       'KES', 'en', 'Africa/Nairobi',      'config/countries/KE.php', 0],
            ['UG', 'Uganda',      'UGX', 'en', 'Africa/Kampala',      'config/countries/UG.php', 1],
            ['TZ', 'Tanzania',    'TZS', 'sw', 'Africa/Dar_es_Salaam','config/countries/TZ.php', 1],
            ['RW', 'Rwanda',      'RWF', 'rw', 'Africa/Kigali',       'config/countries/RW.php', 0],
            ['ET', 'Ethiopia',    'ETB', 'am', 'Africa/Addis_Ababa',  'config/countries/ET.php', 0],
            ['BI', 'Burundi',     'BIF', 'fr', 'Africa/Bujumbura',    'config/countries/BI.php', 1],
            ['SO', 'Somalia',     'SOS', 'so', 'Africa/Mogadishu',    'config/countries/SO.php', 1],
            ['SS', 'South Sudan', 'SSP', 'en', 'Africa/Juba',         'config/countries/SS.php', 1],
        ];

        foreach ($countries as [$iso2, $name, $currency, $locale, $tz, $config, $skeleton]) {
            $this->upsert('country_settings', [
                'iso2'           => $iso2,
                'name'           => $name,
                'currency_code'  => $currency,
                'default_locale' => $locale,
                'timezone'       => $tz,
                'config_path'    => $config,
                'is_skeleton'    => $skeleton,
            ], ['iso2']);
        }

        // Seed holidays from country packs
        $this->seedHolidays();

        $this->info('Seeded ' . count($countries) . ' countries.');
    }

    private function seedHolidays(): void
    {
        $configPath = dirname(__DIR__, 2) . '/config/countries';
        $count = 0;

        foreach (glob($configPath . '/*.php') as $file) {
            $pack = require $file;
            $iso2 = $pack['iso2'] ?? null;
            if (!$iso2 || empty($pack['holidays'])) continue;

            foreach ($pack['holidays'] as $h) {
                $translations = [];
                // Build translations from all name_* keys
                foreach ($h as $key => $val) {
                    if (str_starts_with($key, 'name_') && $key !== 'name_en') {
                        $translations[substr($key, 5)] = $val;
                    }
                }

                $this->upsert('holidays_by_country', [
                    'country'     => $iso2,
                    'year'        => null,
                    'month'       => (int) $h['month'],
                    'day'         => (int) $h['day'],
                    'name_en'     => $h['name_en'],
                    'translations'=> !empty($translations) ? json_encode($translations) : null,
                    'is_moveable' => 0,
                ], ['country', 'month', 'day']);
                $count++;
            }
        }

        $this->info("Seeded {$count} public holidays.");
    }
}
