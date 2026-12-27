<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Jobs;

use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Events\DocumentFailed;
use ElgiborSolution\Documents\Events\DocumentStored;
use ElgiborSolution\Support\Tenancy\TenantResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Renders a document and stores the PDF through laravel-attachments, inside the tenant it was queued for. */
final class RenderDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(
        public readonly string $pendingId,
        public readonly string $template,
        public readonly DocumentData $data,
        public readonly string $paper,
        public readonly string $locale,
        public readonly ?string $tenant,
        public readonly Model $model,
        public readonly string $collection,
        public readonly string $filename,
    ) {}

    public function handle(TenantResolver $tenants, Documents $documents): void
    {
        $tenants->runAs($this->tenant, function () use ($documents) {
            $attachment = $documents->make($this->template, $this->data, ['paper' => $this->paper, 'locale' => $this->locale])
                ->store($this->model, $this->collection, $this->filename);
            DocumentStored::dispatch($this->pendingId, $this->template, $this->data->number, $this->tenant, $attachment);
        });
    }

    public function failed(?Throwable $e): void
    {
        DocumentFailed::dispatch($this->pendingId, $this->template, $this->data->number, $this->tenant, $e ? $e::class : 'unknown');
    }
}
