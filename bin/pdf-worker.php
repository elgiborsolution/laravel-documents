<?php

/*
 * Child process for PdfRenderer::renderUntrusted(): renders one PDF with the hardened dompdf options and its own
 * memory limit (set by the parent with -d memory_limit). Reads JSON on stdin, writes the PDF to stdout.
 */

declare(strict_types=1);

use ElgiborSolution\Documents\Rendering\Paper;
use ElgiborSolution\Documents\Rendering\PdfRenderer;

if (PHP_SAPI !== 'cli' || ! isset($argv[1]) || basename($argv[1]) !== 'autoload.php' || ! is_file($argv[1])) {
    fwrite(STDERR, "usage: php pdf-worker.php /path/to/vendor/autoload.php < job.json\n");
    exit(2);
}
require $argv[1];

$job = json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$options = PdfRenderer::hardened(array_values(array_map('strval', (array) $job['chroot'])), (string) $job['font_cache']);
fwrite(STDOUT, PdfRenderer::dompdfBytes((string) $job['html'], Paper::from((string) $job['paper']), (bool) $job['landscape'], $options));
