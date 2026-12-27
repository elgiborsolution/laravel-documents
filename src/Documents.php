<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents;

use ElgiborSolution\Documents\Data\DeliveryNoteData;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Data\InvoiceData;
use ElgiborSolution\Documents\Data\PurchaseOrderData;
use ElgiborSolution\Documents\Data\QuotationData;
use ElgiborSolution\Documents\Data\ReceiptData;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Support\TotalsVerifier;
use ElgiborSolution\Support\Tenancy\TenantResolver;
use InvalidArgumentException;

/**
 * Entry point: Documents::make('invoice', $data, ['paper' => 'a4', 'locale' => 'id']).
 * The data is validated into a DTO and its totals verified before anything renders.
 */
class Documents
{
    /** Template => DTO class. */
    public const TYPES = [
        'invoice' => InvoiceData::class,
        'receipt' => ReceiptData::class,
        'receipt-thermal' => ReceiptData::class,
        'quotation' => QuotationData::class,
        'delivery-note' => DeliveryNoteData::class,
        'purchase-order' => PurchaseOrderData::class,
    ];

    /**
     * @param  DocumentData|array<string, mixed>  $data
     * @param  array{paper?: string, locale?: string}  $options
     */
    public function make(string $type, DocumentData|array $data, array $options = []): RenderedDocument
    {
        $class = self::TYPES[$type] ?? throw new InvalidArgumentException(
            "Unknown document type [{$type}]: use ".implode(', ', array_keys(self::TYPES)).'.'
        );
        $doc = is_array($data) ? $class::fromArray($data) : $data;
        if (! $doc instanceof $class) {
            throw new InvalidArgumentException("Document type [{$type}] needs {$class}, got ".$doc::class.'.');
        }
        TotalsVerifier::verify($doc);

        $paper = Paper::parse((string) ($options['paper'] ?? config("documents.paper.{$type}", 'a4')));
        $template = match (true) {
            $type === 'receipt' && $paper->thermal() => 'receipt-thermal',
            $type === 'receipt-thermal' && ! $paper->thermal() => 'receipt',
            default => $type,
        };
        if ($paper->thermal() && $template !== 'receipt-thermal') {
            throw new InvalidArgumentException('Thermal paper is for receipts only (receipt or receipt-thermal).');
        }
        $locale = (string) ($options['locale'] ?? config('documents.locale', 'id'));
        if (! in_array($locale, ['id', 'en'], true)) {
            throw new InvalidArgumentException("Unknown locale [{$locale}]: use id or en.");
        }

        // Resolved per call: the resolver is scoped (runAs state), this object may outlive a request (facade cache).
        return $this->newRendered($template, $doc, $paper, $locale, app(TenantResolver::class)->current());
    }

    protected function newRendered(string $template, DocumentData $doc, Paper $paper, string $locale, ?string $tenant): RenderedDocument
    {
        return new RenderedDocument($template, $doc, $paper, $locale, $tenant);
    }
}
