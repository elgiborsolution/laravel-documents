<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Templates;

use ElgiborSolution\Documents\Exceptions\TemplateException;
use ElgiborSolution\Documents\Support\Dates;
use ElgiborSolution\Documents\Support\Money;
use ElgiborSolution\Documents\Support\Terbilang;
use Throwable;

/**
 * The tenant template language. It is parsed into a small AST and interpreted: there is no eval, no PHP,
 * no Blade and no function or method call. The whole grammar:
 *
 *   {{ path.to.value }}             HTML-escaped value (arrays only; objects render as '')
 *   {{ path | money | upper }}      formatters: money, date, terbilang, upper
 *   {{#each lines as line}}…{{/each}}   loop over a list; `loop.index`, `loop.first`, `loop.last` inside
 *   {{#if path}}…{{else}}…{{/if}}   also {{#if not path}}; "0", "0.00", '' and [] are false
 *
 * Anything else between {{ }} is a syntax error. Text outside tags is copied as is and sanitized afterwards.
 *
 * @phpstan-type Node array{0: string, 1?: mixed, 2?: mixed, 3?: mixed, 4?: mixed}
 */
final class Sandbox
{
    public const FORMATTERS = ['money', 'date', 'terbilang', 'upper'];

    private const PATH = '[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)*';

    private const NAME = '[A-Za-z_][A-Za-z0-9_]*';

    private int $iterations = 0;

    private int $bytes = 0;

    private float $deadline = 0.0;

    private string $locale = 'id';

    private string $currency = 'IDR';

