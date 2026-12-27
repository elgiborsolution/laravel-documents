<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Testing;

use Closure;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\RenderedDocument;
use LogicException;
use PHPUnit\Framework\Assert;

/**
 * Test double for Documents: data is still validated and totals verified (so app tests catch bad documents),
 * but pdf() returns stub bytes and nothing is rendered. Only usable in the `testing` environment.
 *
 *   $fake = DocumentsFake::fake();
 *   // ... app code calls Documents::make('invoice', $data)->pdf()
 *   $fake->assertRendered('invoice', fn (InvoiceData $d) => $d->number === 'INV/2026/12/0001');
 */
final class DocumentsFake extends Documents
{
    public const PDF = "%PDF-1.4\n% documents-fake\n%%EOF\n";

    /** @var list<RenderedDocument> */
    private array $rendered = [];

    public static function fake(): self
    {
        if (! app()->environment('testing')) {
            throw new LogicException('DocumentsFake is for tests only (APP_ENV=testing).');
        }
        $fake = app()->make(self::class);
        app()->instance(Documents::class, $fake);

        return $fake;
    }

    protected function newRendered(string $template, DocumentData $doc, Paper $paper, string $locale, ?string $tenant): RenderedDocument
    {
        return $this->rendered[] = new FakeRenderedDocument($template, $doc, $paper, $locale, $tenant);
    }

    /** @param (Closure(DocumentData, RenderedDocument): bool)|null $callback */
    public function assertRendered(string $template, ?Closure $callback = null): void
    {
        Assert::assertNotEmpty($this->matching($template, $callback), "No [{$template}] document was rendered.");
    }

    public function assertNotRendered(string $template): void
    {
        Assert::assertEmpty($this->matching($template, null), "A [{$template}] document was rendered.");
    }

    public function assertRenderedCount(int $count): void
    {
        Assert::assertCount($count, $this->rendered);
    }

    /** @return list<RenderedDocument> */
    public function rendered(): array
    {
        return $this->rendered;
    }

    /** @return list<RenderedDocument> */
    private function matching(string $template, ?Closure $callback): array
    {
        return array_values(array_filter($this->rendered, fn (RenderedDocument $r) => $r->template === $template
            && ($callback === null || $callback($r->data, $r))));
    }
}
