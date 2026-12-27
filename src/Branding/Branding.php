<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Branding;

use ElgiborSolution\Documents\Data\BankAccount;

/** Resolved letterhead. `logo` is a data URI (never a path or URL), ready for dompdf with remote access off. */
final readonly class Branding
{
    /** @param list<BankAccount> $bank_accounts */
    public function __construct(
        public string $name,
        public ?string $address = null,
        public ?string $npwp = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $logo = null,
        public string $primary_color = '#1F3A5F',
        public ?string $footer = null,
        public array $bank_accounts = [],
        public string $version = 'config',
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return json_decode((string) json_encode($this, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
