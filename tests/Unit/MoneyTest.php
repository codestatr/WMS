<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Money;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for App\Core\Money.
 * Verifies minor-unit arithmetic, formatting, and currency handling.
 */
class MoneyTest extends TestCase
{
    public function test_from_minor_units(): void
    {
        $m = Money::fromMinor(150000, 'KES');
        $this->assertSame(150000, $m->minor());
        $this->assertSame('KES', $m->currency());
    }

    public function test_add_same_currency(): void
    {
        $a = Money::fromMinor(100, 'KES');
        $b = Money::fromMinor(50,  'KES');
        $this->assertSame(150, $a->add($b)->minor());
    }

    public function test_subtract(): void
    {
        $a = Money::fromMinor(200, 'KES');
        $b = Money::fromMinor(75,  'KES');
        $this->assertSame(125, $a->subtract($b)->minor());
    }

    public function test_subtract_cannot_go_negative(): void
    {
        $a = Money::fromMinor(50, 'KES');
        $b = Money::fromMinor(75, 'KES');
        $this->expectException(\InvalidArgumentException::class);
        $a->subtract($b);
    }

    public function test_add_different_currency_throws(): void
    {
        $a = Money::fromMinor(100, 'KES');
        $b = Money::fromMinor(100, 'UGX');
        $this->expectException(\InvalidArgumentException::class);
        $a->add($b);
    }

    public function test_is_zero(): void
    {
        $this->assertTrue(Money::fromMinor(0, 'KES')->isZero());
        $this->assertFalse(Money::fromMinor(1, 'KES')->isZero());
    }

    public function test_format_kes(): void
    {
        $m = Money::fromMinor(123456, 'KES');
        $formatted = $m->format();
        $this->assertStringContainsString('1,234', $formatted);
    }

    public function test_multiply(): void
    {
        $m = Money::fromMinor(1000, 'KES');
        $this->assertSame(3000, $m->multiply(3)->minor());
    }

    public function test_percent(): void
    {
        $m = Money::fromMinor(10000, 'KES');
        // 16% of KES 100.00 = KES 16.00 = 1600 minor
        $this->assertSame(1600, $m->percent(16)->minor());
    }
}
