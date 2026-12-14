<?php

namespace App\Modules\Queue\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Código QR en SVG, generado en el servidor sin servicios externos (F4-Q04): el kiosko
 * funciona sin internet y el SVG se imprime nítido en la térmica.
 */
final class CodigoQr
{
    public static function svg(string $texto, int $tamano = 160): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($tamano, 1), new SvgImageBackEnd));

        // Sin la declaración XML: se inserta dentro del HTML.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $writer->writeString($texto)));
    }
}
