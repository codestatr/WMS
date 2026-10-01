<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\CustodyRecordModel;
use PHPUnit\Framework\TestCase;

class CustodyRecordModelContractTest extends TestCase
{
    private function setDatabaseInstance($db): void
    {
        $ref = new \ReflectionClass(\App\Core\Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_create_for_tenant_uses_live_custody_schema_columns(): void
    {
        $db = $this->createMock(\App\Core\Database::class);
        $db->expects($this->once())
            ->method('scalar')
            ->with(
                $this->stringContains('MAX(sequence)'),
                [
                    'MAN-20260922-0001',
                    2,
                ]
            )
            ->willReturn(0);

        $db->expects($this->once())
            ->method('selectOne')
            ->with(
                $this->stringContains('FROM waste_categories'),
                [5, 2]
            )
            ->willReturn(['name' => 'Plastic']);

        $db->expects($this->once())
            ->method('insert')
            ->with(
                $this->callback(function (string $sql): bool {
                    return str_contains($sql, 'chain_id')
                        && str_contains($sql, 'sequence')
                        && str_contains($sql, 'from_entity_type')
                        && str_contains($sql, 'to_entity_type')
                        && str_contains($sql, 'material_name')
                        && str_contains($sql, 'transfer_date')
                        && str_contains($sql, 'content_hash');
                }),
                $this->callback(function (array $bindings): bool {
                    return $bindings[0] === 2
                        && $bindings[1] === 'MAN-20260922-0001'
                        && $bindings[2] === 1
                        && $bindings[3] === 'collector'
                        && $bindings[4] === 1
                        && $bindings[5] === 'facility'
                        && $bindings[6] === 7
                        && $bindings[7] === 5
                        && $bindings[8] === 'Plastic'
                        && $bindings[9] === 12.5
                        && is_string($bindings[10])
                        && $bindings[11] === 'Packed well';
                })
            )
            ->willReturn(1);

        $this->setDatabaseInstance($db);

        CustodyRecordModel::createForTenant(2, [
            'manifest_reference' => 'MAN-20260922-0001',
            'waste_category_id' => 5,
            'weight_kg' => 12.5,
            'unit' => 'kg',
            'description' => 'Plastic transfer',
            'from_type' => 'collector',
            'from_id' => 1,
            'from_name' => 'Collector A',
            'to_type' => 'facility',
            'to_id' => 7,
            'to_name' => 'Transfer Yard',
            'transfer_location' => 'Nairobi',
            'transfer_notes' => 'Packed well',
        ]);
    }
}
