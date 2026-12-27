<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Data;

final readonly class BankAccount
{
    public function __construct(
        public string $bank,
        public string $account_number,
        public string $account_name,
    ) {}

    /** @param array<string, mixed> $a */
    public static function from(array $a): self
    {
        return new self((string) $a['bank'], (string) $a['account_number'], (string) $a['account_name']);
    }
}
