<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Performance;

use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Templates\TemplateEngine;
use ElgiborSolution\Documents\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Hot-path timings against the README targets: `composer bench` (excluded from `composer test`).
 * Each case is warmed up once (font metrics, view compilation), then timed; p50/p95 are printed.
 */
#[Group('performance')]
final class RenderBenchmarkTest extends TestCase
{
    private const RUNS = 30;

    /** @var array<string, array{p50: float, p95: float, target: float}> */
    private static array $results = [];

    public static function tearDownAfterClass(): void
    {
        $out = sprintf("\n%-34s %9s %9s %9s\n", 'case', 'p50 ms', 'p95 ms', 'target');
        foreach (self::$results as $name => $r) {
            $out .= sprintf("%-34s %9.1f %9.1f %9s\n", $name, $r['p50'], $r['p95'], '< '.$r['target']);
        }
        fwrite(STDERR, $out.sprintf("PHP %s, %s\n", PHP_VERSION, php_uname('m')));
    }

    public function test_html_render(): void
    {
        $this->bench('HTML invoice (Blade)', 20, fn () => app(Documents::class)->make('invoice', SampleData::invoice())->html());
    }

    public function test_tenant_template_html_render(): void
    {
        $body = str_repeat('<p>{{ customer.name | upper }} {{ totals.total | money }}</p>', 10)
            .'<table>{{#each lines as l}}<tr><td>{{ loop.index }}</td><td>{{ l.description }}</td><td>{{ l.amount | money }}</td></tr>{{/each}}</table>';
        $context = \ElgiborSolution\Documents\Data\InvoiceData::fromArray(SampleData::invoice())->toArray();
        $engine = app(TemplateEngine::class);
        $this->bench('HTML tenant template (sandbox)', 20, fn () => $engine->renderCached($body, '', $context));
    }

    public function test_a4_pdf(): void
    {
        $this->bench('PDF A4 invoice (dompdf)', 400, fn () => app(Documents::class)->make('invoice', SampleData::invoice())->pdf());
    }

    public function test_tenant_template_pdf_in_child_process(): void
    {
        $body = '<h1>{{ title }} {{ number }}</h1><table>{{#each lines as l}}<tr><td>{{ l.description }}</td><td>{{ l.amount | money }}</td></tr>{{/each}}</table>';
        $html = app(TemplateEngine::class)->renderCached($body, '', \ElgiborSolution\Documents\Data\InvoiceData::fromArray(SampleData::invoice())->toArray());
        $pdf = app(\ElgiborSolution\Documents\Rendering\PdfRenderer::class);
        $this->bench('PDF A4 tenant template (isolated)', 400, fn () => $pdf->renderUntrusted('<html><body>'.$html.'</body></html>', \ElgiborSolution\Documents\Rendering\Paper::A4));
    }

    public function test_thermal_pdf(): void
    {
        $this->bench('PDF thermal-80 receipt', 100, fn () => app(Documents::class)->make('receipt', SampleData::thermal(), ['paper' => 'thermal-80'])->pdf());
    }

    public function test_escpos(): void
    {
        $this->bench('ESC/POS thermal-80 receipt', 100, fn () => app(Documents::class)->make('receipt', SampleData::thermal(), ['paper' => 'thermal-80'])->escpos());
    }

    private function bench(string $name, float $target, \Closure $work): void
    {
        $work();
        $times = [];
        for ($i = 0; $i < self::RUNS; $i++) {
            $t = hrtime(true);
            $work();
            $times[] = (hrtime(true) - $t) / 1e6;
        }
        sort($times);
        $p50 = $times[intdiv(count($times), 2)];
        $p95 = $times[(int) floor(count($times) * 0.95) - 1];
        self::$results[$name] = ['p50' => $p50, 'p95' => $p95, 'target' => $target];

        $this->assertLessThan($target, $p50, "{$name}: p50 {$p50} ms over the {$target} ms target");
    }
}
