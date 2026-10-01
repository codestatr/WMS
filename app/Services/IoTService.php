<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Logger};

/**
 * IoTService — telemetry processing, state management, alert evaluation.
 *
 * Telemetry flow per reading:
 *   1. Validate + normalise fields
 *   2. INSERT into iot_telemetry (raw time-series)
 *   3. UPSERT iot_latest_state (current device state for dashboard)
 *   4. Evaluate active alert rules → INSERT iot_alerts where triggered
 *   5. Hourly roll-up is handled by a separate cron call (rollupHourly)
 *
 * Supported telemetry field names (extensible — stored as JSON):
 *   fill_level_pct   — bin fill level 0–100
 *   weight_kg        — waste weight
 *   temperature_c    — ambient temperature
 *   battery_pct      — device battery
 *   door_open        — 1/0
 *   gps_lat / gps_lng
 *   rssi             — signal strength
 *   error_code       — device error string
 *
 * [VERIFY] field names match actual hardware firmware conventions.
 */
class IoTService
{
    public const KNOWN_FIELDS = [
        'fill_level_pct', 'weight_kg', 'temperature_c', 'humidity_pct',
        'battery_pct', 'door_open', 'gps_lat', 'gps_lng',
        'rssi', 'error_code', 'event_type',
    ];

    public function __construct(
        private Database $db,
        private ?Logger  $logger = null
    ) {
        $this->logger ??= Logger::getInstance();
    }

    // ── Ingest a single reading ───────────────────────────────────────────────

    /**
     * Process one telemetry reading from a device.
     * @return array{ts: string, alert_count: int}
     */
    public function ingestReading(array $device, array $payload): array
    {
        $tenantId = (int)$device['tenant_id'];
        $deviceId = (int)$device['id'];

        // Normalise timestamp
        $ts = $this->resolveTimestamp($payload);

        // Extract known scalar fields
        $fields = [];
        foreach (self::KNOWN_FIELDS as $field) {
            if (isset($payload[$field])) {
                $fields[$field] = $payload[$field];
            }
        }

        // Store raw telemetry row
        $this->db->insert(
            "INSERT INTO iot_telemetry
                (tenant_id, device_id, ts, payload, fill_level_pct, weight_kg,
                 temperature_c, battery_pct, door_open, gps_lat, gps_lng, rssi, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())",
            [
                $tenantId, $deviceId, $ts,
                json_encode($payload, JSON_UNESCAPED_UNICODE),
                isset($fields['fill_level_pct']) ? (float)$fields['fill_level_pct'] : null,
                isset($fields['weight_kg'])       ? (float)$fields['weight_kg']      : null,
                isset($fields['temperature_c'])   ? (float)$fields['temperature_c']  : null,
                isset($fields['battery_pct'])     ? (float)$fields['battery_pct']    : null,
                isset($fields['door_open'])       ? (int)$fields['door_open']        : null,
                isset($fields['gps_lat'])         ? (float)$fields['gps_lat']        : null,
                isset($fields['gps_lng'])         ? (float)$fields['gps_lng']        : null,
                isset($fields['rssi'])            ? (int)$fields['rssi']             : null,
            ]
        );

        // Upsert latest state
        $this->upsertLatestState($tenantId, $deviceId, $ts, $fields);

        // Evaluate alert rules
        $alertCount = $this->evaluateAlerts($tenantId, $deviceId, $fields, $device);

        return ['ts' => $ts, 'alert_count' => $alertCount];
    }

    // ── Latest state ──────────────────────────────────────────────────────────

