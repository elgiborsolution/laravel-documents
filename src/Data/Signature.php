<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

/** A signature box: label ("Hormat kami"), name and title under the line. */
final readonly class Signature
{
    public function __construct(
        public string $label,
        public ?string $name = null,
        public ?string $title = null,
    ) {}

    /** @param array<string, mixed> $a */
    public static function from(array $a): self
    {
        return new self((string) $a['label'], $a['name'] ?? null, $a['title'] ?? null);
    }
}
