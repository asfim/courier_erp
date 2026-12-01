<?php

namespace Tests\Unit;

use App\Modules\Identity\Services\TwoFactorService;
use App\Support\Money\Money;
use PHPUnit\Framework\TestCase;

class MoneyAndTwoFactorTest extends TestCase
{
    public function test_money_arithmetic_is_exact_decimal(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('1880.00', Money::sub('2000.00', Money::add('100.00', '20.00')));
        $this->assertSame('375.00', Money::mul('150.00', '2.50'));
        $this->assertSame('33.33', Money::div('100.00', '3.00'));
    }

    public function test_money_division_by_zero_throws_exception(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::div('100.00', '0.00');
    }

    public function test_two_factor_totp_generates_and_verifies_six_digit_codes(): void
    {
        $service = new TwoFactorService;
        $secret = $service->generateSecret();

        $this->assertSame(32, strlen($secret));
        $timestamp = 1764576000;
        $slice = (int) floor($timestamp / 30);
        $code = $service->generateTotp($secret, $slice);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue($service->verifyCode($secret, $code, 1, $timestamp));
        $this->assertTrue($service->verifyCode($secret, $code, 1, $timestamp + 25));
        $this->assertFalse($service->verifyCode($secret, '000000', 0, $timestamp) && $code !== '000000');
    }
}
