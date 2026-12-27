<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Facades;

use ElgiborSolution\Documents\Documents as Manager;
use ElgiborSolution\Documents\RenderedDocument;
use Illuminate\Support\Facades\Facade;

/**
 * @method static RenderedDocument make(string $type, \ElgiborSolution\Documents\Data\DocumentData|array<string, mixed> $data, array{paper?: string, locale?: string} $options = [])
 *
 * @see Manager
 */
final class Documents extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Manager::class;
    }
}
