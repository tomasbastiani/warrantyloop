<?php

namespace Tests\Unit;

use App\Services\SerialValidator;
use PHPUnit\Framework\TestCase;

class SerialValidatorTest extends TestCase
{
    public function test_normalize(): void
    {
        $this->assertSame('FA-TP650-0001', SerialValidator::normalize('  fa-tp650 - 0001 '));
        $this->assertSame('AB-12', SerialValidator::normalize('ab---12'));
        $this->assertSame('X1', SerialValidator::normalize('-x1-'));
        $this->assertSame('ABC123', SerialValidator::normalize("abc\t12 3"));
    }

    public function test_pattern_validity(): void
    {
        $this->assertTrue(SerialValidator::isValidPattern('FA-AT12-\d{6}'));
        $this->assertFalse(SerialValidator::isValidPattern('FA-(\d+'));
        $this->assertFalse(SerialValidator::isValidPattern(''));
    }
}
