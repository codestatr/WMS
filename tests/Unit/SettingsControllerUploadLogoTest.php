<?php

declare(strict_types=1);

namespace App\Controllers\Admin {
    function move_uploaded_file(string $from, string $to): bool
    {
        return copy($from, $to);
    }

    function getimagesize(string $filename): array|false
    {
        return ['mime' => 'image/png', 0 => 1, 1 => 1];
    }
}

namespace Tests\Unit {
    use App\Controllers\Admin\SettingsController;
    use App\Core\Database;
    use App\Core\Request;
    use App\Core\Response;
    use PHPUnit\Framework\TestCase;

    class SettingsControllerUploadLogoTest extends TestCase
    {
        private function setDatabaseInstance($db): void
        {
            $ref = new \ReflectionClass(Database::class);
            $prop = $ref->getProperty('instance');
            $prop->setAccessible(true);
            $prop->setValue(null, $db);
        }

        public function test_save_branding_checkbox_false_string_is_persisted_as_zero(): void
        {
            $db = $this->createMock(Database::class);
            $db->expects($this->atLeastOnce())
                ->method('statement')
                ->with(
                    $this->stringContains('INSERT INTO tenant_settings'),
                    $this->callback(function (array $bindings) {
                        return $bindings[1] === 'footer_credit_visible' && $bindings[2] === '0';
                    })
                )
                ->willReturn(1);

            $this->setDatabaseInstance($db);

            $_POST = [
                'tab' => 'branding',
                'footer_credit_visible' => 'false',
            ];
            $_GET = [];

            $request = new Request();
            $request->set('tenant', new class {
                public function id(): int { return 42; }
                public function get(string $key, mixed $default = null): mixed { return $default; }
            });
            $request->set('gate', new class {
                public function authorize(string $permission): void {}
            });

            $response = $this->createMock(Response::class);
            $response->method('redirect')->willReturnSelf();

            $controller = new SettingsController();
            $controller->save($request, $response);

            unset($_POST['tab'], $_POST['footer_credit_visible']);
        }

        public function test_upload_logo_writes_logo_path_to_tenant_settings(): void
        {
            $db = $this->createMock(Database::class);
            $expectedPath = null;

            $db->expects($this->exactly(2))
                ->method('statement')
                ->willReturnCallback(function (string $sql, array $bindings = []) use (&$expectedPath) {
                    if (str_contains($sql, 'INSERT INTO tenant_settings')) {
                        $this->assertStringContainsString('tenant_id, `key`, `value`, updated_at', $sql);
                        $this->assertSame([42, 'logo_path'], array_slice($bindings, 0, 2));
                        $this->assertMatchesRegularExpression('#^tenants/42/logo_[a-f0-9]+\.png$#', $bindings[2]);
                        $expectedPath = $bindings[2];
                        return 1;
                    }

                    $this->assertStringContainsString('UPDATE tenants SET logo_path', $sql);
                    $this->assertSame([$expectedPath, 42], $bindings);
                    return 1;
                });

            $this->setDatabaseInstance($db);

            $request = new Request();
            $request->set('tenant', new class {
                public function id(): int { return 42; }
                public function get(string $key, mixed $default = null): mixed { return $default; }
            });
            $request->set('gate', new class {
                public function authorize(string $permission): void {}
            });

            $tmp = __DIR__ . '/fixtures/test-logo.png';
            file_put_contents($tmp, 'fake png data');
            $_FILES['logo'] = [
                'name' => 'brand.png',
                'type' => 'image/png',
                'tmp_name' => $tmp,
                'error' => UPLOAD_ERR_OK,
                'size' => 1024,
            ];

            $response = $this->createMock(Response::class);
            $response->method('redirect')->willReturnSelf();

            $controller = new SettingsController();
            $controller->uploadLogo($request, $response);

            unset($_FILES['logo']);
        }
    }
}
