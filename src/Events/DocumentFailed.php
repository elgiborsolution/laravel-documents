<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A queued render failed after its last attempt. */
final class DocumentFailed
{
    use Dispatchable;

    public function __construct(
        public readonly string $pendingId,
        public readonly string $template,
        public readonly string $number,
        public readonly ?string $tenantId,
        public readonly string $error,
    ) {}
}
