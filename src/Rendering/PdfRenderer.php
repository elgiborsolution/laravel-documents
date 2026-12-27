<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Rendering;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use ElgiborSolution\Documents\Exceptions\DocumentsException;
use Spatie\Browsershot\Browsershot;

/**
 * HTML -> PDF bytes. Same driver choice as laravel-report-builder (config `documents.pdf.driver`: dompdf | browsershot),
 * hardened: no remote fetches, no PHP, no JavaScript, local reads confined to a chroot, data: URIs for images.
 */
final class PdfRenderer
{
    public function render(string $html, Paper $paper, bool $landscape = false): string
    {
        return match ((string) config('documents.pdf.driver', 'dompdf')) {
            'dompdf' => $this->dompdf($html, $paper, $landscape),
            'browsershot' => $this->browsershot($html, $paper, $landscape),
            default => throw new DocumentsException('Unknown PDF driver: use dompdf or browsershot.'),
        };
    }

    /** The hardened dompdf options (public for tests and for apps that run dompdf themselves). */
    public static function options(): Options
    {
        $fontCache = (string) config('documents.pdf.font_cache');
        if ($fontCache !== '' && ! is_dir($fontCache)) {
            @mkdir($fontCache, 0775, true);
        }
        $chroot = array_values(array_filter(array_map(
            fn ($dir) => is_string($dir) ? realpath($dir) : false,
            [dirname(__DIR__, 2).'/resources', resource_path('views/vendor/documents'), $fontCache, ...(array) config('documents.pdf.chroot', [])],
        )));

        return (new Options)
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setIsPdfAEnabled(false)
            ->setChroot($chroot)
            // data: (logo, QR) and chroot-checked local files only; no http(s), no phar.
            ->setAllowedProtocols(['data://' => ['rules' => []], 'file://' => []])
            ->setFontDir($fontCache)
            ->setFontCache($fontCache)
            ->setIsFontSubsettingEnabled(true)
            ->setDefaultFont('Helvetica')
            ->setDefaultMediaType('print')
            ->setDpi(96);
    }

    private function dompdf(string $html, Paper $paper, bool $landscape): string
    {
        if (! $paper->thermal()) {
            $dompdf = $this->make($html, $paper->points(), $landscape);

            return (string) $dompdf->output(['compress' => 1]);
        }

        // Thermal rolls have no fixed height: lay out once on a very long page, measure the body, then crop the
        // page's MediaBox to the content (one pass). Other canvases fall back to a second render at that height.
        $height = 0.0;
        $tall = $paper->points(14000.0);
        $dompdf = $this->make($html, $tall, false, function (Frame $frame) use (&$height) {
            if ($frame->get_node()->nodeName === 'body') {
                $height = max(72.0, (float) $frame->get_position('y') + (float) $frame->get_margin_height() + 4.0);
            }
        });
        $canvas = $dompdf->getCanvas();
        if (! $canvas instanceof CPDF || $canvas->get_page_count() !== 1) {
            return (string) $this->make($html, $paper->points($height), false)->output(['compress' => 1]);
        }
        $cpdf = $canvas->get_cpdf();
        foreach ($cpdf->objects as $id => $object) {
            if (in_array($object['t'] ?? null, ['page', 'pages'], true) && isset($object['info']['mediaBox'])) {
                $cpdf->objects[$id]['info']['mediaBox'] = [0.0, $tall[3] - $height, $tall[2], $tall[3]];
            }
        }

        return (string) $dompdf->output(['compress' => 1]);
    }

    /** @param array<int, float> $size */
    private function make(string $html, array $size, bool $landscape, ?\Closure $onFrame = null): Dompdf
    {
        $dompdf = new Dompdf(self::options());
        if ($onFrame !== null) {
            $dompdf->setCallbacks([['event' => 'end_frame', 'f' => $onFrame]]);
        }
        $dompdf->setPaper($size, $landscape ? 'landscape' : 'portrait');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return $dompdf;
    }

    private function browsershot(string $html, Paper $paper, bool $landscape): string
    {
        if (! class_exists(Browsershot::class)) {
            throw new DocumentsException('The browsershot PDF driver needs spatie/browsershot.');
        }
        $c = (array) config('documents.pdf.browsershot', []);
        // Browsershot loads the HTML from a temp file: block every network request the page makes, so only the
        // page itself and inline data: URIs load (SSRF protection). Tenant HTML is sanitized and holds no file: URLs.
        $shot = Browsershot::html($html)
            ->blockUrls(['http://', 'https://', 'ftp://', 'ws://', 'wss://'])
            ->disableJavascript()
            ->timeout((int) ($c['timeout'] ?? 30))
            ->showBackground();
        if (! empty($c['node_binary'])) {
            $shot->setNodeBinary((string) $c['node_binary']);
        }
        if (! empty($c['chrome_path'])) {
            $shot->setChromePath((string) $c['chrome_path']);
        }
        if ($paper->thermal()) {
            $shot->paperSize($paper->widthMm(), 297, 'mm');
        } else {
            $shot->format(strtoupper($paper->value))->landscape($landscape);
        }

        return $shot->pdf();
    }
}
