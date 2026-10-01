<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class BooleanNormalizationTest extends TestCase
{
    public function test_boolish_normalizes_falsey_and_truthy_strings(): void
    {
        $this->assertFalse(boolish('0'));
        $this->assertFalse(boolish('false'));
        $this->assertFalse(boolish('off'));
        $this->assertTrue(boolish('1'));
        $this->assertTrue(boolish('true'));
        $this->assertTrue(boolish('on'));
    }
}
