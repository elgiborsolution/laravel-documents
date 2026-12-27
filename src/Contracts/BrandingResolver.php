<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Contracts;

use ElgiborSolution\Documents\Branding\Branding;

interface BrandingResolver
{
    /** Letterhead for the tenant key ('' or null = no tenant). Must be cheap: called on every render. */
    public function resolve(?string $tenant): Branding;

    /** Drop any cached branding of the tenant (called after writes). */
    public function forget(?string $tenant): void;
}
