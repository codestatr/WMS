<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\Sms\{AfricasTalkingSmsAdapter, GenericHttpSmsAdapter};
use App\Core\{Database, Logger};

/**
 * NotificationDispatcher — process notification_queue rows.
 *
 * Queue row: channel (sms|email|in_app|push|whatsapp), recipient, locale,
 *            subject (template slug), body (JSON params OR pre-rendered text)
 *
 * Processing:
 *   1. Lock row (status = 'processing')
 *   2. Resolve template if subject is a slug, otherwise body IS the message
 *   3. Interpolate :params in template body
 *   4. Dispatch via channel adapter
 *   5. Mark sent/failed; increment attempts on failure
 *
 * Retry: max 3 attempts with back-off 5m / 30m / 2h.
 * Opt-out: skip SMS if MSISDN has opted out.
 */
class NotificationDispatcher
{
    private const MAX_RETRIES    = 3;
    private const BACKOFF_MINS   = [5, 30, 120];

    public function __construct(
        private Database $db,
        private int      $tenantId,
        private ?Logger  $logger = null
    ) {
        $this->logger ??= Logger::getInstance();
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Process up to $batchSize pending notifications for this tenant.
     *
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function processQueue(int $batchSize = 50): array
    {
        $rows = $this->db->select(
            "SELECT * FROM notification_queue
             WHERE tenant_id=? AND status IN ('pending','failed')
               AND attempts < ?
               AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
             ORDER BY created_at ASC LIMIT ?",
            [$this->tenantId, self::MAX_RETRIES, $batchSize]
        );

        $sent    = 0;
        $failed  = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            // Lock
            $this->db->statement(
                "UPDATE notification_queue SET status='processing', updated_at=NOW() WHERE id=?",
                [$row['id']]
            );

            // Opt-out check for SMS
            if ($row['channel'] === 'sms') {
                $optedOut = $this->db->scalar(
                    "SELECT COUNT(*) FROM sms_outbox
                     WHERE tenant_id=? AND msisdn=? AND status='opted_out' LIMIT 1",
                    [$this->tenantId, $row['recipient']]
                );
                if ((int)$optedOut > 0) {
                    $this->db->statement(
                        "UPDATE notification_queue SET status='skipped', updated_at=NOW() WHERE id=?",
                        [$row['id']]
                    );
                    $skipped++;
                    continue;
                }
            }

            // Resolve message
            [$subject, $body] = $this->resolveMessage($row);

            if (!$body) {
                $this->markFailed((int)$row['id'], (int)$row['attempts'], 'Empty message body');
                $failed++;
                continue;
            }

            // Send
            $ok    = false;
            $error = null;

            try {
                $ok = match ($row['channel']) {
                    'sms'    => $this->sendSms($row['recipient'], $body),
                    'email'  => $this->sendEmail($row['recipient'], $subject, $body),
                    'in_app' => $this->sendInApp($row, $body),
                    default  => true, // push/whatsapp: log only for now
                };
            } catch (\Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 500);
                $ok    = false;
            }

            if ($ok) {
                $this->db->statement(
                    "UPDATE notification_queue SET status='sent', sent_at=NOW(), updated_at=NOW() WHERE id=?",
                    [$row['id']]
                );
                $sent++;
            } else {
                $this->markFailed((int)$row['id'], (int)$row['attempts'], $error ?? 'Send failed');
                $failed++;
            }
        }

