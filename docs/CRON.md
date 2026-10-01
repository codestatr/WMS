# Background Jobs (Cron) Reference

The WMS cron runner (`bin/cron.php`) dispatches all background work.
Each job uses a frequency lock in the `settings` table to prevent double-execution.

---

## Setup

### CLI (recommended for VPS/dedicated)

```bash
# Add to www-data's crontab
crontab -u www-data -e

# Run all jobs every minute (frequency locks prevent redundant runs)
* * * * * php /var/www/wms/bin/cron.php all >> /var/log/wms-cron.log 2>&1
```

### HTTP endpoint (shared hosting)

```
GET /cron.php?secret=YOUR_CRON_SECRET&job=all
```

Set `CRON_SECRET` in `.env`. Trigger via cPanel cron, UptimeRobot, or similar.

### Admin UI (manual trigger)

Navigate to **Settings → System → Cron Status** for a status dashboard and manual job trigger.

---

## Job Reference

| Job | Default interval | What it does |
|---|---|---|
| `notifications` | every 1 min | Flushes `notification_queue` — sends pending SMS, email, in-app messages |
| `webhooks` | every 1 min | Delivers pending `webhook_deliveries` with exponential backoff |
| `invoices` | every 60 min | Auto-generates subscription invoices where `next_billing <= today` |
| `dunning` | every 60 min | Queues overdue reminder SMS/email on configured dunning days |
| `schedules` | every 6 hours | Generates collection schedules for the next 7 days |
| `scoring` | every 24 hours | Computes collector performance scores (previous calendar month) |
| `iot_rollup` | every 60 min | Aggregates `iot_telemetry` → `iot_telemetry_hourly` for previous hour |
| `tax_invoices` | every 5 min | Submits pending `tax_invoice_queue` rows to KRA eTIMS; polls for status |
| `permit_alerts` | every 12 hours | Queues admin email when a permit expires within its `reminder_days` |
| `cleanup` | every 12 hours | Purges expired sessions, used OTPs, stale cron locks, audit logs > 2 years |

---

## Running a Specific Job

```bash
php bin/cron.php notifications
php bin/cron.php webhooks
php bin/cron.php tax_invoices
```

---

## Frequency Lock Mechanics

When a job runs, it writes:
```sql
INSERT INTO settings (key, value, updated_at)
VALUES ('cron_lock_{job}', NOW(), NOW())
ON DUPLICATE KEY UPDATE value=NOW(), updated_at=NOW();
```

On the next invocation, if `updated_at < now - interval_minutes`, the lock is refreshed and the job runs. Otherwise it is skipped silently.

To force a re-run immediately (e.g. after a fix):
```sql
DELETE FROM settings WHERE key = 'cron_lock_invoices';
```

---

## Notification Queue (`notifications` job)

The dispatcher resolves messages from `notification_queue` rows:

1. **Lock** the row (`status = 'processing'`)
2. **Opt-out check** — skip if MSISDN is in opted-out state
3. **Resolve template** — match `subject` slug against `notification_templates` for the locale; fall back to `en`
4. **Interpolate** `:param` placeholders with the JSON `body` data
5. **Send** via channel adapter (SMS, `mail()`, or in-app `notifications` table insert)
6. **Mark** `sent` or `failed`; exponential retry: 5 min → 30 min → 120 min (max 3 attempts)

---

## Tax Invoice Queue (`tax_invoices` job)

Each run:
1. Picks up to 20 `pending`/`failed` rows from `tax_invoice_queue` where `next_retry_at <= NOW()`
2. Calls `KraTimsAdapter::submit()` with the resolved invoice payload
3. On success: sets `status = 'submitted'`, writes `provider_ref` and `qr_code_data` back to `invoices`
4. On failure: sets `status = 'failed'`, increments `retry_count`, schedules next retry (5 → 30 → 120 min)
5. Also polls previously `submitted` rows for `accepted`/`rejected` confirmation

> [VERIFY] KRA eTIMS credentials in Settings → Integrations before enabling production submissions.

---

## Adding a New Job

1. Add an entry to `CronRunner::JOBS`:
   ```php
   'my_job' => ['Description of job', 60], // interval in minutes
   ```

2. Add a matching `case` in `CronRunner::runJob()`:
   ```php
   'my_job' => $this->runMyJob(),
   ```

3. Implement `private function runMyJob(): void { … }`

4. Run manually to verify:
   ```bash
   php bin/cron.php my_job
   ```

---

## Log Monitoring

```bash
# Live log tail
tail -f /var/log/wms-cron.log

# Last 50 lines
tail -50 /var/log/wms-cron.log

# Grep for errors
grep -i error /var/log/wms-cron.log
```

Format: `[2026-09-21 08:00:01] [info] Starting job: notifications — Flush notification queue`
