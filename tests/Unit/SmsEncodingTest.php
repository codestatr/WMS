<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SmsEncodingService;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SmsEncodingService.
 * These tests require no database — pure logic.
 */
class SmsEncodingTest extends TestCase
{
    public function test_pure_gsm7_is_detected(): void
    {
        $this->assertSame('gsm7', SmsEncodingService::detect('Hello World'));
        $this->assertSame('gsm7', SmsEncodingService::detect('Invoice INV-001 for KES 1,500'));
    }

    public function test_unicode_character_triggers_ucs2(): void
    {
        $this->assertSame('ucs2', SmsEncodingService::detect('Habari yako? ✓'));
        $this->assertSame('ucs2', SmsEncodingService::detect('مرحبا'));   // Arabic
    }

    public function test_gsm7_single_segment_limit(): void
    {
        // 160 chars exactly = 1 segment
        $msg = str_repeat('A', 160);
        $this->assertSame(1, SmsEncodingService::segmentCount($msg));
    }

    public function test_gsm7_splits_at_153_for_multipart(): void
    {
        $msg = str_repeat('A', 161);
        $this->assertSame(2, SmsEncodingService::segmentCount($msg));

        $msg306 = str_repeat('A', 306);
        $this->assertSame(2, SmsEncodingService::segmentCount($msg306));

        $msg307 = str_repeat('A', 307);
        $this->assertSame(3, SmsEncodingService::segmentCount($msg307));
    }

    public function test_ucs2_single_segment_limit(): void
    {
        // 70 chars UCS-2 = 1 segment
        $msg = str_repeat('✓', 70);
        $this->assertSame(1, SmsEncodingService::segmentCount($msg));
    }

    public function test_ucs2_splits_at_67_for_multipart(): void
    {
        $msg = str_repeat('✓', 71);
        $this->assertSame(2, SmsEncodingService::segmentCount($msg));
    }

    public function test_info_returns_expected_shape(): void
    {
        $info = SmsEncodingService::info('Hello');
        $this->assertArrayHasKey('encoding', $info);
        $this->assertArrayHasKey('segments', $info);
        $this->assertArrayHasKey('length',   $info);
        $this->assertSame('gsm7', $info['encoding']);
        $this->assertSame(1, $info['segments']);
    }

    public function test_empty_string_is_one_segment(): void
    {
        $this->assertSame(1, SmsEncodingService::segmentCount(''));
    }

    public function test_extended_gsm7_chars_count_as_two(): void
    {
        // { } [ ] \ ^ ~ | € are GSM7 extended — each counts as 2 chars
        // 80 extended chars = 160 coded chars = 1 segment
        $msg = str_repeat('{', 80);
        $this->assertSame(1, SmsEncodingService::segmentCount($msg));

        // 81 extended chars = 162 coded chars = 2 segments
        $msg2 = str_repeat('{', 81);
        $this->assertSame(2, SmsEncodingService::segmentCount($msg2));
    }
}
