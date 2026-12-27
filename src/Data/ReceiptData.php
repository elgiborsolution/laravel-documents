<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

/**
 * Kwitansi (A5/A4) or struk (thermal). `amount` is what was received; lines + totals are optional (POS receipts);
 * tendered/change for cash (change = tendered − amount).
 */
final readonly class ReceiptData extends DocumentData
{
    public function __construct(
        public Party $received_from,
        string $number,
        string $date,
        public string $amount,
        public ?string $purpose = null,
        array $lines = [],
        ?Totals $totals = null,
        public ?string $tendered = null,
        public ?string $change = null,
        array $taxes = [],
        ?PaymentInfo $payment = null,
        array $signatures = [],
        ?string $notes = null,
        ?string $reference = null,
        string $currency = 'IDR',
    ) {
        parent::__construct($number, $date, $lines, $taxes, $totals, $payment, $signatures, $notes, null, $reference, $currency);
    }

    public static function type(): string
    {
        return 'receipt';
    }

    public static function priced(): bool
    {
        return false;
    }

    public function party(): Party
    {
        return $this->received_from;
    }

    public static function rules(): array
    {
        $rules = parent::rules();
        $decimal = $rules['totals.total'][1];

        return array_merge($rules, [
            'lines.*.unit_price' => ['required_with:lines', $decimal],
            'lines.*.amount' => ['required_with:lines', $decimal],
            'totals' => ['required_with:lines', 'array'],
        ]) + Party::rules('received_from') + [
            'amount' => ['required', $decimal],
            'purpose' => ['nullable', 'string', 'max:500'],
            'tendered' => ['nullable', $decimal],
            'change' => ['nullable', $decimal],
        ];
    }

    protected static function build(array $v): static
    {
        $c = static::common($v);
        unset($c['terms']);

        return new static(...[
            'received_from' => Party::from($v['received_from']),
            'amount' => (string) $v['amount'],
            'purpose' => $v['purpose'] ?? null,
            'tendered' => isset($v['tendered']) ? (string) $v['tendered'] : null,
            'change' => isset($v['change']) ? (string) $v['change'] : null,
            ...$c,
        ]);
    }
}
