<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * RewardsService — points ledger and catalogue redemption.
 *
 * Points are stored as positive integers in reward_points (immutable append-only).
 * Balance = SUM of all entries for a customer (credits positive, debits negative via redemptions).
 *
 * Trigger events (reward_rules.trigger_event):
 *   collection_completed   — collection task marked complete
 *   invoice_paid           — invoice fully paid
 *   referral_registered    — referred customer completes registration
 *   report_dumping         — dumping report submitted
 *   profile_complete       — customer completes their profile
 *
 * Rules are evaluated in order; first matching rule per event wins unless is_stackable=1.
 * Each rule defines points_awarded and an optional max_per_period + period_days limit.
 */
class RewardsService
{
    public function __construct(private Database $db) {}

    // ── Credit points ─────────────────────────────────────────────────────────

    /**
     * Evaluate reward rules for an event and credit points if a rule matches.
     * Idempotent when reference_type + reference_id are provided.
     *
     * @param  string      $triggerEvent  e.g. 'collection_completed'
     * @param  int         $customerId
     * @param  int         $tenantId
     * @param  string|null $refType       e.g. 'collection_task'
     * @param  int|null    $refId         task/invoice/etc. ID
     * @return int   Points awarded (0 if no rule matched or already credited)
     */
    public function credit(
        string  $triggerEvent,
        int     $customerId,
        int     $tenantId,
        ?string $refType = null,
        ?int    $refId   = null
    ): int {
        if ($refType && $refId) {
            $exists = $this->db->scalar(
                "SELECT id FROM reward_points WHERE customer_id=? AND tenant_id=?
                 AND reference_type=? AND reference_id=? AND type='earn' LIMIT 1",
                [$customerId, $tenantId, $refType, $refId]
            );
            if ($exists) return 0;
        }

        $rule = $this->matchingRule($triggerEvent, $tenantId);
        if (!$rule) return 0;

        $points = (int) ($rule['points_awarded'] ?? $rule['points'] ?? 0);
        if ($points <= 0) return 0;

        $limits = $this->ruleLimits($rule);
        if ($limits['max'] > 0 && $limits['days'] > 0) {
            $periodTotal = (int) $this->db->scalar(
                "SELECT COALESCE(SUM(points),0) FROM reward_points
                 WHERE customer_id=? AND tenant_id=? AND rule_id=? AND type='earn'
                   AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)",
                [$customerId, $tenantId, $rule['id'], (int) $limits['days']]
            );
            if ($periodTotal >= (int) $limits['max']) return 0;
        }

        $currentBalance = $this->balance($customerId, $tenantId);
        $this->db->insert(
            "INSERT INTO reward_points
                (tenant_id, customer_id, rule_id, type, points, balance_after,
                 reference_type, reference_id, notes, created_at)
             VALUES (?,?,?,'earn',?,?,?,?,?,NOW())",
            [
                $tenantId,
                $customerId,
                $rule['id'],
                $points,
                $currentBalance + $points,
                $refType,
                $refId,
                $rule['name'] ?? $triggerEvent,
            ]
        );

