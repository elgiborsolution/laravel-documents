<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Templates;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Allow-list sanitizer for tenant template output (symfony/html-sanitizer) plus a CSS filter.
 * Only layout and text elements survive; images must be PNG/JPEG/GIF data URIs; links only https/mailto/tel;
 * no scripts, event handlers, <style>/<link>, forms, frames or remote resources of any kind.
 * violations() is the save-time check that rejects such templates with a readable reason.
 */
final class Sanitizer
{
    private const ELEMENTS = ['a', 'b', 'blockquote', 'br', 'caption', 'code', 'col', 'colgroup', 'div', 'em', 'footer',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img', 'li', 'ol', 'p', 'pre', 's', 'section', 'small',
        'span', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul'];

    private const ATTRIBUTES = ['align', 'alt', 'border', 'cellpadding', 'cellspacing', 'class', 'colspan', 'height',
        'rowspan', 'style', 'title', 'valign', 'width'];

    private const FORBIDDEN_ELEMENTS = 'script|style|link|iframe|frame|frameset|object|embed|applet|meta|base|form|input|'
        .'button|textarea|select|option|svg|math|template|noscript|audio|video|source|track|portal|xml';

    public const DATA_IMAGE = '/^data:image\/(png|jpe?g|gif);base64,[A-Za-z0-9+\/=\s]+$/i';

    private ?HtmlSanitizer $sanitizer = null;

    public function clean(string $html): string
    {
        return $this->sanitizer()->sanitize($html);
    }

    /**
     * Save-time check of a template source. Placeholders ({{ … }}) are allowed in attribute values other than
     * style: their rendered values are escaped and pass clean() again at render time.
     *
     * @return list<string>
     */
    public function violations(string $source): array
    {
        $found = [];
        $decoded = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (str_contains($source, '<?')) {
            $found[] = 'PHP or XML processing instructions are not allowed.';
        }
        if (preg_match_all('/<\s*\/?\s*('.self::FORBIDDEN_ELEMENTS.')\b/i', $source, $m)) {
            $found[] = 'Element not allowed: <'.strtolower($m[1][0]).'>.';
        }
        if (preg_match('/[\s"\'\/]on[a-z]+\s*=/i', $source)) {
            $found[] = 'Event handler attributes (on…) are not allowed.';
        }
        if (preg_match('/(java|vb|live)script\s*:/i', preg_replace('/[\x00-\x20]+/', '', $decoded) ?? '')) {
            $found[] = 'Script URLs are not allowed.';
        }
        preg_match_all('/\b(src|href|action|formaction|background|poster|data|xlink:href|srcset)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $source, $attrs, PREG_SET_ORDER);
        foreach ($attrs as $attr) {
            $name = strtolower($attr[1]);
            $value = trim(html_entity_decode(($attr[3] ?? '').($attr[4] ?? '').($attr[5] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('/^\{\{.*\}\}$/s', $value)) {
                continue;
            }
            $ok = match ($name) {
                'src' => preg_match(self::DATA_IMAGE, $value) === 1,
                'href' => preg_match('/^(https:\/\/|mailto:|tel:|#)/i', $value) === 1,
                default => false,
            };
            if (! $ok) {
                $found[] = "Attribute {$name}=\"".mb_substr($value, 0, 40).'" is not allowed (images must be PNG/JPEG data URIs, links https).';
            }
        }
        if (preg_match_all('/\bstyle\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $source, $styles, PREG_SET_ORDER)) {
            foreach ($styles as $style) {
                $css = html_entity_decode(($style[2] ?? '').($style[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (str_contains($css, '{{')) {
                    // A value could add declarations (";position:fixed"); use classes with {{#if}} instead.
                    $found[] = 'Placeholders are not allowed inside style attributes.';
                }
                foreach ($this->cssViolations($css) as $v) {
                    $found[] = "Inline style: {$v}";
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @return list<string>
     */
    public function cssViolations(string $css): array
    {
        $max = (int) config('documents.templates.max_css_bytes', 16384);
        if (strlen($css) > $max) {
            return ["CSS is larger than {$max} bytes."];
        }
        $n = self::normalizeCss($css);
        $found = [];
        if (str_contains($n, '<')) {
            $found[] = 'HTML inside CSS is not allowed.';
        }
        if (str_contains($n, '@import') || str_contains($n, '@charset') || str_contains($n, '@namespace')) {
            $found[] = '@import is not allowed.';
        }
        if (preg_match('/expression\s*\(|behavior\s*:|-moz-binding|javascript:|vbscript:/', $n)) {
            $found[] = 'Scripted CSS is not allowed.';
        }
        if (preg_match('/image-set\s*\(|image\s*\(|element\s*\(|cross-fade\s*\(/', $n)) {
            $found[] = 'image-set(), image() and similar resource functions are not allowed.';
        }
        if (preg_match_all('/url\s*\(\s*([\'"]?)([^)\'"]*)/', $n, $urls, PREG_SET_ORDER)) {
            foreach ($urls as $url) {
                if (preg_match('/^data:image\/(png|jpe?g|gif);base64,/', trim($url[2])) !== 1) {
                    $found[] = 'url() may only hold PNG/JPEG data URIs.';
                    break;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /** The CSS, or '' when it has any violation (never partially trusted). */
    public function cleanCss(string $css): string
    {
        return $this->cssViolations($css) === [] ? $css : '';
    }

    /** Lowercase, comments removed, CSS escapes decoded: what a CSS parser would see. */
    private static function normalizeCss(string $css): string
    {
        $css = preg_replace('#/\*.*?(\*/|$)#s', '', $css) ?? '';
        $css = preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})\s?/', fn (array $m) => mb_chr((int) hexdec($m[1])) ?: '', $css) ?? '';
        $css = preg_replace('/\\\\(.)/s', '$1', $css) ?? '';

        return strtolower($css);
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['https', 'mailto', 'tel'])
            ->allowMediaSchemes(['data'])
            ->allowRelativeLinks(false)
            ->allowRelativeMedias(false)
            ->withMaxInputLength((int) config('documents.templates.max_output_bytes', 2097152))
            ->withAttributeSanitizer(new class($this) implements AttributeSanitizerInterface
            {
                public function __construct(private Sanitizer $owner) {}

                public function getSupportedElements(): ?array
                {
                    return null;
                }

                /** @return list<string> */
                public function getSupportedAttributes(): array
                {
                    return ['src', 'style'];
                }

                public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
                {
                    if ($attribute === 'src') {
                        return preg_match(Sanitizer::DATA_IMAGE, $value) === 1 ? $value : null;
                    }

                    return $this->owner->cssViolations($value) === [] ? $value : null;
                }
            });
        foreach (['script', 'style', 'template', 'noscript', 'svg', 'math', 'iframe', 'object'] as $drop) {
            $config = $config->dropElement($drop);
        }
        foreach (self::ELEMENTS as $element) {
            $attributes = self::ATTRIBUTES;
            if ($element === 'img') {
                $attributes[] = 'src';
            }
            if ($element === 'a') {
                $attributes[] = 'href';
            }
            $config = $config->allowElement($element, $attributes);
        }

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}
