<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\UssdSessionService;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('feature')]
class UssdSessionTest extends TestCase
{
    private int $tenantId;
    private UssdSessionService $svc;
    private string $sessionId;
    private string $msisdn;

    protected function setUp(): void
    {
        parent::setUp();
        try { $this->db(); } catch (\Throwable) { $this->markTestSkipped('DB unavailable'); }

        $this->tenantId = $this->createTenant('USSD Test');
        $this->svc      = new UssdSessionService($this->db());
        $this->sessionId = 'test-sess-' . uniqid();
        $this->msisdn    = '+254700' . rand(100000, 999999);
    }

    public function test_session_created_on_first_resume(): void
    {
        $sess = $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->assertNotNull($sess);
        $this->assertSame('MAIN', $sess['state']);
        $this->assertSame($this->msisdn, $sess['msisdn']);
    }

    public function test_state_transition(): void
    {
        $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->svc->transition($this->tenantId, $this->sessionId, 'PAY_AMOUNT');

        $sess = $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->assertSame('PAY_AMOUNT', $sess['state']);
    }

    public function test_data_bag_persistence(): void
    {
        $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->svc->setData($this->tenantId, $this->sessionId, 'invoice_id', 42);

        $sess = $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $data = json_decode($sess['data_bag'] ?? '{}', true);
        $this->assertSame(42, $data['invoice_id'] ?? null);
    }

    public function test_back_navigation_to_previous_state(): void
    {
        $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->svc->transition($this->tenantId, $this->sessionId, 'BALANCE');
        $this->svc->transition($this->tenantId, $this->sessionId, 'BALANCE_DETAIL');

        // "0" goes back one level
        $state = $this->svc->handleInput($this->tenantId, $this->sessionId, '0');
        $this->assertSame('BALANCE', $state);
    }

    public function test_double_zero_goes_to_main(): void
    {
        $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->svc->transition($this->tenantId, $this->sessionId, 'BALANCE');

        $state = $this->svc->handleInput($this->tenantId, $this->sessionId, '00');
        $this->assertSame('MAIN', $state);
    }

    public function test_session_is_active_within_ttl(): void
    {
        $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $sess = $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->assertSame(1, (int)$sess['is_active']);
    }

    public function test_locale_stored_per_msisdn(): void
    {
        $this->svc->resume($this->tenantId, $this->sessionId, $this->msisdn);
        $this->svc->setLocale($this->tenantId, $this->msisdn, 'sw');

        $locale = $this->svc->getLocale($this->tenantId, $this->msisdn);
        $this->assertSame('sw', $locale);
    }

    protected function tearDown(): void
    {
        try {
            $this->db()->statement("DELETE FROM ussd_sessions WHERE tenant_id=?", [$this->tenantId]);
            $this->db()->statement("DELETE FROM user_locale_preferences WHERE tenant_id=?", [$this->tenantId]);
            $this->db()->statement("DELETE FROM tenants WHERE id=?", [$this->tenantId]);
        } catch (\Throwable) {}
        parent::tearDown();
    }
}