    private function upsertLatestState(
        int    $tenantId,
        int    $deviceId,
        string $ts,
        array  $fields
    ): void {
        $this->db->statement(
            "INSERT INTO iot_latest_state
                (tenant_id, device_id, last_ts, fill_level_pct, weight_kg,
                 temperature_c, battery_pct, door_open, gps_lat, gps_lng, rssi, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE
                last_ts         = IF(VALUES(last_ts) > last_ts, VALUES(last_ts), last_ts),
                fill_level_pct  = COALESCE(VALUES(fill_level_pct), fill_level_pct),
                weight_kg       = COALESCE(VALUES(weight_kg), weight_kg),
                temperature_c   = COALESCE(VALUES(temperature_c), temperature_c),
                battery_pct     = COALESCE(VALUES(battery_pct), battery_pct),
                door_open       = COALESCE(VALUES(door_open), door_open),
                gps_lat         = COALESCE(VALUES(gps_lat), gps_lat),
                gps_lng         = COALESCE(VALUES(gps_lng), gps_lng),
                rssi            = COALESCE(VALUES(rssi), rssi),
                updated_at      = NOW()",
            [
                $tenantId, $deviceId, $ts,
                $fields['fill_level_pct'] ?? null,
                $fields['weight_kg']      ?? null,
                $fields['temperature_c']  ?? null,
                $fields['battery_pct']    ?? null,
                $fields['door_open']      ?? null,
                $fields['gps_lat']        ?? null,
                $fields['gps_lng']        ?? null,
                $fields['rssi']           ?? null,
            ]
        );
    }

    // ── Alert evaluation ──────────────────────────────────────────────────────

    /**
     * Evaluate active alert rules and insert iot_alerts for any triggered.
     * Returns count of new alerts fired.
     */
    private function evaluateAlerts(
        int   $tenantId,
        int   $deviceId,
        array $fields,
        array $device
    ): int {
        $rules = $this->db->select(
            "SELECT * FROM iot_alert_rules
             WHERE (tenant_id=? OR tenant_id IS NULL)
               AND (device_id=? OR device_id IS NULL)
               AND is_active=1
             ORDER BY device_id DESC, id ASC",
            [$tenantId, $deviceId]
        );

        $fired = 0;

        foreach ($rules as $rule) {
            $metric    = $rule['metric_field'];
            $operator  = $rule['condition_operator'];  // '>', '<', '>=', '<=', '==', '!='
            $threshold = (float)$rule['threshold_value'];

            if (!isset($fields[$metric])) continue;

            $value = (float)$fields[$metric];
            $triggered = match ($operator) {
                '>'  => $value >  $threshold,
                '>=' => $value >= $threshold,
                '<'  => $value <  $threshold,
                '<=' => $value <= $threshold,
                '==' => abs($value - $threshold) < 0.001,
                '!=' => abs($value - $threshold) >= 0.001,
                default => false,
            };

            if (!$triggered) continue;

            // Cooldown: don't re-fire within cooldown_minutes
            if ($rule['cooldown_minutes'] > 0) {
                $lastAlert = $this->db->scalar(
                    "SELECT id FROM iot_alerts
                     WHERE tenant_id=? AND device_id=? AND rule_id=? AND status!='resolved'
                       AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
                     LIMIT 1",
                    [$tenantId, $deviceId, $rule['id'], (int)$rule['cooldown_minutes']]
                );
                if ($lastAlert) continue;
            }

            // Fire alert
            $this->db->insert(
                "INSERT INTO iot_alerts
                    (tenant_id, device_id, rule_id, metric_field, triggered_value,
                     threshold_value, severity, message, status, created_at)
                 VALUES (?,?,?,?,?,?,?,?,'open',NOW())",
                [
                    $tenantId, $deviceId, $rule['id'],
                    $metric, $value, $threshold,
                    $rule['severity'] ?? 'warning',
                    sprintf(
                        "%s: %s %s %s (device: %s)",
                        $rule['name'] ?? 'Alert',
                        $metric, $operator, $threshold,
                        $device['device_uid'] ?? $deviceId
                    ),
                ]
            );

            // Queue notification if configured
            if (!empty($rule['notify_email'])) {
                $this->db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                     VALUES (?,?,?,'en',?,?,'pending','iot_alert',?,NOW(),NOW())",
                    [
                        $tenantId, 'email', $rule['notify_email'],
                        'IoT Alert: ' . ($rule['name'] ?? $metric),
                        "Device {$device['device_uid']}: {$metric} is {$value} (threshold: {$threshold})",
                        $deviceId,
                    ]
                );
            }

            $fired++;
        }

        return $fired;
    }

    // ── Hourly roll-up ────────────────────────────────────────────────────────

    /**
     * Aggregate raw telemetry into iot_telemetry_hourly.
     * Call from cron every hour per tenant.
     *
     * @return int  Rows inserted/updated
     */
    public function rollupHourly(int $tenantId, ?string $hour = null): int
    {
        // Default: the previous complete hour
        $hour ??= date('Y-m-d H:00:00', strtotime('-1 hour'));

        $hourEnd = date('Y-m-d H:59:59', strtotime($hour));

        $aggregates = $this->db->select(
            "SELECT device_id,
                    DATE_FORMAT(ts, '%Y-%m-%d %H:00:00') AS hour,
                    AVG(fill_level_pct)  AS avg_fill,
                    MAX(fill_level_pct)  AS max_fill,
                    AVG(temperature_c)   AS avg_temp,
                    AVG(battery_pct)     AS avg_battery,
                    COUNT(*)             AS reading_count
             FROM iot_telemetry
             WHERE tenant_id=? AND ts BETWEEN ? AND ?
             GROUP BY device_id, DATE_FORMAT(ts, '%Y-%m-%d %H:00:00')",
            [$tenantId, $hour, $hourEnd]
        );

        $upserted = 0;
        foreach ($aggregates as $agg) {
            $this->db->statement(
                "INSERT INTO iot_telemetry_hourly
                    (tenant_id, device_id, hour, avg_fill_level_pct, max_fill_level_pct,
                     avg_temperature_c, avg_battery_pct, reading_count, created_at)
                 VALUES (?,?,?,?,?,?,?,?,NOW())
                 ON DUPLICATE KEY UPDATE
                    avg_fill_level_pct  = VALUES(avg_fill_level_pct),
                    max_fill_level_pct  = VALUES(max_fill_level_pct),
                    avg_temperature_c   = VALUES(avg_temperature_c),
                    avg_battery_pct     = VALUES(avg_battery_pct),
                    reading_count       = VALUES(reading_count)",
                [
                    $tenantId, $agg['device_id'], $agg['hour'],
                    $agg['avg_fill'], $agg['max_fill'],
                    $agg['avg_temp'], $agg['avg_battery'],
                    $agg['reading_count'],
                ]
            );
            $upserted++;
        }

        return $upserted;
    }

