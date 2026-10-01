<?php

declare(strict_types=1);

namespace Database\Seeders;

class LocalesSeeder extends BaseSeeder
{
    public function run(): void
    {
        $locales = [
            // Tier 1 — complete UI, SMS, USSD, PDFs, emails
            ['en', 'English',     'English',       'Latn', 'ltr', 1, 'nplurals=2; plural=(n!=1);', null],
            ['sw', 'Swahili',     'Kiswahili',     'Latn', 'ltr', 1, 'nplurals=2; plural=(n!=1);', null],

            // Tier 2 — complete UI + SMS; USSD where supported
            ['fr', 'French',      'Français',      'Latn', 'ltr', 2, 'nplurals=2; plural=(n>1);',  null],
            ['rw', 'Kinyarwanda', 'Ikinyarwanda',  'Latn', 'ltr', 2, 'nplurals=2; plural=(n!=1);', null],
            ['lg', 'Luganda',     'Luganda',       'Latn', 'ltr', 2, 'nplurals=2; plural=(n!=1);', null],
            ['am', 'Amharic',     'አማርኛ',          'Ethi', 'ltr', 2, 'nplurals=2; plural=(n!=1);', 'NotoSansEthiopic'],

            // Tier 3 — skeleton / community packs
            ['ar', 'Arabic',      'العربية',        'Arab', 'rtl', 3, 'nplurals=6; plural=(n==0?0:n==1?1:n==2?2:n%100>=3&&n%100<=10?3:n%100>=11?4:5);', null],
            ['om', 'Oromo',       'Afaan Oromoo',   'Latn', 'ltr', 3, 'nplurals=2; plural=(n!=1);', null],
            ['ti', 'Tigrinya',    'ትግርኛ',           'Ethi', 'ltr', 3, 'nplurals=2; plural=(n!=1);', 'NotoSansEthiopic'],
            ['so', 'Somali',      'Soomaali',       'Latn', 'ltr', 3, 'nplurals=2; plural=(n!=1);', null],
            ['rn', 'Kirundi',     'Ikirundi',       'Latn', 'ltr', 3, 'nplurals=2; plural=(n!=1);', null],
        ];

        foreach ($locales as [$code, $nameEn, $nameNative, $script, $dir, $tier, $plural, $font]) {
            $this->upsert('locales', [
                'code'         => $code,
                'name_en'      => $nameEn,
                'name_native'  => $nameNative,
                'script'       => $script,
                'direction'    => $dir,
                'tier'         => $tier,
                'plural_forms' => $plural,
                'font_override' => $font,
                'enabled'      => 1,
            ], ['code']);
        }

        $this->info('Seeded ' . count($locales) . ' locales.');
    }
}
