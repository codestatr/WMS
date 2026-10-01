<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\CollectorModel;

/**
 * CollectorScoringService — computes weekly/monthly performance scores.
 *
 * Score criteria (0–100, weighted to produce overall_score 0–100):
 *   completion (50%) — completed tasks / assigned tasks
 *   quality (30%) — average completed-task sorting rating (good=100, fair=70, poor=0)
 *   problem reports (20%) — 100 minus the proportion of assignments with a problem
 * Unrated quality is excluded and the remaining criteria are proportionally weighted.
 * A collector with no assignments in the period receives 0, not a perfect score.
 *
 * Scores are stored in collector_scores with a period_start/period_end.
 * The method is idempotent — re-running the same period overwrites the row.
 *
 * Call computeForTenant() from a daily cron (Phase 14).
 */
class CollectorScoringService
{
    // Score weights (must sum to 100)
    private const W_COMPLETION = 50;
    private const W_QUALITY    = 30;
    private const W_PROBLEMS   = 20;

    public function __construct(private Database $db) {}

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Compute and store scores for ALL active collectors in a tenant
     * for the specified period (defaults to the previous calendar month).
     */
    public function computeForTenant(
        int     $tenantId,
        ?string $periodStart = null,
        ?string $periodEnd   = null
    ): void {
        [$periodStart, $periodEnd] = $this->resolvePeriod($periodStart, $periodEnd);

        $collectors = $this->db->select(
            "SELECT id FROM collectors WHERE tenant_id=? AND status='active' AND deleted_at IS NULL",
            [$tenantId]
        );

        foreach ($collectors as $c) {
            try {
                $this->computeForCollector($c['id'], $tenantId, $periodStart, $periodEnd);
            } catch (\Throwable $e) {
                // Continue on individual failure; caller can check logs
            }
        }
    }

    /**
     * Compute and store score for a single collector.
     *
     * @return array  The computed score row
     */
    public function computeForCollector(
        int     $collectorId,
        int     $tenantId,
        ?string $periodStart = null,
        ?string $periodEnd   = null
    ): array {
        [$periodStart, $periodEnd] = $this->resolvePeriod($periodStart, $periodEnd);

        $metrics = $this->gatherMetrics($collectorId, $tenantId, $periodStart, $periodEnd);

        $assigned = $metrics['tasks_assigned'];
        $completionScore = $assigned > 0
            ? ($metrics['tasks_completed'] / $assigned) * 100
            : 0;
        $problemFreeScore = $assigned > 0
            ? max(0, 100 - ($metrics['tasks_rejected'] / $assigned) * 100)
            : 0;
        $qualityScore = $metrics['sorting_quality_avg'] !== null
            ? max(0, min(100, $metrics['sorting_quality_avg']))
            : null;

        // Do not penalize a collector when sorting quality has not been rated.
        $weightedTotal = ($completionScore * self::W_COMPLETION)
            + ($problemFreeScore * self::W_PROBLEMS);
        $availableWeight = self::W_COMPLETION + self::W_PROBLEMS;
        if ($qualityScore !== null) {
            $weightedTotal += $qualityScore * self::W_QUALITY;
            $availableWeight += self::W_QUALITY;
        }
        $overallScore = $assigned > 0
            ? (int) round($weightedTotal / $availableWeight)
            : 0;

        $data = [
            'period_start'      => $periodStart,
            'period_end'        => $periodEnd,
            'tasks_assigned'    => $metrics['tasks_assigned'],
            'tasks_completed'   => $metrics['tasks_completed'],
            'tasks_missed'      => $metrics['tasks_missed'],
            'tasks_rejected'    => $metrics['tasks_rejected'],
            'sorting_quality_avg' => $metrics['sorting_quality_avg'],
            'quality_score'     => $qualityScore,
            'overall_score'     => $overallScore,
        ];

        CollectorModel::upsertScore($collectorId, $tenantId, $data);

        return $data;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function gatherMetrics(
        int    $collectorId,
        int    $tenantId,
        string $periodStart,
        string $periodEnd
    ): array {
        $row = $this->db->selectOne(
            "SELECT
                COUNT(DISTINCT ca.collection_task_id) AS tasks_assigned,
                COUNT(DISTINCT CASE WHEN ct.status = 'completed' THEN ct.id END) AS tasks_completed,
                COUNT(DISTINCT CASE WHEN ct.status = 'missed' THEN ct.id END) AS tasks_missed,
                COUNT(DISTINCT CASE WHEN ct.status = 'skipped' THEN ct.id END) AS tasks_skipped,
                /* Problem reports are counted against assignments in this score period. */
                COUNT(DISTINCT CASE WHEN ct.status = 'problem' THEN ct.id END) AS tasks_rejected,
                AVG(CASE WHEN ct.status = 'completed' THEN CASE ct.sorting_quality
                    WHEN 'good' THEN 100 WHEN 'fair' THEN 70 WHEN 'poor' THEN 0 ELSE NULL END
                    ELSE NULL END) AS sorting_quality_avg
             FROM collector_assignments ca
             JOIN collection_tasks ct ON ct.id = ca.collection_task_id
             WHERE ca.collector_id = ?
               AND ca.tenant_id   = ?
               AND ca.status <> 'cancelled'
               AND DATE(ca.assigned_at) BETWEEN ? AND ?",
            [$collectorId, $tenantId, $periodStart, $periodEnd]
        );

        return [
            'tasks_assigned'  => (int) ($row['tasks_assigned']  ?? 0),
            'tasks_completed' => (int) ($row['tasks_completed'] ?? 0),
            'tasks_missed'    => (int) ($row['tasks_missed']    ?? 0),
            'tasks_skipped'   => (int) ($row['tasks_skipped']   ?? 0),
            'tasks_rejected'  => (int) ($row['tasks_rejected']  ?? 0),
            'sorting_quality_avg' => isset($row['sorting_quality_avg'])
                ? (float) $row['sorting_quality_avg'] : null,
        ];
    }

    private function resolvePeriod(?string $start, ?string $end): array
    {
        if ($start && $end) return [$start, $end];

        // Default: previous calendar month
        $firstOfThisMonth = date('Y-m-01');
        $lastMonth        = date('Y-m-d', strtotime($firstOfThisMonth . ' -1 day'));
        $firstOfLastMonth = date('Y-m-01', strtotime($lastMonth));

        return [$firstOfLastMonth, $lastMonth];
    }
}
