<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Queues customer SMS updates for scheduled and on-demand collections. */
final class PickupUpdateNotifier
{
    public static function queueTaskReminder(int $tenantId, int $taskId, string $scheduledDate): void
    {
        $db = Database::getInstance();
        $task = $db->selectOne(
            "SELECT c.phone, c.language FROM collection_tasks ct
             JOIN service_locations sl ON sl.id=ct.service_location_id
             JOIN customers c ON c.id=sl.customer_id
             WHERE ct.id=? AND ct.tenant_id=? LIMIT 1",
            [$taskId, $tenantId]
        );
        if (!$task || empty($task['phone'])) return;

        $alreadyQueued = (int)$db->scalar(
            "SELECT COUNT(*) FROM notification_queue
             WHERE tenant_id=? AND channel='sms' AND reference_type='collection_task_reminder'
               AND reference_id=?",
            [$tenantId, $taskId]
        );
        if ($alreadyQueued > 0) return;

        $date = date('D j M Y', strtotime($scheduledDate));
        $body = "Your waste collection is scheduled for {$date}. We will update you when the crew is on the way.";
        // Deliver one day before the collection, or immediately if it is due sooner.
        try {
            $db->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status,
                     next_attempt_at, reference_type, reference_id, created_at, updated_at)
                 VALUES (?, 'sms', ?, ?, 'Collection scheduled', ?, 'pending',
                     GREATEST(NOW(), DATE_SUB(CONCAT(?, ' 08:00:00'), INTERVAL 1 DAY)),
                     'collection_task_reminder', ?, NOW(), NOW())",
                [$tenantId, $task['phone'], $task['language'] ?: 'en', $body, $scheduledDate, $taskId]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::getInstance()->warning('Collection reminder could not be queued', ['tenant_id'=>$tenantId,'task_id'=>$taskId,'error'=>$e->getMessage()]);
        }
    }

    public static function queueTaskStatus(int $tenantId, int $taskId, string $event): void
    {
        $db = Database::getInstance();
        $task = $db->selectOne(
            "SELECT c.phone, c.language, s.scheduled_date, pr.id AS pickup_request_id
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id=ct.service_location_id
             JOIN customers c ON c.id=sl.customer_id
             LEFT JOIN schedules s ON s.id=ct.schedule_id
             LEFT JOIN pickup_requests pr ON pr.collection_task_id=ct.id AND pr.tenant_id=ct.tenant_id
             WHERE ct.id=? AND ct.tenant_id=? LIMIT 1",
            [$taskId, $tenantId]
        );
        if (!$task || empty($task['phone'])) return;

        $messages = [
            'on_way' => 'Your collection crew is on the way to your location.',
            'completed' => 'Your waste collection has been completed. Thank you.',
            'missed' => 'We could not complete your collection today. A follow-up request has been recorded.',
            'problem' => 'The collection crew reported an issue at your location. Our team will follow up.',
        ];
        if (!isset($messages[$event])) return;

        if (!empty($task['pickup_request_id'])) {
            $status = match ($event) {
                'on_way' => 'in_progress', 'completed' => 'completed', default => null,
            };
            if ($status !== null) {
                $db->statement(
                    "UPDATE pickup_requests SET status=?, updated_at=NOW()
                     WHERE id=? AND tenant_id=? AND status IN ('scheduled','in_progress')",
                    [$status, $task['pickup_request_id'], $tenantId]
                );
            }
        }

        self::queue($tenantId, $task['phone'], $task['language'] ?: 'en', $messages[$event], 'collection_task_' . $event, $taskId);
    }

    public static function queuePickupRequestStatus(int $tenantId, int $requestId, string $event): void
    {
        $db = Database::getInstance();
        $request = $db->selectOne(
            "SELECT c.phone, c.language, pr.preferred_date
             FROM pickup_requests pr JOIN customers c ON c.id=pr.customer_id
             WHERE pr.id=? AND pr.tenant_id=? LIMIT 1",
            [$requestId, $tenantId]
        );
        if (!$request || empty($request['phone'])) return;

        $body = match ($event) {
            'reported' => "We received your missed collection report (reference {$requestId}). Our team will review it and arrange follow-up.",
            'scheduled' => 'Your requested pickup has been scheduled'
                . (!empty($request['preferred_date']) ? ' for ' . date('D j M Y', strtotime($request['preferred_date'])) : '') . '.',
            default => null,
        };
        if ($body === null) return;

        self::queue($tenantId, $request['phone'], $request['language'] ?: 'en', $body, 'pickup_request_' . $event, $requestId);
    }

    private static function queue(int $tenantId, string $phone, string $locale, string $body, string $referenceType, int $referenceId): void
    {
        try {
            Database::getInstance()->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status,
                     reference_type, reference_id, created_at, updated_at)
                 VALUES (?, 'sms', ?, ?, '', ?, 'pending', ?, ?, NOW(), NOW())",
                [$tenantId, $phone, $locale, $body, $referenceType, $referenceId]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::getInstance()->warning('Pickup SMS could not be queued', [
                'tenant_id' => $tenantId,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
