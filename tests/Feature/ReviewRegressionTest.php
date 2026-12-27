<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Exceptions\TemplateException;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Rendering\PdfRenderer;
use ElgiborSolution\Documents\Support\Dates;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Templates\Sanitizer;
use ElgiborSolution\Documents\Tests\ApiTestCase;
use Illuminate\Auth\GenericUser;

/** Regression tests from the independent review of 1.0.0 (probes in _review/d4). */
final class ReviewRegressionTest extends ApiTestCase
{
    private static function heavyBody(int $rows): string
    {
        return '{{#each lines as l}}<table>'.str_repeat('<tr><td>a</td></tr>', $rows).'</table>{{/each}}';
    }

    public function test_a_template_that_expands_into_a_huge_table_is_rejected_fast_as_pdf(): void
    {
        $start = hrtime(true);
        $this->as()->postJson('api/documents/templates/preview', ['type' => 'invoice', 'body' => self::heavyBody(1000), 'format' => 'pdf'])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->assertLessThan(3000, (hrtime(true) - $start) / 1e6, 'rejected before dompdf runs');
    }

    public function test_preview_defaults_to_html(): void
    {
        $this->as()->postJson('api/documents/templates/preview', ['type' => 'invoice', 'body' => '<p>{{ number }}</p>'])
            ->assertOk()->assertJsonPath('data.html', fn (string $html) => str_contains($html, 'INV/2026/12/0042'));
    }

    public function test_untrusted_html_caps(): void
    {
        $pdf = app(PdfRenderer::class);
        config(['documents.templates.pdf_max_html_bytes' => 1000]);
        try {
            $pdf->renderUntrusted('<p>'.str_repeat('x', 2000).'</p>', Paper::A4);
            $this->fail('size cap');
        } catch (TemplateException $e) {
            $this->assertStringContainsString('larger than 1000 bytes', $e->getMessage());
        }
        config(['documents.templates.pdf_max_html_bytes' => 204800, 'documents.templates.pdf_max_elements' => 10]);
        $this->expectExceptionMessage('more than 10 elements');
        $pdf->renderUntrusted(str_repeat('<p>a</p>', 11), Paper::A4);
    }

    public function test_untrusted_pdf_renders_in_a_child_process_within_the_budget(): void
    {
        $this->assertStringStartsWith('%PDF-', app(PdfRenderer::class)->renderUntrusted('<p>ok</p>', Paper::A4));
        $this->assertStringStartsWith('%PDF-', app(PdfRenderer::class)->renderUntrusted('<p>ok</p>', Paper::Thermal58));

        config(['documents.templates.pdf_memory' => '4M']);
        $this->expectExceptionMessage('memory budget');
        app(PdfRenderer::class)->renderUntrusted('<p>ok</p>', Paper::A4);
    }

    public function test_untrusted_pdf_is_stopped_at_the_time_budget(): void
    {
        $slow = tempnam(sys_get_temp_dir(), 'slow-php');
        file_put_contents($slow, "#!/bin/sh\nsleep 10\n");
        chmod($slow, 0755);
        config(['documents.templates.pdf_php_binary' => $slow, 'documents.templates.pdf_timeout' => 1]);
        $start = hrtime(true);
        try {
            app(PdfRenderer::class)->renderUntrusted('<p>ok</p>', Paper::A4);
            $this->fail('not stopped');
        } catch (TemplateException $e) {
            $this->assertStringContainsString('longer than 1 s', $e->getMessage());
            $this->assertLessThan(4000, (hrtime(true) - $start) / 1e6);
        } finally {
            unlink($slow);
        }
    }

