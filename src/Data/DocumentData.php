<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

use ElgiborSolution\Documents\Support\Money;
use Illuminate\Support\Facades\Validator;

/**
 * Common shape of every document. Money fields are decimal strings (bcmath), never floats.
 * Build from an array with ::fromArray() (validated, 422 on bad input) or construct directly.
 */
abstract readonly class DocumentData
{
    /**
     * @param  list<Line>  $lines
     * @param  list<Tax>  $taxes
     * @param  list<Signature>  $signatures
     */
    public function __construct(
        public string $number,
        public string $date,
        public array $lines = [],
        public array $taxes = [],
        public ?Totals $totals = null,
        public ?PaymentInfo $payment = null,
        public array $signatures = [],
        public ?string $notes = null,
        public ?string $terms = null,
        public ?string $reference = null,
        public string $currency = 'IDR',
    ) {}

    /** Template key: invoice, receipt, quotation, delivery-note, purchase-order. */
    abstract public static function type(): string;

    /** The counterparty shown in the address block (customer, supplier, payer). */
    abstract public function party(): ?Party;

    /** Whether lines carry prices and the document must have totals. */
    public static function priced(): bool
    {
        return true;
    }

    /**
     * Validate an array (Laravel validator, ValidationException on failure) and build the DTO.
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): static
    {
        return static::build(Validator::make($input, static::rules())->validate());
    }

    /** @param array<string, mixed> $v */
    abstract protected static function build(array $v): static;

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $decimal = static fn (string $attribute, mixed $value, \Closure $fail) => Money::isDecimal($value)
            ? null : $fail("The {$attribute} field must be a decimal string.");
        $priced = static::priced();

        return [
            'number' => ['required', 'string', 'max:64'],
            'date' => ['required', 'date', 'regex:'.\ElgiborSolution\Documents\Support\Dates::ISO],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:4000'],
            'lines' => [$priced ? 'required' : 'nullable', 'array', 'max:500'],
            'lines.*' => ['array'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity' => ['nullable', $decimal],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => [$priced ? 'required' : 'nullable', $decimal],
            'lines.*.discount' => ['nullable', $decimal],
            'lines.*.amount' => [$priced ? 'required' : 'nullable', $decimal],
            'lines.*.sku' => ['nullable', 'max:64'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'taxes' => ['nullable', 'array', 'max:10'],
            'taxes.*.name' => ['required', 'string', 'max:50'],
            'taxes.*.base' => ['required', $decimal],
            'taxes.*.amount' => ['required', $decimal],
            'taxes.*.rate' => ['nullable', $decimal],
            'totals' => [$priced ? 'required' : 'nullable', 'array'],
            'totals.subtotal' => ['required_with:totals', $decimal],
            'totals.total' => ['required_with:totals', $decimal],
            'totals.discount' => ['nullable', $decimal],
            'totals.shipping' => ['nullable', $decimal],
            'totals.tax_total' => ['nullable', $decimal],
            'totals.rounding' => ['nullable', $decimal],
            'totals.tax_inclusive' => ['nullable', 'boolean'],
            'totals.paid' => ['nullable', $decimal],
            'totals.balance_due' => ['nullable', $decimal],
            'signatures' => ['nullable', 'array', 'max:4'],
            'signatures.*.label' => ['required', 'string', 'max:100'],
            'signatures.*.name' => ['nullable', 'string', 'max:100'],
            'signatures.*.title' => ['nullable', 'string', 'max:100'],
            ...PaymentInfo::rules(),
        ];
    }

    /**
     * Constructor arguments shared by every type, from validated input.
     *
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    protected static function common(array $v): array
    {
        return [
            'number' => (string) $v['number'],
            'date' => (string) $v['date'],
            'lines' => array_map(Line::from(...), array_values($v['lines'] ?? [])),
            'taxes' => array_map(Tax::from(...), array_values($v['taxes'] ?? [])),
            'totals' => isset($v['totals']) ? Totals::from($v['totals']) : null,
            'payment' => PaymentInfo::from($v['payment'] ?? null),
            'signatures' => array_map(Signature::from(...), array_values($v['signatures'] ?? [])),
            'notes' => $v['notes'] ?? null,
            'terms' => $v['terms'] ?? null,
            'reference' => $v['reference'] ?? null,
            'currency' => $v['currency'] ?? (string) config('documents.money.currency', 'IDR'),
        ];
    }

    /**
     * Plain nested arrays of scalars: the sandboxed template context and the PDF cache key.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['type' => static::type(), 'party' => $this->party() ? (array) $this->party() : null]
            + json_decode((string) json_encode($this, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
