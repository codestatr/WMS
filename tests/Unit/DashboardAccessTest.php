<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\DashboardController;
use App\Core\Application;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\TestCase;

class DashboardAccessTest extends TestCase
{
    public function test_customer_role_is_sent_to_customer_portal_login(): void
    {
        $request = new Request();
        $request->set('user', ['role_slug' => 'customer']);
        $response = new Response(new Application(dirname(__DIR__, 2)));

        $result = (new DashboardController())->index($request, $response);

        $this->assertSame(302, $result->getStatus());
        $this->assertStringEndsWith('/portal/login', $result->getHeaders()['Location'] ?? '');
    }

    public function test_staff_dashboard_requires_reports_permission(): void
    {
        $request = new Request();
        $request->set('user', ['role_slug' => 'driver']);
        $request->set('gate', new class {
            public function authorize(string $permission): void
            {
                throw new \App\Core\Exceptions\AuthorizationException('denied');
            }
        });
        $response = new Response(new Application(dirname(__DIR__, 2)));

        $this->expectException(\App\Core\Exceptions\AuthorizationException::class);
        (new DashboardController())->index($request, $response);
    }
}
