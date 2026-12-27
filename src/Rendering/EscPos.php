<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Rendering;

use ElgiborSolution\Documents\Branding\Branding;
use ElgiborSolution\Documents\Data\DocumentData;
use ElgiborSolution\Documents\Data\ReceiptData;
use ElgiborSolution\Documents\Support\Dates;
use ElgiborSolution\Documents\Support\Money;
use Illuminate\Support\Str;

/**
 * Plain ESC/POS for 58 mm (32 columns) and 80 mm (48 columns) printers: text, alignment, bold, double size,
 * the printer's native QR command (GS ( k) and a partial cut. Every text value is reduced to printable ASCII,
 * so document data can never inject printer commands.
 */
final class EscPos
{
    private const ESC = "\x1B";

    private const GS = "\x1D";

    private string $out = '';

    public function __construct(private readonly int $columns = 48) {}

    public function document(DocumentData $doc, Branding $brand, string $locale = 'id'): string
    {
        $t = fn (string $k) => (string) trans('documents::labels.'.$k, [], $locale);
        $money = fn (?string $v) => $v === null ? '' : Money::amount($v, $doc->currency, $locale);
        $this->out = self::ESC.'@';

        $this->align(1)->bold(true)->size(true)->wrap($brand->name, intdiv($this->columns, 2))->size(false)->bold(false);
        foreach ([$brand->address, $brand->phone, $brand->npwp ? $t('npwp').' '.$brand->npwp : null] as $text) {
            if ($text) {
                $this->wrap($text);
            }
        }
        $this->rule()->bold(true)->line(mb_strtoupper($t('receipt-thermal')))->bold(false)->align(0);
        $this->pair($t('number'), $doc->number)->pair($t('date'), Dates::format($doc->date, $locale, 'd/m/Y H:i'));
        if ($doc->party() !== null) {
            $this->pair($t('customer_sign'), $doc->party()->name);
        }
        $this->rule();

        foreach ($doc->lines as $line) {
            $this->wrap($line->description);
            $qty = Money::number($line->quantity, $locale).($line->unit ? ' '.$line->unit : '').' x '.$money($line->unit_price);
            $this->pair('  '.$qty, $money($line->amount));
            if (! Money::isZero($line->discount)) {
                $this->pair('  '.$t('discount'), '-'.$money($line->discount));
            }
        }

        $totals = $doc->totals;
        if ($totals !== null) {
            if ($doc->lines !== []) {
                $this->rule();
            }
            $this->pair($t('subtotal'), $money($totals->subtotal));
            if (! Money::isZero($totals->discount)) {
                $this->pair($t('discount'), '-'.$money($totals->discount));
            }
            foreach ($doc->taxes as $tax) {
                $this->pair($tax->name.($tax->rate !== null ? ' '.Money::number($tax->rate, $locale).'%' : ''), $money($tax->amount));
            }
            if (! Money::isZero($totals->rounding)) {
                $this->pair($t('rounding'), $money($totals->rounding));
            }
        }
        $total = $doc instanceof ReceiptData ? $doc->amount : ($totals->total ?? '0');
        $this->bold(true)->pair(mb_strtoupper($t('total')), Money::format($total, $doc->currency, $locale))->bold(false);
        if ($doc instanceof ReceiptData && $doc->tendered !== null) {
            $this->pair($t('tendered'), $money($doc->tendered));
            $this->pair($t('change'), $money($doc->change ?? '0'));
        }
        if ($doc->payment?->method) {
            $this->pair($t('payment_method'), $doc->payment->method);
        }
        if ($totals?->tax_inclusive) {
            $this->line($t('tax_included'));
        }
        if ($doc->payment?->qris) {
            $this->align(1)->feed()->qr($doc->payment->qris)->line($t('scan_qris'))->align(0);
        }

        $this->rule()->align(1)->wrap($brand->footer ?: $t('thank_you'));
        $this->out .= "\n\n\n".self::GS.'VB'."\x00";

        return $this->out;
    }

    private function align(int $n): self
    {
        $this->out .= self::ESC.'a'.chr($n);

        return $this;
    }

    private function bold(bool $on): self
    {
        $this->out .= self::ESC.'E'.chr($on ? 1 : 0);

        return $this;
    }

    private function size(bool $double): self
    {
        $this->out .= self::GS.'!'.chr($double ? 0x11 : 0x00);

        return $this;
    }

    private function feed(): self
    {
        $this->out .= "\n";

        return $this;
    }

    private function line(string $text): self
    {
        $this->out .= self::text($text)."\n";

        return $this;
    }

    /** @param int|null $columns narrower for double-size text (half the columns) */
    private function wrap(string $text, ?int $columns = null): self
    {
        foreach (explode("\n", wordwrap(self::text($text), $columns ?? $this->columns, "\n", true)) as $row) {
            $this->out .= $row."\n";
        }

        return $this;
    }

    private function rule(): self
    {
        $this->out .= str_repeat('-', $this->columns)."\n";

        return $this;
    }

    /** Label left, value right on one row (label truncated when both do not fit). */
    private function pair(string $label, string $value): self
    {
        $label = self::text($label);
        $value = self::text($value);
        $room = $this->columns - strlen($value) - 1;
        if ($room < 1) {
            return $this->wrap($label)->line(str_pad($value, $this->columns, ' ', STR_PAD_LEFT));
        }
        $this->out .= str_pad(substr($label, 0, $room), $room).' '.$value."\n";

        return $this;
    }

    private function qr(string $payload): self
    {
        $data = self::text($payload);
        $len = strlen($data) + 3;
        $k = self::GS.'(k';
        $this->out .= $k."\x04\x00\x31\x41\x32\x00"            // model 2
            .$k."\x03\x00\x31\x43\x06"                        // module size 6
            .$k."\x03\x00\x31\x45\x31"                        // error correction M
            .$k.chr($len % 256).chr(intdiv($len, 256))."\x31\x50\x30".$data
            .$k."\x03\x00\x31\x51\x30"."\n";                  // print

        return $this;
    }

    /** Printable ASCII only: transliterate, then drop every control byte (no ESC/GS injection). */
    private static function text(string $value): string
    {
        return preg_replace('/[^\x20-\x7E]/', '', Str::ascii(str_replace(["\r", "\n", "\t"], ' ', $value))) ?? '';
    }
}
