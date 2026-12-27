<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Data\InvoiceData;
use ElgiborSolution\Documents\Exceptions\InconsistentTotalsException;
use ElgiborSolution\Documents\Facades\Documents;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Testing\DocumentsFake;
use ElgiborSolution\Documents\Tests\TestCase;
use Illuminate\Support\Facades\File;
use LogicException;

final class FakeAndInstallTest extends TestCase
{
    public function test_fake_records_renders_and_returns_stub_pdf(): void
    {
        $fake = DocumentsFake::fake();
        $pdf = Documents::make('invoice', SampleData::invoice())->pdf();

        $this->assertSame(DocumentsFake::PDF, $pdf);
        $fake->assertRendered('invoice', fn (InvoiceData $d) => $d->number === 'INV/2026/12/0042');
        $fake->assertNotRendered('receipt');
        $fake->assertRenderedCount(1);
    }

    public function test_fake_still_validates_and_verifies(): void
    {
        DocumentsFake::fake();
        $data = SampleData::invoice();
        $data['totals']['total'] = '1.00';

        $this->expectException(InconsistentTotalsException::class);
        Documents::make('invoice', $data);
    }

    public function test_fake_refuses_outside_testing(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(LogicException::class);
        DocumentsFake::fake();
    }

    public function test_install_is_idempotent_and_keeps_edits(): void
    {
        $path = config_path('documents.php');
        File::delete($path);
        $this->artisan('documents:install')->assertSuccessful();
        $this->assertFileExists($path);
        File::put($path, "<?php return ['edited' => true];");

        $this->artisan('documents:install')->assertSuccessful();
        $this->assertStringContainsString('edited', (string) File::get($path));

        $this->artisan('documents:install', ['--force' => true])->assertSuccessful();
        $this->assertStringNotContainsString("'edited'", (string) File::get($path));
        File::delete($path);
    }
}
