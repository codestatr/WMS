<?php

declare(strict_types=1);

namespace Database\Seeders;

class AdminAreaLevelsSeeder extends BaseSeeder
{
    public function run(): void
    {
        $levels = [
            // Kenya — [VERIFY] against Constitution / County Governments Act
            ['KE', 1, 'area.county',      'County'],
            ['KE', 2, 'area.constituency', 'Constituency'],
            ['KE', 3, 'area.ward',        'Ward'],
            ['KE', 4, 'area.village',     'Village / Estate'],

            // Uganda — [VERIFY] against Local Governments Act
            ['UG', 1, 'area.district',   'District'],
            ['UG', 2, 'area.county',     'County'],
            ['UG', 3, 'area.sub_county', 'Sub-County'],
            ['UG', 4, 'area.parish',     'Parish'],
            ['UG', 5, 'area.village',    'Village'],

            // Tanzania — [VERIFY] against Regional Admin Act
            ['TZ', 1, 'area.region',   'Region'],
            ['TZ', 2, 'area.district', 'District'],
            ['TZ', 3, 'area.ward',     'Ward'],
            ['TZ', 4, 'area.street',   'Street / Mtaa'],

            // Rwanda — [VERIFY] against Organic Law on Administrative Entities
            ['RW', 1, 'area.province', 'Province'],
            ['RW', 2, 'area.district', 'District'],
            ['RW', 3, 'area.sector',   'Sector'],
            ['RW', 4, 'area.cell',     'Cell'],
            ['RW', 5, 'area.village',  'Village'],

            // Ethiopia — [VERIFY] against administrative structure legislation
            ['ET', 1, 'area.region',  'Region'],
            ['ET', 2, 'area.zone',    'Zone'],
            ['ET', 3, 'area.woreda',  'Woreda'],
            ['ET', 4, 'area.kebele',  'Kebele'],

            // Skeletons
            ['BI', 1, 'area.province', 'Province'],
            ['BI', 2, 'area.commune',  'Commune'],
            ['BI', 3, 'area.colline',  'Colline'],

            ['SO', 1, 'area.region',   'Region'],
            ['SO', 2, 'area.district', 'District'],

            ['SS', 1, 'area.state',  'State'],
            ['SS', 2, 'area.county', 'County'],
            ['SS', 3, 'area.payam',  'Payam'],
            ['SS', 4, 'area.boma',   'Boma'],
        ];

        foreach ($levels as [$country, $level, $labelKey, $labelEn]) {
            $this->upsert('admin_area_levels', [
                'country'   => $country,
                'level'     => $level,
                'label_key' => $labelKey,
                'label_en'  => $labelEn,
            ], ['country', 'level']);
            if ($country === 'KE' && $level === 2) {
                $this->db->statement(
                    "UPDATE admin_area_levels SET label_key=?, label_en=? WHERE country='KE' AND level=2",
                    [$labelKey, $labelEn]
                );
            }
        }

        $this->info('Seeded ' . count($levels) . ' admin area levels.');
    }
}
