<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\{BaseModel, Database};

/**
 * EprReportModel — epr_reports and epr_certificates tables.
 *
 * EPR reports capture a producer's annual/quarterly waste tonnage obligations
 * and actual collection/recycling achieved. Certificates are issued upon
 * compliance verification.
 *
 * [VERIFY] reporting period definitions and tonnage obligations
 * against local EPR legislation before use.
 */
class EprReportModel extends BaseModel
{
    protected static string $table = 'epr_reports';

    // ── Reports ───────────────────────────────────────────────────────────────

    public static function paginateForTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'er.tenant_id=?';
        $bindings = [$tenantId];
        if (!empty($filters['producer_id'])) { $where .= ' AND er.producer_id=?'; $bindings[] = (int)$filters['producer_id']; }
        if (!empty($filters['status']))      { $where .= ' AND er.status=?';      $bindings[] = $filters['status']; }
        if (!empty($filters['year']))        { $where .= ' AND YEAR(er.period_start)=?'; $bindings[] = (int)$filters['year']; }

        $total  = (int)static::db()->scalar("SELECT COUNT(*) FROM epr_reports er WHERE {$where}", $bindings);
        $offset = ($page-1)*$perPage;
        $rows   = static::db()->select(
                "SELECT er.*, YEAR(er.period_start) AS reporting_year,
                    CASE WHEN MONTH(er.period_start)=1 AND MONTH(er.period_end)=12 THEN 'annual' ELSE DATE_FORMAT(er.period_start,'%b %Y') END AS reporting_period,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.obligation_tonnes')) AS DECIMAL(15,3)) AS obligation_tonnes,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.collected_tonnes')) AS DECIMAL(15,3)) AS collected_tonnes,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.recycled_tonnes')) AS DECIMAL(15,3)) AS recycled_tonnes,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.recovered_tonnes')) AS DECIMAL(15,3)) AS recovered_tonnes,
                    p.name AS producer_name,
                    p.tax_id AS registration_number
             FROM epr_reports er LEFT JOIN producers p ON p.id=er.producer_id
                 WHERE {$where} ORDER BY er.period_start DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage,$offset])
        );
        return ['data'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    public static function findById(int $id, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT er.*, p.name AS producer_name, p.tax_id AS registration_number, p.contact_email,
                    YEAR(er.period_start) AS reporting_year,
                    CASE WHEN MONTH(er.period_start)=1 AND MONTH(er.period_end)=12 THEN 'annual' ELSE DATE_FORMAT(er.period_start,'%b %Y') END AS reporting_period,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.obligation_tonnes')) AS DECIMAL(15,3)) AS obligation_tonnes,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.collected_tonnes')) AS DECIMAL(15,3)) AS collected_tonnes,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.recycled_tonnes')) AS DECIMAL(15,3)) AS recycled_tonnes,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(er.totals_json,'$.material_totals.recovered_tonnes')) AS DECIMAL(15,3)) AS recovered_tonnes,
                    NULL AS verification_notes
             FROM epr_reports er LEFT JOIN producers p ON p.id=er.producer_id
             WHERE er.id=? AND er.tenant_id=? LIMIT 1",
            [$id,$tenantId]
        );
    }

    public static function createForTenant(int $tenantId, array $data): int
    {
        $year = (int)($data['reporting_year'] ?? date('Y'));
        $period = strtoupper((string)($data['reporting_period'] ?? 'annual'));
        $quarter = ['Q1'=>1,'Q2'=>2,'Q3'=>3,'Q4'=>4][$period] ?? 0;
        $periodStart = $data['period_start'] ?? sprintf('%d-%02d-01', $year, $quarter ? (($quarter - 1) * 3 + 1) : 1);
        $periodEnd   = $data['period_end'] ?? ($quarter
            ? date('Y-m-t', strtotime(sprintf('%d-%02d-01', $year, $quarter * 3)))
            : sprintf('%d-12-31', $year));

        return static::db()->insert(
            "INSERT INTO epr_reports
                (tenant_id, producer_id, period_start, period_end, totals_json, chain_ids, status, notes, created_at, updated_at)
             VALUES (?,?,?,?,?, ?, 'draft', ?, NOW(), NOW())",
            [
                $tenantId,
                (int)$data['producer_id'],
                $periodStart,
                $periodEnd,
                json_encode(['material_totals' => $data['totals_json'] ?? [
                    'obligation_tonnes' => (float)($data['obligation_tonnes'] ?? 0),
                    'collected_tonnes' => (float)($data['collected_tonnes'] ?? 0),
                    'recycled_tonnes' => (float)($data['recycled_tonnes'] ?? 0),
                    'recovered_tonnes' => (float)($data['recovered_tonnes'] ?? 0),
                    'categories' => array_values(array_filter(array_map('trim', explode(',', (string)($data['waste_categories'] ?? ''))))),
                ]], JSON_UNESCAPED_UNICODE),
                is_array($data['chain_ids'] ?? null) ? json_encode($data['chain_ids']) : ($data['chain_ids'] ?? null),
                $data['notes'] ?? null,
            ]
        );
    }

    public static function submit(int $id, int $tenantId): void
    {
        static::db()->statement(
            "UPDATE epr_reports SET status='submitted', submitted_at=NOW(), updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='draft'",
            [$id,$tenantId]
        );
    }

    public static function verify(int $id, int $tenantId, int $userId, bool $compliant, string $notes = ''): void
    {
        $status = $compliant ? 'accepted' : 'rejected';
        static::db()->statement(
            "UPDATE epr_reports SET status=?, notes=COALESCE(CONCAT_WS('\n', notes, ?), ?), updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$status, $notes, $notes, $id, $tenantId]
        );
    }

    // ── Certificates ──────────────────────────────────────────────────────────

    public static function issueCertificate(int $reportId, int $tenantId, int $issuedByUserId): int
    {
        $report = static::findById($reportId, $tenantId);
        if (!$report || !in_array($report['status'], ['accepted', 'compliant'], true)) {
            throw new \RuntimeException('Report must be marked accepted before issuing a certificate.');
        }

        $verifyCode = bin2hex(random_bytes(16));

        return static::db()->insert(
            "INSERT INTO epr_certificates
                (tenant_id, report_id, verify_code, pdf_path, issued_at, issued_by)
             VALUES (?,?,?,?,NOW(),?)",
            [
                $tenantId,
                $reportId,
                $verifyCode,
                null,
                $issuedByUserId,
            ]
        );
    }

    public static function certificates(int $tenantId, int $producerId): array
    {
        return static::db()->select(
            "SELECT ec.*, YEAR(er.period_start) AS reporting_year,
                    CASE WHEN MONTH(er.period_start)=1 AND MONTH(er.period_end)=12 THEN 'annual' ELSE DATE_FORMAT(er.period_start,'%b %Y') END AS reporting_period
             FROM epr_certificates ec LEFT JOIN epr_reports er ON er.id=ec.report_id
             WHERE ec.tenant_id=? AND er.producer_id=?
             ORDER BY ec.issued_at DESC",
            [$tenantId, $producerId]
        );
    }

    // ── Stats ─────────────────────────────────────────────────────────────────

    public static function summarizeStatuses(array $rows): array
    {
        $summary = [
            'total_reports' => 0,
            'compliant' => 0,
            'non_compliant' => 0,
            'pending_review' => 0,
            'draft' => 0,
            'total_obligation' => 0,
            'total_collected' => 0,
            'total_recycled' => 0,
        ];

        foreach ($rows as $row) {
            $status = (string)($row['status'] ?? '');
            $summary['total_reports']++;

            if ($status === 'compliant' || $status === 'accepted') {
                $summary['compliant']++;
            } elseif ($status === 'non_compliant' || $status === 'rejected') {
                $summary['non_compliant']++;
            } elseif ($status === 'submitted') {
                $summary['pending_review']++;
            } elseif ($status === 'draft') {
                $summary['draft']++;
            }
        }

        return $summary;
    }

    public static function complianceSummary(int $tenantId, int $year): array
    {
        $rows = static::db()->select(
            "SELECT status, totals_json
             FROM epr_reports WHERE tenant_id=? AND YEAR(period_start)=?",
            [$tenantId, $year]
        );

        $summary = self::summarizeStatuses($rows);
        foreach ($rows as $row) {
            $payload = json_decode((string)($row['totals_json'] ?? ''), true);
            $totals = is_array($payload['material_totals'] ?? null) ? $payload['material_totals'] : [];
            $summary['total_obligation'] += (float)($totals['obligation_tonnes'] ?? 0);
            $summary['total_collected'] += (float)($totals['collected_tonnes'] ?? 0);
            $summary['total_recycled'] += (float)($totals['recycled_tonnes'] ?? 0);
        }

        return $summary;
    }

    protected static function db(): Database { return Database::getInstance(); }
}
