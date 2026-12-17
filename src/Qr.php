<?php

/**
 * -------------------------------------------------------------------------
 * Service Order plugin for GLPI
 * -------------------------------------------------------------------------
 * @license   GPL-3.0-or-later
 * @copyright Copyright (C) 2026 NivusTec
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Serviceorder;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Throwable;

/**
 * QR code of the customer link (SVG, from the bacon/bacon-qr-code library shipped with GLPI).
 */
final class Qr
{
    public static function svg(string $text, int $size = 160): string
    {
        if ($text === '' || !class_exists(Writer::class)) {
            return '';
        }
        try {
            $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));
            $svg = $writer->writeString($text);
            // Drop the XML declaration so the SVG can be inlined in HTML.
            return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
        } catch (Throwable) {
            return '';
        }
    }
}
