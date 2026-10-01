<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\WebhookService;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for WebhookService — focuses on signing and payload structure.
 * No real HTTP calls or DB operations.
 */
class WebhookServiceTest extends TestCase
{
    private function svc(): WebhookService
    {
        $db = $this->createMock(\App\Core\Database::class);
        $db->method('select')->willReturn([]);
        $db->method('insert')->willReturn(0);
        $db->method('scalar')->willReturn(null);
        return new WebhookService($db);
    }

    public function test_sign_produces_hex_string(): void
    {
        $svc = $this->svc();

        $ref = new \ReflectionClass($svc);
        $sign = $ref->getMethod('sign');
        $sign->setAccessible(true);

        $result = $sign->invoke($svc, '{"test":1}', 'my-secret');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $result);
    }

    public function test_sign_is_deterministic(): void
    {
        $svc = $this->svc();
        $ref = new \ReflectionClass($svc);
        $sign = $ref->getMethod('sign');
        $sign->setAccessible(true);

        $sig1 = $sign->invoke($svc, 'body', 'secret');
        $sig2 = $sign->invoke($svc, 'body', 'secret');
        $this->assertSame($sig1, $sig2);
    }

    public function test_sign_differs_with_different_secret(): void
    {
        $svc = $this->svc();
        $ref = new \ReflectionClass($svc);
        $sign = $ref->getMethod('sign');
        $sign->setAccessible(true);

        $sig1 = $sign->invoke($svc, 'body', 'secret1');
        $sig2 = $sign->invoke($svc, 'body', 'secret2');
        $this->assertNotSame($sig1, $sig2);
    }

    public function test_known_events_list_is_not_empty(): void
    {
        $this->assertNotEmpty(WebhookService::EVENTS);
        $this->assertArrayHasKey('payment.received', WebhookService::EVENTS);
        $this->assertArrayHasKey('collection.completed', WebhookService::EVENTS);
    }

    public function test_dispatch_does_nothing_when_no_subscribers(): void
    {
        // DB returns empty subscribers — no insert should happen
        $db = $this->createMock(\App\Core\Database::class);
        $db->method('select')->willReturn([]);
        $db->expects($this->never())->method('insert');

        $svc = new WebhookService($db);
        $svc->dispatch(1, 'payment.received', ['payment_id' => 42]);
    }

    public function test_dispatch_inserts_for_each_subscriber(): void
    {
        $db = $this->createMock(\App\Core\Database::class);
        $db->method('select')->willReturn([
            ['id' => 1, 'secret' => 'sec1', 'url' => 'https://a.com/hook'],
            ['id' => 2, 'secret' => 'sec2', 'url' => 'https://b.com/hook'],
        ]);
        $db->expects($this->exactly(2))->method('insert')->willReturn(1);

        $svc = new WebhookService($db);
        $svc->dispatch(1, 'payment.received', ['payment_id' => 1]);
    }

    public function test_backoff_constants_are_ascending(): void
    {
        $ref = new \ReflectionClass(WebhookService::class);
        $backoff = $ref->getConstant('BACKOFF_SECONDS');
        $this->assertNotEmpty($backoff);
        for ($i = 1; $i < count($backoff); $i++) {
            $this->assertGreaterThan($backoff[$i-1], $backoff[$i], 'Backoff should increase');
        }
    }
}
