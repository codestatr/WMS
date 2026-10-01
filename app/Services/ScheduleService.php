<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\{RouteModel, ScheduleModel};

/**
 * ScheduleService — rolling 30-day schedule generation with holiday reschedule rules.
 *
 * Logic:
 *  1. For each active route, determine the collection frequency from its
 *     active subscriptions (most common frequency wins; default weekly).
 *  2. Generate dates for the next $days days starting from $from.
 *  3. For dates that fall on a public holiday, apply the tenant's reschedule rule:
 *     - 'next_day'   — move to next working day
 *     - 'skip'       — skip collection (no reschedule)
 *     - 'same_day'   — keep on the holiday (no change)
 *  4. Skip dates where a schedule row already exists (idempotent).
 *  5. For each new schedule, create collection_tasks for every route stop.
 */
class ScheduleService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Generate rolling schedules for all active routes of a tenant.
     *
     * @param int    $tenantId
     * @param string $from     Start date (Y-m-d); defaults to today
     * @param int    $days     Window in days; defaults to 30
     * @return array{created: int, skipped: int}
     */
    public function generateForTenant(int $tenantId, string $from = '', int $days = 30): array
    {
        $from     = $from ?: date('Y-m-d');
        $holidays = $this->loadHolidays($tenantId);
        $rule     = $this->getRescheduleRule($tenantId);

        $routes  = $this->db->select(
            "SELECT r.*, z.id AS zone_id FROM routes r
             JOIN zones z ON z.id = r.zone_id
             WHERE r.tenant_id = ? AND r.is_active = 1 AND r.deleted_at IS NULL",
            [$tenantId]
        );

        $created = 0;
        $skipped = 0;

        foreach ($routes as $route) {
            $frequency = $this->routeFrequency($route);
            $dates     = $this->generateDates($from, $days, $frequency);

            foreach ($dates as $date) {
                $finalDate = $this->applyHolidayRule($date, $holidays, $rule);

                if ($finalDate === null) {
                    $skipped++;
                    continue; // 'skip' rule
                }

                if (ScheduleModel::existsForRoute((int) $route['id'], $tenantId, $finalDate)) {
                    $skipped++;
                    continue;
                }

                $scheduleId = $this->db->insert(
                    "INSERT INTO schedules
                        (tenant_id, route_id, scheduled_date, vehicle_id, driver_id,
                         status, is_holiday_reschedule, generated_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, 'scheduled', ?, 'cron', NOW(), NOW())",
                    [
                        $tenantId,
                        $route['id'],
                        $finalDate,
                        $route['vehicle_id'],
                        $route['driver_id'],
                        ($finalDate !== $date) ? 1 : 0,
                    ]
                );

                $this->createTasksForSchedule($tenantId, $scheduleId, (int) $route['id'],
                    $route['vehicle_id'], $route['driver_id'], $finalDate);

                $created++;
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Generate schedules for a single route on demand.
     */
    public function generateForRoute(int $tenantId, int $routeId, string $from = '', int $days = 30): array
    {
        $from     = $from ?: date('Y-m-d');
        $holidays = $this->loadHolidays($tenantId);
        $rule     = $this->getRescheduleRule($tenantId);

        $route = $this->db->selectOne(
            "SELECT * FROM routes WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL LIMIT 1",
            [$routeId, $tenantId]
        );

        if (!$route) {
            return ['created' => 0, 'skipped' => 0, 'error' => 'Route not found'];
        }

        $frequency = $this->routeFrequency($route);
        $dates     = $this->generateDates($from, $days, $frequency);
        $created   = 0;
        $skipped   = 0;

        foreach ($dates as $date) {
            $finalDate = $this->applyHolidayRule($date, $holidays, $rule);

            if ($finalDate === null || ScheduleModel::existsForRoute($routeId, $tenantId, $finalDate)) {
                $skipped++;
                continue;
            }

            $scheduleId = $this->db->insert(
                "INSERT INTO schedules
                    (tenant_id, route_id, scheduled_date, vehicle_id, driver_id,
                     status, is_holiday_reschedule, generated_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'scheduled', ?, 'cron', NOW(), NOW())",
                [$tenantId, $routeId, $finalDate, $route['vehicle_id'], $route['driver_id'],
                 ($finalDate !== $date) ? 1 : 0]
            );

            $this->createTasksForSchedule($tenantId, $scheduleId, $routeId,
                $route['vehicle_id'], $route['driver_id'], $finalDate);

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Generate candidate dates for a given frequency within a window.
     *
     * @return string[]  Y-m-d strings
     */
    private function generateDates(string $from, int $days, string $frequency): array
    {
        $dates  = [];
        $cursor = new \DateTime($from);
        $end    = (new \DateTime($from))->modify("+{$days} days");

        $interval = match ($frequency) {
            'daily'     => new \DateInterval('P1D'),
            'biweekly'  => new \DateInterval('P2W'),
            'monthly'   => new \DateInterval('P1M'),
            default     => new \DateInterval('P1W'),   // weekly
        };

        while ($cursor <= $end) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor->add($interval);
        }

        return $dates;
    }

    /**
     * Determine collection frequency from the route's subscriptions.
     * Falls back to 'weekly'.
     */
    private function routeFrequency(array $route): string
    {
        // Look at subscriptions linked via service_locations on this route's stops
        $freq = $this->db->scalar(
            "SELECT sp.frequency
             FROM subscriptions sub
             JOIN service_plans sp ON sp.id = sub.plan_id
             JOIN route_stops rs ON rs.service_location_id = sub.service_location_id
             WHERE rs.route_id = ? AND sub.status = 'active'
             GROUP BY sp.frequency ORDER BY COUNT(*) DESC LIMIT 1",
            [$route['id']]
        );

        return $freq ?: 'weekly';
    }

    /**
     * Load public holidays for the tenant's country as a Set of Y-m-d strings.
     * Also includes repeating annual holidays for the relevant year.
     *
     * @return array<string, true>
     */
    private function loadHolidays(int $tenantId): array
    {
        $country = $this->db->scalar(
            "SELECT country FROM tenants WHERE id = ? LIMIT 1", [$tenantId]
        );

        $rows = $this->db->select(
            "SELECT month, day, year FROM holidays_by_country WHERE country = ?",
            [$country ?? 'KE']
        );

        $set   = [];
        $thisY = (int) date('Y');

        foreach ($rows as $h) {
            foreach ([$thisY, $thisY + 1] as $year) {
                if ($h['year'] !== null && (int) $h['year'] !== $year) continue;
                $set[sprintf('%04d-%02d-%02d', $year, $h['month'], $h['day'])] = true;
            }
        }

        return $set;
    }

    /**
     * @param array<string,true> $holidays
     * @return string|null  Rescheduled date, original date if not a holiday, or null to skip.
     */
    private function applyHolidayRule(string $date, array $holidays, string $rule): ?string
    {
        if (!isset($holidays[$date])) {
            return $date;
        }

        return match ($rule) {
            'skip'      => null,
            'same_day'  => $date,
            default     => $this->nextWorkingDay($date, $holidays),  // 'next_day'
        };
    }

    private function nextWorkingDay(string $date, array $holidays): string
    {
        $d = new \DateTime($date);
        do {
            $d->modify('+1 day');
            $next = $d->format('Y-m-d');
            $dayOfWeek = (int) $d->format('N'); // 7=Sunday
        } while (isset($holidays[$next]) || $dayOfWeek === 7);

        return $next;
    }

    private function getRescheduleRule(int $tenantId): string
    {
        $val = $this->db->scalar(
            "SELECT `value` FROM tenant_settings WHERE tenant_id = ? AND `key` = 'holiday_reschedule_rule' LIMIT 1",
            [$tenantId]
        );
        return $val ?: 'next_day';
    }

    /**
     * Create a collection_task row for every stop on this route's schedule.
     */
    private function createTasksForSchedule(
        int  $tenantId,
        int  $scheduleId,
        int  $routeId,
        ?int $vehicleId,
        ?int $driverId,
        string $scheduledDate
    ): void {
        $stops = $this->db->select(
            "SELECT rs.service_location_id FROM route_stops rs
             WHERE rs.route_id = ? ORDER BY rs.sort_order ASC",
            [$routeId]
        );

        foreach ($stops as $stop) {
            $taskId = $this->db->insert(
                "INSERT INTO collection_tasks
                    (tenant_id, schedule_id, route_stop_id, service_location_id,
                     vehicle_id, driver_id, status, source, created_at, updated_at)
                 VALUES (?, ?, NULL, ?, ?, ?, 'pending', 'manual', NOW(), NOW())",
                [$tenantId, $scheduleId, $stop['service_location_id'], $vehicleId, $driverId]
            );
            PickupUpdateNotifier::queueTaskReminder($tenantId, $taskId, $scheduledDate);
        }
    }
}
