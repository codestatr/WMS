<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * ReportService — reusable query layer for all analytical reports.
 *
 * All money values returned as integers in minor currency units.
 * All date ranges are inclusive.
 * Designed to be called by both DashboardController and ReportController.
 */
class ReportService
{
    public function __construct(private Database $db) {}

    // ── Dashboard trend queries ───────────────────────────────────────────────

    /**
     * Daily revenue (payments received) for the last N days.
     * Returns [{date, amount_minor}] sorted ascending.
     */
    public function dailyRevenue(int $tenantId, int $days = 30): array
    {
        $rows = $this->db->select(
            "SELECT DATE(received_at) AS date, COALESCE(SUM(amount_minor),0) AS amount_minor
             FROM payments
             WHERE tenant_id=? AND status='completed'
               AND received_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(received_at)
             ORDER BY date ASC",
            [$tenantId, $days]
        );
        return $this->fillDateGaps($rows, $days, 'amount_minor', 0);
    }

    /**
     * Daily completed collection count for the last N days.
     */
    public function dailyCollections(int $tenantId, int $days = 30): array
    {
        $rows = $this->db->select(
            "SELECT DATE(collected_at) AS date, COUNT(*) AS count
             FROM collection_tasks
             WHERE tenant_id=? AND status='completed'
               AND collected_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(collected_at)
             ORDER BY date ASC",
            [$tenantId, $days]
        );
        return $this->fillDateGaps($rows, $days, 'count', 0);
    }

    /**
     * Recent cross-entity activity feed.
     * Returns mixed events: payments, completed tasks, new customers, tickets.
     */
    public function recentActivity(int $tenantId, int $limit = 15): array
    {
        $events = [];

        // Payments
        $payments = $this->db->select(
            "SELECT 'payment' AS type, p.id, p.amount_minor, p.received_at AS occurred_at,
                    c.name AS label, p.currency_code
             FROM payments p LEFT JOIN customers c ON c.id=p.customer_id
             WHERE p.tenant_id=? AND p.status='completed'
             ORDER BY p.received_at DESC LIMIT 5",
            [$tenantId]
        );
            foreach ($payments as $r) { $r['icon'] = 'payment'; $events[] = $r; }

        // Completed tasks
        $tasks = $this->db->select(
            "SELECT 'collection' AS type, ct.id, ct.collected_at AS occurred_at,
                    COALESCE(c.name, sl.plus_code, 'Customer') AS label, NULL AS amount_minor
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             WHERE ct.tenant_id=? AND ct.status='completed'
             ORDER BY ct.collected_at DESC LIMIT 5",
            [$tenantId]
        );
            foreach ($tasks as $r) { $r['icon'] = 'collection'; $events[] = $r; }

        // New customers (last 7 days)
        $customers = $this->db->select(
            "SELECT 'customer' AS type, id, created_at AS occurred_at, name AS label, NULL AS amount_minor
             FROM customers WHERE tenant_id=? AND deleted_at IS NULL
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY created_at DESC LIMIT 5",
            [$tenantId]
        );
            foreach ($customers as $r) { $r['icon'] = 'customer'; $events[] = $r; }

        // Open tickets
        $tickets = $this->db->select(
            "SELECT 'ticket' AS type, t.id, t.created_at AS occurred_at,
                    t.subject AS label, NULL AS amount_minor
             FROM tickets t WHERE t.tenant_id=? AND t.status='open'
             ORDER BY t.created_at DESC LIMIT 5",
            [$tenantId]
        );
            foreach ($tickets as $r) { $r['icon'] = 'ticket'; $events[] = $r; }

        // Sort combined by occurred_at desc, return top N
        usort($events, fn($a, $b) => strcmp((string)($b['occurred_at'] ?? ''), (string)($a['occurred_at'] ?? '')));
        return array_slice($events, 0, $limit);
    }

    // ── Revenue report ────────────────────────────────────────────────────────

    /**
     * Monthly revenue summary for a date range.
     * Returns [{month, invoiced_minor, collected_minor, outstanding_minor}]
     */
    public function revenueByMonth(int $tenantId, string $from, string $to): array
    {
        return $this->db->select(
            "SELECT
                DATE_FORMAT(p.received_at,'%Y-%m') AS month,
                COALESCE(SUM(p.amount_minor),0)    AS collected_minor
             FROM payments p
             WHERE p.tenant_id=? AND p.status='completed'
               AND DATE(p.received_at) BETWEEN ? AND ?
             GROUP BY DATE_FORMAT(p.received_at,'%Y-%m')
             ORDER BY month ASC",
            [$tenantId, $from, $to]
        );
    }

