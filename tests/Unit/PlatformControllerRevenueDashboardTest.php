<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\PlatformController;
use App\Core\Application;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\TestCase;

class PlatformControllerRevenueDashboardTest extends TestCase
{
    private function setDatabaseInstance($db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_dashboard_shows_platform_revenue_summary(): void
    {
        $db = $this->createMock(Database::class);

        $db->method('selectOne')->willReturnCallback(function (string $sql) {
            if (str_contains($sql, 'COUNT(*) AS total')) {
                return [
                    'total' => 5,
                    'active' => 3,
                    'trial' => 1,
                    'suspended' => 1,
                    'cancelled' => 0,
                    'operators' => 4,
                    'counties' => 1,
                    'platform_count' => 1,
                ];
            }

            if (str_contains($sql, 'SUM(amount_minor)')) {
                return ['revenue_month' => 2500000, 'revenue_total' => 18000000];
            }

            if (str_contains($sql, 'feature_flags')) {
                return ['total' => 7, 'enabled' => 4];
            }

            return ['total' => 0];
        });

        $db->method('select')->willReturnCallback(function (string $sql) {
            if (str_contains($sql, 'GROUP BY DATE_FORMAT')) {
                return [
                    ['month' => '2025-08', 'total_minor' => 1800000],
                    ['month' => '2025-09', 'total_minor' => 2500000],
                ];
            }

            return [
                ['id' => 1, 'name' => 'Alpha Waste', 'slug' => 'alpha', 'type' => 'operator', 'status' => 'active', 'plan' => 'standard', 'country' => 'KE', 'created_at' => '2025-01-01 00:00:00'],
                ['id' => 2, 'name' => 'Beta Waste', 'slug' => 'beta', 'type' => 'operator', 'status' => 'trial', 'plan' => 'growth', 'country' => 'UG', 'created_at' => '2025-01-02 00:00:00'],
            ];
        });

        $db->method('scalar')->willReturnCallback(function (string $sql) {
            if (str_contains($sql, 'notification_queue')) return 7;
            if (str_contains($sql, 'webhook_deliveries')) return 3;
            if (str_contains($sql, 'tax_invoice_queue')) return 2;
            if (str_contains($sql, 'iot_dead_letter')) return 1;
            if (str_contains($sql, 'audit_logs')) return 12;
            return 0;
        });

        $this->setDatabaseInstance($db);

        new \App\Core\Translator(dirname(__DIR__, 2) . '/lang', 'en', $db);

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 99; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
        });
        $request->set('user', ['role_slug' => 'platform-admin']);
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });

        $app = new Application(dirname(__DIR__, 2));
        $response = new Response($app);

        $controller = new PlatformController();
        $result = $controller->dashboard($request, $response);

        $this->assertStringContainsString('Platform Revenue', $result->getBody());
        $this->assertStringContainsString('Revenue trend', $result->getBody());
        $this->assertStringContainsString('Feature flags', $result->getBody());
        $this->assertStringContainsString('KSh', $result->getBody());
    }

    public function test_set_global_flag_respects_false_string_values(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('statement')
            ->with(
                $this->stringContains('INSERT INTO feature_flags'),
                ['iot_enabled', 0]
            );

        $this->setDatabaseInstance($db);

        $_POST['flag'] = 'iot_enabled';
        $_POST['enabled'] = 'false';

        $request = new Request();
        $response = new Response(new Application(dirname(__DIR__, 2)));

        (new PlatformController())->setGlobalFlag($request, $response);

        unset($_POST['flag'], $_POST['enabled']);
    }
}
