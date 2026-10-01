<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Money};

/**
 * WalletLedger — immutable append-only double-entry wallet ledger.
 *
 * Rules:
 *  - NEVER update or delete a ledger entry. Corrections are reversal entries.
 *  - Every credit/debit updates wallet.balance_minor atomically.
 *  - Nightly integrity job verifies balance_minor == SUM(amount_minor).
 *  - All operations happen inside a DB transaction.
 */
class WalletLedger
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Public operations ─────────────────────────────────────────────────────

    /**
     * Credit a wallet (add funds).
     *
     * @param int    $walletId
     * @param Money  $amount        Must be positive
     * @param string $type          Ledger entry type (e.g. 'credit', 'refund')
     * @param string $description
     * @param string|null $referenceType  e.g. 'payment'
     * @param int|null    $referenceId
     * @param int|null    $createdBy
     * @return int   New ledger entry ID
     */
    public function credit(
        int     $walletId,
        Money   $amount,
        string  $type        = 'credit',
        string  $description = '',
        ?string $referenceType = null,
        ?int    $referenceId   = null,
        ?int    $createdBy     = null
    ): int {
        if (!$amount->isPositive()) {
            throw new \InvalidArgumentException('Credit amount must be positive.');
        }

        return $this->db->transaction(function (Database $db) use (
            $walletId, $amount, $type, $description, $referenceType, $referenceId, $createdBy
        ) {
            $wallet = $this->lockWallet($db, $walletId);

            $newBalance = $wallet['balance_minor'] + $amount->minor();

            $entryId = $db->insert(
                "INSERT INTO wallet_ledger
                    (tenant_id, wallet_id, type, amount_minor, balance_after,
                     reference_type, reference_id, description, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $wallet['tenant_id'],
                    $walletId,
                    $type,
                    $amount->minor(),   // positive integer
                    $newBalance,
                    $referenceType,
                    $referenceId,
                    $description,
                    $createdBy,
                ]
            );

            $db->statement(
                "UPDATE wallets SET balance_minor = ?, updated_at = NOW() WHERE id = ?",
                [$newBalance, $walletId]
            );

            return $entryId;
        });
    }

    /**
     * Debit a wallet (remove funds).
     * Throws InsufficientFundsException if the wallet has insufficient balance.
     *
     * @param int   $walletId
     * @param Money $amount   Must be positive; stored as negative in ledger
     */
    public function debit(
        int     $walletId,
        Money   $amount,
        string  $type        = 'debit',
        string  $description = '',
        ?string $referenceType = null,
        ?int    $referenceId   = null,
        ?int    $createdBy     = null
    ): int {
        if (!$amount->isPositive()) {
            throw new \InvalidArgumentException('Debit amount must be positive.');
        }

        return $this->db->transaction(function (Database $db) use (
            $walletId, $amount, $type, $description, $referenceType, $referenceId, $createdBy
        ) {
            $wallet = $this->lockWallet($db, $walletId);

            if ($wallet['balance_minor'] < $amount->minor()) {
                throw new \App\Core\Exceptions\InsufficientFundsException(
                    "Insufficient wallet balance. Available: {$wallet['balance_minor']}, required: {$amount->minor()}."
                );
            }

            $newBalance = $wallet['balance_minor'] - $amount->minor();

            $entryId = $db->insert(
                "INSERT INTO wallet_ledger
                    (tenant_id, wallet_id, type, amount_minor, balance_after,
                     reference_type, reference_id, description, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $wallet['tenant_id'],
                    $walletId,
                    $type,
                    -$amount->minor(),  // negative for debit
                    $newBalance,
                    $referenceType,
                    $referenceId,
                    $description,
                    $createdBy,
                ]
            );

            $db->statement(
                "UPDATE wallets SET balance_minor = ?, updated_at = NOW() WHERE id = ?",
                [$newBalance, $walletId]
            );

            return $entryId;
        });
    }

    /**
     * Reverse a ledger entry (creates an opposite entry, never modifies the original).
     *
     * @param int    $entryId    ID of the ledger entry to reverse
     * @param string $reason
     * @param int|null $createdBy
     */
    public function reverse(int $entryId, string $reason, ?int $createdBy = null): int
    {
        return $this->db->transaction(function (Database $db) use ($entryId, $reason, $createdBy) {
            $entry = $db->selectOne(
                "SELECT * FROM wallet_ledger WHERE id = ? FOR UPDATE",
                [$entryId]
            );

            if (!$entry) {
                throw new \InvalidArgumentException("Ledger entry #{$entryId} not found.");
            }

            // Check it has not already been reversed
            $existing = $db->selectOne(
                "SELECT id FROM wallet_ledger WHERE reversal_of = ? LIMIT 1",
                [$entryId]
            );
            if ($existing) {
                throw new \LogicException("Ledger entry #{$entryId} has already been reversed.");
            }

            // Reverse: negate the original amount
            $reversalAmount = -((int) $entry['amount_minor']);

            $wallet     = $this->lockWallet($db, (int) $entry['wallet_id']);
            $newBalance = $wallet['balance_minor'] + $reversalAmount;

            $reversalId = $db->insert(
                "INSERT INTO wallet_ledger
                    (tenant_id, wallet_id, type, amount_minor, balance_after,
                     reference_type, reference_id, description, reversal_of, created_by, created_at)
                 VALUES (?, ?, 'reversal', ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $wallet['tenant_id'],
                    $entry['wallet_id'],
                    $reversalAmount,
                    $newBalance,
                    $entry['reference_type'],
                    $entry['reference_id'],
                    "Reversal of entry #{$entryId}: {$reason}",
                    $entryId,
                    $createdBy,
                ]
            );

            $db->statement(
                "UPDATE wallets SET balance_minor = ?, updated_at = NOW() WHERE id = ?",
                [$newBalance, $entry['wallet_id']]
            );

            return $reversalId;
        });
    }

    // ── Queries ────────────────────────────────────────────────────────────────

    /** Get wallet row, resolving by customer. */
    public function getWallet(int $tenantId, int $customerId, string $currency = 'KES'): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM wallets WHERE tenant_id = ? AND customer_id = ? AND currency_code = ? LIMIT 1",
            [$tenantId, $customerId, $currency]
        );
    }

    /** Get or create a wallet for a customer. */
    public function ensureWallet(int $tenantId, int $customerId, string $currency = 'KES'): array
    {
        $wallet = $this->getWallet($tenantId, $customerId, $currency);
        if ($wallet) {
            return $wallet;
        }

        $id = $this->db->insert(
            "INSERT INTO wallets (tenant_id, customer_id, currency_code, balance_minor) VALUES (?, ?, ?, 0)",
            [$tenantId, $customerId, $currency]
        );

        return $this->db->selectOne("SELECT * FROM wallets WHERE id = ?", [$id]);
    }

    /**
     * @return array{entries: list<array>, total: int}
     */
    public function history(int $walletId, int $limit = 50, int $offset = 0): array
    {
        $entries = $this->db->select(
            "SELECT * FROM wallet_ledger WHERE wallet_id = ? ORDER BY id DESC LIMIT ? OFFSET ?",
            [$walletId, $limit, $offset]
        );

        $total = (int) $this->db->scalar(
            "SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id = ?",
            [$walletId]
        );

        return ['entries' => $entries, 'total' => $total];
    }

    // ── Integrity check ────────────────────────────────────────────────────────

    /**
     * Verify that wallet.balance_minor equals SUM of ledger entries.
     * Returns list of wallet IDs where the balance is inconsistent.
     * Called by nightly cron.
     *
     * @return int[]
     */
    public function verifyIntegrity(int $tenantId): array
    {
        $mismatches = $this->db->select(
            "SELECT w.id, w.balance_minor, SUM(l.amount_minor) AS ledger_sum
             FROM wallets w
             LEFT JOIN wallet_ledger l ON l.wallet_id = w.id
             WHERE w.tenant_id = ?
             GROUP BY w.id
             HAVING w.balance_minor != COALESCE(SUM(l.amount_minor), 0)",
            [$tenantId]
        );

        return array_column($mismatches, 'id');
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function lockWallet(Database $db, int $walletId): array
    {
        $wallet = $db->selectOne(
            "SELECT * FROM wallets WHERE id = ? FOR UPDATE",
            [$walletId]
        );

        if (!$wallet) {
            throw new \InvalidArgumentException("Wallet #{$walletId} not found.");
        }

        return $wallet;
    }
}
