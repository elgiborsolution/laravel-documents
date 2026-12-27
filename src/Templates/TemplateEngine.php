<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Templates;

use Illuminate\Contracts\Cache\Factory as CacheFactory;

/**
 * Renders tenant templates: compile (cached by template id + version) -> interpret -> sanitize.
 */
final class TemplateEngine
{
    /** @var array<string, array<int, mixed>> */
    private array $compiled = [];

    public function __construct(
        private readonly Sandbox $sandbox,
        private readonly Sanitizer $sanitizer,
        private readonly CacheFactory $cache,
    ) {}

    /**
     * Render a source that is not stored (tests, unsaved preview).
     *
     * @param  array<string, mixed>  $context
     */
    public function renderSource(string $body, string $css, array $context, string $locale = 'id', string $currency = 'IDR'): string
    {
        return $this->output($this->sandbox->compile($body), $css, $context, $locale, $currency);
    }

    /**
     * Render a stored template; the AST is compiled once per (key, version) and cached.
     *
     * @param  array<string, mixed>  $context
     */
    public function renderCached(string $key, int $version, string $body, string $css, array $context, string $locale = 'id', string $currency = 'IDR'): string
    {
        $cacheKey = "documents:template:{$key}:v{$version}";
        if (count($this->compiled) > 256) {
            $this->compiled = []; // bounded in long-running workers; the cache store still has every version
        }
        $ast = $this->compiled[$cacheKey] ??= $this->cache->store(config('documents.cache.store'))
            ->rememberForever($cacheKey, fn () => $this->sandbox->compile($body));

        return $this->output($ast, $css, $context, $locale, $currency);
    }

    /**
     * @param  array<int, mixed>  $ast
     * @param  array<string, mixed>  $context
     */
    private function output(array $ast, string $css, array $context, string $locale, string $currency): string
    {
        $html = $this->sanitizer->clean($this->sandbox->render($ast, $context, $locale, $currency));
        $css = $this->sanitizer->cleanCss($css);

        return ($css !== '' ? '<style>'.$css.'</style>' : '').$html;
    }
}
