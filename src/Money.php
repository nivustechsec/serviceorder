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

use Html;

/**
 * Amounts: parsing of what the user typed and formatting with the user's number format.
 */
final class Money
{
    /**
     * Accepts "1234.5", "1234,5", "1.234,56" and "1,234.56".
     */
    public static function parse(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 4);
        }
        $text = preg_replace('/[^\d,.\-]/', '', (string) $value) ?? '';
        if ($text === '' || $text === '-') {
            return 0.0;
        }
        $comma = strrpos($text, ',');
        $dot   = strrpos($text, '.');
        if ($comma !== false && ($dot === false || $comma > $dot)) {
            // Comma is the decimal separator: dots are thousands.
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } else {
            $text = str_replace(',', '', $text);
        }
        return round((float) $text, 4);
    }

    /** Value for an <input type="number">. */
    public static function input(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /** Value shown to the user, with the number format of the session. */
    public static function format(float $value): string
    {
        return Html::formatNumber($value, false, 2);
    }
}
