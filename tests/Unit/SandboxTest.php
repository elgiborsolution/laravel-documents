<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Unit;

use ElgiborSolution\Documents\Templates\Sandbox;
use ElgiborSolution\Documents\Tests\TestCase;

/** The template language features (security is in SandboxSecurityTest). */
final class SandboxTest extends TestCase
{
    /** @param array<string, mixed> $ctx */
    private function render(string $source, array $ctx, string $locale = 'id'): string
    {
        $sandbox = app(Sandbox::class);

        return $sandbox->render($sandbox->compile($source), $ctx, $locale);
    }

    public function test_variables_paths_and_formatters(): void
    {
        $ctx = ['number' => 'INV/1', 'customer' => ['name' => 'pt maju'], 'totals' => ['total' => '1500000.00'], 'date' => '2026-12-27'];

        $this->assertSame('INV/1', $this->render('{{ number }}', $ctx));
        $this->assertSame('PT MAJU', $this->render('{{ customer.name | upper }}', $ctx));
        $this->assertSame('Rp 1.500.000', $this->render('{{totals.total|money}}', $ctx));
        $this->assertSame('satu juta lima ratus ribu rupiah', $this->render('{{ totals.total | terbilang }}', $ctx));
        $this->assertSame('SATU JUTA LIMA RATUS RIBU RUPIAH', $this->render('{{ totals.total | terbilang | upper }}', $ctx));
        $this->assertSame('27 Desember 2026', $this->render('{{ date | date }}', $ctx));
        $this->assertSame('27 December 2026', $this->render('{{ date | date }}', $ctx, 'en'));
        $this->assertSame('', $this->render('{{ missing.path }}', $ctx));
        $this->assertSame('', $this->render('{{ customer }}', $ctx), 'arrays render as empty');
    }

    public function test_each_with_loop_variables_and_nesting(): void
    {
        $ctx = ['lines' => [['d' => 'A', 'tags' => ['x', 'y']], ['d' => 'B', 'tags' => []]]];
        $out = $this->render('{{#each lines as l}}{{ loop.index }}.{{ l.d }}[{{#each l.tags as t}}{{ t }}{{#if not loop.last}},{{/if}}{{/each}}]{{#if loop.last}}!{{/if}} {{/each}}', $ctx);

        $this->assertSame('1.A[x,y] 2.B[]! ', $out);
    }

    public function test_if_else_truthiness(): void
    {
        $t = '{{#if v}}yes{{else}}no{{/if}}';
        foreach ([['v' => 'x'], ['v' => '1.50'], ['v' => [1]], ['v' => true], ['v' => 3]] as $ctx) {
            $this->assertSame('yes', $this->render($t, $ctx));
        }
        foreach ([[], ['v' => ''], ['v' => '0'], ['v' => '0.00'], ['v' => []], ['v' => false], ['v' => null], ['v' => 0]] as $ctx) {
            $this->assertSame('no', $this->render($t, $ctx));
        }
        $this->assertSame('shown', $this->render('{{#if not v}}shown{{/if}}', ['v' => '0.00']));
    }

    public function test_loop_alias_shadows_root_and_is_scoped(): void
    {
        $this->assertSame('ab|root', $this->render('{{#each xs as name}}{{ name }}{{/each}}|{{ name }}', ['xs' => ['a', 'b'], 'name' => 'root']));
    }

    public function test_non_list_each_renders_nothing(): void
    {
        $this->assertSame('', $this->render('{{#each m as x}}{{ x }}{{/each}}', ['m' => ['a' => 1]]));
        $this->assertSame('', $this->render('{{#each s as x}}{{ x }}{{/each}}', ['s' => 'str']));
    }

    public function test_ast_is_plain_data_and_cacheable(): void
    {
        $ast = app(Sandbox::class)->compile('<b>{{ a | upper }}</b>{{#each l as x}}{{ x }}{{/each}}');
        $this->assertSame($ast, unserialize(serialize($ast)));
        $this->assertSame('<b>Z</b>12', app(Sandbox::class)->render($ast, ['a' => 'z', 'l' => [1, 2]]));
    }
}
