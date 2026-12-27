<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

final readonly class QuotationData extends DocumentData
{
    public function __construct(
        public Party $customer,
        string $number,
        string $date,
        array $lines,
        ?Totals $totals,
        public ?string $valid_until = null,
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
        return 'quotation';
    }

    public function party(): Party
    {
        return $this->customer;
    }

    public static function rules(): array
    {
        return parent::rules() + Party::rules('customer')
            + ['valid_until' => ['nullable', 'date', 'regex:'.\ElgiborSolution\Documents\Support\Dates::ISO, 'after_or_equal:date']];
    }

    protected static function build(array $v): static
    {
        return new static(...[
            'customer' => Party::from($v['customer']),
            'valid_until' => $v['valid_until'] ?? null,
            ...static::common($v),
        ]);
    }
}
