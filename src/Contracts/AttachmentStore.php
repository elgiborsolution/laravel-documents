<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Where rendered documents and branding logos live. The default implementation uses
 * elgibor-solution/laravel-attachments when it is installed and throws AttachmentsNotInstalled otherwise.
 */
interface AttachmentStore
{
    /**
     * Store bytes on the model (which uses the attachments trait) in the collection; returns the attachment.
     *
     * @param  resource  $stream
     */
    public function store(Model $model, string $collection, $stream, string $filename): mixed;

    /** Bytes of a clean attachment owned by $tenant, at most $maxBytes; null when missing, foreign or too big. */
    public function read(string $id, ?string $tenant, int $maxBytes): ?string;

    public function available(): bool;
}
