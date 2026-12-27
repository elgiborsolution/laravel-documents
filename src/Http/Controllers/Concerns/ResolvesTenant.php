<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Http\Controllers\Concerns;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The tenant from TenantResolver; '' (shared rows) only in single-tenant apps or for central users. */
trait ResolvesTenant
{
    private function tenant(Request $request): string
    {
        $tenant = (string) $this->tenants->current($request);
        if ($tenant === '' && config('documents.multi_tenant')
            && ! Gate::forUser($request->user())->allows((string) config('documents.permissions.central', 'Documents.Central'))) {
            throw new AuthorizationException('This action needs a tenant.');
        }

        return $tenant;
    }
}
