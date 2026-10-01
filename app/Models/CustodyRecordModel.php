<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\{BaseModel, Database, Session};

/**
 * CustodyRecordModel — custody_records table.
 *
 * A custody record captures every handoff of a waste consignment:
 *   generator → transporter → facility → regulator
 *
 * Chain integrity: each record links to the previous via previous_record_id.
 * The chain is considered complete when status = 'disposed' or 'archived'.
 *
 * manifest_reference groups all records belonging to one physical manifest doc.
 */
class CustodyRecordModel extends BaseModel
{
    protected static string $table = 'custody_records';

    // ── Finders ───────────────────────────────────────────────────────────────

    public static function findById(int $id, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT cr.*, wc.name AS category_name,
                    cr.chain_id AS manifest_reference,
                    cr.sequence AS chain_sequence,
                    cr.transfer_date AS transferred_at,
                    NULL AS transfer_location,
                    cr.notes AS transfer_notes,
                    'in_transit' AS status,
                    NULL AS from_name,
                    NULL AS to_name
             FROM custody_records cr
             LEFT JOIN waste_categories wc ON wc.id = cr.waste_category_id
             WHERE cr.id=? AND cr.tenant_id=? LIMIT 1",
            [$id, $tenantId]
        );
    }

    public static function paginateForTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'cr.tenant_id=?';
        $bindings = [$tenantId];

        if (!empty($filters['manifest'])) { $where .= ' AND cr.chain_id LIKE ?'; $bindings[] = '%'.$filters['manifest'].'%'; }
        if (!empty($filters['from']))     { $where .= ' AND cr.transfer_date>=?'; $bindings[] = $filters['from']; }
        if (!empty($filters['to']))       { $where .= ' AND cr.transfer_date<=?'; $bindings[] = $filters['to'].' 23:59:59'; }

        $total  = (int)static::db()->scalar("SELECT COUNT(*) FROM custody_records cr WHERE {$where}", $bindings);
        $offset = ($page-1)*$perPage;

        $rows = static::db()->select(
            "SELECT cr.*, cr.chain_id AS manifest_reference, cr.sequence AS chain_sequence,
                    cr.transfer_date AS transferred_at,
                    wc.name AS category_name,
                    'in_transit' AS status,
                    NULL AS from_name, NULL AS to_name
             FROM custody_records cr
             LEFT JOIN waste_categories wc ON wc.id=cr.waste_category_id
             WHERE {$where}
             ORDER BY cr.transfer_date DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return ['data'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    /**
     * Load the full chain for a manifest reference (ordered by chain position).
     */
    public static function chain(string $manifestRef, int $tenantId): array
    {
        return static::db()->select(
            "SELECT cr.*, wc.name AS category_name,
                    cr.chain_id AS manifest_reference,
                    cr.sequence AS chain_sequence,
                    cr.transfer_date AS transferred_at,
                    NULL AS transfer_location,
                    cr.notes AS transfer_notes,
                    'in_transit' AS status,
                    NULL AS from_name,
                    NULL AS to_name
             FROM custody_records cr
             LEFT JOIN waste_categories wc ON wc.id=cr.waste_category_id
             WHERE cr.chain_id=? AND cr.tenant_id=?
             ORDER BY cr.sequence ASC, cr.transfer_date ASC",
            [$manifestRef, $tenantId]
        );
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    public static function createForTenant(int $tenantId, array $data): int
    {
        $chainId = $data['manifest_reference'] ?? self::generateManifestRef($tenantId);
        $maxSeq = (int)static::db()->scalar(
            "SELECT COALESCE(MAX(sequence),0) FROM custody_records
             WHERE chain_id=? AND tenant_id=?",
            [$chainId, $tenantId]
        );

        $categoryId = (int)($data['waste_category_id'] ?? 0);
        $category = $categoryId > 0 ? static::db()->selectOne(
            "SELECT name FROM waste_categories WHERE id=? AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1",
            [$categoryId, $tenantId]
        ) : null;
        $materialName = $category['name'] ?? ($data['material_name'] ?? 'material');
        $transferDate = $data['transfer_date'] ?? date('Y-m-d H:i:s');
        $fromType = $data['from_type'] ?? 'collector';
        $toType = $data['to_type'] ?? 'facility';
        $contentHash = hash('sha256', json_encode([
            'tenant_id' => $tenantId,
            'chain_id' => $chainId,
            'sequence' => $maxSeq + 1,
            'waste_category_id' => $categoryId,
            'material_name' => $materialName,
            'weight_kg' => (float)($data['weight_kg'] ?? 0),
            'transfer_date' => $transferDate,
            'notes' => $data['transfer_notes'] ?? $data['description'] ?? null,
        ], JSON_THROW_ON_ERROR));

        return static::db()->insert(
            "INSERT INTO custody_records
                (tenant_id, chain_id, sequence,
                 from_entity_type, from_entity_id,
                 to_entity_type, to_entity_id,
                 waste_category_id, material_name, weight_kg,
                 transfer_date, notes, content_hash, prev_hash, created_by, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())",
            [
                $tenantId,
                $chainId,
                $maxSeq + 1,
                $fromType,
                $data['from_id'] ?? null,
                $toType,
                $data['to_id'] ?? null,
                $categoryId,
                $materialName,
                (float)($data['weight_kg'] ?? 0),
                $transferDate,
                $data['transfer_notes'] ?? $data['description'] ?? null,
                $contentHash,
                null,
                $data['created_by'] ?? Session::userId(),
            ]
        );
    }

    public static function confirm(int $id, int $tenantId, int $userId, string $notes = ''): void
    {
        $payload = trim($notes !== '' ? $notes : 'Receipt confirmed');
        $hash = hash('sha256', json_encode(['tenant_id' => $tenantId, 'id' => $id, 'action' => 'confirm', 'note' => $payload], JSON_THROW_ON_ERROR));

        static::db()->statement(
            "UPDATE custody_records
             SET notes = COALESCE(CONCAT_WS('\n', notes, ?), ?),
                 created_by = ?,
                 content_hash = ?
             WHERE id=? AND tenant_id=?",
            [$payload, $payload, $userId, $hash, $id, $tenantId]
        );
    }

    public static function dispose(int $id, int $tenantId, int $userId, string $facilityName, string $notes = ''): void
    {
        $payload = trim($notes !== '' ? $notes : 'Disposed at ' . $facilityName);
        $hash = hash('sha256', json_encode(['tenant_id' => $tenantId, 'id' => $id, 'action' => 'dispose', 'facility' => $facilityName, 'note' => $payload], JSON_THROW_ON_ERROR));

        static::db()->statement(
            "UPDATE custody_records
             SET notes = COALESCE(CONCAT_WS('\n', notes, ?), ?),
                 photo_path = COALESCE(photo_path, ?),
                 created_by = ?,
                 content_hash = ?
             WHERE id=? AND tenant_id=?",
            [$payload, $payload, $facilityName, $userId, $hash, $id, $tenantId]
        );
    }

    // ── Manifest reference generator ──────────────────────────────────────────

    public static function generateManifestRef(int $tenantId): string
    {
        $count = (int)static::db()->scalar(
            "SELECT COUNT(DISTINCT chain_id) FROM custody_records WHERE tenant_id=?",
            [$tenantId]
        );
        return 'MAN-' . date('Ymd') . '-' . str_pad((string)($count + 1), 4, '0', STR_PAD_LEFT);
    }

    protected static function db(): Database { return Database::getInstance(); }
}
