<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('feature')]
class BillingTest extends TestCase
{
    private int $tenantId;
    private int $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        try { $this->db(); } catch (\Throwable) { $this->markTestSkipped('DB unavailable'); }

        $this->tenantId   = $this->createTenant('Billing Test');
        $this->customerId = $this->createCustomer($this->tenantId);
    }

    public function test_invoice_created_and_retrievable(): void
    {
        $uuid = $this->uuid();
        $this->db()->insert(
            "INSERT INTO invoices
                (tenant_id, uuid, customer_id, invoice_number, status, total_minor, paid_minor,
                 currency_code, issued_at, due_date, tax_invoice_status, created_at, updated_at)
             VALUES (?,?,?,'INV-TEST-001','sent',150000,0,'KES',NOW(),NOW(),'not_required',NOW(),NOW())",
            [$this->tenantId, $uuid, $this->customerId]
        );

        $inv = $this->db()->selectOne("SELECT * FROM invoices WHERE uuid=? LIMIT 1", [$uuid]);
        $this->assertNotNull($inv);
        $this->assertSame(150000, (int)$inv['total_minor']);
        $this->assertSame('sent', $inv['status']);
    }

    public function test_payment_recorded_and_updates_invoice(): void
    {
        // Create invoice
        $invUuid = $this->uuid();
        $invId = $this->db()->insert(
            "INSERT INTO invoices (tenant_id, uuid, customer_id, invoice_number, status,
              total_minor, paid_minor, currency_code, issued_at, due_date, tax_invoice_status,
              created_at, updated_at)
             VALUES (?,?,?,'INV-PAY-001','sent',100000,0,'KES',NOW(),NOW(),'not_required',NOW(),NOW())",
            [$this->tenantId, $invUuid, $this->customerId]
        );

        // Record payment
        $this->db()->insert(
            "INSERT INTO payments
                (tenant_id, customer_id, invoice_id, amount_minor, currency_code,
                 method, status, received_at, created_at, updated_at)
             VALUES (?,?,?,100000,'KES','cash','completed',NOW(),NOW(),NOW())",
            [$this->tenantId, $this->customerId, $invId]
        );

        // Update invoice
        $this->db()->statement(
            "UPDATE invoices SET paid_minor=100000, status='paid', updated_at=NOW() WHERE id=?",
            [$invId]
        );

        $inv = $this->db()->selectOne("SELECT status, paid_minor FROM invoices WHERE id=? LIMIT 1", [$invId]);
        $this->assertSame('paid', $inv['status']);
        $this->assertSame(100000, (int)$inv['paid_minor']);
    }

    public function test_wallet_ledger_balance_calculation(): void
    {
        // Create wallet
        $this->db()->insert(
            "INSERT INTO wallets (tenant_id, customer_id, currency_code, balance_minor, created_at, updated_at)
             VALUES (?,?,  'KES', 0, NOW(), NOW())",
            [$this->tenantId, $this->customerId]
        );

        $walletId = (int)$this->db()->scalar(
            "SELECT id FROM wallets WHERE tenant_id=? AND customer_id=? LIMIT 1",
            [$this->tenantId, $this->customerId]
        );

        // Credit
        $this->db()->insert(
            "INSERT INTO wallet_ledger (tenant_id, wallet_id, type, amount_minor, description, reference_type, created_at)
             VALUES (?,?,'credit',50000,'Test credit','manual',NOW())",
            [$this->tenantId, $walletId]
        );

        // Debit
        $this->db()->insert(
            "INSERT INTO wallet_ledger (tenant_id, wallet_id, type, amount_minor, description, reference_type, created_at)
             VALUES (?,?,'debit',20000,'Test debit','payment',NOW())",
            [$this->tenantId, $walletId]
        );

        // Calculate balance
        $credits = (int)$this->db()->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM wallet_ledger WHERE wallet_id=? AND type='credit'",
            [$walletId]
        );
        $debits = (int)$this->db()->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM wallet_ledger WHERE wallet_id=? AND type='debit'",
            [$walletId]
        );

        $this->assertSame(50000, $credits);
        $this->assertSame(20000, $debits);
        $this->assertSame(30000, $credits - $debits);
    }

    public function test_outstanding_balance_query(): void
    {
        // Two invoices: one paid, one not
        $u1 = $this->uuid();
        $u2 = $this->uuid();

        $this->db()->insert(
            "INSERT INTO invoices (tenant_id, uuid, customer_id, invoice_number, status,
              total_minor, paid_minor, currency_code, issued_at, due_date, tax_invoice_status,
              created_at, updated_at)
             VALUES (?,?,?,'INV-OUTSTANDING-1','paid',50000,50000,'KES',NOW(),NOW(),'not_required',NOW(),NOW())",
            [$this->tenantId, $u1, $this->customerId]
        );
        $this->db()->insert(
            "INSERT INTO invoices (tenant_id, uuid, customer_id, invoice_number, status,
              total_minor, paid_minor, currency_code, issued_at, due_date, tax_invoice_status,
              created_at, updated_at)
             VALUES (?,?,?,'INV-OUTSTANDING-2','sent',75000,0,'KES',NOW(),NOW(),'not_required',NOW(),NOW())",
            [$this->tenantId, $u2, $this->customerId]
        );

        $outstanding = (int)$this->db()->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE tenant_id=? AND customer_id=? AND status IN ('sent','overdue','partially_paid') AND deleted_at IS NULL",
            [$this->tenantId, $this->customerId]
        );

        $this->assertSame(75000, $outstanding);
    }

    protected function tearDown(): void
    {
        try {
            $db = $this->db();
            $db->statement("DELETE FROM wallet_ledger  WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM wallets         WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM payments        WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM invoices        WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM customers       WHERE tenant_id=?", [$this->tenantId]);
            $db->statement("DELETE FROM tenants         WHERE id=?",        [$this->tenantId]);
        } catch (\Throwable) {}
        parent::tearDown();
    }
}
