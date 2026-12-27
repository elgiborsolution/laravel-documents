<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Data\ReceiptData;
use ElgiborSolution\Documents\Exceptions\InconsistentTotalsException;

/**
 * Checks the arithmetic the app already did; never computes tax rules or fixes numbers.
 *
 *   line amount  = round(quantity × unit_price, scale) − discount
 *   subtotal     = Σ line amounts
 *   tax amount   ≈ base × rate / 100 (when a rate is given; any rounding direction, less than 1 unit at scale)
 *   tax_total    = Σ tax amounts
 *   total        = subtotal − discount + shipping + tax_total (0 when tax_inclusive) + rounding
 *   balance_due  = total − paid;   receipt change = tendered − amount;   receipt amount = total (with totals)
 *
 * Every money value must be exact at the scale: "10.019" at scale 2 is rejected, never truncated or rounded.
 */
final class TotalsVerifier
{
    public static function verify(DocumentData $doc, ?int $scale = null): void
    {
        $s = $scale ?? (int) config('documents.money.scale', 2);
        $problems = self::excessDecimals($doc, $s);
        if ($problems !== []) {
            throw new InconsistentTotalsException($problems);
        }
        $sum = '0';

        foreach ($doc->lines as $i => $line) {
            if ($line->unit_price === null) {
                continue;
            }
            $n = $i + 1;
            $expected = Money::sub(Money::mul($line->quantity, $line->unit_price, $s), $line->discount, $s);
            if ($line->amount === null) {
                $problems[] = "line {$n} has a unit price but no amount";

                continue;
            }
            if (! Money::equals($line->amount, $expected, $s)) {
                $problems[] = "line {$n} amount {$line->amount} != quantity × unit price − discount = {$expected}";
            }
            $sum = Money::add($sum, $line->amount, $s);
        }

        $taxSum = '0';
        foreach ($doc->taxes as $i => $tax) {
            $taxSum = Money::add($taxSum, $tax->amount, $s);
            if ($tax->rate !== null) {
                if (! Money::withinOneUnitOfPercent($tax->base, $tax->rate, $tax->amount, $s)) {
                    $problems[] = 'tax '.($i + 1)." ({$tax->name}) amount {$tax->amount} does not match base {$tax->base} × rate {$tax->rate}%";
                }
            }
        }

        $t = $doc->totals;
        if ($t !== null) {
            if ($doc->lines !== [] && ! Money::equals($t->subtotal, $sum, $s)) {
                $problems[] = "subtotal {$t->subtotal} != sum of lines {$sum}";
            }
            if (! Money::equals($t->tax_total, $taxSum, $s)) {
                $problems[] = "tax_total {$t->tax_total} != sum of taxes {$taxSum}";
            }
            $total = Money::add(Money::sub($t->subtotal, $t->discount, $s), $t->shipping, $s);
            $total = Money::add(Money::add($total, $t->tax_inclusive ? '0' : $t->tax_total, $s), $t->rounding, $s);
            if (! Money::equals($t->total, $total, $s)) {
                $problems[] = "total {$t->total} != subtotal − discount + shipping + tax + rounding = {$total}";
            }
            if ($t->paid !== null && $t->balance_due !== null && ! Money::equals($t->balance_due, Money::sub($t->total, $t->paid, $s), $s)) {
                $problems[] = "balance_due {$t->balance_due} != total − paid";
            }
        } elseif ($doc->taxes !== []) {
            $problems[] = 'taxes given without totals';
        }

        if ($doc instanceof ReceiptData && $t !== null && ! Money::equals($doc->amount, $t->total, $s)) {
            $problems[] = "amount {$doc->amount} != totals.total {$t->total} (a receipt with lines receives its total)";
        }
        if ($doc instanceof ReceiptData && $doc->tendered !== null && $doc->change !== null
            && ! Money::equals($doc->change, Money::sub($doc->tendered, $doc->amount, $s), $s)) {
            $problems[] = "change {$doc->change} != tendered − amount";
        }

        if ($problems !== []) {
            throw new InconsistentTotalsException($problems);
        }
    }

    /** @return list<string> */
    private static function excessDecimals(DocumentData $doc, int $scale): array
    {
        $fields = [];
        foreach ($doc->lines as $i => $line) {
            $n = $i + 1;
            $fields += ["line {$n} unit_price" => $line->unit_price, "line {$n} discount" => $line->discount, "line {$n} amount" => $line->amount];
        }
        foreach ($doc->taxes as $i => $tax) {
            $n = $i + 1;
            $fields += ["tax {$n} base" => $tax->base, "tax {$n} amount" => $tax->amount];
        }
        if ($doc->totals !== null) {
            foreach (['subtotal', 'discount', 'shipping', 'tax_total', 'rounding', 'total', 'paid', 'balance_due'] as $k) {
                $fields["totals.{$k}"] = $doc->totals->{$k};
            }
        }
        if ($doc instanceof ReceiptData) {
            $fields += ['amount' => $doc->amount, 'tendered' => $doc->tendered, 'change' => $doc->change];
        }
        $problems = [];
        foreach ($fields as $name => $value) {
            if ($value !== null && ! Money::fits($value, $scale)) {
                $problems[] = "{$name} {$value} has more than {$scale} decimals";
            }
        }

        return $problems;
    }
}
