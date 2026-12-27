<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Unit;

use ElgiborSolution\Documents\Support\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_idr_formatting(): void
    {
        $this->assertSame('Rp 1.500.000', Money::format('1500000.00'));
        $this->assertSame('Rp 1.500.000,50', Money::format('1500000.5'));
        $this->assertSame('Rp 0', Money::format('0'));
        $this->assertSame('-Rp 2.500', Money::format('-2500'));
        $this->assertSame('Rp 1,500,000.50', Money::format('1500000.50', 'IDR', 'en'));
        $this->assertSame('USD 1,500.00', Money::format('1500', 'USD', 'en'));
        $this->assertSame('Rp 0', Money::format('-0.00'), 'no negative zero');
    }

    public function test_display_rejects_more_decimals_than_the_scale(): void
    {
        $this->assertSame('Rp 10,50', Money::format('10.500'));
        $this->assertSame('-Rp 0,001', Money::format('-0.001', scale: 3));
        $this->assertSame('USD 1,500.000', Money::format('1500', 'USD', 'en', 3));
        $this->assertSame('Rp 1.500', Money::format('1500.00', scale: 0));
        $this->expectException(\InvalidArgumentException::class);
        Money::format('10.019');
    }

    public function test_amount_and_number(): void
    {
        $this->assertSame('11.495,50', Money::amount('11495.5'));
        $this->assertSame('18.000.000', Money::amount('18000000'));
        $this->assertSame('2,5', Money::number('2.500'));
        $this->assertSame('1.000', Money::number('1000'));
        $this->assertSame('12', Money::number('12.00'));
    }

    public function test_round_half_away_from_zero(): void
    {
        $this->assertSame('1.24', Money::round('1.235', 2));
        $this->assertSame('-1.24', Money::round('-1.235', 2));
        $this->assertSame('1.23', Money::round('1.2349', 2));
        $this->assertSame('4609000.00', Money::round('4608999.9996', 2));
    }

    public function test_only_decimal_strings_and_ints(): void
    {
        $this->assertTrue(Money::isDecimal('10.5'));
        $this->assertTrue(Money::isDecimal(10));
        $this->assertFalse(Money::isDecimal(10.5));
        $this->assertFalse(Money::isDecimal('1e3'));
        $this->assertFalse(Money::isDecimal('1,000'));
        $this->assertFalse(Money::isDecimal(''));
    }
}
