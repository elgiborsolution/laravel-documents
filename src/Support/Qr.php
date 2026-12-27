<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR code as SVG (chillerlan/php-qrcode), e.g. for the QRIS payload. */
final class Qr
{
    /** @var array<string, string> */
    private static array $memo = [];

    /** Raw SVG markup. */
    public static function svg(string $payload): string
    {
        return self::render($payload, false);
    }

    /** data:image/svg+xml;base64,… for <img src>, which dompdf renders without any file or network access. */
    public static function dataUri(string $payload): string
    {
        return self::$memo[$payload] ??= self::render($payload, true);
    }

    /**
     * data:image/png;base64,… (needs ext-gd; null without it). Tenant templates get this one: their sanitizer
     * only lets PNG/JPEG data images through, never SVG.
     */
    public static function pngDataUri(string $payload): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        return self::$memo['png:'.$payload] ??= (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'scale' => 6,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ])))->render($payload);
    }

    private static function render(string $payload, bool $base64): string
    {
        if (count(self::$memo) > 64) {
            self::$memo = [];
        }

        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => $base64,
            'svgAddXmlHeader' => $base64,
            'drawLightModules' => false,
            'connectPaths' => true,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ])))->render($payload);
    }
}
