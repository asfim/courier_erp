<?php

namespace App\Support\Money;

final class Money
{
    private const SCALE = 2;

    public static function add(string|int|float $a, string|int|float $b): string
    {
        return bcadd(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function sub(string|int|float $a, string|int|float $b): string
    {
        return bcsub(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function mul(string|int|float $a, string|int|float $b): string
    {
        return bcmul(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function div(string|int|float $a, string|int|float $b): string
    {
        $divisor = self::normalize($b);
        if (bccomp($divisor, '0.00', self::SCALE) === 0) {
            throw new \InvalidArgumentException('Division by zero in monetary calculation.');
        }

        return bcdiv(self::normalize($a), $divisor, self::SCALE);
    }

    public static function compare(string|int|float $a, string|int|float $b): int
    {
        return bccomp(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function format(string|int|float|null $amount, ?string $currency = null): string
    {
        $symbol = $currency ?? config('erp.currency_symbol', '৳');
        $normalized = self::normalize($amount ?? 0);

        return $symbol.' '.number_format((float) $normalized, self::SCALE, '.', ',');
    }

    public static function normalize(string|int|float $amount): string
    {
        if (is_string($amount)) {
            $cleaned = trim(str_replace(',', '', $amount));
            if (is_numeric($cleaned)) {
                return bcadd($cleaned, '0', self::SCALE);
            }
        }

        return number_format((float) $amount, self::SCALE, '.', '');
    }
}
