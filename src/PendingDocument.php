<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents;

/** Handle of a queued render; DocumentStored / DocumentFailed carry the same id. */
final readonly class PendingDocument
{
    public function __construct(public string $id) {}
}
