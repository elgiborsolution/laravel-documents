<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Exceptions;

final class AttachmentsNotInstalled extends DocumentsException
{
    public function __construct()
    {
        parent::__construct('Storing documents needs elgibor-solution/laravel-attachments: composer require elgibor-solution/laravel-attachments');
    }

    public function errorCode(): string
    {
        return 'DOCUMENTS_ATTACHMENTS_MISSING';
    }
}
