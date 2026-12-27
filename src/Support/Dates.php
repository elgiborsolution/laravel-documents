<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Throwable;

/**
 * "27 Desember 2026" (id) / "27 December 2026" (en), via Carbon's translations. Strings must be ISO 8601 dates or
 * date-times ("2026-12-27", "2026-12-27T14:30:00+07:00") in years 1900-2999; anything else renders as ''.
 */
final class Dates
{
    public const ISO = '/^(19|2\d)\d{2}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    public static function format(DateTimeInterface|string|null $date, string $locale = 'id', string $format = 'j F Y'): string
    {
        if ($date === null || $date === '') {
            return '';
        }
        if (is_string($date) && preg_match(self::ISO, $date) !== 1) {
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