    /**
     * Revenue by customer (top N) for a date range.
     */
    public function revenueByCustomer(int $tenantId, string $from, string $to, int $limit = 20): array
    {
        return $this->db->select(
            "SELECT c.id, c.name, c.phone, c.type,
                    COALESCE(SUM(p.amount_minor),0) AS paid_minor,
                    COALESCE(SUM(i.total_minor - i.paid_minor),0) AS outstanding_minor
             FROM customers c
             LEFT JOIN payments p ON p.customer_id=c.id AND p.tenant_id=? AND p.status='completed'
                 AND DATE(p.received_at) BETWEEN ? AND ?
             LEFT JOIN invoices i ON i.customer_id=c.id AND i.tenant_id=?
                 AND i.status IN ('sent','partially_paid','overdue') AND i.deleted_at IS NULL
             WHERE c.tenant_id=? AND c.deleted_at IS NULL
             GROUP BY c.id, c.name, c.phone, c.type
             HAVING paid_minor > 0 OR outstanding_minor > 0
             ORDER BY paid_minor DESC LIMIT ?",
            [$tenantId, $from, $to, $tenantId, $tenantId, $limit]
        );
    }

    /**
     * Revenue by service plan for a date range.
     */
    public function revenueByPlan(int $tenantId, string $from, string $to): array
    {
        return $this->db->select(
            "SELECT sp.name AS plan_name, sp.billing_cycle,
                    COUNT(DISTINCT s.id) AS subscriber_count,
                    COALESCE(SUM(p.amount_minor),0) AS collected_minor
             FROM service_plans sp
             LEFT JOIN subscriptions s ON s.plan_id=sp.id AND s.tenant_id=?
             LEFT JOIN invoices i ON i.subscription_id=s.id AND i.tenant_id=?
             LEFT JOIN payments p ON p.invoice_id=i.id AND p.tenant_id=? AND p.status='completed'
                 AND DATE(p.received_at) BETWEEN ? AND ?
             WHERE sp.tenant_id=?
             GROUP BY sp.id, sp.name, sp.billing_cycle
             ORDER BY collected_minor DESC",
            [$tenantId, $tenantId, $tenantId, $from, $to, $tenantId]
        );
    }

    // ── Collection performance ────────────────────────────────────────────────

    /**
     * Collection completion rates by route for a date range.
     */
    public function collectionByRoute(int $tenantId, string $from, string $to): array
    {
        return $this->db->select(
            "SELECT r.id AS route_id, r.name AS route_name, z.name AS zone_name,
                    COUNT(ct.id)                        AS total_tasks,
                    SUM(ct.status='completed')          AS completed,
                    SUM(ct.status='missed')             AS missed,
                    SUM(ct.status='skipped')            AS skipped,
                    ROUND(100 * SUM(ct.status='completed') / NULLIF(COUNT(ct.id),0), 1) AS completion_rate
             FROM routes r
             LEFT JOIN zones z ON z.id = r.zone_id
             LEFT JOIN schedules s ON s.route_id=r.id AND s.tenant_id=?
                 AND s.scheduled_date BETWEEN ? AND ?
             LEFT JOIN collection_tasks ct ON ct.schedule_id=s.id AND ct.tenant_id=?
             WHERE r.tenant_id=?
             GROUP BY r.id, r.name, z.name
             ORDER BY completion_rate DESC, r.name ASC",
            [$tenantId, $from, $to, $tenantId, $tenantId]
        );
    }

    /**
     * Daily collection volume and completion rate for a date range.
     */
    public function dailyCollectionSummary(int $tenantId, string $from, string $to): array
    {
        $rows = $this->db->select(
            "SELECT s.scheduled_date AS date,
                    COUNT(ct.id)                       AS total,
                    SUM(ct.status='completed')         AS completed,
                    SUM(ct.status='missed')            AS missed
             FROM schedules s
             LEFT JOIN collection_tasks ct ON ct.schedule_id=s.id AND ct.tenant_id=?
             WHERE s.tenant_id=? AND s.scheduled_date BETWEEN ? AND ?
             GROUP BY s.scheduled_date
             ORDER BY s.scheduled_date ASC",
            [$tenantId, $tenantId, $from, $to]
        );
        return $rows;
    }

    // ── Customer aging ────────────────────────────────────────────────────────

