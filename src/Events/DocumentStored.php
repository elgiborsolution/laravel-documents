<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A queued render (->queue()) finished and the PDF is stored. */
final class DocumentStored
{
    use Dispatchable;

    public function __construct(
        public readonly string $pendingId,
        public readonly string $template,
        public readonly string $number,
        public readonly ?string $tenantId,
        public readonly mixed $attachment,
    ) {}
}
