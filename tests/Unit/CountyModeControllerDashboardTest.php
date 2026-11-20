<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\CountyModeController;
use App\Core\Application;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\TestCase;

class CountyModeControllerDashboardTest extends TestCase
{
    private function setDatabaseInstance($db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_dashboard_shows_compliance_overview(): void
    {
        $db = $this->createMock(Database::class);

        $db->method('select')->willReturnCallback(function (string $sql) {
            if (str_contains($sql, "SELECT id,name,slug,status,currency_code")) {
                return [
                    ['id' => 10, 'name' => 'Alpha Waste', 'slug' => 'alpha', 'status' => 'active', 'currency_code' => 'KES'],
                    ['id' => 11, 'name' => 'Bravo Waste', 'slug' => 'bravo', 'status' => 'active', 'currency_code' => 'KES'],
                ];
            }

            if (str_contains($sql, 'FROM tenants t LEFT JOIN waste_records')) {
                return [
                    ['operator_name' => 'Alpha Waste', 'kg' => 540.0, 'levy_minor' => 0],
                    ['operator_name' => 'Bravo Waste', 'kg' => 320.0, 'levy_minor' => 0],
                ];
            }

            if (str_contains($sql, 'SELECT p.permit_type')) {
                return [
                    ['permit_type' => 'Waste carrier', 'permit_number' => 'WC-77', 'expiry_date' => '2026-10-20', 'operator_name' => 'Alpha Waste'],
                    ['permit_type' => 'Transport permit', 'permit_number' => 'TP-11', 'expiry_date' => '2026-10-30', 'operator_name' => 'Bravo Waste'],
                ];
            }

            return [];
        });

        $db->method('selectOne')->willReturnCallback(function (string $sql) {
            if (str_contains($sql, 'total_customers')) {
                return [
                    'total_customers' => 520,
                    'active_subs' => 90,
                    'revenue_month' => 12500000,
                    'collections_today' => 18,
                    'waste_month_kg' => 860,
                ];
            }

            if (str_contains($sql, 'total_levy')) {
                return ['total_levy' => 0, 'total_kg' => 860];
            }

            return [];
        });

        $this->setDatabaseInstance($db);
        new \App\Core\Translator(dirname(__DIR__, 2) . '/lang', 'en', $db);

        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 99,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('user', ['name' => 'County admin', 'role_slug' => 'county-admin']);
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $result = (new CountyModeController())->dashboard($request, $response);

        $this->assertStringContainsString('Compliance overview', $result->getBody());
        $this->assertStringContainsString('County Dashboard', $result->getBody());
        $this->assertStringContainsString('Expiring permits', $result->getBody());
        $this->assertStringContainsString('Active operators', $result->getBody());
    }

    public function test_compliance_uses_live_waste_schema_columns(): void
    {
        $db = $this->createMock(Database::class);
        $db->method('select')->willReturnCallback(function (string $sql) {
            if (str_contains($sql, "SELECT id,name,slug,status,currency_code")) {
                return [
                    ['id' => 10, 'name' => 'Alpha Waste', 'slug' => 'alpha', 'status' => 'active', 'currency_code' => 'KES'],
                ];
            }

            $this->assertStringNotContainsString('recorded_at', $sql);
            $this->assertStringNotContainsString('levy_amount_minor', $sql);
            $this->assertStringContainsString('trip_date', $sql);
            return [[ 'operator_name' => 'Alpha Waste', 'customers' => 5, 'completed_tasks' => 4, 'missed_tasks' => 1, 'waste_kg' => 120.0, 'levy_minor' => 0 ]];
        });

        $this->setDatabaseInstance($db);
        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 99,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('user', ['name' => 'County admin', 'role_slug' => 'county-admin']);
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $result = (new CountyModeController())->compliance($request, $response);

        $this->assertStringContainsString('Compliance Report', $result->getBody());
    }

    public function test_report_service_uses_live_waste_schema_columns(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('select')
            ->with($this->callback(function (string $sql): bool {
                $this->assertStringNotContainsString('recorded_at', $sql);
                $this->assertStringNotContainsString('levy_amount_minor', $sql);
                $this->assertStringContainsString('trip_date', $sql);
                return true;
            }), [42, '2026-09-01', '2026-09-30']);

        $svc = new \App\Services\ReportService($db);
        $svc->wasteSummary(42, '2026-09-01', '2026-09-30');
    }

    public function test_county_levy_recalculation_uses_trip_date_field(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('select')
            ->with($this->callback(function (string $sql): bool {
                $this->assertStringNotContainsString('recorded_at', $sql);
                $this->assertStringContainsString('trip_date', $sql);
                return true;
            }), [42, 2026, 9]);

        $db->method('selectOne')->willReturn(null);

        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 42,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('user', ['name' => 'County admin', 'role_slug' => 'county-admin']);
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });
        $_POST['month'] = '2026-09';

