<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

use ElgiborSolution\Documents\Support\Money;

/** One item line. Priced documents give unit_price and amount (= quantity × unit_price − discount). */
final readonly class Line
{
    public function __construct(
        public string $description,
        public string $quantity = '1',
        public ?string $unit = null,
        public ?string $unit_price = null,
        public string $discount = '0',
        public ?string $amount = null,
        public ?string $sku = null,
        public ?string $note = null,
    ) {}

    /** @param array<string, mixed> $a */
    public static function from(array $a): self
    {
        return new self(
            (string) $a['description'],
            Money::of($a['quantity'] ?? '1', 'quantity'),
            $a['unit'] ?? null,
            isset($a['unit_price']) ? Money::of($a['unit_price'], 'unit_price') : null,
            Money::of($a['discount'] ?? '0', 'discount'),
            isset($a['amount']) ? Money::of($a['amount'], 'amount') : null,
            isset($a['sku']) ? (string) $a['sku'] : null,
            $a['note'] ?? null,
        );
    }
}
