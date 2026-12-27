<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Facades\Documents;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Tests\TestCase;

final class EscPosTest extends TestCase
{
    public function test_thermal_receipt_escpos_bytes(): void
    {
        $bytes = Documents::make('receipt', SampleData::thermal(), ['paper' => 'thermal-58'])->escpos();

        $this->assertStringStartsWith("\x1B@", $bytes, 'initialize');
        $this->assertStringEndsWith("\x1DVB\x00", $bytes, 'partial cut');
        $this->assertStringContainsString('Kopi Susu Gula Aren', $bytes);
        $this->assertStringContainsString('Rp 116.000', $bytes);
        foreach (explode("\n", preg_replace('/\x1B@|\x1B[aE].|\x1D!.|\x1DVB\x00/s', '', $bytes) ?? '') as $row) {
            $this->assertLessThanOrEqual(32, strlen($row), "row wider than 32 columns: {$row}");
        }
    }

    public function test_qris_uses_the_printer_native_qr_command(): void
    {
        $data = SampleData::thermal();
        $data['payment']['qris'] = '00020101021226670016COM.EXAMPLE';
        $bytes = Documents::make('receipt', $data, ['paper' => 'thermal-80'])->escpos();

        $this->assertStringContainsString("\x1D(k", $bytes);
        $this->assertStringContainsString("1P0".'00020101021226670016COM.EXAMPLE', $bytes);
    }

    public function test_document_data_cannot_inject_printer_commands(): void
    {
        $data = SampleData::thermal();
        $data['received_from']['name'] = "Budi\x1B@\x1DV\x00\x10\x14";
        $data['lines'][0]['description'] = "Kopi\x1Bp\x00\x19 tête-à-tête";
        $bytes = Documents::make('receipt', $data, ['paper' => 'thermal-80'])->escpos();

        $this->assertStringContainsString('Budi@V', $bytes);
        $this->assertStringContainsString('Kopip tete-a-tete', $bytes);
        $this->assertSame(1, substr_count($bytes, "\x1B@"), 'only our own initialize');
        $this->assertStringNotContainsString("\x1Bp", $bytes, 'no cash-drawer kick from data');
    }
}
