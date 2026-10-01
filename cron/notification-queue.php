#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Process the notification queue (email, SMS).
 *
 * Runs every minute. Picks up to 50 pending items per run.
 * Retries failed items up to 3 times with exponential backoff.
 *
 * crontab: * * * * * php /var/www/wms/cron/notification-queue.php >> /var/www/wms/storage/logs/cron.log 2>&1
 */

require dirname(__DIR__) . '/cron/cron-base.php';

$batchSize   = 50;
$maxAttempts = 3;
$sent        = 0;
$failed      = 0;

$items = $db->select(
    "SELECT * FROM notification_queue
     WHERE status = 'pending'
       AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())
       AND attempts < ?
     ORDER BY created_at ASC
     LIMIT ?",
    [$maxAttempts, $batchSize]
);

foreach ($items as $item) {
    // Mark as processing immediately to prevent duplicate sends in parallel runs
    $db->statement(
        "UPDATE notification_queue SET status = 'processing', attempts = attempts + 1, updated_at = NOW() WHERE id = ?",
        [$item['id']]
    );

    try {
        $success = match ($item['channel']) {
            'email' => sendEmail($item, $app),
            'sms'   => sendSms($item, $db),
            default => false,
        };

        if ($success) {
            $db->statement(
                "UPDATE notification_queue SET status = 'sent', sent_at = NOW(), updated_at = NOW() WHERE id = ?",
                [$item['id']]
            );
            $sent++;
        } else {
            scheduleRetry($db, $item, $maxAttempts, $failed);
        }

    } catch (\Throwable $e) {
        $db->statement(
            "UPDATE notification_queue SET status = 'pending', error = ?, next_attempt_at = DATE_ADD(NOW(), INTERVAL ? SECOND), updated_at = NOW() WHERE id = ?",
            [mb_substr($e->getMessage(), 0, 500), min(3600, 60 * (2 ** (int)$item['attempts'])), $item['id']]
        );
        cron_log('error', "Notification #{$item['id']} failed: " . $e->getMessage());
        $failed++;
    }
}

if ($sent > 0 || $failed > 0) {
    cron_log('info', "notification-queue: sent={$sent}, failed={$failed}");
}

cron_heartbeat('notification_queue');
exit(0);

// ── Helpers ───────────────────────────────────────────────────────────────────

function sendEmail(array $item, \App\Core\Application $app): bool
{
    $mailConfig = $app->config('mail');

    if ($mailConfig['driver'] === 'log') {
        // Log mode: write to mail log file
        $logEntry = "[" . date('Y-m-d H:i:s') . "] TO={$item['recipient']} SUBJECT={$item['subject']}\n"
                  . $item['body'] . "\n---\n";
        file_put_contents(
            $app->storagePath('logs/mail.log'),
            $logEntry,
            FILE_APPEND | LOCK_EX
        );
        return true;
    }

    // PHPMailer SMTP
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = $mailConfig['host'];
    $mail->Port       = (int) $mailConfig['port'];
    $mail->SMTPAuth   = !empty($mailConfig['username']);
    $mail->Username   = $mailConfig['username'] ?? '';
    $mail->Password   = $mailConfig['password'] ?? '';
    $mail->SMTPSecure = match($mailConfig['encryption'] ?? 'tls') {
        'ssl'   => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS,
        'tls'   => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS,
        default => '',
    };

    $mail->setFrom($mailConfig['from']['address'], $mailConfig['from']['name']);
    $mail->addAddress($item['recipient']);
    $mail->Subject = $item['subject'] ?? '(no subject)';
    $mail->Body    = nl2br(htmlspecialchars($item['body'] ?? '', ENT_QUOTES, 'UTF-8'));
    $mail->AltBody = $item['body'] ?? '';
    $mail->CharSet = 'UTF-8';

    return $mail->send();
}

function sendSms(array $item, \App\Core\Database $db): bool
{
    // SMS delivery is handled by the SMS adapter (Phase 6).
    // For now, log the SMS to the sms_outbox table for Phase 6 to pick up.
    $db->insert(
        "INSERT INTO sms_outbox
            (tenant_id, msisdn, body, locale, encoding, status, created_at)
         VALUES (?, ?, ?, ?, 'gsm7', 'pending', NOW())",
        [$item['tenant_id'], $item['recipient'], $item['body'], $item['locale'] ?? 'en']
    );
    return true;
}

function scheduleRetry(\App\Core\Database $db, array $item, int $max, int &$failed): void
{
    if ((int)$item['attempts'] >= $max) {
        $db->statement(
            "UPDATE notification_queue SET status = 'failed', updated_at = NOW() WHERE id = ?",
            [$item['id']]
        );
    } else {
        $delay = 60 * (2 ** (int)$item['attempts']); // 2min, 4min, 8min
        $db->statement(
            "UPDATE notification_queue SET status = 'pending', next_attempt_at = DATE_ADD(NOW(), INTERVAL ? SECOND), updated_at = NOW() WHERE id = ?",
            [$delay, $item['id']]
        );
    }
    $failed++;
}