        $this->setDatabaseInstance($db);
        $response = new Response(new Application(dirname(__DIR__, 2)));
        $controller = new \App\Controllers\Admin\CountyLevyController();
        $controller->recalculate($request, $response);
        unset($_POST['month']);
    }

    public function test_api_list_waste_records_uses_live_trip_date_fields(): void
    {
        $db = $this->createMock(Database::class);
        $db->method('scalar')->willReturn(1);
        $db->expects($this->once())
            ->method('select')
            ->with($this->callback(function (string $sql): bool {
                $this->assertStringNotContainsString('recorded_at', $sql);
                $this->assertStringNotContainsString('levy_amount_minor', $sql);
                $this->assertStringContainsString('trip_date', $sql);
                return true;
            }), [42, '2026-09-01', '2026-09-30', 20, 0]);

        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 42,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('api_token', ['scopes' => json_encode(['waste:read'])]);

        $previousGet = $_GET;
        $_GET = [
            'from' => '2026-09-01',
            'to' => '2026-09-30',
            'page' => 1,
            'per_page' => 20,
        ];

        try {
            $this->setDatabaseInstance($db);
            $response = new Response(new Application(dirname(__DIR__, 2)));
            $controller = new \App\Controllers\Api\AdminApiController();
            $controller->listWasteRecords($request, $response);
        } finally {
            $_GET = $previousGet;
        }
    }

    public function test_operators_list_uses_database_instance_and_renders_operator_names(): void
    {
        $db = $this->createMock(Database::class);
        $db->method('select')->willReturn([
            ['id' => 10, 'name' => 'Alpha Waste', 'slug' => 'alpha', 'status' => 'active', 'currency_code' => 'KES'],
        ]);
        $db->method('scalar')->willReturnOnConsecutiveCalls(15, 8, 1500000);

        $this->setDatabaseInstance($db);

        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 99,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('user', ['name' => 'County admin', 'role_slug' => 'county-admin']);
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $result = (new CountyModeController())->operators($request, $response);

        $this->assertStringContainsString('Alpha Waste', $result->getBody());
        $this->assertStringContainsString('Operators in County', $result->getBody());
    }

    public function test_api_create_waste_record_uses_submitted_trip_date(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('insert')
            ->with($this->callback(function (string $sql): bool {
                $this->assertStringContainsString('trip_date', $sql);
                $this->assertStringNotContainsString('CURDATE()', $sql);
                return true;
            }), $this->callback(function (array $args): bool {
                $this->assertSame(42, $args[0]);
                $this->assertSame('2026-09-15', $args[6]);
                return true;
            }));

        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 42,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('api_token', ['scopes' => json_encode(['waste:write'])]);

        $previousPost = $_POST;
        $_POST = [
            'waste_category_id' => 8,
            'weight_kg' => 185.5,
            'vehicle_id' => 5,
            'driver_id' => 12,
            'facility_id' => 3,
            'trip_date' => '2026-09-15',
        ];

        try {
            $this->setDatabaseInstance($db);
            $response = new Response(new Application(dirname(__DIR__, 2)));
            $controller = new \App\Controllers\Api\AdminApiController();
            $result = $controller->createWasteRecord($request, $response);
            $this->assertSame(201, $result->getStatus());
        } finally {
            $_POST = $previousPost;
        }
    }

    public function test_api_create_waste_record_requires_category_id(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->never())->method('insert');

        $request = new Request();
        $request->set('tenant', new \App\Core\TenantScope([
            'id' => 42,
            'name' => 'Nairobi County',
            'type' => 'county',
            'admin_area_id' => 7,
            'currency_code' => 'KES',
            'product_name' => 'East Africa WMS',
            'logo_path' => null,
            'footer_credit_visible' => 1,
        ]));
        $request->set('api_token', ['scopes' => json_encode(['waste:write'])]);

        $previousPost = $_POST;
        $_POST = [
            'weight_kg' => 185.5,
            'trip_date' => '2026-09-15',
        ];

        try {
            $this->setDatabaseInstance($db);
            $response = new Response(new Application(dirname(__DIR__, 2)));
            $controller = new \App\Controllers\Api\AdminApiController();
            $result = $controller->createWasteRecord($request, $response);
            $this->assertSame(422, $result->getStatus());
            $this->assertStringContainsString('waste_category_id', $result->getBody());
        } finally {
            $_POST = $previousPost;
        }
    }
}
