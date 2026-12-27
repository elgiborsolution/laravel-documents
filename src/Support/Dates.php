<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Throwable;

/** "27 Desember 2026" (id) / "27 December 2026" (en), via Carbon's translations. */
final class Dates
{
    public static function format(DateTimeInterface|string|null $date, string $locale = 'id', string $format = 'j F Y'): string
    {
        if ($date === null || $date === '') {
            return '';
        }
        try {
            $carbon = $date instanceof DateTimeInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date);
        } catch (Throwable) {
            return '';
        }

        $localized = $carbon->locale($locale);

        return $localized instanceof CarbonImmutable ? $localized->translatedFormat($format) : '';
    }
}
