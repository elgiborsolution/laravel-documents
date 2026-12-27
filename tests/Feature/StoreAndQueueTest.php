<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Events\DocumentFailed;
use ElgiborSolution\Documents\Events\DocumentStored;
use ElgiborSolution\Documents\Exceptions\AttachmentsNotInstalled;
use ElgiborSolution\Documents\Facades\Documents;
use ElgiborSolution\Documents\Jobs\RenderDocumentJob;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Tests\TestCase;
use ElgiborSolution\Support\Tenancy\TenantResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

final class StoreAndQueueTest extends TestCase
{
    public function test_store_without_laravel_attachments_throws_a_clear_exception(): void
    {
        $this->assertFalse(app(AttachmentStore::class)->available());

        try {
            Documents::make('invoice', SampleData::invoice())->store(new StoreTestModel, 'invoices');
            $this->fail('expected AttachmentsNotInstalled');
        } catch (AttachmentsNotInstalled $e) {
            $this->assertStringContainsString('composer require elgibor-solution/laravel-attachments', $e->getMessage());
        }

        $this->expectException(AttachmentsNotInstalled::class);
        Documents::make('invoice', SampleData::invoice())->queue(new StoreTestModel);
    }

    public function test_store_streams_the_pdf_into_the_attachment_store(): void
    {
        $store = $this->fakeStore();
        $result = Documents::make('invoice', SampleData::invoice())->store($model = new StoreTestModel, 'invoices');

        $this->assertSame('attachment-1', $result);
        $this->assertSame([$model, 'invoices', 'INV-2026-12-0042.pdf'], array_slice($store->calls[0], 0, 3));
        $this->assertStringStartsWith('%PDF-', $store->calls[0][3]);
    }

    public function test_queue_dispatches_a_job_that_renders_inside_the_queued_tenant(): void
    {
        $store = $this->fakeStore();
        Queue::fake();
        $pending = app(TenantResolver::class)->runAs('tenant-q', fn () => Documents::make('receipt', SampleData::receipt())->queue(new StoreTestModel, 'receipts', 'kwitansi'));

        $this->assertNotEmpty($pending->id);
        Queue::assertPushed(RenderDocumentJob::class, function (RenderDocumentJob $job) use ($pending) {
            return $job->pendingId === $pending->id && $job->tenant === 'tenant-q' && $job->filename === 'kwitansi.pdf';
        });

        // Run the job: the tenant is restored with runAs and DocumentStored fires.
        Event::fake([DocumentStored::class]);
        $job = Queue::pushedJobs()[RenderDocumentJob::class][0]['job'];
        $seen = null;
        $this->app->instance(AttachmentStore::class, $store->onStore(function () use (&$seen) {
            $seen = app(TenantResolver::class)->current();
        }));
        app()->call([$job, 'handle']);

        $this->assertSame('tenant-q', $seen);
        Event::assertDispatched(DocumentStored::class, fn (DocumentStored $e) => $e->pendingId === $pending->id && $e->attachment === 'attachment-1');
    }

    public function test_a_failed_job_fires_document_failed_without_the_exception_message(): void
    {
        Event::fake([DocumentFailed::class]);
        $job = new RenderDocumentJob('p1', 'invoice', \ElgiborSolution\Documents\Data\InvoiceData::fromArray(SampleData::invoice()), 'a4', 'id', 't', new StoreTestModel, 'c', 'f.pdf');
        $job->failed(new \RuntimeException('secret detail'));

        Event::assertDispatched(DocumentFailed::class, fn (DocumentFailed $e) => $e->error === \RuntimeException::class && $e->number === 'INV/2026/12/0042');
    }

    private function fakeStore(): StoreSpy
    {
        $store = new StoreSpy;
        $this->app->instance(AttachmentStore::class, $store);

        return $store;
    }
}

final class StoreTestModel extends Model {}

final class StoreSpy implements AttachmentStore
{
    /** @var list<array{Model, string, string, string}> */
    public array $calls = [];

    private ?\Closure $onStore = null;

    public function onStore(\Closure $callback): self
    {
        $this->onStore = $callback;

        return $this;
    }

    public function store(Model $model, string $collection, $stream, string $filename): mixed
    {
        $this->calls[] = [$model, $collection, $filename, (string) stream_get_contents($stream)];
        if ($this->onStore) {
            ($this->onStore)();
        }

        return 'attachment-'.count($this->calls);
    }

    public function read(string $id, ?string $tenant, int $maxBytes): ?string
    {
        return null;
    }

    public function available(): bool
    {
        return true;
    }
}
