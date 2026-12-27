<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Rendering;

use ElgiborSolution\Documents\Branding\Branding;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Support\Dates;
use ElgiborSolution\Documents\Support\Money;
use ElgiborSolution\Documents\Support\Qr;
use ElgiborSolution\Documents\Support\Terbilang;

/**
 * What the Blade templates get as `$v`: the document, the branding, the paper and formatting helpers.
 * Published (overridden) views use the same object.
 */
final class View
{
    public function __construct(
        public readonly DocumentData $doc,
        public readonly Branding $brand,
        public readonly Paper $paper,
        public readonly string $locale,
        public readonly string $template,
    ) {}

    public function t(string $key): string
    {
        return (string) trans('documents::labels.'.$key, [], $this->locale);
    }

    public function money(?string $amount): string
    {
        return $amount === null ? '' : Money::format($amount, $this->doc->currency, $this->locale);
    }

    /** Money without the currency symbol, for item columns: "18.000.000", "11.495,50". */
    public function amt(?string $amount): string
    {
        return $amount === null ? '' : Money::amount($amount, $this->doc->currency, $this->locale);
    }

    /** Plain number, trailing zeros trimmed (quantities, rates). */
    public function num(?string $value): string
    {
        return $value === null ? '' : Money::number($value, $this->locale);
    }

    public function date(?string $date): string
    {
        return Dates::format($date, $this->locale);
    }

    /** Amount in words with the currency suffix ("… rupiah"), first letter upper case. */
    public function words(string $amount): string
    {
        $words = Terbilang::make($amount, $this->doc->currency === 'IDR', $this->locale);

        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);
    }

    public function qr(string $payload): string
    {
        return Qr::dataUri($payload);
    }

    public function color(): string
    {
        return $this->brand->primary_color;
    }

    /** The primary colour mixed with white (0..1 = share of white), for tints behind totals and headers. */
    public function tint(float $white): string
    {
        $hex = ltrim($this->brand->primary_color, '#');
        $out = '#';
        foreach (str_split($hex, 2) as $pair) {
            $c = hexdec($pair);
            $out .= str_pad(dechex((int) ($c + (255 - $c) * $white)), 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }

    public function hasDiscounts(): bool
    {
        foreach ($this->doc->lines as $line) {
            if (! Money::isZero($line->discount)) {
                return true;
            }
        }

        return false;
    }

    public function isZero(?string $amount): bool
    {
        return $amount === null || Money::isZero($amount);
    }
}
