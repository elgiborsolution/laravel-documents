<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Http\Controllers;

use Dedoc\Scramble\Attributes\BodyParameter;
use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Exceptions\DocumentsException;
use ElgiborSolution\Documents\Exceptions\PdfWorkerUnavailable;
use ElgiborSolution\Documents\Exceptions\TemplateException;
use ElgiborSolution\Documents\Models\DocumentTemplate;
use ElgiborSolution\Documents\Rendering\HtmlRenderer;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Rendering\PdfRenderer;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Support\TotalsVerifier;
use ElgiborSolution\Documents\Templates\Sandbox;
use ElgiborSolution\Documents\Templates\Sanitizer;
use ElgiborSolution\Documents\Templates\TemplateRepository;
use ElgiborSolution\Documents\Http\Controllers\Concerns\ResolvesTenant;
use ElgiborSolution\Support\Http\ApiResponse;
use ElgiborSolution\Support\Tenancy\TenantResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tenant-editable templates in the sandboxed placeholder language (never Blade). Every query is scoped to the
 * tenant from TenantResolver, so another tenant's template id is a 404. Saving rejects anything the sanitizer
 * would strip (scripts, handlers, remote URLs) with a 422 that says why.
 */
final class TemplateController extends Controller
{
    use ResolvesTenant;

    public function __construct(
        private readonly TenantResolver $tenants,
        private readonly TemplateRepository $repository,
    ) {}

    /** List the current tenant's templates (without bodies). */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', Rule::in(TemplateRepository::TYPES)]]);
        $page = DocumentTemplate::query()
            ->where('tenant_id', $this->tenant($request))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->orderBy('type')->orderBy('name')
            ->paginate(50, ['id', 'type', 'name', 'is_active', 'version', 'created_at', 'updated_at']);

