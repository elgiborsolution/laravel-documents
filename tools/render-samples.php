<?php

/**
 * Render every built-in template with the sample data to PDF (and the thermal receipt to ESC/POS).
 *
 *   php tools/render-samples.php [outdir]     default: docs/screenshots
 *
 * PNG previews for the README: pdftoppm -png -r 110 <file>.pdf <file> (poppler-utils).
 */

use ElgiborSolution\Documents\Documents;
use ElgiborSolution\Documents\Support\SampleData;
use Orchestra\Testbench\Foundation\Application;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$out = $argv[1] ?? $root.'/docs/screenshots';
@mkdir($out, 0775, true);

$app = Application::create(basePath: null, resolvingCallback: fn ($app) => $app->booting(fn () => $app['config']->set([
    'documents.pdf.font_cache' => sys_get_temp_dir().'/documents-fonts',
    'documents.branding.default' => [
        'name' => 'PT Elgibor Solusi Digital',
        'address' => 'Gedung Graha Niaga Lt. 9, Jl. Jend. Sudirman Kav. 58, Jakarta Selatan 12190',
        'npwp' => '09.876.543.2-012.000',
        'phone' => '021 5098 7766',
        'email' => 'billing@elgibor-solution.com',
        'logo' => $root.'/tests/Fixtures/logo.png',
        'primary_color' => '#1F3A5F',
        'footer' => 'PT Elgibor Solusi Digital · www.elgibor-solution.com · Terima kasih atas kepercayaan Anda',
        'bank_accounts' => [],
    ],
])), options: ['extra' => ['dont-discover' => ['*'], 'providers' => [
    ElgiborSolution\Support\SupportServiceProvider::class, ElgiborSolution\Documents\DocumentsServiceProvider::class,
]]]);

$jobs = [
    'invoice' => ['invoice', 'a4'], 'quotation' => ['quotation', 'a4'], 'purchase-order' => ['purchase-order', 'a4'],
    'delivery-note' => ['delivery-note', 'a4'], 'receipt' => ['receipt', 'a5'],
    'receipt-thermal-80' => ['receipt-thermal', 'thermal-80'], 'receipt-thermal-58' => ['receipt-thermal', 'thermal-58'],
];
$only = $argv[2] ?? null;
foreach ($jobs as $file => [$type, $paper]) {
    if ($only !== null && $only !== $file) {
        continue;
    }
    $doc = $app->make(Documents::class)->make($type, SampleData::for($type), ['paper' => $paper]);
    $t = hrtime(true);
    file_put_contents("{$out}/{$file}.pdf", $doc->pdf());
    printf("%-20s %6.1f ms\n", $file, (hrtime(true) - $t) / 1e6);
    if (str_starts_with($file, 'receipt-thermal')) {
        file_put_contents("{$out}/{$file}.escpos.bin", $doc->escpos());
    }
}
