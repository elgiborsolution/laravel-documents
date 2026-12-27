<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

use InvalidArgumentException;

/** bcmath decimal strings only: money never passes through float. */
final class Money
{
    private const PATTERN = '/^-?\d{1,30}(\.\d{1,12})?$/';

    public static function isDecimal(mixed $value): bool
    {
        return (is_string($value) && preg_match(self::PATTERN, $value) === 1) || is_int($value);
    }

    /** Validates and returns the canonical string ("1500", "1500.5"); floats are rejected. */
    public static function of(mixed $value, string $field = 'amount'): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1) {
            throw new InvalidArgumentException("{$field} must be a decimal string (got ".get_debug_type($value).').');
        }

        return $value;
    }

    /**
     * The value as a bcmath operand (callers pass validated decimal strings).
     *
     * @return numeric-string
     */
    public static function n(string $value): string
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Not a decimal string.');
        }

        return $value;
    }

    /** Round half away from zero to $scale decimals. */
    public static function round(string $value, int $scale): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';
        $shifted = str_starts_with($value, '-') ? bcsub(self::n($value), self::n($half), $scale + 1) : bcadd(self::n($value), self::n($half), $scale + 1);

        return bcadd($shifted, '0', $scale);
    }

    public static function add(string $a, string $b, int $scale): string
    {
        return bcadd(self::n($a), self::n($b), $scale);
    }

    public static function sub(string $a, string $b, int $scale): string
    {
        return bcsub(self::n($a), self::n($b), $scale);
    }

    public static function mul(string $a, string $b, int $scale): string
    {
        return self::round(bcmul(self::n($a), self::n($b), $scale + 4), $scale);
    }

    /** |a × b / 100 − c| < one unit at $scale: a tax amount any rounding direction could produce. */
    public static function withinOneUnitOfPercent(string $base, string $rate, string $amount, int $scale): bool
    {
        $exact = bcdiv(bcmul(self::n($base), self::n($rate), $scale + 6), '100', $scale + 6);
        $diff = ltrim(bcsub($exact, self::n($amount), $scale + 6), '-');
        $unit = $scale === 0 ? '1' : '0.'.str_repeat('0', $scale - 1).'1';

        return bccomp(self::n($diff), self::n($unit), $scale + 6) < 0;
    }

    /** Number of decimals after trailing zeros are dropped: "10.50" -> 1, "10.019" -> 3, "7" -> 0. */
    public static function decimals(string $value): int
    {
        $frac = explode('.', $value)[1] ?? '';

        return strlen(rtrim($frac, '0'));
    }

    /** Whether the value is exact at $scale (no digits that rounding or truncation would hide). */
    public static function fits(string $value, int $scale): bool
    {
        return self::decimals($value) <= $scale;
    }

    /** config('documents.money.scale'), or 2 outside a Laravel app. */
    public static function scale(): int
    {
        return function_exists('app') && app()->bound('config') ? (int) config('documents.money.scale', 2) : 2;
    }

    public static function equals(string $a, string $b, int $scale): bool
    {
        return bccomp(self::n($a), self::n($b), $scale) === 0;
    }

    public static function isZero(string $value): bool
    {
        return bccomp(self::n($value), '0', 12) === 0;
    }

    /**
     * "Rp 1.500.000" / "Rp 1.500.000,50" (id) or "Rp 1,500,000.50" (en), at documents.money.scale decimals. Decimals
     * are shown only when non-zero for IDR; other currencies always show them ("USD 1,500.00").
     */
    public static function format(string $value, string $currency = 'IDR', string $locale = 'id', ?int $scale = null): string
    {
        $amount = self::amount($value, $currency, $locale, $scale);
        $symbol = $currency === 'IDR' ? 'Rp' : $currency;

        return str_starts_with($amount, '-') ? '-'.$symbol.' '.substr($amount, 1) : $symbol.' '.$amount;
    }

    /**
     * The number part of format(): "1.500.000", "11.495,50" (id) for money columns. Shown at documents.money.scale;
     * a value with more decimals than that is rejected rather than shown as a different number.
     */
    public static function amount(string $value, string $currency = 'IDR', string $locale = 'id', ?int $scale = null): string
    {
        $value = self::of($value);
        $scale ??= self::scale();
        if (! self::fits($value, $scale)) {
            throw new InvalidArgumentException("Money value {$value} has more than {$scale} decimals.");
        }
        $parts = explode('.', bcadd(self::n(ltrim($value, '-')), '0', $scale));
        $int = $parts[0];
        $frac = $parts[1] ?? '';
        $negative = str_starts_with($value, '-') && ! self::isZero($value);
        $showFraction = $frac !== '' && ($currency !== 'IDR' || trim($frac, '0') !== '');
        [$thousands, $decimal] = $locale === 'id' ? ['.', ','] : [',', '.'];

        return ($negative ? '-' : '').self::group($int, $thousands).($showFraction ? $decimal.$frac : '');
    }

    /** Plain number without currency, trailing zeros trimmed: "2,5" (id) / "2.5" (en), "1.000". */
    public static function number(string $value, string $locale = 'id'): string
    {
        $value = self::of($value);
        $negative = str_starts_with($value, '-');
        $parts = explode('.', ltrim($value, '-'));
        $frac = rtrim($parts[1] ?? '', '0');
        [$thousands, $decimal] = $locale === 'id' ? ['.', ','] : [',', '.'];

        return ($negative ? '-' : '').self::group($parts[0], $thousands).($frac !== '' ? $decimal.$frac : '');
    }

    private static function group(string $int, string $separator): string
    {
        $int = ltrim($int, '0') ?: '0';

        return strrev(implode($separator, str_split(strrev($int), 3)));
    }
}