        return ApiResponse::enabled() ? ApiResponse::paginated($page) : response()->json($page);
    }

    /** Create a template. */
    public function store(Request $request, Sandbox $sandbox, Sanitizer $sanitizer): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate($this->rules($tenant, null));
        $this->assertSafe($data['body'], $data['css'] ?? null, $sandbox, $sanitizer);

        try {
            $template = DB::transaction(function () use ($tenant, $data) {
                $template = new DocumentTemplate($data);
                $template->tenant_id = $tenant;
                $template->version = 1;
                if ($template->is_active) {
                    $this->lockType($tenant, $template->type);
                }
                $template->save();
                if ($template->is_active) {
                    $this->deactivateOthers($template);
                }

                return $template;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::nameTaken();
        }
        $this->repository->forget($tenant, $template->type);

        return ApiResponse::enabled() ? ApiResponse::created($template) : response()->json(['data' => $template], 201);
    }

    /** Show one template with its body. */
    public function show(Request $request, int $template): JsonResponse
    {
        $row = $this->find($request, $template);

        return ApiResponse::enabled() ? ApiResponse::success($row) : response()->json(['data' => $row]);
    }

    /** Update a template; a new body or CSS bumps its version. */
    public function update(Request $request, int $template, Sandbox $sandbox, Sanitizer $sanitizer): JsonResponse
    {
        $tenant = $this->tenant($request);
        $row = $this->find($request, $template);
        $data = $request->validate($this->rules($tenant, $row));
        $this->assertSafe($data['body'] ?? $row->body, array_key_exists('css', $data) ? $data['css'] : $row->css, $sandbox, $sanitizer);
        $oldType = $row->type;

        try {
            DB::transaction(function () use ($row, $data) {
                $row->fill($data);
                if ($row->isDirty(['body', 'css'])) {
                    $row->version++;
                }
                if ($row->is_active) {
                    $this->lockType($row->tenant_id, $row->type);
                }
                $row->save();
                if ($row->is_active) {
                    $this->deactivateOthers($row);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw self::nameTaken();
        }
        $this->repository->forget($tenant, $oldType);
        $this->repository->forget($tenant, $row->type);

        return ApiResponse::enabled() ? ApiResponse::success($row) : response()->json(['data' => $row]);
    }

    /** Delete a template (the built-in template applies again when it was active). */
    public function destroy(Request $request, int $template): Response
    {
        $row = $this->find($request, $template);
        $row->delete();
        $this->repository->forget($row->tenant_id, $row->type);

        return response()->noContent();
    }

    /** Preview a stored template with sample data (or `data` from the request): JSON {html} (default) or PDF. */
    #[BodyParameter('format', 'html (default, JSON {html}) or pdf (application/pdf; size, element, time and memory limits apply).', required: false, type: 'string', example: 'html')]
    #[BodyParameter('paper', 'a4, a5, thermal-58 or thermal-80 (default per type from config).', required: false, type: 'string')]
    #[BodyParameter('locale', 'id (default) or en.', required: false, type: 'string')]
    #[BodyParameter('data', 'Document data for the template type (default: built-in sample data). Validated and totals-verified.', required: false, type: 'object')]
    public function preview(Request $request, int $template, HtmlRenderer $html, PdfRenderer $pdf, BrandingResolver $brandings): Response|JsonResponse
    {
        $row = $this->find($request, $template);

        return $this->render($request, ['id' => $row->id, 'version' => $row->version, 'body' => $row->body, 'css' => $row->css], $row->type, $html, $pdf, $brandings);
    }

    /** Preview an unsaved template source (editor live preview). Same checks as saving. */
    #[BodyParameter('format', 'html (default, JSON {html}) or pdf (application/pdf; size, element, time and memory limits apply).', required: false, type: 'string', example: 'html')]
    #[BodyParameter('paper', 'a4, a5, thermal-58 or thermal-80 (default per type from config).', required: false, type: 'string')]
    #[BodyParameter('locale', 'id (default) or en.', required: false, type: 'string')]
    #[BodyParameter('data', 'Document data for the template type (default: built-in sample data). Validated and totals-verified.', required: false, type: 'object')]
    public function previewSource(Request $request, Sandbox $sandbox, Sanitizer $sanitizer, HtmlRenderer $html, PdfRenderer $pdf, BrandingResolver $brandings): Response|JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(TemplateRepository::TYPES)],
            'body' => ['required', 'string', 'max:'.(int) config('documents.templates.max_bytes', 65536)],
            'css' => ['nullable', 'string', 'max:'.(int) config('documents.templates.max_css_bytes', 16384)],
        ]);
        $this->assertSafe($data['body'], $data['css'] ?? null, $sandbox, $sanitizer);

        return $this->render($request, ['id' => null, 'body' => $data['body'], 'css' => $data['css'] ?? ''], $data['type'], $html, $pdf, $brandings);
    }

    /** @param array<string, mixed> $custom */
    private function render(Request $request, array $custom, string $type, HtmlRenderer $html, PdfRenderer $pdf, BrandingResolver $brandings): Response|JsonResponse
    {
        $opts = $request->validate([
            'format' => ['nullable', Rule::in(['html', 'pdf'])],
            'paper' => ['nullable', Rule::in(array_column(Paper::cases(), 'value'))],
            'locale' => ['nullable', Rule::in(['id', 'en'])],
            'data' => ['nullable', 'array'],
        ]);
        $tenant = $this->tenant($request);
        $paper = Paper::parse($opts['paper'] ?? (string) config("documents.paper.{$type}", 'a4'));
        $locale = $opts['locale'] ?? (string) config('documents.locale', 'id');
        /** @var class-string<DocumentData> $class */
        $class = Documents::TYPES[$type];

        try {
            $doc = $class::fromArray($opts['data'] ?? SampleData::for($type));
            TotalsVerifier::verify($doc);
            $out = $html->renderTenantTemplate($custom, $type, $doc, $brandings->resolve($tenant === '' ? null : $tenant), $paper, $locale);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        } catch (DocumentsException $e) {
            throw ValidationException::withMessages(['data' => $e->getMessage()]);
        }

        if (($opts['format'] ?? 'html') === 'html') {
            return ApiResponse::enabled() ? ApiResponse::success(['html' => $out]) : response()->json(['data' => ['html' => $out]]);
        }

        try {
            $bytes = $pdf->renderUntrusted($out, $paper, $type === 'receipt' && $paper === Paper::A5);
        } catch (TemplateException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        } catch (PdfWorkerUnavailable $e) {
            abort(503, $e->getMessage()); // in both response modes, not only with the envelope
        }

        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview.pdf"',
            'Content-Security-Policy' => 'sandbox',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(string $tenant, ?DocumentTemplate $row): array
    {
        $req = $row === null ? 'required' : 'sometimes';
        $type = $row === null || request()->has('type') ? $this->requestType() : $row->type;

        return [
            'type' => [$req, Rule::in(TemplateRepository::TYPES)],
            'name' => [$req, 'string', 'max:100', Rule::unique('document_templates', 'name')
                ->where('tenant_id', $tenant)->where('type', $type)->ignore($row?->id)],
            'body' => [$req, 'string', 'max:'.(int) config('documents.templates.max_bytes', 65536)],
            'css' => ['nullable', 'string', 'max:'.(int) config('documents.templates.max_css_bytes', 16384)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function requestType(): string
    {
        $type = request()->input('type');

        return is_string($type) ? $type : '';
    }

    /** Compile (grammar + limits) and run the save-time sanitizer checks; 422 with the reasons. */
    private function assertSafe(string $body, ?string $css, Sandbox $sandbox, Sanitizer $sanitizer): void
    {
        $errors = [];
        try {
            $sandbox->compile($body);
        } catch (DocumentsException $e) {
            $errors['body'][] = $e->getMessage();
        }
        foreach ($sanitizer->violations($body) as $v) {
            $errors['body'][] = $v;
        }
        foreach ($sanitizer->cssViolations((string) $css) as $v) {
            $errors['css'][] = $v;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** A concurrent create or rename won the unique (tenant, type, name) index: 422, not 500. */
    private static function nameTaken(): ValidationException
    {
        return ValidationException::withMessages(['name' => 'A template with this name already exists for this type.']);
    }

    /**
     * Serialize activations per (tenant, type): concurrent activations wait here, so the last one wins and the
     * others end inactive. (With no rows yet there is nothing to lock; active() then picks the newest.)
     */
    private function lockType(string $tenant, string $type): void
    {
        DocumentTemplate::query()->where('tenant_id', $tenant)->where('type', $type)->lockForUpdate()->pluck('id');
    }

    private function deactivateOthers(DocumentTemplate $active): void
    {
        DocumentTemplate::query()
            ->where('tenant_id', $active->tenant_id)->where('type', $active->type)
            ->whereKeyNot($active->id)->where('is_active', true)
            ->update(['is_active' => false]);
    }

    private function find(Request $request, int $id): DocumentTemplate
    {
        return DocumentTemplate::query()->where('tenant_id', $this->tenant($request))->findOrFail($id);
    }
}
