<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\AnnouncementController;
use App\Controllers\Public\PublicController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Application;
use App\Core\Session;
use PHPUnit\Framework\TestCase;

class AnnouncementCompatibilityTest extends TestCase
{
    private function setDatabaseInstance(Database $db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_public_announcements_query_uses_published_at_column(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('select')
            ->with($this->callback(function (string $sql) {
                $this->assertStringContainsString('published_at', $sql);
                $this->assertStringNotContainsString('is_published', $sql);
                return true;
            }), $this->anything());

        $this->setDatabaseInstance($db);

        new \App\Core\Translator(dirname(__DIR__, 2) . '/lang', 'en');

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
            public function productName(): string { return 'Test Tenant'; }
            public function primaryColor(): ?string { return null; }
            public function logoPath(): ?string { return null; }
            public function footerCreditVisible(): bool { return false; }
        });
        $request->set('locale', 'en');

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $controller = new PublicController();

        $controller->announcements($request, $response);
    }

    public function test_admin_announcement_index_filters_on_published_at(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('scalar')
            ->with($this->callback(function (string $sql) {
                $this->assertStringContainsString('published_at', $sql);
                $this->assertStringNotContainsString('is_published', $sql);
                return true;
            }), $this->anything())
            ->willReturn(0);

        $db->expects($this->once())
            ->method('select')
            ->with($this->callback(function (string $sql) {
                $this->assertStringContainsString('published_at', $sql);
                $this->assertStringNotContainsString('is_published', $sql);
                return true;
            }), $this->anything())
            ->willReturn([]);

        $this->setDatabaseInstance($db);

        $_GET['status'] = 'published';

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
        });
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });
        $request->set('locale', 'en');

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $controller = new AnnouncementController();

        $controller->index($request, $response);
    }

    public function test_pin_toggle_updates_is_pinned_flag(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('scalar')
            ->with(
                $this->stringContains('FROM announcements WHERE id=? AND tenant_id=? LIMIT 1'),
                [12, 42]
            )
            ->willReturn(['id' => 12]);

        $db->expects($this->once())
            ->method('statement')
            ->with(
                $this->callback(function (string $sql) {
                    $this->assertStringContainsString('is_pinned', $sql);
                    return true;
                }),
                $this->anything()
            );

        $this->setDatabaseInstance($db);

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
        });
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });
        $request->setRouteParams(['id' => 12]);

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $controller = new AnnouncementController();

        $controller->togglePin($request, $response);
    }

    public function test_store_persists_pinned_flag(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('insert')
            ->with(
                $this->callback(function (string $sql) {
                    $this->assertStringContainsString('is_pinned', $sql);
                    return true;
                }),
                $this->callback(function (array $params) {
                    $this->assertSame(1, (int) $params[8]);
                    $this->assertSame(7, (int) $params[9]);
                    return true;
                })
            );

        $this->setDatabaseInstance($db);

        $_POST['title'] = 'Pinned Notice';
        $_POST['body'] = 'Important update';
        $_POST['type'] = 'general';
        $_POST['audience'] = 'all';
        $_POST['is_pinned'] = '1';

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function get(string $key, mixed $default = null): mixed { return $default; }
        });
        $request->set('gate', new class {
            public function authorize(string $permission): void {}
            public function allows(string $permission): bool { return true; }
        });
        Session::set('user_id', 7);

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $controller = new AnnouncementController();

        $controller->store($request, $response);

        unset($_POST['title'], $_POST['body'], $_POST['type'], $_POST['audience'], $_POST['is_pinned']);
    }
}
