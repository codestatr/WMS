<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\TenantScope;
use PHPUnit\Framework\TestCase;

class TenantScopeConfigTest extends TestCase
{
    public function test_footer_credit_visible_parses_boolean_like_strings_safely(): void
    {
        $disabled = new TenantScope([
            'id' => 42,
            'name' => 'Demo Waste',
            'footer_credit_visible' => 'false',
        ]);

        $this->assertFalse($disabled->footerCreditVisible());

        $alsoDisabled = new TenantScope([
            'id' => 42,
            'name' => 'Demo Waste',
            'footer_credit_visible' => 'off',
        ]);

        $this->assertFalse($alsoDisabled->footerCreditVisible());

        $enabled = new TenantScope([
            'id' => 42,
            'name' => 'Demo Waste',
            'footer_credit_visible' => '1',
        ]);

        $this->assertTrue($enabled->footerCreditVisible());
    }
}
