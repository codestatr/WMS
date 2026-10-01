<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\CountyLevyController;
use App\Controllers\Admin\PermitController;
use App\Core\Application;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\TestCase;

class PermitLevySchemaContractTest extends TestCase
{
    private function setDatabaseInstance($db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_permit_index_uses_live_permit_columns(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->exactly(2))
            ->method('select')
            ->willReturnCallback(function (string $sql, array $bindings = []) {
                if (str_contains($sql, 'issued_at AS issued_date') && str_contains($sql, 'expires_at AS expiry_date')) {
                    $this->assertSame([42, 30, 0], $bindings);
                    return [];
                }
                if (str_contains($sql, 'SELECT DISTINCT permit_type')) {
                    $this->assertSame([42], $bindings);
                    return [];
                }
                $this->fail('Unexpected select SQL: ' . $sql);
            });
        $db->expects($this->once())
            ->method('selectOne')
            ->with(
                $this->callback(fn(string $sql) => str_contains($sql, 'SUM(expires_at < CURDATE())')),
                [42]
            )
            ->willReturn(['expired_count' => 0, 'expiring_30' => 0]);
        $db->expects($this->once())
            ->method('scalar')
            ->with(
                $this->stringContains('COUNT(*) FROM permits'),
                [42]
            )
            ->willReturn(0);

        $this->setDatabaseInstance($db);

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function currencyCode(): string { return 'KES'; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
        });
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });

        $response = $this->createMock(Response::class);
        $response->method('view')->willReturnSelf();

        $controller = new PermitController();
        $controller->index($request, $response);
    }

    public function test_county_levy_index_uses_live_levy_columns(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('select')
            ->with(
                $this->callback(fn(string $sql) => str_contains($sql, 'cl.type AS levy_type') && str_contains($sql, 'cl.rate AS rate_minor_per_kg') && str_contains($sql, 'cl.effective_until AS effective_to')),
                [42]
            )
            ->willReturn([]);
        $db->expects($this->once())
            ->method('selectOne')
            ->with(
                $this->callback(fn(string $sql) => str_contains($sql, 'SUM(wr.weight_kg),0') && str_contains($sql, 'total_kg')),
                [42]
            )
            ->willReturn(['total_kg' => 0, 'total_levy_minor' => 0]);

        $this->setDatabaseInstance($db);

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function currencyCode(): string { return 'KES'; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
        });
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });

        $response = $this->createMock(Response::class);
        $response->method('view')->willReturnSelf();

        $controller = new CountyLevyController();
        $controller->index($request, $response);
    }
}
