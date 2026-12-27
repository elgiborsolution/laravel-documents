<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Unit;

use ElgiborSolution\Documents\Data\InvoiceData;
use ElgiborSolution\Documents\Data\ReceiptData;
use ElgiborSolution\Documents\Exceptions\InconsistentTotalsException;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Support\TotalsVerifier;
use ElgiborSolution\Documents\Tests\TestCase;
use Illuminate\Validation\ValidationException;

final class TotalsVerifierTest extends TestCase
{
    /** @param array<string, mixed> $override */
    private function invoice(array $override = []): InvoiceData
    {
        return InvoiceData::fromArray(array_replace_recursive(SampleData::invoice(), $override));
    }

    public function test_every_sample_is_consistent(): void
    {
        foreach (\ElgiborSolution\Documents\Documents::TYPES as $type => $class) {
            TotalsVerifier::verify($class::fromArray(SampleData::for($type)));
        }
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function broken(): iterable
    {
        yield 'line amount' => [['lines' => [0 => ['amount' => '18000000.01']]], 'line 1 amount'];
        yield 'discount ignored' => [['lines' => [2 => ['amount' => '5000000.00']]], 'line 3 amount'];
        yield 'subtotal' => [['totals' => ['subtotal' => '41900001.00']], 'subtotal'];
        yield 'tax total' => [['totals' => ['tax_total' => '4609001.00']], 'tax_total'];
        yield 'tax vs rate' => [['taxes' => [0 => ['amount' => '4610000.00']], 'totals' => ['tax_total' => '4610000.00', 'total' => '46510000.00', 'balance_due' => '36510000.00']], 'tax 1 (PPN)'];
        yield 'total' => [['totals' => ['total' => '46509000.01']], 'total'];
        yield 'balance due' => [['totals' => ['balance_due' => '1.00']], 'balance_due'];
    }

    /** @param array<string, mixed> $override */
    #[\PHPUnit\Framework\Attributes\DataProvider('broken')]
    public function test_mismatches_throw(array $override, string $needle): void
    {
        try {
            TotalsVerifier::verify($this->invoice($override));
            $this->fail('expected InconsistentTotalsException');
        } catch (InconsistentTotalsException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());
            $this->assertSame(422, $e->status());
            $this->assertSame('DOCUMENTS_INCONSISTENT_TOTALS', $e->errorCode());
        }
    }

    public function test_tax_rounding_direction_is_the_apps_choice(): void
    {
        // base × rate = 4608999.9996: floor (4608999.99) and half-up (4609000.00) both pass, a full unit off does not.
        $floor = ['taxes' => [0 => ['amount' => '4608999.99']], 'totals' => ['tax_total' => '4608999.99', 'total' => '46508999.99', 'balance_due' => '36508999.99']];
        TotalsVerifier::verify($this->invoice($floor));
        $this->addToAssertionCount(1);
    }

    public function test_tax_inclusive_total_and_receipt_change(): void
    {
        $doc = ReceiptData::fromArray(SampleData::thermal());
        TotalsVerifier::verify($doc);

        $this->expectException(InconsistentTotalsException::class);
        TotalsVerifier::verify(ReceiptData::fromArray(['change' => '1.00'] + SampleData::thermal()));
    }

    public function test_scale_is_configurable(): void
    {
        config(['documents.money.scale' => 0]);
        $this->expectExceptionMessage('has more than 0 decimals');
        TotalsVerifier::verify($this->invoice());
    }

    public function test_money_with_more_decimals_than_the_scale_is_rejected_not_truncated(): void
    {
        $lines = [['description' => 'a', 'quantity' => '1', 'unit_price' => '10.005', 'amount' => '10.019']];
        try {
            TotalsVerifier::verify($this->invoice(['lines' => $lines, 'taxes' => [], 'totals' => ['subtotal' => '10.01', 'total' => '10.019']]));
            $this->fail('accepted');
        } catch (InconsistentTotalsException $e) {
            $this->assertStringContainsString('line 1 amount 10.019 has more than 2 decimals', $e->getMessage());
            $this->assertStringContainsString('totals.total 10.019 has more than 2 decimals', $e->getMessage());
        }
        // trailing zeros are not extra precision
        $ok = ['lines' => [['description' => 'a', 'quantity' => '1', 'unit_price' => '10.5000', 'amount' => '10.50']],
            'taxes' => [], 'totals' => ['subtotal' => '10.5', 'total' => '10.500']];
        TotalsVerifier::verify(InvoiceData::fromArray($ok + SampleData::invoice()));
    }

    public function test_receipt_with_totals_must_receive_the_total(): void
    {
        $this->expectExceptionMessage('amount 1 != totals.total');
        TotalsVerifier::verify(ReceiptData::fromArray(['amount' => '1', 'tendered' => null, 'change' => null] + SampleData::thermal()));
    }

    public function test_floats_are_rejected_at_the_boundary(): void
    {
        $this->expectException(ValidationException::class);
        $this->invoice(['totals' => ['total' => 46509000.0]]);
    }

    public function test_invalid_input_is_a_validation_error(): void
    {
        try {
            InvoiceData::fromArray(['number' => 'X']);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer', $e->errors());
            $this->assertArrayHasKey('lines', $e->errors());
            $this->assertArrayHasKey('totals', $e->errors());
        }
    }
}
