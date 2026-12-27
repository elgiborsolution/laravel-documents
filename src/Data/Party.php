<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

final readonly class Party
{
    public function __construct(
        public string $name,
        public ?string $address = null,
        public ?string $npwp = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $attention = null,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(string $prefix, bool $required = true): array
    {
        return [
            $prefix => [$required ? 'required' : 'nullable', 'array'],
            "{$prefix}.name" => [$required ? 'required' : 'required_with:'.$prefix, 'string', 'max:200'],
            "{$prefix}.address" => ['nullable', 'string', 'max:500'],
            "{$prefix}.npwp" => ['nullable', 'string', 'max:30'],
            "{$prefix}.phone" => ['nullable', 'string', 'max:50'],
            "{$prefix}.email" => ['nullable', 'string', 'max:200'],
            "{$prefix}.attention" => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @param array<string, mixed>|null $a */
    public static function maybe(?array $a): ?self
    {
        return $a === null ? null : self::from($a);
    }

    /** @param array<string, mixed> $a */
    public static function from(array $a): self
    {
        return new self(
            (string) $a['name'], $a['address'] ?? null, $a['npwp'] ?? null, $a['phone'] ?? null,
            $a['email'] ?? null, $a['attention'] ?? null,
        );
    }
}
