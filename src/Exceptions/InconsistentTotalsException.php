<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Exceptions;

/** Lines, subtotal, taxes and total do not add up at the configured scale. Nothing is corrected silently. */
final class InconsistentTotalsException extends DocumentsException
{
    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Document totals are inconsistent: '.implode('; ', $problems));
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'DOCUMENTS_INCONSISTENT_TOTALS';
    }
}
