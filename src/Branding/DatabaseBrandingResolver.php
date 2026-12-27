<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Branding;

use ElgiborSolution\Documents\Data\BankAccount;
use ElgiborSolution\Documents\Models\DocumentBranding;
use Illuminate\Contracts\Cache\Factory as CacheFactory;

/**
 * Per-tenant row in document_brandings, else the config default. The resolved branding (incl. the logo data URI)
 * is cached per tenant; the API's writes call forget(). One indexed query on a cold cache, none when warm.
 */
final class DatabaseBrandingResolver extends ConfigBrandingResolver
{
    /** @var array<string, Branding> */
    private array $memo = [];

    public function __construct(LogoLoader $logos, private readonly CacheFactory $cache)
    {
        parent::__construct($logos);
    }

    public function resolve(?string $tenant): Branding
    {
        $key = (string) $tenant;

        return $this->memo[$key] ??= $this->cache->store(config('documents.cache.store'))->remember(
            self::cacheKey($key),
            (int) config('documents.branding.cache_ttl', 3600),
            fn () => $this->load($key),
        );
    }

    public function forget(?string $tenant): void
    {
        unset($this->memo[(string) $tenant]);
        $this->cache->store(config('documents.cache.store'))->forget(self::cacheKey((string) $tenant));
    }

    public static function cacheKey(string $tenant): string
    {
        return 'documents:branding:'.hash('sha256', $tenant);
    }

    private function load(string $tenant): Branding
    {
        $row = DocumentBranding::query()->where('tenant_id', $tenant)->first();
        if ($row === null) {
            return $this->fromConfig();
        }

        return new Branding(
            name: $row->name,
            address: $row->address,
            npwp: $row->npwp,
            phone: $row->phone,
            email: $row->email,
            logo: $this->logos->fromAttachment($row->logo_attachment_id, $tenant === '' ? null : $tenant),
            primary_color: self::color($row->primary_color),
            footer: $row->footer,
            bank_accounts: array_map(BankAccount::from(...), $row->bank_accounts ?? []),
            version: 'db:'.$row->id.':'.$row->version,
        );
    }
}
