<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Rendering;

use ElgiborSolution\Documents\Branding\Branding;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Support\Qr;
use ElgiborSolution\Documents\Templates\TemplateEngine;
use ElgiborSolution\Documents\Templates\TemplateRepository;
use Illuminate\Contracts\View\Factory as ViewFactory;

/**
 * Picks the template (the tenant's active sandboxed template when enabled, else the Blade view
 * `documents::<template>`, which apps may publish and edit) and renders HTML.
 */
final class HtmlRenderer
{
    public function __construct(
        private readonly ViewFactory $views,
        private readonly TemplateRepository $templates,
        private readonly TemplateEngine $engine,
    ) {}

    public function render(string $template, DocumentData $doc, Branding $brand, Paper $paper, string $locale, ?string $tenant): string
    {
        $custom = config('documents.templates.enabled') ? $this->templates->active($tenant, $template) : null;
        if ($custom === null) {
            return $this->view('documents::'.$template, ['v' => new View($doc, $brand, $paper, $locale, $template)]);
        }

        return $this->renderTenantTemplate($custom, $template, $doc, $brand, $paper, $locale);
    }

    /**
     * Render a specific sandboxed template (stored: id + version; unsaved preview: id null).
     *
     * @param  array<string, mixed>  $custom  id, version, body, css
     */
    public function renderTenantTemplate(array $custom, string $template, DocumentData $doc, Branding $brand, Paper $paper, string $locale): string
    {
        $v = new View($doc, $brand, $paper, $locale, $template);
        $body = ($custom['id'] ?? null) === null
            ? $this->engine->renderSource((string) $custom['body'], (string) ($custom['css'] ?? ''), self::context($v), $locale, $doc->currency)
            : $this->engine->renderCached(
                (string) $custom['id'], (int) $custom['version'], (string) $custom['body'], (string) ($custom['css'] ?? ''),
                self::context($v), $locale, $doc->currency,
            );

        return $this->view('documents::tenant', ['v' => $v, 'body' => $body]);
    }

    /** @param array<string, mixed> $data */
    private function view(string $name, array $data): string
    {
        /** @phpstan-ignore argument.type (package views are registered under the documents:: namespace) */
        return $this->views->make($name, $data)->render();
    }

    /**
     * What a sandboxed template sees: the document fields at the root, plus `branding`, `labels`, `title`
     * and `qris` (QR as a PNG data URI). Plain arrays and strings only.
     *
     * @return array<string, mixed>
     */
    public static function context(View $v): array
    {
        $labels = trans('documents::labels', [], $v->locale);

        return $v->doc->toArray() + [
            'branding' => $v->brand->toArray(),
            'labels' => is_array($labels) ? $labels : [],
            'title' => $v->t($v->template),
            'qris' => $v->doc->payment?->qris ? Qr::pngDataUri($v->doc->payment->qris) : null,
        ];
    }
}
