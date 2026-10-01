<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\AggregationCentreModel;
use PHPUnit\Framework\TestCase;

class AggregationModelContractTest extends TestCase
{
    private function setDatabaseInstance($db): void
    {
        $ref = new \ReflectionClass(\App\Core\Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_upsert_price_uses_live_schema_columns(): void
    {
        $db = $this->createMock(\App\Core\Database::class);
        $db->expects($this->once())
            ->method('selectOne')
            ->with(
                $this->stringContains('FROM waste_categories'),
                $this->callback(function (array $bindings): bool {
                    return $bindings === [3, 2];
                })
            )
            ->willReturn(['name' => 'Plastic']);

        $db->expects($this->once())
            ->method('insert')
            ->with(
                $this->callback(function (string $sql): bool {
                    return str_contains($sql, 'material_name')
                        && str_contains($sql, 'price_per_kg_minor')
                        && str_contains($sql, 'valid_from')
                        && str_contains($sql, 'valid_until')
                        && str_contains($sql, 'is_active');
                }),
                $this->anything()
            )
            ->willReturn(1);

        $this->setDatabaseInstance($db);

        AggregationCentreModel::upsertPrice(5, 2, [
            'waste_category_id' => 3,
            'price_minor_per_kg' => 150,
            'effective_from' => '2026-09-22',
            'effective_to' => null,
            'currency_code' => 'KES',
        ]);
    }
}
