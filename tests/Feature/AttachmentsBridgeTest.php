<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Attachments\Models\Attachment;
use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Facades\Documents;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
final class AttachmentsBridgeTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__.'/../Stubs/attachments.php';
        parent::setUp();
    }

    public function test_store_uses_the_attachments_trait(): void
    {
        $model = new class extends Model
        {
            use \ElgiborSolution\Attachments\Concerns\HasAttachments;
        };
        $this->assertTrue(app(AttachmentStore::class)->available());

        $result = Documents::make('invoice', SampleData::invoice())->store($model, 'invoices');

        $this->assertSame('01ATTACHMENT', $result->id);
        $this->assertSame('invoices', $model->attached[0][1]);
        $this->assertSame('INV-2026-12-0042.pdf', $model->attached[0][2]);
        $this->assertStringStartsWith('%PDF-', $model->attached[0][0]);
    }

    public function test_a_model_without_the_trait_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Documents::make('invoice', SampleData::invoice())->store(new class extends Model {}, 'invoices');
    }

    public function test_read_checks_tenant_status_and_size(): void
    {
        Attachment::$rows = [
            'A' => new Attachment('A', 'tenant-a', 'clean', 'logo-bytes'),
            'P' => new Attachment('P', 'tenant-a', 'pending', 'x'),
            'G' => new Attachment('G', null, 'clean', 'global'),
        ];
        $store = app(AttachmentStore::class);

        $this->assertSame('logo-bytes', $store->read('A', 'tenant-a', 100));
        $this->assertNull($store->read('A', 'tenant-b', 100), 'another tenant');
        $this->assertNull($store->read('A', null, 100), 'no tenant');
        $this->assertNull($store->read('P', 'tenant-a', 100), 'not scanned clean');
        $this->assertNull($store->read('A', 'tenant-a', 5), 'too big');
        $this->assertNull($store->read('missing', 'tenant-a', 100));
        $this->assertSame('global', $store->read('G', null, 100));
        $this->assertNull($store->read('G', 'tenant-a', 100));
    }
}
