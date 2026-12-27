<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Unit;

use ElgiborSolution\Documents\Exceptions\TemplateException;
use ElgiborSolution\Documents\Templates\Sandbox;
use ElgiborSolution\Documents\Templates\Sanitizer;
use ElgiborSolution\Documents\Templates\TemplateEngine;
use ElgiborSolution\Documents\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The tenant template language must never execute PHP or Blade, never reach objects or functions,
 * and its output must never carry scripts, event handlers or remote resources.
 */
final class SandboxSecurityTest extends TestCase
{
    private function render(string $body, array $context = [], string $css = ''): string
    {
        return app(TemplateEngine::class)->renderSource($body, $css, $context);
    }

    public function test_values_are_html_escaped_in_text_and_attributes(): void
    {
        $html = $this->render('<p title="{{ name }}">{{ name }}</p>', ['name' => '"><script>alert(1)</script><b onclick="x">']);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<b', $html);
        $this->assertStringNotContainsString(' onclick=', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_php_tags_in_the_template_are_never_executed(): void
    {
        $marker = sys_get_temp_dir().'/documents-sandbox-'.bin2hex(random_bytes(4));
        $html = $this->render('<p>a<?php file_put_contents("'.$marker.'", "x"); ?>b<?= 7*7 ?></p>');

        $this->assertFileDoesNotExist($marker);
        $this->assertStringNotContainsString('49', str_replace($marker, '', $html)); // the random marker may hold "49"
        $this->assertStringNotContainsString('<?', $html);
    }

    public function test_blade_syntax_is_inert_text(): void
    {
        $marker = sys_get_temp_dir().'/documents-blade-'.bin2hex(random_bytes(4));
        $html = $this->render("<p>@php file_put_contents('{$marker}', 'x') @endphp {!! 7*7 !!} @include('x')</p>");

        $this->assertFileDoesNotExist($marker);
        $this->assertStringNotContainsString('49', str_replace($marker, '', html_entity_decode($html)));
        $this->assertStringContainsString('@php', html_entity_decode($html));
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenExpressions(): iterable
    {
        yield 'function call' => ['{{ phpinfo() }}'];
        yield 'method call' => ['{{ doc.total() }}'];
        yield 'static call' => ['{{ App::make }}'];
        yield 'variable variable' => ['{{ $name }}'];
        yield 'triple mustache' => ['{{{ name }}}'];
        yield 'unknown formatter' => ['{{ name | system }}'];
        yield 'formatter with call' => ['{{ name | upper(1) }}'];
        yield 'arithmetic' => ['{{ 7*7 }}'];
        yield 'string literal' => ['{{ "x" }}'];
        yield 'unclosed each' => ['{{#each lines as line}}x'];
        yield 'unclosed if' => ['{{#if a}}x'];
        yield 'stray close' => ['x{{/if}}'];
        yield 'else outside if' => ['{{else}}'];
        yield 'bad each alias' => ['{{#each lines as $x}}{{/each}}'];
        yield 'unknown block' => ['{{#with a}}{{/with}}'];
        yield 'unterminated tag' => ['{{ name '];
    }

    #[DataProvider('forbiddenExpressions')]
    public function test_anything_but_the_grammar_is_rejected(string $source): void
    {
        $this->expectException(TemplateException::class);
        app(Sandbox::class)->compile($source);
    }

    public function test_objects_in_the_context_are_never_called(): void
    {
        $spy = new class
        {
            public bool $called = false;

            public string $name = 'public-prop';

            public function secret(): string
            {
                $this->called = true;

                return 'SECRET';
            }

            public function __get(string $k): string
            {
                $this->called = true;

                return 'MAGIC';
            }

            public function __toString(): string
            {
                $this->called = true;

                return 'TOSTRING';
            }
        };

        $html = $this->render('[{{ obj }}][{{ obj.secret }}][{{ obj.name }}][{{ obj.anything }}]', ['obj' => $spy]);

        $this->assertFalse($spy->called);
        $this->assertSame('[][][][]', strip_tags($html));
    }

    public function test_values_that_look_like_template_syntax_are_not_re_evaluated(): void
    {
        $html = $this->render('<p>{{ note }}</p>', ['note' => '{{ secret }}', 'secret' => 'LEAK']);

        $this->assertStringNotContainsString('LEAK', $html);
        $this->assertStringContainsString('{{ secret }}', html_entity_decode($html));
    }

    /** @return iterable<string, array{string, string}> */
    public static function dangerousMarkup(): iterable
    {
        yield 'script' => ['<p>a</p><script>alert(1)</script>', '<script'];
        yield 'event handler' => ['<img src="data:image/png;base64,iVBORw0KGgo=" onerror="alert(1)">', 'onerror'];
        yield 'svg onload' => ['<svg onload="alert(1)"><circle r="1"/></svg>', 'onload'];
        yield 'javascript link' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'];
        yield 'link stylesheet' => ['<link rel="stylesheet" href="https://evil.example/x.css">', 'evil.example'];
        yield 'style import' => ['<style>@import url(https://evil.example/x.css);</style>', 'evil.example'];
        yield 'remote image' => ['<img src="https://evil.example/pixel.png">', 'evil.example'];
        yield 'protocol-relative image' => ['<img src="//evil.example/pixel.png">', 'evil.example'];
        yield 'file image' => ['<img src="file:///etc/passwd">', '/etc/passwd'];
        yield 'local path image' => ['<img src="/etc/passwd">', '/etc/passwd'];
        yield 'svg data image' => ['<img src="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=">', 'svg+xml'];
        yield 'html data image' => ['<img src="data:text/html;base64,PHNjcmlwdD4=">', 'text/html'];
        yield 'inline style url' => ['<div style="background:url(https://evil.example/x.png)">x</div>', 'evil.example'];
        yield 'inline style expression' => ['<div style="width:expression(alert(1))">x</div>', 'expression'];
        yield 'iframe' => ['<iframe src="https://evil.example"></iframe>', 'evil.example'];
        yield 'object' => ['<object data="https://evil.example/x.swf"></object>', 'evil.example'];
        yield 'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example">', 'evil.example'];
        yield 'base href' => ['<base href="https://evil.example/">', 'evil.example'];
        yield 'form action' => ['<form action="https://evil.example"><input name="a"></form>', 'evil.example'];
    }

    #[DataProvider('dangerousMarkup')]
    public function test_the_sanitizer_strips_dangerous_markup(string $markup, string $needle): void
    {
        $html = $this->render($markup);

        $this->assertStringNotContainsString($needle, $html);
    }

    #[DataProvider('dangerousMarkup')]
    public function test_saving_a_template_with_dangerous_markup_is_rejected(string $markup, string $needle): void
    {
        $this->assertNotSame([], app(Sanitizer::class)->violations($markup), "not flagged: {$markup}");
    }

    public function test_safe_markup_and_png_data_images_survive(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $source = '<table class="items" style="width:100%; color:#333"><tr><td colspan="2"><strong>{{ name }}</strong></td></tr></table><img src="'.$png.'" alt="logo" width="80">';

        $this->assertSame([], app(Sanitizer::class)->violations($source));
        $html = $this->render($source, ['name' => 'PT Maju']);

        $this->assertStringContainsString('<table class="items" style="width:100%; color:#333">', $html);
        $this->assertStringContainsString('colspan="2"', $html);
        $this->assertStringContainsString($png, html_entity_decode($html));
        $this->assertStringContainsString('<strong>PT Maju</strong>', $html);
    }

    public function test_a_context_data_uri_can_feed_an_image_but_a_remote_url_cannot(): void
    {
        $html = $this->render('<img src="{{ logo }}">', ['logo' => 'https://evil.example/x.png']);

        $this->assertStringNotContainsString('evil.example', $html);
    }

    /** @return iterable<string, array{string}> */
    public static function dangerousCss(): iterable
    {
        yield 'import' => ['@import url(https://evil.example/x.css);'];
        yield 'import string' => ['@import "x.css";'];
        yield 'remote url' => ['body { background: url(https://evil.example/x.png); }'];
        yield 'escaped url' => ['body { background: u\72l(https://evil.example/x.png); }'];
        yield 'font-face remote' => ['@font-face { font-family: x; src: url(//evil.example/f.ttf); }'];
        yield 'expression' => ['td { width: expression(alert(1)); }'];
        yield 'closing style tag' => ['</style><script>alert(1)</script>'];
        yield 'behavior' => ['td { behavior: url(x.htc); }'];
        yield 'comment smuggling' => ['body { background: url/**/(https://evil.example/x.png); }'];
    }

    #[DataProvider('dangerousCss')]
    public function test_dangerous_css_is_rejected_and_never_rendered(string $css): void
    {
        $this->assertNotSame([], app(Sanitizer::class)->cssViolations($css));
        $html = $this->render('<p>x</p>', [], $css);
        $this->assertStringNotContainsString('evil.example', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('expression(', $html);
    }

    public function test_source_size_limit(): void
    {
        config(['documents.templates.max_bytes' => 100]);
        $this->expectException(TemplateException::class);
        app(Sandbox::class)->compile(str_repeat('a', 101));
    }

    public function test_nesting_depth_limit(): void
    {
        config(['documents.templates.max_depth' => 3]);
        $this->expectException(TemplateException::class);
        app(Sandbox::class)->compile(str_repeat('{{#if a}}', 4).str_repeat('{{/if}}', 4));
    }

    public function test_iteration_limit_stops_runaway_loops(): void
    {
        config(['documents.templates.max_iterations' => 1000]);
        $rows = array_fill(0, 50, 1);
        $this->expectException(TemplateException::class);
        // 50 x 50 nested = 2500 iterations
        $this->render('{{#each a as x}}{{#each a as y}}.{{/each}}{{/each}}', ['a' => $rows]);
    }

    public function test_output_size_limit(): void
    {
        config(['documents.templates.max_output_bytes' => 1000]);
        $this->expectException(TemplateException::class);
        $this->render('{{#each a as x}}{{ x }}{{/each}}', ['a' => array_fill(0, 200, str_repeat('z', 50))]);
    }

    public function test_render_time_limit(): void
    {
        config(['documents.templates.max_render_ms' => 0]);
        $this->expectException(TemplateException::class);
        $this->render('{{#each a as x}}{{ x }}{{/each}}', ['a' => range(1, 5000)]);
    }
}
