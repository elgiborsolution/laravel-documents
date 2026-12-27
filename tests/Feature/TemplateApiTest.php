<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Facades\Documents;
use ElgiborSolution\Documents\Models\DocumentTemplate;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Tests\ApiTestCase;
use ElgiborSolution\Support\Tenancy\TenantResolver;
use Illuminate\Support\Facades\DB;

final class TemplateApiTest extends ApiTestCase
{
    private const BODY = '<h1>{{ title | upper }} {{ number }}</h1><p>{{ customer.name }}</p>'
        .'<table>{{#each lines as line}}<tr><td>{{ loop.index }}</td><td>{{ line.description }}</td><td>{{ line.amount | money }}</td></tr>{{/each}}</table>'
        .'<p>{{ totals.total | money }} ({{ totals.total | terbilang }})</p>{{#if qris}}<img src="{{ qris }}">{{/if}}<img src="{{ branding.logo }}">';

    /** @param array<string, mixed> $extra */
    private function create(string $tenant = 'tenant-a', array $extra = []): int
    {
        return (int) $this->as($tenant)->postJson('api/documents/templates', $extra + [
            'type' => 'invoice', 'name' => 'Simple', 'body' => self::BODY, 'css' => 'h1 { color: #0F766E; }', 'is_active' => true,
        ])->assertCreated()->json('data.id');
    }

    public function test_crud(): void
    {
        $id = $this->create();
        $this->as()->getJson('api/documents/templates')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonMissingPath('data.0.body');
        $this->as()->getJson("api/documents/templates/{$id}")->assertOk()->assertJsonPath('data.body', self::BODY)->assertJsonPath('data.version', 1);
        $this->as()->putJson("api/documents/templates/{$id}", ['body' => '<p>{{ number }}</p>'])->assertOk()->assertJsonPath('data.version', 2);
        $this->as()->putJson("api/documents/templates/{$id}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.version', 2);
        $this->as()->deleteJson("api/documents/templates/{$id}")->assertNoContent();
        $this->assertSame(0, DocumentTemplate::query()->count());
    }

    public function test_the_active_template_renders_documents_and_only_one_is_active(): void
    {
        $first = $this->create();
        $second = $this->create('tenant-a', ['name' => 'Second', 'body' => '<p>SECOND {{ number }}</p>']);
        $this->assertFalse(DocumentTemplate::query()->findOrFail($first)->is_active);

        $html = app(TenantResolver::class)->runAs('tenant-a', fn () => Documents::make('invoice', SampleData::invoice())->html());
        $this->assertStringContainsString('SECOND INV/2026/12/0042', $html);

        $this->as()->putJson("api/documents/templates/{$first}", ['is_active' => true])->assertOk();
        $html = app(TenantResolver::class)->runAs('tenant-a', fn () => Documents::make('invoice', SampleData::invoice())->html());
        $this->assertStringContainsString('FAKTUR INV/2026/12/0042', $html);
        $this->assertStringContainsString('Rp 46.509.000 (empat puluh enam juta lima ratus sembilan ribu rupiah)', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html, 'qris is a PNG data URI the sanitizer keeps');
        unset($second);

        // Another tenant still gets the built-in Blade template; so does this tenant when the feature is off.
        $other = app(TenantResolver::class)->runAs('tenant-b', fn () => Documents::make('invoice', SampleData::invoice())->html());
        $this->assertStringContainsString('class="doc-title"', $other);
        config(['documents.templates.enabled' => false]);
        $off = app(TenantResolver::class)->runAs('tenant-a', fn () => Documents::make('invoice', SampleData::invoice())->html());
        $this->assertStringContainsString('class="doc-title"', $off);
    }

    public function test_tenant_templates_render_to_pdf(): void
    {
        $this->create();
        $pdf = app(TenantResolver::class)->runAs('tenant-a', fn () => Documents::make('invoice', SampleData::invoice())->pdf());
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, RenderTest::pages($pdf));
    }

