<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

final readonly class InvoiceData extends DocumentData
{
    public function __construct(
        public Party $customer,
        string $number,
        string $date,
        array $lines,
        ?Totals $totals,
        public ?string $due_date = null,
        public ?Party $ship_to = null,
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
        return 'invoice';
    }

    public function party(): Party
    {
        return $this->customer;
    }

    public static function rules(): array
    {
        return parent::rules() + Party::rules('customer') + Party::rules('ship_to', false)
            + ['due_date' => ['nullable', 'date', 'regex:'.\ElgiborSolution\Documents\Support\Dates::ISO, 'after_or_equal:date']];
    }

    protected static function build(array $v): static
    {
        return new static(...[
            'customer' => Party::from($v['customer']),
            'due_date' => $v['due_date'] ?? null,
            'ship_to' => Party::maybe($v['ship_to'] ?? null),
            ...static::common($v),
        ]);
    }
}
