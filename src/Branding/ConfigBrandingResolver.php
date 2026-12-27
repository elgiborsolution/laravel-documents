<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Branding;

use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Data\BankAccount;

/** Every tenant gets config('documents.branding.default'). */
class ConfigBrandingResolver implements BrandingResolver
{
    private ?Branding $default = null;

    public function __construct(protected readonly LogoLoader $logos) {}

    public function resolve(?string $tenant): Branding
    {
        return $this->default ??= $this->fromConfig();
    }

    public function forget(?string $tenant): void
    {
        $this->default = null;
    }

    protected function fromConfig(): Branding
    {
        /** @var array<string, mixed> $c */
        $c = (array) config('documents.branding.default', []);

        return new Branding(
            name: (string) ($c['name'] ?? ''),
            address: $c['address'] ?? null,
            npwp: $c['npwp'] ?? null,
            phone: $c['phone'] ?? null,
            email: $c['email'] ?? null,
            logo: $this->logos->fromPath($c['logo'] ?? null),
            primary_color: self::color($c['primary_color'] ?? null),
            footer: $c['footer'] ?? null,
            bank_accounts: array_map(BankAccount::from(...), array_values((array) ($c['bank_accounts'] ?? []))),
            version: 'config:'.substr(hash('sha256', serialize($c)), 0, 12),
        );
    }

    /** Only #rrggbb reaches the CSS. */
    public static function color(mixed $value): string
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : '#1F3A5F';
    }
}
