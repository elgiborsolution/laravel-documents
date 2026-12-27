<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

use InvalidArgumentException;

/**
 * Amount in words. Indonesian (default) up to 999 triliun; English fallback.
 *
 *   Terbilang::make('1500000')                 "satu juta lima ratus ribu"
 *   Terbilang::make('1500000.50', rupiah: true) "satu juta lima ratus ribu rupiah lima puluh sen"
 *   Terbilang::make('2.75')                    "dua koma tujuh lima"
 */
final class Terbilang
{
    public const MAX = '999999999999999';

    private const ID_UNITS = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    private const ID_SCALES = ['', 'ribu', 'juta', 'miliar', 'triliun'];

    private const ID_DIGITS = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];

    private const EN_UNITS = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven',
        'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const EN_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    private const EN_SCALES = ['', 'thousand', 'million', 'billion', 'trillion'];

    private const EN_DIGITS = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine'];

    /**
     * @param  bool  $rupiah  append "rupiah" and read up to two decimals as "sen" (en: "rupiah" / "cents")
     */
    public static function make(string|int $amount, bool $rupiah = false, string $locale = 'id'): string
    {
        $amount = Money::of($amount);
        if ($rupiah) {
            $amount = Money::round($amount, 2); // sen: 1.999 reads "dua rupiah"
        }
        [$int, $frac] = array_pad(explode('.', ltrim($amount, '-')), 2, '');
        $int = ltrim($int, '0') ?: '0';
        if (strlen($int) > strlen(self::MAX)) {
            throw new InvalidArgumentException('Terbilang supports amounts up to 999 triliun.');
        }
        $en = $locale !== 'id';
        $negative = str_starts_with($amount, '-') && ! Money::isZero($amount);

        $words = self::integer($int, $en);
        if ($rupiah) {
            $sen = (int) substr(str_pad($frac, 2, '0'), 0, 2);
            $words .= ' rupiah';
            if ($sen > 0) {
                $words .= ' '.self::integer((string) $sen, $en).($en ? ($sen === 1 ? ' cent' : ' cents') : ' sen');
            }
        } elseif (($frac = rtrim($frac, '0')) !== '') {
            $digits = $en ? self::EN_DIGITS : self::ID_DIGITS;
            $words .= ($en ? ' point ' : ' koma ').implode(' ', array_map(fn (string $d) => $digits[(int) $d], str_split($frac)));
        }

        return ($negative ? 'minus ' : '').$words;
    }

    private static function integer(string $int, bool $en): string
    {
        if ($int === '0') {
            return $en ? 'zero' : 'nol';
        }
        $groups = array_reverse(str_split(str_pad($int, intdiv(strlen($int) + 2, 3) * 3, '0', STR_PAD_LEFT), 3));
        $parts = [];
        foreach ($groups as $i => $group) {
            $n = (int) $group;
            if ($n === 0) {
                continue;
            }
            if ($en) {
                $parts[] = trim(self::enHundreds($n).' '.self::EN_SCALES[$i]);
            } elseif ($i === 1 && $n === 1) {
                $parts[] = 'seribu';
            } else {
                $parts[] = trim(self::idHundreds($n).' '.self::ID_SCALES[$i]);
            }
        }

        return implode(' ', array_reverse($parts));
    }

    private static function idHundreds(int $n): string
    {
        $words = [];
        $hundreds = intdiv($n, 100);
        $rest = $n % 100;
        if ($hundreds === 1) {
            $words[] = 'seratus';
        } elseif ($hundreds > 1) {
            $words[] = self::ID_UNITS[$hundreds].' ratus';
        }
        if ($rest >= 1 && $rest <= 11) {
            $words[] = self::ID_UNITS[$rest];
        } elseif ($rest >= 12 && $rest <= 19) {
            $words[] = self::ID_UNITS[$rest - 10].' belas';
        } elseif ($rest >= 20) {
            $words[] = self::ID_UNITS[intdiv($rest, 10)].' puluh';
            if ($rest % 10 > 0) {
                $words[] = self::ID_UNITS[$rest % 10];
            }
        }

        return implode(' ', $words);
    }

    private static function enHundreds(int $n): string
    {
        $words = [];
        $hundreds = intdiv($n, 100);
        $rest = $n % 100;
        if ($hundreds > 0) {
            $words[] = self::EN_UNITS[$hundreds].' hundred';
        }
        if ($rest > 0 && $rest < 20) {
            $words[] = self::EN_UNITS[$rest];
        } elseif ($rest >= 20) {
            $words[] = self::EN_TENS[intdiv($rest, 10)].($rest % 10 > 0 ? '-'.self::EN_UNITS[$rest % 10] : '');
        }

        return implode(' ', $words);
    }
}
