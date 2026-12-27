<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

/** How to pay (invoice, quotation, PO) or how it was paid (receipt). `qris` is the raw QRIS payload string. */
final readonly class PaymentInfo
{
    /** @param list<BankAccount> $bank_accounts */
    public function __construct(
        public ?string $method = null,
        public ?string $terms = null,
        public ?string $va_number = null,
        public ?string $va_bank = null,
        public ?string $qris = null,
        public array $bank_accounts = [],
        public ?string $paid_at = null,
        public ?string $reference = null,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'payment' => ['nullable', 'array'],
            'payment.method' => ['nullable', 'string', 'max:100'],
            'payment.terms' => ['nullable', 'string', 'max:500'],
            'payment.va_number' => ['nullable', 'string', 'regex:/^[0-9 ]{4,32}$/'],
            'payment.va_bank' => ['nullable', 'string', 'max:50'],
            // EMVCo QRIS payload: printable ASCII only, bounded.
            'payment.qris' => ['nullable', 'string', 'max:512', 'regex:/^[\x20-\x7E]+$/'],
            'payment.bank_accounts' => ['nullable', 'array', 'max:5'],
            'payment.bank_accounts.*.bank' => ['required', 'string', 'max:50'],
            'payment.bank_accounts.*.account_number' => ['required', 'string', 'max:40'],
            'payment.bank_accounts.*.account_name' => ['required', 'string', 'max:200'],
            'payment.paid_at' => ['nullable', 'date', 'regex:'.\ElgiborSolution\Documents\Support\Dates::ISO],
            'payment.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @param array<string, mixed>|null $a */
    public static function from(?array $a): ?self
    {
        return $a === null ? null : new self(
            $a['method'] ?? null, $a['terms'] ?? null, $a['va_number'] ?? null, $a['va_bank'] ?? null,
            $a['qris'] ?? null, array_map(BankAccount::from(...), array_values($a['bank_accounts'] ?? [])),
            $a['paid_at'] ?? null, $a['reference'] ?? null,
        );
    }
}
