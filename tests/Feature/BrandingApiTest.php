<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Models\DocumentBranding;
use ElgiborSolution\Documents\Tests\ApiTestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class BrandingApiTest extends ApiTestCase
{
    private const BODY = [
        'name' => 'PT Tenant A', 'address' => 'Jl. A No. 1', 'npwp' => '01.234.567.8-003.000', 'phone' => '021 555',
        'email' => 'a@example.com', 'primary_color' => '#0F766E', 'footer' => 'Footer A',
        'bank_accounts' => [['bank' => 'BCA', 'account_number' => '123 456', 'account_name' => 'PT Tenant A']],
    ];

    public function test_crud_of_the_current_tenants_branding(): void
    {
        $this->as()->getJson('api/documents/branding')->assertNotFound();
        $this->as()->putJson('api/documents/branding', self::BODY)->assertCreated()->assertJsonPath('data.name', 'PT Tenant A');
        $this->as()->putJson('api/documents/branding', ['name' => 'PT Tenant A2'] + self::BODY)->assertOk()->assertJsonPath('data.version', 2);
        $this->as()->getJson('api/documents/branding')->assertOk()->assertJsonPath('data.name', 'PT Tenant A2')
            ->assertJsonPath('data.bank_accounts.0.bank', 'BCA');
        $this->as()->deleteJson('api/documents/branding')->assertNoContent();
        $this->assertSame(0, DocumentBranding::query()->count());
    }

    public function test_permissions_are_enforced(): void
    {
        $this->getJson('api/documents/branding')->assertUnauthorized();
        $this->as('tenant-a', [])->getJson('api/documents/branding')->assertForbidden();
        $this->as('tenant-a', ['Documents.Brandings.View'])->putJson('api/documents/branding', self::BODY)->assertForbidden();
    }

    public function test_tenants_are_isolated(): void
    {
        $this->as('tenant-a')->putJson('api/documents/branding', self::BODY)->assertCreated();

        $this->as('tenant-b')->getJson('api/documents/branding')->assertNotFound();
        $this->as('tenant-b')->getJson('api/documents/branding', ['X-Tenant' => 'tenant-a'])->assertForbidden();
        $this->as('tenant-b')->putJson('api/documents/branding', self::BODY, ['X-Tenant' => 'tenant-a'])->assertForbidden();
        $this->as('tenant-b')->deleteJson('api/documents/branding', [], ['X-Tenant' => 'tenant-a'])->assertForbidden();
        $this->as('tenant-b')->deleteJson('api/documents/branding')->assertNotFound();
        $this->assertSame('PT Tenant A', DocumentBranding::query()->where('tenant_id', 'tenant-a')->value('name'));

        // Renders use the tenant's own letterhead.
        $resolver = app(BrandingResolver::class);
        $this->assertSame('PT Tenant A', $resolver->resolve('tenant-a')->name);
        $this->assertSame(config('documents.branding.default.name'), $resolver->resolve('tenant-b')->name);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalid(): iterable
    {
        yield 'colour css injection' => [['primary_color' => 'red;background:url(https://evil.example)']];
        yield 'bad npwp' => [['npwp' => '<b>1</b>']];
        yield 'logo path traversal' => [['logo_attachment_id' => '../../etc/passwd']];
        yield 'name too long' => [['name' => str_repeat('a', 201)]];
        yield 'too many banks' => [['bank_accounts' => array_fill(0, 6, ['bank' => 'B', 'account_number' => '1', 'account_name' => 'n'])]];
    }

    /** @param array<string, mixed> $override */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function test_input_is_validated(array $override): void
    {
        $this->as()->putJson('api/documents/branding', $override + self::BODY)->assertUnprocessable();
    }

    public function test_logo_must_be_a_clean_image_attachment_of_the_same_tenant(): void
    {
        $png = (string) file_get_contents(__DIR__.'/../Fixtures/logo.png');
        $this->app->instance(AttachmentStore::class, new class($png) implements AttachmentStore
        {
            public function __construct(private string $png) {}

            public function store(Model $model, string $collection, $stream, string $filename): mixed
            {
                return null;
            }

            public function read(string $id, ?string $tenant, int $maxBytes): ?string
            {
                return match ([$id, $tenant]) {
                    ['01LOGOA', 'tenant-a'] => $this->png,
                    ['01TEXTA', 'tenant-a'] => 'not an image',
                    default => null,
                };
            }

            public function available(): bool
            {
                return true;
            }
        });

        $this->as('tenant-b')->putJson('api/documents/branding', ['logo_attachment_id' => '01LOGOA'] + self::BODY)->assertUnprocessable();
        $this->as('tenant-a')->putJson('api/documents/branding', ['logo_attachment_id' => '01TEXTA'] + self::BODY)->assertUnprocessable();
        $this->as('tenant-a')->putJson('api/documents/branding', ['logo_attachment_id' => '01LOGOA'] + self::BODY)->assertCreated();

        $branding = app(BrandingResolver::class)->resolve('tenant-a');
        $this->assertStringStartsWith('data:image/png;base64,', (string) $branding->logo);
    }

    public function test_resolution_is_cached_and_writes_invalidate_it(): void
    {
        $this->as()->putJson('api/documents/branding', self::BODY)->assertCreated();
        $this->app->forgetScopedInstances();

        DB::enableQueryLog();
        app(BrandingResolver::class)->resolve('tenant-a');
        $cold = count(DB::getQueryLog());
        $this->app->forgetScopedInstances(); // next request / job: in-process memo gone, cache store stays
        DB::flushQueryLog();
        app(BrandingResolver::class)->resolve('tenant-a');
        $warm = count(DB::getQueryLog());

        $this->assertSame(1, $cold, 'cold: one indexed query');
        $this->assertSame(0, $warm, 'warm: no query');

        $this->as()->putJson('api/documents/branding', ['name' => 'Renamed'] + self::BODY)->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertSame('Renamed', app(BrandingResolver::class)->resolve('tenant-a')->name);
    }

    public function test_envelope_mode(): void
    {
        config(['elgibor.responses.envelope' => true]);
        $this->as()->putJson('api/documents/branding', self::BODY)->assertCreated()
            ->assertJsonPath('status', 201)->assertJsonPath('data.name', 'PT Tenant A')->assertJsonPath('errors', null);
        $this->as()->putJson('api/documents/branding', ['primary_color' => 'x'] + self::BODY)->assertUnprocessable()
            ->assertJsonPath('status', 422)->assertJsonStructure(['errors' => ['primary_color']]);
        $this->as('tenant-b')->getJson('api/documents/branding')->assertNotFound()->assertJsonPath('message', 'Not found.');
    }
}
