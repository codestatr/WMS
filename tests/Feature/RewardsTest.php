<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\RewardsService;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('feature')]
class RewardsTest extends TestCase
{
    private int $tenantId;
    private int $customerId;
    private RewardsService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        try { $this->db(); } catch (\Throwable) { $this->markTestSkipped('DB unavailable'); }

        $this->tenantId   = $this->createTenant('Rewards Test');
        $this->customerId = $this->createCustomer($this->tenantId);
        $this->svc        = new RewardsService($this->db());
    }

    public function test_balance_is_zero_for_new_customer(): void
    {
        $this->assertSame(0, $this->svc->balance($this->customerId, $this->tenantId));
    }

    public function test_credit_increases_balance(): void
    {
        // Create a rule first
        $ruleId = $this->svc->createRule($this->tenantId, [
            'name'           => 'Test collection rule',
            'trigger_event'  => 'collection_completed',
            'points_awarded' => 10,
            'is_active'      => 1,
            'sort_order'     => 0,
        ]);

        $awarded = $this->svc->credit(
            'collection_completed', $this->customerId, $this->tenantId,
            'collection_task', 999
        );

        $this->assertSame(10, $awarded);
        $this->assertSame(10, $this->svc->balance($this->customerId, $this->tenantId));
    }

    public function test_credit_is_idempotent(): void
    {
        $this->svc->createRule($this->tenantId, [
            'name' => 'Idem rule', 'trigger_event' => 'invoice_paid',
            'points_awarded' => 5, 'is_active' => 1, 'sort_order' => 0,
        ]);

        // Credit twice with same reference
        $this->svc->credit('invoice_paid', $this->customerId, $this->tenantId, 'invoice', 100);
        $this->svc->credit('invoice_paid', $this->customerId, $this->tenantId, 'invoice', 100);

        $this->assertSame(5, $this->svc->balance($this->customerId, $this->tenantId));
    }

    public function test_adjust_adds_points_manually(): void
    {
        $this->svc->adjust($this->customerId, $this->tenantId, 50, 'Bonus', 1);
        $this->assertSame(50, $this->svc->balance($this->customerId, $this->tenantId));
    }

    public function test_adjust_negative_reduces_balance(): void
    {
        $this->svc->adjust($this->customerId, $this->tenantId, 100, 'Credit', 1);
        $this->svc->adjust($this->customerId, $this->tenantId, -30, 'Correction', 1);
        $this->assertSame(70, $this->svc->balance($this->customerId, $this->tenantId));
    }

    public function test_redeem_fails_on_insufficient_points(): void
    {
        // Create catalogue item
        $itemId = $this->svc->createCatalogueItem($this->tenantId, [
            'name' => 'Test reward', 'points_cost' => 100, 'is_active' => 1,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/insufficient/i');
        $this->svc->redeem($this->customerId, $this->tenantId, $itemId);
    }

    public function test_redeem_success_reduces_balance(): void
    {
        $this->svc->adjust($this->customerId, $this->tenantId, 200, 'Seed', 1);

        $itemId = $this->svc->createCatalogueItem($this->tenantId, [
            'name' => 'Discount voucher', 'points_cost' => 150, 'is_active' => 1,
        ]);

        $redemptionId = $this->svc->redeem($this->customerId, $this->tenantId, $itemId);
        $this->assertGreaterThan(0, $redemptionId);
        $this->assertSame(50, $this->svc->balance($this->customerId, $this->tenantId));
    }

    protected function tearDown(): void
    {
        try {
            $db = $this->db();
            $db->statement("DELETE FROM redemptions      WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM reward_points    WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM reward_catalogue WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM reward_rules     WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM customers        WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM tenants          WHERE id=?",        [$this->tenantId]);
        } catch (\Throwable) {}
        parent::tearDown();
    }
}
