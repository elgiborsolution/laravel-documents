<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Exceptions;

/** The child process that renders tenant-template PDFs could not start. */
final class PdfWorkerUnavailable extends DocumentsException
{
    public function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'DOCUMENTS_PDF_UNAVAILABLE';
    }
}