    public function test_documents_with_an_active_tenant_template_use_the_budgeted_renderer(): void
    {
        $this->as()->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'Heavy', 'body' => self::heavyBody(1000), 'is_active' => true])->assertCreated();
        $this->expectException(TemplateException::class);
        app(\ElgiborSolution\Support\Tenancy\TenantResolver::class)
            ->runAs('tenant-a', fn () => app(Documents::class)->make('invoice', SampleData::invoice())->pdf());
    }

    public function test_should_queue_hint_above_the_line_threshold(): void
    {
        $doc = app(Documents::class)->make('invoice', SampleData::invoice());
        $this->assertFalse($doc->shouldQueue());
        config(['documents.queue.above_lines' => 1]);
        $this->assertTrue($doc->shouldQueue());
        config(['documents.queue.above_lines' => null]);
        $this->assertFalse($doc->shouldQueue());
    }

    private function noTenant(bool $central = false): GenericUser
    {
        return new GenericUser(['id' => 9, 'permissions' => $central ? [...self::ALL, 'Documents.Central'] : self::ALL]);
    }

    public function test_multi_tenant_forced_on_needs_the_central_permission_for_shared_rows(): void
    {
        config(['documents.multi_tenant' => true]);
        $this->actingAs($this->noTenant(), 'api')->putJson('api/documents/branding', ['name' => 'Shared'])->assertForbidden();
        $this->actingAs($this->noTenant(), 'api')->getJson('api/documents/templates')->assertForbidden();
        $this->actingAs($this->noTenant(central: true), 'api')->putJson('api/documents/branding', ['name' => 'Shared'])->assertCreated();
        $this->as()->putJson('api/documents/branding', ['name' => 'Alpha'])->assertCreated();
    }

    public function test_multi_tenant_forced_off_lets_tenant_less_users_manage_shared_rows(): void
    {
        config(['documents.multi_tenant' => false]);
        $this->as()->putJson('api/documents/branding', ['name' => 'Alpha'])->assertCreated();
        $this->actingAs($this->noTenant(), 'api')->putJson('api/documents/branding', ['name' => 'Shared'])->assertCreated();
    }

    public function test_multi_tenant_is_detected_from_tenant_rows_by_default(): void
    {
        $this->assertNull(config('documents.multi_tenant'));
        // Single-tenant so far: no row belongs to a tenant.
        $this->actingAs($this->noTenant(), 'api')->putJson('api/documents/branding', ['name' => 'Shared'])->assertCreated();
        $this->actingAs($this->noTenant(), 'api')->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'S', 'body' => 'x'])->assertCreated();

        // The first tenant row switches the mode on at once (templates count too).
        $this->as()->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'T', 'body' => 'x'])->assertCreated();
        $this->actingAs($this->noTenant(), 'api')->putJson('api/documents/branding', ['name' => 'Shared 2'])->assertForbidden();
        $this->actingAs($this->noTenant(central: true), 'api')->putJson('api/documents/branding', ['name' => 'Shared 2'])->assertOk();

        // Cached: stays on even without querying again.
        \ElgiborSolution\Documents\Models\DocumentTemplate::query()->where('tenant_id', 'tenant-a')->delete();
        $this->actingAs($this->noTenant(), 'api')->getJson('api/documents/branding')->assertForbidden();
    }

    public function test_a_worker_that_cannot_start_is_unavailable_not_a_template_error(): void
    {
        config(['documents.templates.pdf_php_binary' => '/nonexistent/php']);
        try {
            app(PdfRenderer::class)->renderUntrusted('<p>ok</p>', Paper::A4);
            $this->fail('no exception');
        } catch (\ElgiborSolution\Documents\Exceptions\PdfWorkerUnavailable $e) {
            $this->assertSame(503, $e->status());
        }
        $this->as()->postJson('api/documents/templates/preview', ['type' => 'invoice', 'body' => '<p>x</p>', 'format' => 'pdf'])->assertStatus(503);
        config(['elgibor.responses.envelope' => true]);
        $this->as()->postJson('api/documents/templates/preview', ['type' => 'invoice', 'body' => '<p>x</p>', 'format' => 'pdf'])->assertStatus(503);
    }

    public function test_placeholders_in_style_attributes_and_image_set_are_rejected(): void
    {
        $s = app(Sanitizer::class);
        $this->assertContains('Placeholders are not allowed inside style attributes.', $s->violations('<div style="color:{{ c }}">a</div>'));
        $this->assertNotSame([], $s->cssViolations('p{background-image:image-set("x.png" 1x)}'));
        $this->assertNotSame([], $s->cssViolations('p{background-image:-webkit-image-set(url(data:image/png;base64,AA) 1x)}'));
        $this->as()->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'S', 'body' => '<p style="color:{{ c }}">x</p>'])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_date_formatter_accepts_iso_dates_only(): void
    {
        $this->assertSame('27 Desember 2026', Dates::format('2026-12-27'));
        $this->assertSame('27 Desember 2026', Dates::format('2026-12-27T14:30:00+07:00'));
        foreach (['next monday', '@99999999999999', '99999-01-01', '1800-01-01', 'now'] as $bad) {
            $this->assertSame('', Dates::format($bad), $bad);
        }
        $this->as()->postJson('api/documents/templates/preview', ['type' => 'invoice', 'body' => 'x', 'data' => ['date' => 'next monday'] + SampleData::invoice()])
            ->assertUnprocessable()->assertJsonValidationErrors('data.date');
    }

    public function test_unique_name_is_checked_against_the_new_type(): void
    {
        $this->as()->postJson('api/documents/templates', ['type' => 'quotation', 'name' => 'Same', 'body' => 'q'])->assertCreated();
        $id = $this->as()->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'Same', 'body' => 'i'])->assertCreated()->json('data.id');
        $this->as()->putJson("api/documents/templates/{$id}", ['type' => 'quotation'])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_escpos_double_size_brand_name_wraps_at_half_the_columns(): void
    {
        config(['documents.branding.default.name' => 'Koperasi Serba Usaha Karya Mandiri Sejahtera']);
        $bytes = app(Documents::class)->make('receipt', SampleData::thermal(), ['paper' => 'thermal-58'])->escpos();
        preg_match('/\x1D!\x11(.*?)\x1D!\x00/s', $bytes, $m);
        $this->assertNotEmpty($m);
        foreach (explode("\n", trim($m[1])) as $row) {
            $this->assertLessThanOrEqual(16, strlen($row), $row);
        }
    }

    public function test_a_receipt_with_totals_must_receive_its_total(): void
    {
        $r = SampleData::thermal();
        $r['amount'] = '1';
        $this->expectExceptionMessage('totals.total');
        app(Documents::class)->make('receipt', $r, ['paper' => 'thermal-80']);
    }
}
