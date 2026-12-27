<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Http\Controllers\Concerns;

use ElgiborSolution\Documents\Models\DocumentBranding;
use ElgiborSolution\Documents\Models\DocumentTemplate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * The tenant from TenantResolver; '' (shared rows) only in single-tenant apps or for central users.
 * documents.multi_tenant: true / false force the mode; null detects it (see multiTenant()).
 */
trait ResolvesTenant
{
    private function tenant(Request $request): string
    {
        $tenant = (string) $this->tenants->current($request);
        if ($tenant === '' && $this->multiTenant()
            && ! Gate::forUser($request->user())->allows((string) config('documents.permissions.central', 'Documents.Central'))) {
            throw new AuthorizationException('This action needs a tenant.');
        }

        return $tenant;
    }

    /**
     * Auto-detect: multi-tenant once any branding or template row belongs to a tenant (a user who resolves to a
     * tenant never reaches this check). A positive answer is cached; a negative one is re-checked with two
     * indexed exists() queries, so the first tenant row switches the mode on immediately.
     */
    private function multiTenant(): bool
    {
        $forced = config('documents.multi_tenant');
        if ($forced !== null) {
            return (bool) $forced;
        }
        $cache = Cache::store(config('documents.cache.store'));
        if ($cache->get('documents:multi-tenant') === true) {
            return true;
        }
        $found = DocumentBranding::query()->where('tenant_id', '<>', '')->exists()
            || DocumentTemplate::query()->where('tenant_id', '<>', '')->exists();
        if ($found) {
            $cache->put('documents:multi-tenant', true, (int) config('documents.templates.cache_ttl', 3600));
        }

        return $found;
    }
}
