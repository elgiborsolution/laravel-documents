<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Rendering;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use Composer\Autoload\ClassLoader;
use ElgiborSolution\Documents\Exceptions\DocumentsException;
use ElgiborSolution\Documents\Exceptions\PdfWorkerUnavailable;
use ElgiborSolution\Documents\Exceptions\TemplateException;
use Spatie\Browsershot\Browsershot;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * HTML -> PDF bytes. Same driver choice as laravel-report-builder (config `documents.pdf.driver`: dompdf | browsershot),
 * hardened: no remote fetches, no PHP, no JavaScript, local reads confined to a chroot, data: URIs for images.
 * Tenant-template HTML goes through renderUntrusted(): size and element caps, then dompdf in a child PHP process
 * with its own memory limit and a wall-clock timeout.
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

    /**
     * HTML from a tenant template: rejected over documents.templates.pdf_max_html_bytes / pdf_max_elements, and with
     * the dompdf driver rendered in a child process bounded by pdf_timeout seconds and pdf_memory (pdf_isolation).
     */
    public function renderUntrusted(string $html, Paper $paper, bool $landscape = false): string
    {
        $c = (array) config('documents.templates', []);
        $maxBytes = (int) ($c['pdf_max_html_bytes'] ?? 204800);
        if (strlen($html) > $maxBytes) {
            throw TemplateException::limit("the rendered template is larger than {$maxBytes} bytes; it cannot be rendered as PDF.");
        }
        $maxElements = (int) ($c['pdf_max_elements'] ?? 5000);
        if (preg_match_all('/<[a-zA-Z]/', $html) > $maxElements) {
            throw TemplateException::limit("the rendered template has more than {$maxElements} elements; it cannot be rendered as PDF.");
        }
        if ((string) config('documents.pdf.driver', 'dompdf') !== 'dompdf' || ! ($c['pdf_isolation'] ?? true)) {
            return $this->render($html, $paper, $landscape);
        }

        return $this->isolated($html, $paper, $landscape, (int) ($c['pdf_timeout'] ?? 15), (string) ($c['pdf_memory'] ?? '256M'));
    }

    /** The hardened dompdf options (public for tests and for apps that run dompdf themselves). */
    public static function options(): Options
    {
        $fontCache = (string) config('documents.pdf.font_cache');
        if ($fontCache !== '' && ! is_dir($fontCache)) {
            @mkdir($fontCache, 0775, true);
        }

        return self::hardened(self::chroot($fontCache), $fontCache);
    }

    /** @return list<string> */
    private static function chroot(string $fontCache): array
    {
        return array_values(array_filter(array_map(
            fn ($dir) => is_string($dir) ? realpath($dir) : false,
            [dirname(__DIR__, 2).'/resources', resource_path('views/vendor/documents'), $fontCache, ...(array) config('documents.pdf.chroot', [])],
        )));
    }

    /**
     * Options from resolved values (the child process has no Laravel app).
     *
     * @param  list<string>  $chroot
     */
    public static function hardened(array $chroot, string $fontCache): Options
    {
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
        return self::dompdfBytes($html, $paper, $landscape, self::options());
    }

    private function isolated(string $html, Paper $paper, bool $landscape, int $timeout, string $memory): string
    {
        $php = config('documents.templates.pdf_php_binary') ?: (new PhpExecutableFinder)->find(false);
        if (! function_exists('proc_open') || ! is_string($php) || $php === '') {
            throw new PdfWorkerUnavailable('Tenant template PDFs need proc_open and a PHP CLI binary (or set documents.templates.pdf_isolation to false).');
        }
        $options = self::options();
        $autoload = dirname((string) (new \ReflectionClass(ClassLoader::class))->getFileName(), 2).'/autoload.php';
        $process = new Process([$php, '-d', 'memory_limit='.$memory, '-d', 'display_errors=stderr', dirname(__DIR__, 2).'/bin/pdf-worker.php', $autoload]);
        $process->setInput(json_encode([
            'html' => $html, 'paper' => $paper->value, 'landscape' => $landscape,
            'chroot' => $options->getChroot(), 'font_cache' => $options->getFontCache(),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $process->setTimeout($timeout);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw TemplateException::limit("PDF rendering took longer than {$timeout} s; simplify the template or render it with ->queue().");
        } catch (Throwable) {
            throw new PdfWorkerUnavailable('The PDF worker process could not run.');
        }
        $pdf = $process->getOutput();
        // 126/127: the shell could not execute or find the binary; that is a server problem, not the template's.
        if (in_array($process->getExitCode(), [126, 127], true)
            || ($pdf === '' && preg_match('/not found|no such file|cannot execute|permission denied/i', $process->getErrorOutput()) === 1)) {
            throw new PdfWorkerUnavailable('The PDF worker process could not start (check documents.templates.pdf_php_binary).');
        }
        if (! $process->isSuccessful() || ! str_starts_with($pdf, '%PDF-')) {
            throw TemplateException::limit("PDF rendering exceeded the {$memory} memory budget or failed; simplify the template.");
        }

        return $pdf;
    }

    /** Render with the given options (also used by bin/pdf-worker.php). */
    public static function dompdfBytes(string $html, Paper $paper, bool $landscape, Options $options): string
    {
        if (! $paper->thermal()) {
            $dompdf = self::make($html, $paper->points(), $landscape, $options);

            return (string) $dompdf->output(['compress' => 1]);
        }

        // Thermal rolls have no fixed height: lay out once on a very long page, measure the body, then crop the
        // page's MediaBox to the content (one pass). Other canvases fall back to a second render at that height.
        $height = 0.0;
        $tall = $paper->points(14000.0);
        $dompdf = self::make($html, $tall, false, $options, function (Frame $frame) use (&$height) {
            if ($frame->get_node()->nodeName === 'body') {
                $height = max(72.0, (float) $frame->get_position('y') + (float) $frame->get_margin_height() + 4.0);
            }
        });
        $canvas = $dompdf->getCanvas();
        if (! $canvas instanceof CPDF || $canvas->get_page_count() !== 1) {
            return (string) self::make($html, $paper->points($height), false, $options)->output(['compress' => 1]);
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
    private static function make(string $html, array $size, bool $landscape, Options $options, ?\Closure $onFrame = null): Dompdf
    {
        $dompdf = new Dompdf($options);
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
        // Browsershot (>= 5.5, see composer conflict) serves the HTML as the page itself and aborts every other
        // file: request; every network scheme is aborted too, so only the page and inline data: URIs load.
        $shot = Browsershot::html($html)
            ->setOption('blockLocalFileAccess', true)
            ->blockUrls(['http:', 'https:', 'ftp:', 'ws:', 'wss:', 'blob:', 'filesystem:', 'chrome:', 'devtools:'])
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
