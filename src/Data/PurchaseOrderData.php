<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

final readonly class PurchaseOrderData extends DocumentData
{
    public function __construct(
        public Party $supplier,
        string $number,
        string $date,
        array $lines,
        ?Totals $totals,
        public ?Party $ship_to = null,
        public ?string $delivery_date = null,
        array $taxes = [],
        ?PaymentInfo $payment = null,
        array $signatures = [],
        ?string $notes = null,
        ?string $terms = null,
        ?string $reference = null,
        string $currency = 'IDR',
    ) {
        parent::__construct($number, $date, $lines, $taxes, $totals, $payment, $signatures, $notes, $terms, $reference, $currency);
    }

    public static function type(): string
    {
        return 'purchase-order';
    }

    public function party(): Party
    {
        return $this->supplier;
    }

    public static function rules(): array
    {
        return parent::rules() + Party::rules('supplier') + Party::rules('ship_to', false)
            + ['delivery_date' => ['nullable', 'date', 'regex:'.\ElgiborSolution\Documents\Support\Dates::ISO]];
    }

    protected static function build(array $v): static
    {
        return new static(...[
            'supplier' => Party::from($v['supplier']),
            'ship_to' => Party::maybe($v['ship_to'] ?? null),
            'delivery_date' => $v['delivery_date'] ?? null,
            ...static::common($v),
        ]);
    }
}
