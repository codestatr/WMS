<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    public function test_required_rule_fails_on_empty(): void
    {
        $errors = Validator::make(['name' => ''], ['name' => ['required']]);
        $this->assertArrayHasKey('name', $errors);
    }

    public function test_required_rule_passes_on_value(): void
    {
        $errors = Validator::make(['name' => 'John'], ['name' => ['required']]);
        $this->assertArrayNotHasKey('name', $errors);
    }

    public function test_max_length_fails(): void
    {
        $errors = Validator::make(['name' => str_repeat('a', 201)], ['name' => ['max:200']]);
        $this->assertArrayHasKey('name', $errors);
    }

    public function test_email_rule(): void
    {
        $errors = Validator::make(['email' => 'not-an-email'], ['email' => ['email']]);
        $this->assertArrayHasKey('email', $errors);

        $errors = Validator::make(['email' => 'user@example.com'], ['email' => ['email']]);
        $this->assertArrayNotHasKey('email', $errors);
    }

    public function test_numeric_rule(): void
    {
        $errors = Validator::make(['amount' => 'abc'], ['amount' => ['numeric']]);
        $this->assertArrayHasKey('amount', $errors);

        $errors = Validator::make(['amount' => '123.45'], ['amount' => ['numeric']]);
        $this->assertArrayNotHasKey('amount', $errors);
    }

    public function test_min_rule(): void
    {
        $errors = Validator::make(['age' => '5'], ['age' => ['min:10']]);
        $this->assertArrayHasKey('age', $errors);

        $errors = Validator::make(['age' => '10'], ['age' => ['min:10']]);
        $this->assertArrayNotHasKey('age', $errors);
    }

    public function test_multiple_rules_collect_all_errors(): void
    {
        $errors = Validator::make(
            ['name' => '', 'email' => 'bad'],
            ['name' => ['required'], 'email' => ['required', 'email']]
        );
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('email', $errors);
    }

    public function test_empty_rules_returns_no_errors(): void
    {
        $errors = Validator::make(['name' => 'John'], []);
        $this->assertEmpty($errors);
    }
}
