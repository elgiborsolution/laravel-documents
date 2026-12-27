<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Testing;

use ElgiborSolution\Documents\RenderedDocument;

/** RenderedDocument with stub output (see DocumentsFake). */
final class FakeRenderedDocument extends RenderedDocument
{
    public function html(): string
    {
        return '<html><body>'.e($this->template.' '.$this->data->number).'</body></html>';
    }

    public function pdf(): string
    {
        return DocumentsFake::PDF;
    }
}
