<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Branding;

use ElgiborSolution\Documents\Contracts\AttachmentStore;

/** Turns a logo source into a data URI: PNG/JPEG only (sniffed from bytes), size-capped. */
final class LogoLoader
{
    public function __construct(private readonly AttachmentStore $attachments) {}

    /** A developer-configured local file (config, never request input). */
    public function fromPath(?string $path): ?string
    {
        if ($path === null || $path === '' || ! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $max = $this->max();
        if ((int) filesize($path) > $max) {
            return null;
        }

        return self::dataUri((string) file_get_contents($path, false, null, 0, $max));
    }

    public function fromAttachment(?string $id, ?string $tenant): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        $bytes = $this->attachments->read($id, $tenant, $this->max());

        return $bytes === null ? null : self::dataUri($bytes);
    }

    public static function dataUri(string $bytes): ?string
    {
        $mime = match (true) {
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => 'image/png',
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            default => null,
        };

        return $mime === null ? null : 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function max(): int
    {
        return (int) config('documents.branding.max_logo_bytes', 524288);
    }
}