        return $points;
    }

    /**
     * Manually credit or debit points (admin adjustment).
     */
    public function adjust(
        int    $customerId,
        int    $tenantId,
        int    $points,
        string $description,
        int    $adminUserId
    ): void {
        $currentBalance = $this->balance($customerId, $tenantId);
        $this->db->insert(
            "INSERT INTO reward_points
                (tenant_id, customer_id, rule_id, type, points, balance_after,
                 reference_type, reference_id, notes, created_at)
             VALUES (?,?,NULL,'adjust',?,?,?,?,?,NOW())",
            [$tenantId, $customerId, $points, $currentBalance + $points, 'manual_adjustment', $adminUserId, $description]
        );
    }

    // ── Balance ───────────────────────────────────────────────────────────────

    public function balance(int $customerId, int $tenantId): int
    {
        $total = (int) $this->db->scalar(
            "SELECT COALESCE(SUM(points),0) FROM reward_points WHERE customer_id=? AND tenant_id=?",
            [$customerId, $tenantId]
        );
        return max(0, $total);
    }

    public function ledger(int $customerId, int $tenantId, int $limit = 50): array
    {
        return $this->db->select(
            "SELECT rp.*, rr.name AS rule_name
             FROM reward_points rp
             LEFT JOIN reward_rules rr ON rr.id = rp.rule_id
             WHERE rp.customer_id=? AND rp.tenant_id=?
             ORDER BY rp.created_at DESC LIMIT ?",
            [$customerId, $tenantId, $limit]
        );
    }

    // ── Redemption ────────────────────────────────────────────────────────────

    /**
     * Redeem a catalogue item.
     *
     * @throws \RuntimeException on insufficient balance or unavailable item
     */
    public function redeem(
        int $customerId,
        int $tenantId,
        int $catalogueItemId
    ): int /* redemption id */ {
        $item = $this->db->selectOne(
            "SELECT * FROM reward_catalogue WHERE id=? AND tenant_id=? AND is_active=1 LIMIT 1",
            [$catalogueItemId, $tenantId]
        );

        if (!$item) {
            throw new \RuntimeException('Reward item not available.');
        }

        $cost    = (int) $item['points_cost'];
        $balance = $this->balance($customerId, $tenantId);

        if ($balance < $cost) {
            throw new \RuntimeException(
                "Insufficient points. Need {$cost}, have {$balance}."
            );
        }

        if ($item['stock'] !== null && (int) $item['stock'] <= 0) {
            throw new \RuntimeException('This reward is out of stock.');
        }

        $currentBalance = $this->balance($customerId, $tenantId);
        $this->db->insert(
            "INSERT INTO reward_points
                (tenant_id, customer_id, rule_id, type, points, balance_after,
                 reference_type, reference_id, notes, created_at)
             VALUES (?,?,NULL,'redeem',?,?,?,?,?,NOW())",
            [$tenantId, $customerId, -$cost, $currentBalance - $cost, 'redemption', $catalogueItemId, 'Redeemed: ' . $item['name']]
        );

        $redemptionId = $this->db->insert(
            "INSERT INTO redemptions
                (tenant_id, customer_id, catalogue_id, points_spent, status, notes, created_at)
             VALUES (?,?,?,?, 'pending', ?, NOW())",
            [$tenantId, $customerId, $catalogueItemId, $cost, 'Redeemed: ' . $item['name']]
        );

        if ($item['stock'] !== null) {
            $this->db->statement(
                "UPDATE reward_catalogue SET stock = stock - 1 WHERE id=?",
                [$catalogueItemId]
            );
        }

        return $redemptionId;
    }

    /**
     * Fulfil a redemption (admin marks it as delivered/applied).
     */
    public function fulfil(int $redemptionId, int $tenantId, int $adminUserId, string $note = ''): void
    {
        $this->db->statement(
            "UPDATE redemptions
             SET status='fulfilled', fulfilled_at=NOW(), notes=COALESCE(CONCAT(notes, ' | ', ?), ?)
             WHERE id=? AND tenant_id=? AND status='pending'",
            [$note, $note, $redemptionId, $tenantId]
        );
    }

    public function cancelRedemption(int $redemptionId, int $tenantId, string $reason = ''): void
    {
        $r = $this->db->selectOne(
            "SELECT * FROM redemptions WHERE id=? AND tenant_id=? AND status='pending' LIMIT 1",
            [$redemptionId, $tenantId]
        );
        if (!$r) throw new \RuntimeException('Redemption not found or already processed.');

        $currentBalance = $this->balance($r['customer_id'], $tenantId);
        $this->db->insert(
            "INSERT INTO reward_points
                (tenant_id, customer_id, rule_id, type, points, balance_after,
                 reference_type, reference_id, notes, created_at)
             VALUES (?,?,NULL,'adjust',?,?,?,?,?,NOW())",
            [$tenantId, $r['customer_id'], (int) $r['points_spent'], $currentBalance + (int) $r['points_spent'], 'redemption_refund', $redemptionId, 'Refund: ' . $reason]
        );

        $this->db->statement(
            "UPDATE redemptions SET status='cancelled' WHERE id=? AND tenant_id=? AND status='pending'",
            [$redemptionId, $tenantId]
        );

        $this->db->statement(
            "UPDATE reward_catalogue SET stock = stock + 1 WHERE id=? AND tenant_id=? AND stock IS NOT NULL",
            [$r['catalogue_id'], $tenantId]
        );
    }

    // ── Rules management ──────────────────────────────────────────────────────

    public function activeRules(int $tenantId): array
    {
        return $this->db->select(
            "SELECT *, `trigger` AS trigger_event, points AS points_awarded,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(conditions,'$.max_per_period')) AS SIGNED) AS max_per_period,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(conditions,'$.period_days')) AS SIGNED) AS period_days
             FROM reward_rules WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1
             ORDER BY tenant_id DESC, id ASC",
            [$tenantId]
        );
    }

    public function allRules(int $tenantId): array
    {
        return $this->db->select(
            "SELECT *, `trigger` AS trigger_event, points AS points_awarded,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(conditions,'$.max_per_period')) AS SIGNED) AS max_per_period,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(conditions,'$.period_days')) AS SIGNED) AS period_days
             FROM reward_rules WHERE tenant_id=? ORDER BY id ASC",
            [$tenantId]
        );
    }

    public function createRule(int $tenantId, array $data): int
    {
        $trigger = $data['trigger_event'] ?? $data['trigger'] ?? 'collection_completed';
        $points  = (int) ($data['points_awarded'] ?? $data['points'] ?? 0);
        $conditions = [];

        if (!empty($data['max_per_period'])) {
            $conditions['max_per_period'] = (int) $data['max_per_period'];
        }
        if (!empty($data['period_days'])) {
            $conditions['period_days'] = (int) $data['period_days'];
        }

        return $this->db->insert(
            "INSERT INTO reward_rules
                (tenant_id, name, `trigger`, points, conditions, valid_from, valid_until, is_active, created_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())",
            [
                $tenantId,
                $data['name'],
                $trigger,
                $points,
                $conditions ? json_encode($conditions, JSON_UNESCAPED_UNICODE) : null,
                $data['valid_from'] ?? null,
                $data['valid_until'] ?? null,
                boolish($data['is_active'] ?? false, false) ? 1 : 0,
            ]
        );
    }

    public function updateRule(int $id, int $tenantId, array $data): void
    {
        $trigger = $data['trigger_event'] ?? $data['trigger'] ?? 'collection_completed';
        $points  = (int) ($data['points_awarded'] ?? $data['points'] ?? 0);
        $conditions = [];

        if (!empty($data['max_per_period'])) {
            $conditions['max_per_period'] = (int) $data['max_per_period'];
        }
        if (!empty($data['period_days'])) {
            $conditions['period_days'] = (int) $data['period_days'];
        }

        $this->db->statement(
            "UPDATE reward_rules
             SET name=?, `trigger`=?, points=?, conditions=?, valid_from=?, valid_until=?, is_active=?
             WHERE id=? AND tenant_id=?",
            [
                $data['name'],
                $trigger,
                $points,
                $conditions ? json_encode($conditions, JSON_UNESCAPED_UNICODE) : null,
                $data['valid_from'] ?? null,
                $data['valid_until'] ?? null,
                boolish($data['is_active'] ?? false, false) ? 1 : 0,
                $id,
                $tenantId,
            ]
        );
    }

    public function deleteRule(int $id, int $tenantId): void
    {
        $this->db->statement("DELETE FROM reward_rules WHERE id=? AND tenant_id=?", [$id, $tenantId]);
    }

    // ── Catalogue management ──────────────────────────────────────────────────

    public function catalogue(int $tenantId): array
    {
        return $this->db->select(
            "SELECT * FROM reward_catalogue WHERE tenant_id=? ORDER BY points_cost ASC, name ASC",
            [$tenantId]
        );
    }

    public function createCatalogueItem(int $tenantId, array $data): int
    {
        return $this->db->insert(
            "INSERT INTO reward_catalogue
                (tenant_id, name, points_cost, stock, is_active, created_at)
             VALUES (?,?,?,?,?,NOW())",
            [
                $tenantId,
                mb_substr((string) ($data['name'] ?? ''), 0, 150),
                (int) ($data['points_cost'] ?? 0),
                isset($data['stock']) && $data['stock'] !== '' ? (int) $data['stock'] : null,
                boolish($data['is_active'] ?? false, false) ? 1 : 0,
            ]
        );
    }

    public function updateCatalogueItem(int $id, int $tenantId, array $data): void
    {
        $this->db->statement(
            "UPDATE reward_catalogue
             SET name=?, points_cost=?, stock=?, is_active=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [
                mb_substr((string) ($data['name'] ?? ''), 0, 150),
                (int) ($data['points_cost'] ?? 0),
                isset($data['stock']) && $data['stock'] !== '' ? (int) $data['stock'] : null,
                boolish($data['is_active'] ?? false, false) ? 1 : 0,
                $id,
                $tenantId,
            ]
        );
    }

    // ── Redemption list ───────────────────────────────────────────────────────

    public function redemptions(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'r.tenant_id = ?';
        $bindings = [$tenantId];

        if (!empty($filters['status'])) {
            $where    .= ' AND r.status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['customer_id'])) {
            $where    .= ' AND r.customer_id = ?';
            $bindings[] = (int) $filters['customer_id'];
        }

        $total  = (int) $this->db->scalar("SELECT COUNT(*) FROM redemptions r WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->select(
            "SELECT r.*, c.name AS customer_name, rc.name AS item_name
             FROM redemptions r
             LEFT JOIN customers c ON c.id = r.customer_id
             LEFT JOIN reward_catalogue rc ON rc.id = r.catalogue_id
             WHERE {$where}
             ORDER BY r.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return ['data' => $rows, 'total' => $total, 'page' => $page,
                'per_page' => $perPage, 'last_page' => (int) ceil($total / $perPage) ?: 1];
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function matchingRule(string $triggerEvent, int $tenantId): ?array
    {
        $rule = $this->db->selectOne(
            "SELECT *, points AS points_awarded,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(conditions,'$.max_per_period')) AS SIGNED) AS max_per_period,
                    CAST(JSON_UNQUOTE(JSON_EXTRACT(conditions,'$.period_days')) AS SIGNED) AS period_days
             FROM reward_rules
             WHERE (tenant_id=? OR tenant_id IS NULL) AND `trigger`=? AND is_active=1
             ORDER BY tenant_id DESC, id ASC LIMIT 1",
            [$tenantId, $triggerEvent]
        );

        return $rule ?: null;
    }

    private function ruleLimits(array $rule): array
    {
        $conditions = $rule['conditions'] ?? [];
        if (is_string($conditions)) {
            $conditions = json_decode($conditions, true) ?: [];
        }
        if (!is_array($conditions)) {
            $conditions = [];
        }

        return [
            'max'  => (int) ($conditions['max_per_period'] ?? $rule['max_per_period'] ?? 0),
            'days' => (int) ($conditions['period_days'] ?? $rule['period_days'] ?? 0),
        ];
    }
}
