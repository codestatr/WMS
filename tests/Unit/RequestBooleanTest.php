<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Request;
use PHPUnit\Framework\TestCase;

class RequestBooleanTest extends TestCase
{
    public function test_bool_parses_false_like_strings_and_true_like_strings(): void
    {
        $_POST['cancel_immediately'] = 'false';
        $_GET['newsletter'] = '1';
        $_POST['force_sync'] = '0';
        $_GET['marketing_opt_in'] = 'on';

        $request = new Request();

        $this->assertFalse($request->bool('cancel_immediately'));
        $this->assertTrue($request->bool('newsletter'));
        $this->assertFalse($request->bool('force_sync'));
        $this->assertTrue($request->bool('marketing_opt_in'));

        unset($_POST['cancel_immediately'], $_POST['force_sync'], $_GET['newsletter'], $_GET['marketing_opt_in']);
    }
}
