<?php

declare(strict_types=1);

/** Add baseline Kenya environmental compliance types for the compliance register. */
return new class {
    public function up(\PDO $pdo): void
    {
        $templates = [
            [
                'nema-waste-transport-licence',
                'NEMA Waste Transport Licence',
                'NEMA Waste Management',
                365,
                'NEMA licence to transport waste; issued per vehicle and valid for one year.',
            ],
            [
                'nema-waste-storage-processing-licence',
                'NEMA Waste Storage and Processing Facility Licence',
                'NEMA Waste Management',
                365,
                'Confirm the applicable licence and validity period with NEMA for this facility.',
            ],
            [
                'nema-waste-treatment-disposal-licence',
                'NEMA Waste Treatment and Disposal Site Licence',
                'NEMA Waste Management',
                365,
                'Confirm the applicable licence and validity period with NEMA for this site.',
            ],
            [
                'nema-effluent-discharge-licence',
                'NEMA Effluent Discharge Licence',
                'NEMA Water Quality',
                365,
                'Applies where the operation discharges effluent; confirm scope and renewal with NEMA.',
            ],
            [
                'nema-environmental-impact-assessment-licence',
                'NEMA Environmental Impact Assessment Licence',
                'NEMA Environmental Assessment',
                365,
                'Applies to projects requiring environmental assessment; confirm applicability with NEMA.',
            ],
            [
                'nema-waste-export-permit',
                'NEMA Waste Export Permit',
                'NEMA Waste Management',
                365,
                'Applies only when exporting waste; confirm permit scope and validity with NEMA.',
            ],
        ];

        $exists = $pdo->prepare(
            'SELECT id FROM compliance_templates WHERE tenant_id IS NULL AND country = ? AND slug = ? LIMIT 1'
        );
        $insert = $pdo->prepare(
            'INSERT INTO compliance_templates
                (tenant_id, country, name, slug, category, renewal_days, is_active, verify_note)
             VALUES (NULL, ?, ?, ?, ?, ?, 1, ?)'
        );

        foreach ($templates as [$slug, $name, $category, $renewalDays, $verifyNote]) {
            $exists->execute(['KE', $slug]);
            if ($exists->fetchColumn()) {
                continue;
            }

            $insert->execute(['KE', $name, $slug, $category, $renewalDays, $verifyNote]);
        }
    }

    public function down(\PDO $pdo): void
    {
        // Retain templates because compliance records may reference them.
    }
};
