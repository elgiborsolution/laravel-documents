<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

use ElgiborSolution\Documents\Support\Money;

/**
 * total = subtotal − discount + shipping + tax_total (unless tax_inclusive) + rounding;
 * balance_due = total − paid.
 */
final readonly class Totals
{
    public function __construct(
        public string $subtotal,
        public string $total,
        public string $discount = '0',
        public string $shipping = '0',
        public string $tax_total = '0',
        public string $rounding = '0',
        public bool $tax_inclusive = false,
        public ?string $paid = null,
        public ?string $balance_due = null,
    ) {}

    /** @param array<string, mixed> $a */
    public static function from(array $a): self
    {
        return new self(
            Money::of($a['subtotal'], 'subtotal'),
            Money::of($a['total'], 'total'),
            Money::of($a['discount'] ?? '0', 'discount'),
            Money::of($a['shipping'] ?? '0', 'shipping'),
            Money::of($a['tax_total'] ?? '0', 'tax_total'),
            Money::of($a['rounding'] ?? '0', 'rounding'),
            (bool) ($a['tax_inclusive'] ?? false),
            isset($a['paid']) ? Money::of($a['paid'], 'paid') : null,
            isset($a['balance_due']) ? Money::of($a['balance_due'], 'balance_due') : null,
        );
    }
}