        return compact('sent', 'failed', 'skipped');
    }

    // ── Message resolution ────────────────────────────────────────────────────

    private function resolveMessage(array $row): array
    {
        $slugOrText = (string)($row['subject'] ?? '');
        $bodyRaw    = (string)($row['body'] ?? '');
        $locale     = $row['locale'] ?? 'en';

        // If body looks like JSON params, it's a template slug + params
        $params = [];
        if ($bodyRaw && str_starts_with($bodyRaw, '{')) {
            $params = json_decode($bodyRaw, true) ?? [];
        }

        // Try to load a notification template
        if ($slugOrText && !empty($params)) {
            $tpl = $this->db->selectOne(
                "SELECT subject, body FROM notification_templates
                 WHERE (tenant_id=? OR tenant_id IS NULL)
                   AND slug=? AND channel=? AND locale_code=?
                   AND status='approved'
                 ORDER BY tenant_id DESC LIMIT 1",
                [$this->tenantId, $slugOrText, $row['channel'], $locale]
            );

            // Fallback to 'en' if locale not found
            if (!$tpl && $locale !== 'en') {
                $tpl = $this->db->selectOne(
                    "SELECT subject, body FROM notification_templates
                     WHERE (tenant_id=? OR tenant_id IS NULL)
                       AND slug=? AND channel=? AND locale_code='en'
                       AND status='approved'
                     ORDER BY tenant_id DESC LIMIT 1",
                    [$this->tenantId, $slugOrText, $row['channel']]
                );
            }

            if ($tpl) {
                $subject = $this->interpolate((string)($tpl['subject'] ?? ''), $params);
                $body    = $this->interpolate((string)($tpl['body']    ?? ''), $params);
                return [$subject, $body];
            }
        }

        // Body is the literal message (pre-rendered from USSD/SMS keyword router etc.)
        return [$slugOrText, $bodyRaw ?: $slugOrText];
    }

    private function interpolate(string $template, array $params): string
    {
        // Replace :key with value
        foreach ($params as $key => $value) {
            $template = str_replace(':' . $key, (string)$value, $template);
        }
        return $template;
    }

    // ── Channel adapters ──────────────────────────────────────────────────────

    private function sendSms(string $msisdn, string $body): bool
    {
        $adapter  = $this->resolveSmsAdapter();
        $senderId = $this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='sms_sender_id' LIMIT 1",
            [$this->tenantId]
        ) ?? null;

        $result = $adapter->send($msisdn, $body, $senderId ? (string)$senderId : null);

        // Log to sms_outbox
        $encoding = SmsEncodingService::detect($body);
        $segments = SmsEncodingService::segmentCount($body);
        $costMinor = (int)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='sms_cost_per_segment_minor' LIMIT 1",
            [$this->tenantId]
        ) ?? 0);

        $this->db->insert(
            "INSERT INTO sms_outbox
                (tenant_id, msisdn, body, encoding, segment_count, cost_minor,
                 provider, provider_ref, status, sent_at, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW(),NOW())",
            [
                $this->tenantId, $msisdn,
                mb_substr($body, 0, 1600),
                $encoding, $segments,
                $costMinor * $segments,
                $adapter->providerSlug(),
                $result['provider_ref'] ?? null,
                $result['success'] ? 'sent' : 'failed',
            ]
        );

        return boolish($result['success'] ?? false, false);
    }

    private function sendEmail(string $recipient, string $subject, string $body): bool
    {
        // Basic PHP mail() — production should use an SMTP library
        // [VERIFY] SMTP config in Settings → Integrations
        $fromEmail = (string)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='smtp_from_email' LIMIT 1",
            [$this->tenantId]
        ) ?? 'noreply@example.com');

        $fromName = (string)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='smtp_from_name' LIMIT 1",
            [$this->tenantId]
        ) ?? 'WMS');

        $headers  = "From: {$fromName} <{$fromEmail}>\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $headers .= "X-Mailer: WMS/1.0\r\n";

        // In CLI/cron context use mail(); in HTTP context could use queued SMTP
        return @mail($recipient, $subject, $body, $headers);
    }

    private function sendInApp(array $row, string $body): bool
    {
        // For in-app, we write to `notifications` table (the bell feed)
        // Recipient is a user_id (not an MSISDN)
        $userId = (int)$row['recipient'];
        if (!$userId) return true; // Skip if no user linked

        $this->db->insert(
            "INSERT INTO notifications
                (tenant_id, user_id, type, title, body, is_read, reference_type, reference_id, created_at)
             VALUES (?,?,?,?,?,0,?,?,NOW())",
            [
                $this->tenantId, $userId,
                $row['reference_type'] ?? 'notification',
                mb_substr($row['subject'] ?? '', 0, 200),
                mb_substr($body, 0, 2000),
                $row['reference_type'] ?? null,
                $row['reference_id']   ?? null,
            ]
        );

        return true;
    }

    // ── Retry / failure ───────────────────────────────────────────────────────

    private function markFailed(int $id, int $retryCount, string $error): void
    {
        $backoff   = self::BACKOFF_MINS[$retryCount] ?? 120;
        $nextRetry = date('Y-m-d H:i:s', time() + $backoff * 60);
        $isFinal   = $retryCount >= self::MAX_RETRIES - 1;

        $this->db->statement(
            "UPDATE notification_queue
             SET status=?, attempts=attempts+1, next_attempt_at=?,
                 error=?, updated_at=NOW()
             WHERE id=?",
            [$isFinal ? 'failed' : 'pending', $nextRetry,
             mb_substr($error, 0, 500), $id]
        );
    }

    // ── Adapter resolution ────────────────────────────────────────────────────

    private function resolveSmsAdapter(): \App\Adapters\Sms\SmsProviderInterface
    {
        $provider = (string)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='sms_provider' LIMIT 1",
            [$this->tenantId]
        ) ?? 'africas_talking');

        $apiKey   = (string)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='sms_api_key' LIMIT 1",
            [$this->tenantId]
        ) ?? '');
        $username = (string)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='sms_username' LIMIT 1",
            [$this->tenantId]
        ) ?? 'sandbox');
        $isProd   = $this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='sms_env' LIMIT 1",
            [$this->tenantId]
        ) === 'production';

        return match ($provider) {
            'africas_talking', 'at' => new AfricasTalkingSmsAdapter($apiKey, $username, $isProd),
            default                 => new GenericHttpSmsAdapter(''),
        };
    }
}
