<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Unit;

use ElgiborSolution\Documents\Support\Terbilang;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TerbilangTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function indonesian(): iterable
    {
        yield ['0', 'nol'];
        yield ['1', 'satu'];
        yield ['10', 'sepuluh'];
        yield ['11', 'sebelas'];
        yield ['12', 'dua belas'];
        yield ['19', 'sembilan belas'];
        yield ['20', 'dua puluh'];
        yield ['21', 'dua puluh satu'];
        yield ['100', 'seratus'];
        yield ['101', 'seratus satu'];
        yield ['111', 'seratus sebelas'];
        yield ['200', 'dua ratus'];
        yield ['1000', 'seribu'];
        yield ['1001', 'seribu satu'];
        yield ['1100', 'seribu seratus'];
        yield ['2000', 'dua ribu'];
        yield ['11000', 'sebelas ribu'];
        yield ['100000', 'seratus ribu'];
        yield ['101000', 'seratus satu ribu'];
        yield ['1000000', 'satu juta'];
        yield ['1001000', 'satu juta seribu'];
        yield ['1500000', 'satu juta lima ratus ribu'];
        yield ['46509000', 'empat puluh enam juta lima ratus sembilan ribu'];
        yield ['1000000000', 'satu miliar'];
        yield ['1000000001', 'satu miliar satu'];
        yield ['1000000000000', 'satu triliun'];
        yield ['999999999999999', 'sembilan ratus sembilan puluh sembilan triliun sembilan ratus sembilan puluh sembilan miliar sembilan ratus sembilan puluh sembilan juta sembilan ratus sembilan puluh sembilan ribu sembilan ratus sembilan puluh sembilan'];
        yield ['-5', 'minus lima'];
        yield ['2.75', 'dua koma tujuh lima'];
        yield ['2.50', 'dua koma lima'];
        yield ['3.05', 'tiga koma nol lima'];
        yield ['0012', 'dua belas'];
    }

    #[DataProvider('indonesian')]
    public function test_indonesian(string $amount, string $words): void
    {
        $this->assertSame($words, Terbilang::make($amount));
    }

    public function test_rupiah_suffix_and_sen(): void
    {
        $this->assertSame('satu juta lima ratus ribu rupiah', Terbilang::make('1500000.00', rupiah: true));
        $this->assertSame('seribu rupiah lima puluh sen', Terbilang::make('1000.50', rupiah: true));
        $this->assertSame('nol rupiah satu sen', Terbilang::make('0.01', rupiah: true));
        $this->assertSame('seribu satu rupiah', Terbilang::make('1000.999', rupiah: true), 'rounded to sen first');
        $this->assertSame('dua rupiah', Terbilang::make('1.999', rupiah: true));
        $this->assertSame('nol rupiah', Terbilang::make('-0.001', rupiah: true), 'no "minus nol"');
        $this->assertSame('minus satu rupiah', Terbilang::make('-1', rupiah: true));
        $this->assertSame('one rupiah one cent', Terbilang::make('1.01', rupiah: true, locale: 'en'));
        $this->assertSame('one rupiah two cents', Terbilang::make('1.02', rupiah: true, locale: 'en'));
        $this->assertSame('seratus rupiah', Terbilang::make(100, rupiah: true));
    }

    public function test_english_fallback(): void
    {
        $this->assertSame('zero', Terbilang::make('0', locale: 'en'));
        $this->assertSame('one million five hundred thousand', Terbilang::make('1500000', locale: 'en'));
        $this->assertSame('twenty-one thousand one hundred eleven', Terbilang::make('21111', locale: 'en'));
        $this->assertSame('one thousand rupiah fifty cents', Terbilang::make('1000.50', true, 'en'));
        $this->assertSame('two point seven five', Terbilang::make('2.75', locale: 'en'));
        $this->assertSame('nine hundred ninety-nine trillion nine hundred ninety-nine billion nine hundred ninety-nine million nine hundred ninety-nine thousand nine hundred ninety-nine', Terbilang::make(Terbilang::MAX, locale: 'en'));
    }

    public function test_above_999_triliun_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Terbilang::make('1000000000000000');
    }

    public function test_floats_are_rejected(): void
    {
        $this->expectException(\TypeError::class);
        Terbilang::make(1.5); // @phpstan-ignore argument.type
    }

    public function test_garbage_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Terbilang::make('1e5');
    }
}
