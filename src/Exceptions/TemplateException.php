<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Exceptions;

/** A tenant template broke the sandbox grammar or one of its limits. */
final class TemplateException extends DocumentsException
{
    public static function syntax(string $detail): self
    {
        return new self("Template syntax error: {$detail}");
    }

    public static function limit(string $detail): self
    {
        return new self("Template limit exceeded: {$detail}");
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'DOCUMENTS_TEMPLATE_INVALID';
    }
}
