<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Exceptions;

use ElgiborSolution\Support\Contracts\ApiException;
use RuntimeException;

/** Base exception; messages are safe to show to API clients. */
class DocumentsException extends RuntimeException implements ApiException
{
    public function status(): int
    {
        return 500;
    }

    public function errorCode(): string
    {
        return 'DOCUMENTS_ERROR';
    }
}