    /** @return iterable<string, array{string, string}> */
    public static function injected(): iterable
    {
        yield 'script' => ['body', '<p>x</p><script>fetch("https://evil.example")</script>'];
        yield 'handler' => ['body', '<img src="{{ branding.logo }}" onerror="alert(1)">'];
        yield 'remote image' => ['body', '<img src="https://evil.example/t.png">'];
        yield 'link' => ['body', '<link rel="stylesheet" href="https://evil.example/x.css">'];
        yield 'blade' => ['body', '{{ phpinfo() }}'];
        yield 'php' => ['body', '<?php system("id"); ?>'];
        yield 'css import' => ['css', '@import url(https://evil.example/x.css);'];
        yield 'css url' => ['css', 'body { background: url(http://169.254.169.254/latest/meta-data/); }'];
        yield 'unclosed block' => ['body', '{{#each lines as l}}'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('injected')]
    public function test_unsafe_templates_are_rejected_on_save_and_preview(string $field, string $value): void
    {
        $payload = ['type' => 'invoice', 'name' => 'Bad', 'body' => '<p>ok</p>', 'css' => '', $field => $value];
        $this->as()->postJson('api/documents/templates', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->as()->postJson('api/documents/templates/preview', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(0, DocumentTemplate::query()->count());
    }

    public function test_size_limit_on_save(): void
    {
        config(['documents.templates.max_bytes' => 50]);
        $this->as()->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'Big', 'body' => str_repeat('a', 51)])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_tenants_are_isolated(): void
    {
        $id = $this->create('tenant-a');

        $this->as('tenant-b')->getJson('api/documents/templates')->assertOk()->assertJsonCount(0, 'data');
        $this->as('tenant-b')->getJson("api/documents/templates/{$id}")->assertNotFound();
        $this->as('tenant-b')->putJson("api/documents/templates/{$id}", ['name' => 'x'])->assertNotFound();
        $this->as('tenant-b')->deleteJson("api/documents/templates/{$id}")->assertNotFound();
        $this->as('tenant-b')->postJson("api/documents/templates/{$id}/preview")->assertNotFound();
        $this->as('tenant-b')->getJson("api/documents/templates/{$id}", ['X-Tenant' => 'tenant-a'])->assertForbidden();
        $this->as('tenant-b')->getJson('api/documents/templates', ['X-Tenant' => 'tenant-a'])->assertForbidden();
        $this->assertSame('Simple', DocumentTemplate::query()->findOrFail($id)->name);

        // Same name in another tenant is fine (unique per tenant + type).
        $this->create('tenant-b');
    }

    public function test_permissions(): void
    {
        $id = $this->create();
        $this->as('tenant-a', ['Documents.Templates.View'])->postJson('api/documents/templates', ['type' => 'invoice', 'name' => 'n', 'body' => 'x'])->assertForbidden();
        $this->as('tenant-a', ['Documents.Templates.View'])->postJson("api/documents/templates/{$id}/preview")->assertForbidden();
        $this->as('tenant-a', ['Documents.Templates.Preview'])->getJson("api/documents/templates/{$id}")->assertForbidden();
    }

    public function test_preview_as_pdf_and_html(): void
    {
        $id = $this->create();
        $this->as()->postJson("api/documents/templates/{$id}/preview")->assertOk()->assertJsonStructure(['data' => ['html']]);
        $pdf = $this->as()->post("api/documents/templates/{$id}/preview", ['format' => 'pdf'])->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertSame('sandbox', $pdf->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());

        $this->as()->postJson("api/documents/templates/{$id}/preview", ['format' => 'html', 'locale' => 'en'])->assertOk()
            ->assertJsonPath('data.html', fn (string $html) => str_contains($html, 'INVOICE INV/2026/12/0042'));

        $data = SampleData::invoice();
        $data['customer']['name'] = '<script>x</script>Budi';
        $this->as()->postJson("api/documents/templates/{$id}/preview", ['format' => 'html', 'data' => $data])->assertOk()
            ->assertJsonPath('data.html', fn (string $html) => str_contains($html, '&lt;script&gt;x&lt;/script&gt;Budi') && ! str_contains($html, '<script>'));

        $data['totals']['total'] = '1.00';
        $this->as()->postJson("api/documents/templates/{$id}/preview", ['data' => $data])->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->as()->postJson("api/documents/templates/{$id}/preview", ['data' => ['number' => 'x']])->assertUnprocessable()->assertJsonValidationErrors('data.customer');

        $this->as()->postJson('api/documents/templates/preview', ['type' => 'receipt', 'body' => '<p>{{ amount | money }}</p>', 'format' => 'html'])
            ->assertOk()->assertJsonPath('data.html', fn (string $html) => str_contains($html, 'Rp 10.000.000'));
    }

    public function test_hot_path_queries_compile_cache_and_version_invalidation(): void
    {
        $id = $this->create();
        $render = fn () => app(TenantResolver::class)->runAs('tenant-a', fn () => Documents::make('invoice', SampleData::invoice())->html());
        $render();
        $this->app->forgetScopedInstances();

        DB::enableQueryLog();
        $render();
        $this->assertCount(0, DB::getQueryLog(), 'warm render: active template, compiled AST and branding all cached');

        $this->as()->putJson("api/documents/templates/{$id}", ['body' => '<p>V2 {{ number }}</p>'])->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertStringContainsString('V2 INV/2026/12/0042', $render());
    }

    public function test_every_template_route_is_authenticated_and_permissioned(): void
    {
        $names = [];
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'documents.templates.')) {
                $names[] = $route->getName();
                $mw = $route->gatherMiddleware();
                $this->assertContains('auth:api', $mw);
                $this->assertNotEmpty(array_filter($mw, fn ($m) => str_starts_with($m, 'can:Documents.Templates.')));
                if (str_contains((string) $route->getName(), 'preview')) {
                    $this->assertNotEmpty(array_filter($mw, fn ($m) => str_starts_with($m, 'throttle:')));
                }
            }
        }
        $this->assertCount(7, $names);
    }
}
