<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

/** Surat jalan: quantities only, no prices or totals. */
final readonly class DeliveryNoteData extends DocumentData
{
    public function __construct(
        public Party $customer,
        string $number,
        string $date,
        array $lines,
        public ?Party $ship_to = null,
        public ?string $vehicle = null,
        public ?string $driver = null,
        array $signatures = [],
        ?string $notes = null,
        ?string $reference = null,
    ) {
        parent::__construct($number, $date, $lines, [], null, null, $signatures, $notes, null, $reference);
    }

    public static function type(): string
    {
        return 'delivery-note';
    }

    public static function priced(): bool
    {
        return false;
    }

    public function party(): Party
    {
        return $this->customer;
    }

    public static function rules(): array
    {
        return array_merge(parent::rules(), ['lines' => ['required', 'array', 'min:1', 'max:500']])
            + Party::rules('customer') + Party::rules('ship_to', false) + [
                'vehicle' => ['nullable', 'string', 'max:50'],
                'driver' => ['nullable', 'string', 'max:100'],
            ];
    }

    protected static function build(array $v): static
    {
        $c = static::common($v);

        return new static(
            customer: Party::from($v['customer']),
            number: $c['number'],
            date: $c['date'],
            lines: $c['lines'],
            ship_to: Party::maybe($v['ship_to'] ?? null),
            vehicle: $v['vehicle'] ?? null,
            driver: $v['driver'] ?? null,
            signatures: $c['signatures'],
            notes: $c['notes'],
            reference: $c['reference'],
        );
    }
}
