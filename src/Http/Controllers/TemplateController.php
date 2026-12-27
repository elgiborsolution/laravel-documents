<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Http\Controllers;

use Dedoc\Scramble\Attributes\BodyParameter;
use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Exceptions\DocumentsException;
use ElgiborSolution\Documents\Models\DocumentTemplate;
use ElgiborSolution\Documents\Rendering\HtmlRenderer;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Rendering\PdfRenderer;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Support\TotalsVerifier;
use ElgiborSolution\Documents\Templates\Sandbox;
use ElgiborSolution\Documents\Templates\Sanitizer;
use ElgiborSolution\Documents\Templates\TemplateRepository;
use ElgiborSolution\Support\Http\ApiResponse;
use ElgiborSolution\Support\Tenancy\TenantResolver;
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

        $template = DB::transaction(function () use ($tenant, $data) {
            $template = new DocumentTemplate($data);
            $template->tenant_id = $tenant;
            $template->version = 1;
            $template->save();
            if ($template->is_active) {
                $this->deactivateOthers($template);
            }

            return $template;
        });
        $this->repository->forget($tenant, $template->type);

        return ApiResponse::enabled() ? ApiResponse::created($template) : response()->json(['data' => $template], 201);
    }

    /** Show one template with its body. */
    public function show(Request $request, int $template): JsonResponse
    {
        $row = $this->find($request, $template);

        return ApiResponse::enabled() ? ApiResponse::success($row) : response()->json(['data' => $row]);
    }

    /** Update a template; a new body or CSS bumps its version (and the compiled-template cache key). */
    public function update(Request $request, int $template, Sandbox $sandbox, Sanitizer $sanitizer): JsonResponse
    {
        $tenant = $this->tenant($request);
        $row = $this->find($request, $template);
        $data = $request->validate($this->rules($tenant, $row));
        $this->assertSafe($data['body'] ?? $row->body, array_key_exists('css', $data) ? $data['css'] : $row->css, $sandbox, $sanitizer);
        $oldType = $row->type;

        DB::transaction(function () use ($row, $data) {
            $row->fill($data);
            if ($row->isDirty(['body', 'css'])) {
                $row->version++;
            }
            $row->save();
            if ($row->is_active) {
                $this->deactivateOthers($row);
            }
        });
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

    /** Preview a stored template with sample data (or `data` from the request): PDF, or JSON {html}. */
    #[BodyParameter('format', 'pdf (default, application/pdf) or html (JSON {html}).', required: false, type: 'string', example: 'pdf')]
    #[BodyParameter('paper', 'a4, a5, thermal-58 or thermal-80 (default per type from config).', required: false, type: 'string')]
    #[BodyParameter('locale', 'id (default) or en.', required: false, type: 'string')]
    #[BodyParameter('data', 'Document data for the template type (default: built-in sample data). Validated and totals-verified.', required: false, type: 'object')]
    public function preview(Request $request, int $template, HtmlRenderer $html, PdfRenderer $pdf, BrandingResolver $brandings): Response|JsonResponse
    {
        $row = $this->find($request, $template);

        return $this->render($request, ['id' => $row->id, 'version' => $row->version, 'body' => $row->body, 'css' => $row->css], $row->type, $html, $pdf, $brandings);
    }

    /** Preview an unsaved template source (editor live preview). Same checks as saving. */
    #[BodyParameter('format', 'pdf (default, application/pdf) or html (JSON {html}).', required: false, type: 'string', example: 'pdf')]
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

        if (($opts['format'] ?? 'pdf') === 'html') {
            return ApiResponse::enabled() ? ApiResponse::success(['html' => $out]) : response()->json(['data' => ['html' => $out]]);
        }

        return new Response($pdf->render($out, $paper, $type === 'receipt' && $paper === Paper::A5), 200, [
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
        $type = $row === null ? $this->requestType() : $row->type;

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

    private function tenant(Request $request): string
    {
        return (string) $this->tenants->current($request);
    }
}
