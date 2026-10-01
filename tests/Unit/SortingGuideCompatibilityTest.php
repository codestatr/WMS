<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Public\PublicController;
use App\Core\Application;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use PHPUnit\Framework\TestCase;

class SortingGuideCompatibilityTest extends TestCase
{
    private function setDatabaseInstance(Database $db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_public_sorting_guide_uses_live_schema_columns(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('select')
            ->with(
                $this->callback(function (string $sql) {
                    $this->assertStringContainsString('item_name', $sql);
                    $this->assertStringContainsString('how_to_dispose', $sql);
                    $this->assertStringNotContainsString('sg.name', $sql);
                    return true;
                }),
                $this->anything()
            )
            ->willReturn([]);

        $this->setDatabaseInstance($db);
        new Translator(dirname(__DIR__, 2) . '/lang', 'en');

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

        $controller->sortingGuide($request, $response);
    }
}
