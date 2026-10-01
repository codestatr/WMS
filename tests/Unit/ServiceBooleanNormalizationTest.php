<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Database;
use App\Services\RewardsService;
use App\Services\WebhookService;
use PHPUnit\Framework\TestCase;

class ServiceBooleanNormalizationTest extends TestCase
{
    public function test_reward_rule_is_active_false_string_is_saved_as_zero(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('insert')
            ->with(
                $this->stringContains('INSERT INTO reward_rules'),
                $this->callback(function (array $bindings): bool {
                    return $bindings[7] === 0;
                })
            )
            ->willReturn(1);

        $service = new RewardsService($db);
        $service->createRule(7, [
            'name' => 'Welcome bonus',
            'points_awarded' => 25,
            'trigger_event' => 'collection_completed',
            'is_active' => 'false',
        ]);
    }

    public function test_webhook_is_active_false_string_is_saved_as_zero(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('insert')
            ->with(
                $this->stringContains('INSERT INTO webhooks'),
                $this->callback(function (array $bindings): bool {
                    return $bindings[5] === 0;
                })
            )
            ->willReturn(1);

        $service = new WebhookService($db);
        $service->create(7, [
            'name' => 'Billing Hook',
            'url' => 'https://example.com/hook',
            'events' => ['invoice.created'],
            'is_active' => 'false',
            'timeout_seconds' => 15,
        ]);
    }
}
