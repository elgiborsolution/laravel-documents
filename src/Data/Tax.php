<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

use ElgiborSolution\Documents\Support\Money;

/** A tax line as the app computed it (e.g. PPN 12% on DPP). The package only checks the arithmetic. */
final readonly class Tax
{
    public function __construct(
        public string $name,
        public string $base,
        public string $amount,
        public ?string $rate = null,
    ) {}

    /** @param array<string, mixed> $a */
    public static function from(array $a): self
    {
        return new self(
            (string) $a['name'],
            Money::of($a['base'], 'tax base'),
            Money::of($a['amount'], 'tax amount'),
            isset($a['rate']) ? Money::of($a['rate'], 'tax rate') : null,
        );
    }
}
