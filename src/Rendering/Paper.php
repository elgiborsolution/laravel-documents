<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Rendering;

use InvalidArgumentException;

enum Paper: string
{
    case A4 = 'a4';
    case A5 = 'a5';
    case Thermal58 = 'thermal-58';
    case Thermal80 = 'thermal-80';

    public static function parse(string $value): self
    {
        return self::tryFrom(strtolower($value))
            ?? throw new InvalidArgumentException("Unknown paper [{$value}]: use a4, a5, thermal-58 or thermal-80.");
    }

    public function thermal(): bool
    {
        return $this === self::Thermal58 || $this === self::Thermal80;
    }

    /** Printable width in mm (thermal: the roll width minus the printer's margins). */
    public function widthMm(): float
    {
        return match ($this) {
            self::A4 => 210.0,
            self::A5 => 148.0,
            self::Thermal58 => 58.0,
            self::Thermal80 => 80.0,
        };
    }

    /** Characters per line on an ESC/POS printer with font A. */
    public function columns(): int
    {
        return $this === self::Thermal58 ? 32 : 48;
    }

    /**
     * dompdf paper size [x0, y0, x1, y1] in points; thermal height is fitted to the content.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public function points(float $heightPt = 0.0): array
    {
        return match ($this) {
            self::A4 => [0.0, 0.0, 595.28, 841.89],
            self::A5 => [0.0, 0.0, 419.53, 595.28],
            default => [0.0, 0.0, $this->widthMm() * 72 / 25.4, $heightPt],
        };
    }
}
