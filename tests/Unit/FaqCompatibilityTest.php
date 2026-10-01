<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Public\PublicController;
use App\Core\Application;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PHPUnit\Framework\TestCase;

class FaqCompatibilityTest extends TestCase
{
    private function setDatabaseInstance(Database $db): void
    {
        $ref = new \ReflectionClass(Database::class);
        $prop = $ref->getProperty('instance');
        $prop->setAccessible(true);
        $prop->setValue(null, $db);
    }

    public function test_public_faq_reads_locale_metadata_and_translations(): void
    {
        $db = $this->createMock(Database::class);
        $db->expects($this->once())
            ->method('select')
            ->with(
                $this->callback(function (string $sql): bool {
                    $this->assertStringContainsString('locale_code', $sql);
                    $this->assertStringContainsString('translations', $sql);
                    return true;
                }),
                [42]
            )
            ->willReturn([
                [
                    'id' => 1,
                    'tenant_id' => 42,
                    'locale_code' => 'en',
                    'question' => 'What is this?',
                    'answer' => 'This is a test.',
                    'translations' => json_encode([
                        'sw' => [
                            'question' => 'Hili ni nini?',
                            'answer' => 'Hili ni jaribio.',
                        ],
                    ]),
                    'category' => 'General',
                    'sort_order' => 10,
                    'is_active' => 1,
                ],
            ]);

        $this->setDatabaseInstance($db);
        new \App\Core\Translator(dirname(__DIR__, 2) . '/lang', 'sw', $db);

        $request = new Request();
        $request->set('tenant', new class {
            public function id(): int { return 42; }
            public function productName(): string { return 'Test Tenant'; }
            public function primaryColor(): ?string { return null; }
            public function logoPath(): ?string { return null; }
            public function footerCreditVisible(): bool { return false; }
        });
        $request->set('locale', 'sw');

        $response = new Response(new Application(dirname(__DIR__, 2)));
        $result = (new PublicController())->faq($request, $response);

        $this->assertStringContainsString('Hili ni nini?', $result->getBody());
        $this->assertStringContainsString('Hili ni jaribio.', $result->getBody());
    }
}
