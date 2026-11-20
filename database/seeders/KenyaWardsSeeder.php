<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds Kenya electoral constituencies and wards below the seeded counties.
 * Source: CitizenGuide.KE ward export (compiled from public IEBC materials).
 * The export is a reference dataset; confirm against current IEBC gazette records
 * before relying on it for legal or electoral decisions.
 */
class KenyaWardsSeeder extends BaseSeeder
{
    private const COUNTY_ALIASES = [
        'Nairobi' => 'Nairobi City',
        'Murang’a' => "Murang'a",
        'Trans-Nzoia' => 'Trans Nzoia',
        'Taita–Taveta' => 'Taita-Taveta',
    ];

    public function run(): void
    {
        $file = __DIR__ . '/data/kenya_wards.json';
        $wards = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $areas = [];
        $insertedConstituencies = 0;
        $insertedWards = 0;
        $updatedWards = 0;

        foreach ($wards as $row) {
            $countyName = self::COUNTY_ALIASES[$row['county']] ?? $row['county'];
            if (!isset($areas[$countyName])) {
                $county = $this->db->selectOne(
                    "SELECT id FROM admin_areas WHERE country='KE' AND level=1 AND name=? AND tenant_id IS NULL LIMIT 1",
                    [$countyName]
                );
                if (!$county) {
                    throw new \RuntimeException("Kenya county not found: {$countyName}. Run KenyaCountiesSeeder first.");
                }
                $areas[$countyName] = ['county' => (int) $county['id'], 'constituencies' => []];
            }

            $countyId = $areas[$countyName]['county'];
            $constituencyName = $row['constituency'];
            if (!isset($areas[$countyName]['constituencies'][$constituencyName])) {
                $constituency = $this->db->selectOne(
                    "SELECT id FROM admin_areas WHERE country='KE' AND level=2 AND parent_id=? AND name=? LIMIT 1",
                    [$countyId, $constituencyName]
                );
                if (!$constituency) {
                    $id = $this->db->insert(
                        "INSERT INTO admin_areas (tenant_id,country,parent_id,level,name,code) VALUES (NULL,'KE',?,2,?,NULL)",
                        [$countyId, $constituencyName]
                    );
                    $constituency = ['id' => $id];
                    $insertedConstituencies++;
                }
                $areas[$countyName]['constituencies'][$constituencyName] = (int) $constituency['id'];
            }

            $constituencyId = $areas[$countyName]['constituencies'][$constituencyName];
            $existingWard = $this->db->selectOne(
                "SELECT id,parent_id,name FROM admin_areas WHERE country='KE' AND level=3 AND code=? AND tenant_id IS NULL LIMIT 1",
                [$row['code']]
            );
            if (!$existingWard) {
                $this->db->insert(
                    "INSERT INTO admin_areas (tenant_id,country,parent_id,level,name,code) VALUES (NULL,'KE',?,3,?,?)",
                    [$constituencyId, $row['name'], $row['code']]
                );
                $insertedWards++;
            } elseif ((int)$existingWard['parent_id'] !== $constituencyId || $existingWard['name'] !== $row['name']) {
                $this->db->statement(
                    "UPDATE admin_areas SET parent_id=?,name=? WHERE id=?",
                    [$constituencyId, $row['name'], $existingWard['id']]
                );
                $updatedWards++;
            }
        }

        $this->info("Added {$insertedConstituencies} constituencies and {$insertedWards} wards; corrected {$updatedWards} ward links (" . count($wards) . ' source records).');
    }
}
