<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Templates;

use ElgiborSolution\Documents\Models\DocumentTemplate;
use Illuminate\Contracts\Cache\Factory as CacheFactory;

/** Active tenant template per (tenant, type), cached; template writes call forget(). */
final class TemplateRepository
{
    public const TYPES = ['invoice', 'receipt', 'receipt-thermal', 'quotation', 'delivery-note', 'purchase-order'];

    /** @var array<string, array<string, mixed>|false> */
    private array $memo = [];

    public function __construct(private readonly CacheFactory $cache) {}

    /** @return array<string, mixed>|null  id, version, body, css */
    public function active(?string $tenant, string $type): ?array
    {
        $key = self::cacheKey((string) $tenant, $type);
        $row = $this->memo[$key] ??= $this->cache->store(config('documents.cache.store'))->remember($key, (int) config('documents.templates.cache_ttl', 3600), function () use ($tenant, $type) {
            $t = DocumentTemplate::query()
                ->where('tenant_id', (string) $tenant)->where('type', $type)->where('is_active', true)
                ->orderByDesc('updated_at')->orderByDesc('id')
                ->first(['id', 'version', 'body', 'css']);

            return $t === null ? false : ['id' => $t->id, 'version' => $t->version, 'body' => $t->body, 'css' => $t->css];
        });

        return $row === false ? null : $row;
    }

    public function forget(?string $tenant, string $type): void
    {
        $key = self::cacheKey((string) $tenant, $type);
        unset($this->memo[$key]);
        $this->cache->store(config('documents.cache.store'))->forget($key);
    }

    private static function cacheKey(string $tenant, string $type): string
    {
        return 'documents:active-template:'.hash('sha256', $tenant).':'.$type;
    }
}
