<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Attachments;

use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Exceptions\AttachmentsNotInstalled;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Throwable;

/** Uses elgibor-solution/laravel-attachments only when it is installed (it is a `suggest`, not a requirement). */
final class AttachmentsBridge implements AttachmentStore
{
    private const TRAIT = 'ElgiborSolution\\Attachments\\Concerns\\HasAttachments';

    private const MODEL = 'ElgiborSolution\\Attachments\\Models\\Attachment';

    public function available(): bool
    {
        return trait_exists(self::TRAIT) && class_exists(self::MODEL);
    }

    public function store(Model $model, string $collection, $stream, string $filename): mixed
    {
        if (! $this->available()) {
            throw new AttachmentsNotInstalled;
        }
        if (! in_array(self::TRAIT, class_uses_recursive($model), true)) {
            throw new InvalidArgumentException(get_class($model).' must use '.self::TRAIT.' to store documents.');
        }

        /** @phpstan-ignore method.notFound (method of the optional HasAttachments trait) */
        return $model->attach($stream, $collection, $filename);
    }

    public function read(string $id, ?string $tenant, int $maxBytes): ?string
    {
        if (! $this->available()) {
            return null;
        }
        $class = self::MODEL;
        $attachment = $class::query()->find($id);
        // The attachments package does not check the tenant on readStream(): compare it here.
        if ($attachment === null || (string) ($attachment->tenant_id ?? '') !== (string) ($tenant ?? '') || ! $attachment->isDownloadable()) {
            return null;
        }
        try {
            $stream = $attachment->readStream();
            $bytes = stream_get_contents($stream, $maxBytes + 1);
            fclose($stream);
        } catch (Throwable) {
            return null;
        }

        return is_string($bytes) && strlen($bytes) <= $maxBytes ? $bytes : null;
    }
}
