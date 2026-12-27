<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Http\Controllers;

use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Models\DocumentBranding;
use ElgiborSolution\Documents\Http\Controllers\Concerns\ResolvesTenant;
use ElgiborSolution\Support\Http\ApiResponse;
use ElgiborSolution\Support\Tenancy\TenantResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The current tenant's letterhead (one row per tenant). The tenant always comes from TenantResolver.
 */
final class BrandingController extends Controller
{
    use ResolvesTenant;

    public function __construct(
        private readonly TenantResolver $tenants,
        private readonly BrandingResolver $brandings,
    ) {}

    /** Show the current tenant's branding (404 when the tenant has none and uses the config default). */
    public function show(Request $request): JsonResponse
    {
        $row = DocumentBranding::query()->where('tenant_id', $this->tenant($request))->firstOrFail();

        return ApiResponse::enabled() ? ApiResponse::success($row) : response()->json(['data' => $row]);
    }

    /** Create or replace the current tenant's branding. */
    public function update(Request $request, AttachmentStore $attachments): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'npwp' => ['nullable', 'string', 'regex:/^[0-9][0-9.\- ]{14,24}$/'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+() .\-]+$/'],
            'email' => ['nullable', 'email', 'max:200'],
            'logo_attachment_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'footer' => ['nullable', 'string', 'max:500'],
            'bank_accounts' => ['nullable', 'array', 'max:5'],
            'bank_accounts.*.bank' => ['required', 'string', 'max:50'],
            'bank_accounts.*.account_number' => ['required', 'string', 'max:40', 'regex:/^[0-9 .\-]+$/'],
            'bank_accounts.*.account_name' => ['required', 'string', 'max:200'],
        ]);
        if (! empty($data['logo_attachment_id'])) {
            // The logo must be a clean PNG/JPEG attachment of this same tenant.
            $bytes = $attachments->read($data['logo_attachment_id'], $tenant === '' ? null : $tenant, (int) config('documents.branding.max_logo_bytes', 524288));
            if ($bytes === null || \ElgiborSolution\Documents\Branding\LogoLoader::dataUri($bytes) === null) {
                throw ValidationException::withMessages(['logo_attachment_id' => 'The logo must be a PNG or JPEG attachment of this tenant.']);
            }
        }

        // Two first-time writes can race to insert the tenant's row: the loser retries once as an update.
        $write = fn () => DB::transaction(function () use ($tenant, $data) {
            $row = DocumentBranding::query()->where('tenant_id', $tenant)->lockForUpdate()->first();
            $created = $row === null;
            $row ??= new DocumentBranding;
            $row->tenant_id = $tenant;
            $row->fill($data + array_fill_keys($row->getFillable(), null));
            $row->version = $created ? 1 : $row->version + 1;
            $row->save();

            return [$row, $created];
        });
        try {
            [$row, $created] = $write();
        } catch (UniqueConstraintViolationException) {
            [$row, $created] = $write();
        }
        $this->brandings->forget($tenant);

        $status = $created ? 201 : 200;

        return ApiResponse::enabled() ? ApiResponse::success($row, null, $status) : response()->json(['data' => $row], $status);
    }

    /** Remove the current tenant's branding (the config default applies again). */
    public function destroy(Request $request): Response
    {
        $tenant = $this->tenant($request);
        DocumentBranding::query()->where('tenant_id', $tenant)->firstOrFail()->delete();
        $this->brandings->forget($tenant);

        return response()->noContent();
    }
}
