<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Exceptions\DocumentsException;
use ElgiborSolution\Documents\Facades\Documents;
use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Rendering\PdfRenderer;
use ElgiborSolution\Documents\Support\SampleData;
use ElgiborSolution\Documents\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class RenderTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function templates(): iterable
    {
        foreach (['invoice', 'quotation', 'delivery-note', 'purchase-order'] as $type) {
            yield "{$type} a4" => [$type, 'a4'];
            yield "{$type} a5" => [$type, 'a5'];
        }
        yield 'receipt a5' => ['receipt', 'a5'];
        yield 'receipt a4' => ['receipt', 'a4'];
        yield 'receipt thermal-80' => ['receipt', 'thermal-80'];
        yield 'receipt thermal-58' => ['receipt', 'thermal-58'];
        yield 'receipt-thermal thermal-80' => ['receipt-thermal', 'thermal-80'];
    }

    #[DataProvider('templates')]
    public function test_every_template_and_paper_renders_a_pdf(string $type, string $paper): void
    {
        $pdf = Documents::make($type, SampleData::for($type), ['paper' => $paper])->pdf();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', substr($pdf, -64));
        $this->assertGreaterThanOrEqual(1, self::pages($pdf));
    }

    public function test_a_normal_invoice_is_one_page_and_a_thermal_receipt_one_roll(): void
    {
        $this->assertSame(1, self::pages(Documents::make('invoice', SampleData::invoice())->pdf()));
        $this->assertSame(1, self::pages(Documents::make('receipt', SampleData::thermal(), ['paper' => 'thermal-58'])->pdf()));
        $this->assertSame(1, self::pages(Documents::make('receipt', SampleData::receipt())->pdf()));
    }

    public function test_a_long_invoice_flows_onto_more_pages(): void
    {
        $data = SampleData::invoice();
        $line = ['description' => 'Item', 'quantity' => '1', 'unit_price' => '1000', 'amount' => '1000.00'];
        $data['lines'] = array_fill(0, 60, $line);
        $data['taxes'] = [];
        $data['totals'] = ['subtotal' => '60000.00', 'total' => '60000.00'];

        $this->assertGreaterThan(1, self::pages(Documents::make('invoice', $data)->pdf()));
    }

    public function test_html_holds_the_document_in_indonesian_and_english(): void
    {
        $id = Documents::make('invoice', SampleData::invoice())->html();
        $this->assertStringContainsString('Faktur', $id);
        $this->assertStringContainsString('INV/2026/12/0042', $id);
        $this->assertStringContainsString('Rp 46.509.000', $id);
        $this->assertStringContainsString('Empat puluh enam juta lima ratus sembilan ribu rupiah', $id);
        $this->assertStringContainsString('27 Desember 2026', $id);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $id, 'QRIS rendered as an inline QR');

        $en = Documents::make('invoice', SampleData::invoice(), ['locale' => 'en'])->html();
        $this->assertStringContainsString('Invoice', $en);
        $this->assertStringContainsString('Rp 46,509,000', $en);
        $this->assertStringContainsString('Forty-six million five hundred nine thousand rupiah', $en);
    }

    public function test_document_values_are_escaped_in_built_in_templates(): void
    {
        $data = SampleData::invoice();
        $data['customer']['name'] = '<script>alert(1)</script><img src="https://evil.example/x">';
        $data['notes'] = '<b onclick="x">n</b>';

        $html = Documents::make('invoice', $data)->html();
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<img src="https://evil.example', $html);
        $this->assertStringNotContainsString('<b onclick', $html);
    }

    public function test_dompdf_runs_hardened(): void
    {
        $o = PdfRenderer::options();
        $this->assertFalse($o->getIsRemoteEnabled());
        $this->assertFalse($o->getIsPhpEnabled());
        $this->assertFalse($o->getIsJavascriptEnabled());
        $this->assertTrue($o->getIsFontSubsettingEnabled());
        $this->assertSame(['data://', 'file://'], array_keys($o->getAllowedProtocols()));
        $this->assertNotEmpty($o->getChroot());
        foreach ($o->getChroot() as $dir) {
            $this->assertNotSame('/', $dir);
        }
    }

    public function test_remote_and_out_of_chroot_resources_are_never_loaded(): void
    {
        // A listener on a local port would see a request if dompdf fetched remote resources.
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($server);
        $port = parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT);
        stream_set_blocking($server, false);

        $html = '<html><head><link rel="stylesheet" href="http://127.0.0.1:'.$port.'/x.css"></head><body>'
            .'<img src="http://127.0.0.1:'.$port.'/x.png"><img src="file:///etc/passwd"><img src="/etc/hostname">'
            .'<script type="text/php">file_put_contents("/tmp/documents-php-ran", "x");</script></body></html>';
        $pdf = app(PdfRenderer::class)->render($html, Paper::A4);

        $this->assertFalse(@stream_socket_accept($server, 0.2), 'dompdf made a network request');
        $this->assertFileDoesNotExist('/tmp/documents-php-ran');
        $this->assertStringStartsWith('%PDF-', $pdf);
        fclose($server);
    }

    public function test_thermal_is_only_for_receipts_and_escpos_only_for_thermal(): void
    {
        try {
            Documents::make('invoice', SampleData::invoice(), ['paper' => 'thermal-80']);
            $this->fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(DocumentsException::class);
        Documents::make('invoice', SampleData::invoice())->escpos();
    }

    public function test_unknown_type_paper_and_locale_are_rejected(): void
    {
        foreach ([['letter', []], ['invoice', ['paper' => 'legal']], ['invoice', ['locale' => 'fr']]] as [$type, $opts]) {
            try {
                Documents::make($type, SampleData::invoice(), $opts);
                $this->fail("accepted {$type} ".json_encode($opts));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_download_and_stream_responses(): void
    {
        $doc = Documents::make('invoice', SampleData::invoice());
        $download = $doc->download();
        $this->assertSame('application/pdf', $download->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="INV-2026-12-0042.pdf"', $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertStringStartsWith('inline;', (string) $doc->stream('Faktur "x"\r\n.pdf')->headers->get('Content-Disposition'));
        $this->assertSame('Faktur-x-r-n.pdf', $doc->filename('Faktur "x"\r\n.pdf'));
        $this->assertSame('a-b.pdf', $doc->filename('../a/b'));
    }

    public function test_pdf_cache_returns_the_same_bytes_and_keys_on_data(): void
    {
        config(['documents.cache.pdf' => true]);
        $a = Documents::make('receipt', SampleData::receipt())->pdf();
        $b = Documents::make('receipt', SampleData::receipt())->pdf();
        $this->assertSame($a, $b);

        $changed = SampleData::receipt();
        $changed['purpose'] = 'Pelunasan';
        $this->assertNotSame($a, Documents::make('receipt', $changed)->pdf());
    }

    public function test_dto_instances_are_verified_too(): void
    {
        $doc = \ElgiborSolution\Documents\Data\InvoiceData::fromArray(SampleData::invoice());
        $broken = new \ElgiborSolution\Documents\Data\InvoiceData(
            $doc->customer, $doc->number, $doc->date, $doc->lines,
            new \ElgiborSolution\Documents\Data\Totals('1.00', '1.00'),
        );

        $this->expectException(\ElgiborSolution\Documents\Exceptions\InconsistentTotalsException::class);
        Documents::make('invoice', $broken);
    }

    public static function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }
}
