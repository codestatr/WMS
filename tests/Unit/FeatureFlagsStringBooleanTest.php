<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Database;
use App\Services\FeatureFlags;
use PHPUnit\Framework\TestCase;

class FeatureFlagsStringBooleanTest extends TestCase
{
    private function setDatabaseInstance($db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_enabled_normalizes_string_boolean_values_from_database(): void
    {
        $db = $this->createMock(Database::class);

        $db->method('selectOne')->willReturnCallback(function (string $sql, array $params = []) {
            $flag = $params[1] ?? null;

            if ($flag === 'iot_enabled') {
                return ['enabled' => 'false'];
            }

            if ($flag === 'rewards_enabled') {
                return ['enabled' => 'true'];
            }

            return null;
        });

        $this->setDatabaseInstance($db);

        $flags = new FeatureFlags($db);

        $this->assertFalse($flags->enabled('iot_enabled', 42));
        $this->assertTrue($flags->enabled('rewards_enabled', 42));
    }
}
