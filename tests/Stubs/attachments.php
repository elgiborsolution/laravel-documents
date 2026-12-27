<?php

// Minimal stand-ins for elgibor-solution/laravel-attachments (its public API as documented for 1.0),
// loaded only by AttachmentsBridgeTest in a separate process.

namespace ElgiborSolution\Attachments\Concerns {
    trait HasAttachments
    {
        /** @var list<array{mixed, string, ?string}> */
        public array $attached = [];

        /** @param resource|string $file */
        public function attach($file, string $collection = 'default', ?string $name = null): object
        {
            $this->attached[] = [stream_get_contents($file), $collection, $name];

            return (object) ['id' => '01ATTACHMENT'];
        }
    }
}

namespace ElgiborSolution\Attachments\Models {
    final class Attachment
    {
        /** @var array<string, self> */
        public static array $rows = [];

        public function __construct(public string $id, public ?string $tenant_id, public string $status, public string $bytes) {}

        public static function query(): object
        {
            return new class
            {
                public function find(string $id): ?Attachment
                {
                    return Attachment::$rows[$id] ?? null;
                }
            };
        }

        public function isDownloadable(): bool
        {
            return $this->status === 'clean';
        }

        /** @return resource */
        public function readStream()
        {
            $s = fopen('php://memory', 'w+b');
            fwrite($s, $this->bytes);
            rewind($s);

            return $s;
        }
    }
}