    // ── Dead-letter handling ──────────────────────────────────────────────────

    public function deadLetter(array $device, array $payload, string $error): void
    {
        $this->db->insert(
            "INSERT INTO iot_dead_letter
                (tenant_id, device_id, raw_payload, error_message, created_at)
             VALUES (?,?,?,?,NOW())",
            [
                $device['tenant_id'],
                $device['id'],
                json_encode($payload, JSON_UNESCAPED_UNICODE),
                mb_substr($error, 0, 1000),
            ]
        );

        $this->logger->warning('IoT dead-letter', [
            'device_id' => $device['id'],
            'error'     => $error,
        ]);
    }

    public function retryDeadLetter(int $deadLetterId, int $tenantId): bool
    {
        $row = $this->db->selectOne(
            "SELECT dl.*, d.id AS dev_id, d.device_uid, d.tenant_id
             FROM iot_dead_letter dl
             JOIN iot_devices d ON d.id = dl.device_id
             WHERE dl.id=? AND dl.tenant_id=? LIMIT 1",
            [$deadLetterId, $tenantId]
        );

        if (!$row) return false;

        $device  = ['id' => $row['dev_id'], 'tenant_id' => $row['tenant_id'],
                    'device_uid' => $row['device_uid']];
        $payload = json_decode($row['raw_payload'], true) ?? [];

        try {
            $this->ingestReading($device, $payload);
            $this->db->statement(
                "DELETE FROM iot_dead_letter WHERE id=?", [$deadLetterId]
            );
            return true;
        } catch (\Throwable $e) {
            $this->db->statement(
                "UPDATE iot_dead_letter SET retry_count=retry_count+1, last_retry_at=NOW(),
                 error_message=? WHERE id=?",
                [mb_substr($e->getMessage(), 0, 1000), $deadLetterId]
            );
            return false;
        }
    }

    // ── Admin helpers ─────────────────────────────────────────────────────────

    public function latestState(int $tenantId, int $deviceId): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM iot_latest_state WHERE tenant_id=? AND device_id=? LIMIT 1",
            [$tenantId, $deviceId]
        );
    }

    public function recentTelemetry(int $tenantId, int $deviceId, int $limit = 48): array
    {
        return $this->db->select(
            "SELECT ts, fill_level_pct, weight_kg, temperature_c, battery_pct
             FROM iot_telemetry
             WHERE tenant_id=? AND device_id=?
             ORDER BY ts DESC LIMIT ?",
            [$tenantId, $deviceId, $limit]
        );
    }

    public function hourlyTrend(int $tenantId, int $deviceId, int $hours = 24): array
    {
        return $this->db->select(
            "SELECT hour, avg_fill_level_pct, max_fill_level_pct, avg_temperature_c, reading_count
             FROM iot_telemetry_hourly
             WHERE tenant_id=? AND device_id=?
               AND hour >= DATE_SUB(NOW(), INTERVAL ? HOUR)
             ORDER BY hour ASC",
            [$tenantId, $deviceId, $hours]
        );
    }

    // ── Timestamp normalisation ───────────────────────────────────────────────

    private function resolveTimestamp(array $payload): string
    {
        // Accept: 'ts', 'timestamp', 'time', Unix epoch integer
        foreach (['ts', 'timestamp', 'time'] as $key) {
            if (isset($payload[$key])) {
                $v = $payload[$key];
                if (is_numeric($v)) {
                    // Unix epoch — seconds or milliseconds
                    $epoch = (int)$v > 1e10 ? (int)$v / 1000 : (int)$v;
                    return date('Y-m-d H:i:s', (int)$epoch);
                }
                return date('Y-m-d H:i:s', strtotime((string)$v) ?: time());
            }
        }
        return date('Y-m-d H:i:s');
    }
}
