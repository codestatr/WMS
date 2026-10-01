<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds global waste categories (tenant_id = NULL).
 * Colours and icons stored here; per-tenant overrides via the admin UI.
 *
 * Default palette is colour-blind-safe and always paired with an icon in the UI.
 */
class WasteCategoriesSeeder extends BaseSeeder
{
    public function run(): void
    {
        // [slug, name, parent_slug, color, icon, is_hazardous, emission_factor_kgco2e_per_tonne, sort]
        $categories = [
            // ── Top-level streams ──────────────────────────────────────────
            ['general',    'General Waste',      null,        '#6B7280', 'trash',        0, 0.587,    1],
            ['recyclable', 'Recyclable Waste',   null,        '#0284C7', 'recycle',      0, -1.320,   2],
            ['organic',    'Organic / Food',     null,        '#15803D', 'leaf',         0, -0.245,   3],
            ['hazardous',  'Hazardous Waste',    null,        '#B91C1C', 'warning',      1, 1.200,    4],
            ['e-waste',    'E-Waste',            null,        '#7C3AED', 'cpu',          1, 2.100,    5],
            ['medical',    'Medical Waste',      null,        '#F59E0B', 'medical',      1, 1.500,    6],
            ['construction','Construction Debris',null,       '#78716C', 'building',     0, 0.100,    7],

            // ── Recyclable sub-categories ─────────────────────────────────
            ['plastic-pet',  'PET Plastic',       'recyclable', '#0284C7', 'bottle',    0, -1.560,  21],
            ['plastic-hdpe', 'HDPE Plastic',      'recyclable', '#0369A1', 'container', 0, -1.780,  22],
            ['plastic-ldpe', 'LDPE / Film',       'recyclable', '#0EA5E9', 'bag',       0, -1.340,  23],
            ['plastic-pp',   'PP Plastic',        'recyclable', '#38BDF8', 'cup',       0, -1.410,  24],
            ['paper',        'Paper / Cardboard', 'recyclable', '#A78BFA', 'newspaper', 0, -0.850,  25],
            ['glass',        'Glass',             'recyclable', '#34D399', 'wine-glass', 0, -0.310, 26],
            ['metal-cans',   'Metal / Cans',      'recyclable', '#F59E0B', 'cylinder',  0, -2.500,  27],

            // ── Organic sub-categories ────────────────────────────────────
            ['food-waste',   'Food Waste',        'organic',    '#16A34A', 'food',       0, -0.190,  31],
            ['garden-waste', 'Garden Waste',      'organic',    '#22C55E', 'tree',       0, -0.130,  32],

            // ── Hazardous sub-categories ──────────────────────────────────
            ['chemicals',    'Chemicals / Solvents','hazardous','#DC2626', 'flask',      1, 2.500,  41],
            ['batteries',    'Batteries',         'hazardous',  '#EF4444', 'battery',    1, 1.800,  42],
            ['oil-grease',   'Oil / Grease',      'hazardous',  '#B91C1C', 'droplet',    1, 2.100,  43],

            // ── E-waste sub-categories ────────────────────────────────────
            ['phones',       'Mobile Phones',     'e-waste',    '#7C3AED', 'phone',      1, 2.300,  51],
            ['computers',    'Computers / Laptops','e-waste',   '#6D28D9', 'laptop',     1, 2.100,  52],
            ['appliances',   'Large Appliances',  'e-waste',    '#5B21B6', 'tv',         1, 1.900,  53],
        ];

        // Build slug → id map for parent lookups
        $slugToId = [];

        foreach ($categories as [$slug, $name, $parentSlug, $color, $icon, $isHaz, $factor, $sort]) {
            $parentId = $parentSlug ? ($slugToId[$parentSlug] ?? null) : null;

            $exists = $this->db->selectOne(
                "SELECT id FROM waste_categories WHERE slug = ? AND tenant_id IS NULL LIMIT 1",
                [$slug]
            );

            if ($exists) {
                $slugToId[$slug] = (int) $exists['id'];
                continue;
            }

            $id = $this->db->insert(
                "INSERT INTO waste_categories
                    (tenant_id, name, slug, parent_id, color, icon, emission_factor, is_hazardous, sort_order, is_active)
                 VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
                [$name, $slug, $parentId, $color, $icon, $factor, $isHaz ? 1 : 0, $sort]
            );

            $slugToId[$slug] = $id;
        }

        $this->info('Seeded ' . count($categories) . ' waste categories.');
    }
}