    /**
     * Accounts-receivable aging report: current, 1-30, 31-60, 61-90, 90+ days.
     */
    public function customerAging(int $tenantId): array
    {
        return $this->db->select(
            "SELECT c.id, c.name, c.phone, c.type,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) <= 0   THEN i.total_minor-i.paid_minor ELSE 0 END),0) AS current_minor,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) BETWEEN 1  AND 30 THEN i.total_minor-i.paid_minor ELSE 0 END),0) AS days_1_30,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) BETWEEN 31 AND 60 THEN i.total_minor-i.paid_minor ELSE 0 END),0) AS days_31_60,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) BETWEEN 61 AND 90 THEN i.total_minor-i.paid_minor ELSE 0 END),0) AS days_61_90,
                    COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), i.due_date) > 90             THEN i.total_minor-i.paid_minor ELSE 0 END),0) AS days_90_plus,
                    COALESCE(SUM(i.total_minor - i.paid_minor),0) AS total_outstanding
             FROM customers c
             JOIN invoices i ON i.customer_id=c.id AND i.tenant_id=?
                 AND i.status IN ('sent','partially_paid','overdue') AND i.deleted_at IS NULL
             WHERE c.tenant_id=? AND c.deleted_at IS NULL
             GROUP BY c.id, c.name, c.phone, c.type
             HAVING total_outstanding > 0
             ORDER BY total_outstanding DESC",
            [$tenantId, $tenantId]
        );
    }

    // ── Waste tonnage ─────────────────────────────────────────────────────────

    /**
     * Waste collected by category for a date range.
     */
    public function wasteSummary(int $tenantId, string $from, string $to): array
    {
        return $this->db->select(
            "SELECT wc.name AS category, wc.color AS color_hex,
                    COUNT(wr.id)       AS record_count,
                    SUM(wr.weight_kg)  AS total_kg,
                    0 AS levy_minor
             FROM waste_records wr
             LEFT JOIN waste_categories wc ON wc.id=wr.waste_category_id
             WHERE wr.tenant_id=? AND DATE(wr.trip_date) BETWEEN ? AND ?
             GROUP BY wr.waste_category_id, wc.name, wc.color
             ORDER BY total_kg DESC",
            [$tenantId, $from, $to]
        );
    }

    /**
     * Monthly waste tonnage trend.
     */
    public function monthlyWaste(int $tenantId, string $from, string $to): array
    {
        return $this->db->select(
            "SELECT DATE_FORMAT(wr.trip_date,'%Y-%m') AS month,
                    SUM(wr.weight_kg) AS total_kg
             FROM waste_records wr
             WHERE wr.tenant_id=? AND DATE(wr.trip_date) BETWEEN ? AND ?
             GROUP BY DATE_FORMAT(wr.trip_date,'%Y-%m')
             ORDER BY month ASC",
            [$tenantId, $from, $to]
        );
    }

    // ── Subscription churn ────────────────────────────────────────────────────

    public function subscriptionSummary(int $tenantId): array
    {
        return $this->db->selectOne(
            "SELECT
                SUM(status='active')    AS active,
                SUM(status='paused')    AS paused,
                SUM(status='cancelled') AS cancelled,
                SUM(status='expired')   AS expired,
                COUNT(*)                AS total
             FROM subscriptions WHERE tenant_id=? AND deleted_at IS NULL",
            [$tenantId]
        ) ?? [];
    }

    // ── CSV helper ────────────────────────────────────────────────────────────

    /**
     * Convert a data array to CSV string.
     * @param  array<string>   $headers
     * @param  array<array>    $rows
     * @param  array<callable> $formatters  Key → callable($value)
     */
    public static function toCsv(array $headers, array $rows, array $formatters = []): string
    {
        $out = implode(',', array_map(fn($h) => '"' . str_replace('"','""',$h) . '"', $headers)) . "\n";

        foreach ($rows as $row) {
            $cells = [];
            foreach (array_keys($headers) as $i => $key) {
                // headers can be indexed or keyed
                $colKey = is_string($key) ? $key : array_keys($row)[$i] ?? $i;
                $val    = $row[$colKey] ?? '';
                if (isset($formatters[$colKey])) {
                    $val = ($formatters[$colKey])($val, $row);
                }
                $cells[] = '"' . str_replace('"','""',(string)$val) . '"';
            }
            $out .= implode(',', $cells) . "\n";
        }

        return $out;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Fill gaps in a daily date series so every day in the last N days has a row.
     */
    private function fillDateGaps(array $rows, int $days, string $valueKey, mixed $default): array
    {
        $indexed = [];
        foreach ($rows as $r) {
            $indexed[$r['date']] = $r;
        }

        $result = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $result[] = [
                'date'     => $date,
                $valueKey  => $indexed[$date][$valueKey] ?? $default,
            ];
        }
        return $result;
    }
}
