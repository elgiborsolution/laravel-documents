<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents;

use Composer\InstalledVersions;
use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Exceptions\DocumentsException;
use ElgiborSolution\Documents\Jobs\RenderDocumentJob;
use ElgiborSolution\Documents\Rendering\EscPos;
use ElgiborSolution\Documents\Rendering\HtmlRenderer;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Rendering\PdfRenderer;
use ElgiborSolution\Documents\Templates\TemplateRepository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * A validated document ready to render. Output is produced lazily and memoized per instance.
 */
class RenderedDocument
{
    private ?string $html = null;

    private ?string $pdf = null;

    public function __construct(
        public readonly string $template,
        public readonly DocumentData $data,
        public readonly Paper $paper,
        public readonly string $locale,
        public readonly ?string $tenant,
    ) {}

    public function html(): string
    {
        return $this->html ??= app(HtmlRenderer::class)->render(
            $this->template, $this->data, $this->branding()->resolve($this->tenant), $this->paper, $this->locale, $this->tenant,
        );
    }

    /**
     * PDF bytes. With documents.cache.pdf on, cached by sha256(package version + template version + data + branding
     * version + paper + locale). Clear the cache after editing published views.
     */
    public function pdf(): string
    {
        if ($this->pdf !== null) {
            return $this->pdf;
        }
        $pdf = app(PdfRenderer::class);
        $render = $this->activeTemplate() === null
            ? fn () => $pdf->render($this->html(), $this->paper, $this->landscape())
            : fn () => $pdf->renderUntrusted($this->html(), $this->paper, $this->landscape());
        if (! config('documents.cache.pdf')) {
            return $this->pdf = $render();
        }

        return $this->pdf = app(CacheFactory::class)->store(config('documents.cache.store'))
            ->remember('documents:pdf:'.$this->cacheKey(), (int) config('documents.cache.pdf_ttl', 86400), $render);
    }

    /** Raw ESC/POS bytes for a 58/80 mm printer (thermal paper only). */
    public function escpos(): string
    {
        if (! $this->paper->thermal()) {
            throw new DocumentsException('ESC/POS output needs thermal-58 or thermal-80 paper.');
        }

        return (new EscPos($this->paper->columns()))->document(
            $this->data, $this->branding()->resolve($this->tenant), $this->locale,
        );
    }

    public function stream(?string $name = null): Response
    {
        return $this->respond('inline', $name);
    }

    public function download(?string $name = null): Response
    {
        return $this->respond('attachment', $name);
    }

    /** Store the PDF on $model through laravel-attachments (private disk, signed URLs). Returns the attachment. */
    public function store(Model $model, string $collection = 'documents', ?string $name = null): mixed
    {
        $store = app(AttachmentStore::class);
        if (! $store->available()) {
            throw new Exceptions\AttachmentsNotInstalled;
        }
        $stream = fopen('php://temp', 'w+b') ?: throw new DocumentsException('Cannot open a temp stream.');
        fwrite($stream, $this->pdf());
        rewind($stream);
        try {
            return $store->store($model, $collection, $stream, $this->filename($name));
        } finally {
            fclose($stream);
        }
    }

    /**
     * Render and store in a queued job (keeps PDF generation off the request). Fires DocumentStored or
     * DocumentFailed with the returned id.
     */
    public function queue(Model $model, string $collection = 'documents', ?string $name = null): PendingDocument
    {
        if (! app(AttachmentStore::class)->available()) {
            throw new Exceptions\AttachmentsNotInstalled;
        }
        $pending = new PendingDocument((string) Str::ulid());
        RenderDocumentJob::dispatch($pending->id, $this->template, $this->data, $this->paper->value, $this->locale, $this->tenant, $model, $collection, $this->filename($name))
            ->onConnection(config('documents.queue.connection'))
            ->onQueue(config('documents.queue.queue'));

        return $pending;
    }

    /** Safe download name: "INV-2026-12-0001.pdf" from the document number. */
    public function filename(?string $name = null): string
    {
        $base = $name ?? $this->data->number;
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii($base)) ?? 'document';
        $base = trim($base, '-.') ?: 'document';

        return Str::of($base)->limit(100, '')->finish('.pdf')->toString();
    }

    public function landscape(): bool
    {
        return $this->template === 'receipt' && $this->paper === Paper::A5;
    }

    /**
     * Whether this document is big enough that it should be rendered with ->queue() rather than in a request
     * (more lines than documents.queue.above_lines; null disables the hint).
     */
    public function shouldQueue(): bool
    {
        $limit = config('documents.queue.above_lines', 100);

        return $limit !== null && count($this->data->lines) > (int) $limit;
    }

    /** @return array<string, mixed>|null the tenant's active sandboxed template, when templates are enabled */
    private function activeTemplate(): ?array
    {
        return config('documents.templates.enabled') ? app(TemplateRepository::class)->active($this->tenant, $this->template) : null;
    }

    private function cacheKey(): string
    {
        $active = $this->activeTemplate();

        $package = 'elgibor-solution/laravel-documents';
        $views = InstalledVersions::isInstalled($package)
            ? (InstalledVersions::getReference($package) ?? InstalledVersions::getPrettyVersion($package) ?? '')
            : '';

        return hash('sha256', implode('|', [
            'v2', $views, $this->template, $active ? $active['id'].':'.$active['version'] : 'blade', $this->paper->value, $this->locale,
            $this->branding()->resolve($this->tenant)->version, (string) $this->tenant,
            json_encode($this->data->toArray(), JSON_THROW_ON_ERROR),
        ]));
    }

    private function respond(string $disposition, ?string $name): Response
    {
        return new Response($this->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$this->filename($name).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function branding(): BrandingResolver
    {
        return app(BrandingResolver::class);
    }
}