    /**
     * @return array<int, mixed>
     */
    public function compile(string $source): array
    {
        $max = (int) config('documents.templates.max_bytes', 65536);
        if (strlen($source) > $max) {
            throw TemplateException::limit("template is larger than {$max} bytes");
        }
        $maxDepth = (int) config('documents.templates.max_depth', 8);

        $parts = preg_split('/(\{\{.*?\}\})/s', $source, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $root = [];
        /** @var array<int, array{type: string, node: array<int, mixed>, else: bool}> $stack */
        $stack = [];
        $current = &$root;

        foreach ($parts as $part) {
            if (! str_starts_with($part, '{{') || ! str_ends_with($part, '}}') || strlen($part) < 4) {
                if (str_contains($part, '{{')) {
                    throw TemplateException::syntax('unterminated {{ tag');
                }
                $current[] = ['t', $part];

                continue;
            }
            $tag = trim(substr($part, 2, -2));

            if (preg_match('/^#each\s+('.self::PATH.')\s+as\s+('.self::NAME.')$/', $tag, $m)) {
                $node = ['each', explode('.', $m[1]), $m[2], []];
            } elseif (preg_match('/^#if\s+(not\s+)?('.self::PATH.')$/', $tag, $m)) {
                $node = ['if', explode('.', $m[2]), $m[1] !== '', [], []];
            } elseif ($tag === 'else') {
                $top = end($stack);
                if ($top === false || $top['type'] !== 'if' || $top['else']) {
                    throw TemplateException::syntax('{{else}} outside an {{#if}} block');
                }
                $top['else'] = true;
                $stack[count($stack) - 1] = $top;
                $current = &$this->branch($stack, $root);

                continue;
            } elseif (preg_match('/^\/(each|if)$/', $tag, $m)) {
                $top = array_pop($stack);
                if ($top === null || $top['type'] !== $m[1]) {
                    throw TemplateException::syntax("unexpected {{/{$m[1]}}}");
                }
                $current = &$this->branch($stack, $root);
                $current[] = $top['node'];

                continue;
            } elseif (preg_match('/^('.self::PATH.')((?:\s*\|\s*'.self::NAME.')*)$/', $tag, $m)) {
                $filters = array_values(array_filter(array_map('trim', explode('|', $m[2]))));
                foreach ($filters as $filter) {
                    if (! in_array($filter, self::FORMATTERS, true)) {
                        throw TemplateException::syntax("unknown formatter [{$filter}]");
                    }
                }
                $current[] = ['v', explode('.', $m[1]), $filters];

                continue;
            } else {
                throw TemplateException::syntax('unsupported expression {{ '.mb_substr($tag, 0, 40).' }}');
            }

            // Opening block: push it and descend into its body.
            if (count($stack) >= $maxDepth) {
                throw TemplateException::limit("blocks nested deeper than {$maxDepth}");
            }
            $stack[] = ['type' => $node[0], 'node' => $node, 'else' => false];
            $current = &$this->branch($stack, $root);
        }

        if ($stack !== []) {
            throw TemplateException::syntax('unclosed {{#'.end($stack)['type'].'}} block');
        }

        return $root;
    }

    /**
     * @param  array<int, mixed>  $ast
     * @param  array<string, mixed>  $context
     */
    public function render(array $ast, array $context, string $locale = 'id', string $currency = 'IDR'): string
    {
        $this->iterations = 0;
        $this->bytes = 0;
        $this->locale = $locale;
        $this->currency = $currency;
        $this->deadline = hrtime(true) + (int) config('documents.templates.max_render_ms', 250) * 1_000_000;

        return $this->nodes($ast, [$context]);
    }

    /**
     * Reference to the node list new nodes go into: the innermost open block's body (or else-branch).
     *
     * @param  array<int, array{type: string, node: array<int, mixed>, else: bool}>  $stack
     * @param  array<int, mixed>  $root
     * @return array<int, mixed>
     */
    private function &branch(array &$stack, array &$root): array
    {
        if ($stack === []) {
            return $root;
        }
        $key = array_key_last($stack);
        $index = $stack[$key]['type'] === 'each' ? 3 : ($stack[$key]['else'] ? 4 : 3);

        return $stack[$key]['node'][$index];
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  list<array<string, mixed>>  $scopes
     */
    private function nodes(array $nodes, array $scopes): string
    {
        $out = '';
        foreach ($nodes as $node) {
            $chunk = match ($node[0]) {
                't' => $node[1],
                'v' => $this->value($node[1], $node[2], $scopes),
                'if' => $this->truthy($this->lookup($node[1], $scopes)) !== $node[2]
                    ? $this->nodes($node[3], $scopes)
                    : $this->nodes($node[4], $scopes),
                'each' => $this->each($node, $scopes),
                default => '',
            };
            if ($node[0] === 't' || $node[0] === 'v') {
                $this->bytes += strlen($chunk);
                $max = (int) config('documents.templates.max_output_bytes', 2097152);
                if ($this->bytes > $max) {
                    throw TemplateException::limit("output larger than {$max} bytes");
                }
            }
            $out .= $chunk;
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $node
     * @param  list<array<string, mixed>>  $scopes
     */
    private function each(array $node, array $scopes): string
    {
        $items = $this->lookup($node[1], $scopes);
        if (! is_array($items) || ! array_is_list($items)) {
            return '';
        }
        $max = (int) config('documents.templates.max_iterations', 10000);
        $last = count($items) - 1;
        $out = '';
        foreach ($items as $i => $item) {
            if (++$this->iterations > $max) {
                throw TemplateException::limit("more than {$max} loop iterations");
            }
            if (hrtime(true) > $this->deadline) {
                throw TemplateException::limit('render took too long');
            }
            $scope = [$node[2] => $item, 'loop' => ['index' => $i + 1, 'first' => $i === 0, 'last' => $i === $last]];
            $out .= $this->nodes($node[3], [...$scopes, $scope]);
        }

        return $out;
    }

    /**
     * @param  list<string>  $path
     * @param  list<array<string, mixed>>  $scopes
     */
    private function lookup(array $path, array $scopes): mixed
    {
        $first = (string) array_shift($path);
        $value = null;
        $found = false;
        for ($i = count($scopes) - 1; $i >= 0; $i--) {
            if (array_key_exists($first, $scopes[$i])) {
                $value = $scopes[$i][$first];
                $found = true;
                break;
            }
        }
        if (! $found) {
            return null;
        }
        foreach ($path as $segment) {
            // Arrays only: objects are never traversed, so no property, magic or method can run.
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * @param  list<string>  $path
     * @param  list<string>  $filters
     * @param  list<array<string, mixed>>  $scopes
     */
    private function value(array $path, array $filters, array $scopes): string
    {
        $value = $this->lookup($path, $scopes);
        $string = match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            is_float($value) => (string) $value, // money-lint: ignore display of a non-money scalar
            default => '',
        };
        foreach ($filters as $filter) {
            $string = $this->format($filter, $string);
        }

        return htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private function format(string $filter, string $value): string
    {
        if ($value === '') {
            return '';
        }
        try {
            return match ($filter) {
                'money' => Money::isDecimal($value) ? Money::format($value, $this->currency, $this->locale) : $value,
                'date' => Dates::format($value, $this->locale),
                'terbilang' => Money::isDecimal($value) ? Terbilang::make($value, $this->currency === 'IDR', $this->locale) : $value,
                'upper' => mb_strtoupper($value, 'UTF-8'),
                default => $value,
            };
        } catch (Throwable) {
            return $value;
        }
    }

    private function truthy(mixed $value): bool
    {
        if (is_string($value) && Money::isDecimal($value)) {
            return ! Money::isZero($value);
        }

        return match (true) {
            is_array($value) => $value !== [],
            is_string($value) => $value !== '',
            is_bool($value), is_int($value) => (bool) $value,
            default => false,
        };
    }
}
