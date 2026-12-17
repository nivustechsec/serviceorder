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

use Config;
use Entity;

/**
 * Plugin settings: company data and logo shown on printouts and on the customer page, texts of the
 * printouts, values (quote) on or off and field service options. Stored in glpi_configs (context plugin:serviceorder);
 * the logo is a PNG file in the plugin documents folder.
 * Empty company fields fall back to the data of the entity of the order.
 */
class Settings
{
    public const CONTEXT = 'plugin:serviceorder';

    /** Field => [max length, default]. */
    private const FIELDS = [
        'company_name'          => [120, ''],
        'company_document'      => [40, ''],
        'company_address'       => [255, ''],
        'company_phone'         => [40, ''],
        'company_whatsapp'      => [40, ''],
        'company_email'         => [120, ''],
        'company_website'       => [120, ''],
        'accent_color'          => [7, '#0b1d3a'],
        'header_note'           => [255, ''],
        'terms_a4'              => [3000, ''],
        'footer_thermal'        => [500, ''],
        'public_requires_code'  => [1, '1'],
        'reminder_overdue'      => [1, '1'],
        // Values: prices, quote and customer approval. Off for internal IT (only parts, hours and km).
        'use_pricing'           => [1, '0'],
        // Field service: GPS at check-in/check-out, visit report attached when signed, planned duration.
        'visit_gps'             => [1, '1'],
        'attach_report'         => [1, '1'],
        // Done task on the ticket at the check-out (time on site, work done, travel).
        'ticket_task'           => [1, '1'],
        'default_visit_minutes' => [4, '60'],
        // Value of the km driven (company vehicle or refund): cost of the travel in the reports. 0 = off.
        'km_rate'               => [12, '0'],
    ];

    /** Settings that are a switch (0/1). */
    private const SWITCHES = ['public_requires_code', 'reminder_overdue', 'use_pricing', 'visit_gps', 'attach_report', 'ticket_task'];

    private const LOGO_MAX_BYTES = 2 * 1024 * 1024;
    private const LOGO_MAX_W = 800;
    private const LOGO_MAX_H = 300;

    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /** @return array<string, string> */
    public static function get(): array
    {
        if (self::$cache === null) {
            $stored = Config::getConfigurationValues(self::CONTEXT, array_keys(self::FIELDS));
            $values = [];
            foreach (self::FIELDS as $name => [, $default]) {
                $values[$name] = isset($stored[$name]) && $stored[$name] !== '' ? (string) $stored[$name] : $default;
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function value(string $name): string
    {
        return self::get()[$name] ?? '';
    }

    /** Values on: prices in the lines, quote with customer approval, revenue in the reports. */
    public static function pricing(): bool
    {
        return self::value('use_pricing') === '1';
    }

    public static function defaultVisitMinutes(): int
    {
        return max(5, min(1440, (int) self::value('default_visit_minutes')));
    }

    /** Value of the km driven (0 when not set). */
    public static function kmRate(): float
    {
        return max(0.0, (float) self::value('km_rate'));
    }

    public static function accentColor(): string
    {
        $color = self::value('accent_color');
        return preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : self::FIELDS['accent_color'][1];
    }

    /**
     * Saves the posted settings. Returns the list of problems found (empty when all went well).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $file entry of $_FILES for the logo
     * @return string[]
     */
    public static function save(array $input, ?array $file): array
    {
        $errors = [];
        $values = [];
        foreach (self::FIELDS as $name => [$max]) {
            if (!array_key_exists($name, $input)) {
                continue;
            }
            $value = trim(str_replace("\r\n", "\n", (string) $input[$name]));
            $value = mb_substr($value, 0, $max);
            if ($name === 'accent_color' && $value !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $value)) {
                $errors[] = __('Invalid color, use the #RRGGBB format.', 'serviceorder');
                continue;
            }
            if ($name === 'company_email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[] = __('Invalid email address.', 'serviceorder');
                continue;
            }
            if (in_array($name, self::SWITCHES, true)) {
                $value = $value === '1' ? '1' : '0';
            }
            if ($name === 'km_rate') {
                $value = (string) max(0, min(10000, round(Money::parse($value), 4)));
            }
            if ($name === 'default_visit_minutes') {
                $value = (string) max(5, min(1440, (int) $value));
            }
            $values[$name] = $value;
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        if (!empty($input['_remove_logo'])) {
            self::removeLogo();
        }
        if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $problem = self::storeLogo($file);
            if ($problem !== null) {
                $errors[] = $problem;
            }
        }
        self::$cache = null;
        return $errors;
    }

    // ------------------------------------------------------------------
    // Logo
    // ------------------------------------------------------------------

    private static function logoPath(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/serviceorder/logo.png';
    }

    public static function hasLogo(): bool
    {
        return is_file(self::logoPath());
    }

    /** Logo as a data URI, embedded in printouts and in the customer page (no extra request, works offline in PDF). */
    public static function logoDataUri(): string
    {
        if (!self::hasLogo()) {
            return '';
        }
        $content = file_get_contents(self::logoPath());
        return $content === false ? '' : 'data:image/png;base64,' . base64_encode($content);
    }

    /** @param array<string, mixed> $file */
    private static function storeLogo(array $file): ?string
    {
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            return __('The logo could not be uploaded.', 'serviceorder');
        }
        if ((int) $file['size'] > self::LOGO_MAX_BYTES) {
            return __('The logo must have at most 2 MB.', 'serviceorder');
        }
        $content = file_get_contents((string) $file['tmp_name']);
        $info = $content === false ? false : @getimagesizefromstring($content);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return __('The logo must be a PNG, JPG, WEBP or GIF image.', 'serviceorder');
        }
        $source = @imagecreatefromstring($content);
        if ($source === false) {
            return __('The logo must be a PNG, JPG, WEBP or GIF image.', 'serviceorder');
        }

        // Re-encoded as PNG (removes anything that is not the image) and reduced to the printout size.
        [$w, $h] = [imagesx($source), imagesy($source)];
        $ratio = min(1, self::LOGO_MAX_W / $w, self::LOGO_MAX_H / $h);
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $target = imagecreatetruecolor($nw, $nh);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $dir = dirname(self::logoPath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return __('The logo could not be saved.', 'serviceorder');
        }
        $ok = imagepng($target, self::logoPath(), 9);
        imagedestroy($source);
        imagedestroy($target);
        return $ok ? null : __('The logo could not be saved.', 'serviceorder');
    }

    public static function removeLogo(): void
    {
        if (self::hasLogo()) {
            unlink(self::logoPath());
        }
    }

    // ------------------------------------------------------------------
    // Company data for printouts
    // ------------------------------------------------------------------

    /**
     * Company data shown on printouts: settings first, entity data when a field is empty.
     *
     * @return array<string, string>
     */
    public static function company(int $entities_id): array
    {
        $entity = new Entity();
        $entity->getFromDB($entities_id);
        $e = $entity->fields;
        $s = self::get();
        $pick = static fn(string $own, string $fallback): string => $own !== '' ? $own : $fallback;

        return [
            'name'     => $pick($s['company_name'], (string) ($e['name'] ?? '')),
            'document' => $s['company_document'],
            'address'  => $pick($s['company_address'], trim(implode(' ', array_filter([
                $e['address'] ?? '', $e['postcode'] ?? '', $e['town'] ?? '', $e['state'] ?? '',
            ])))),
            'phone'    => $pick($s['company_phone'], (string) ($e['phonenumber'] ?? '')),
            'whatsapp' => $s['company_whatsapp'],
            'email'    => $pick($s['company_email'], (string) ($e['email'] ?? '')),
            'website'  => $pick($s['company_website'], (string) ($e['website'] ?? '')),
            'note'     => $s['header_note'],
            'logo'     => self::logoDataUri(),
            'color'    => self::accentColor(),
            'terms'    => $s['terms_a4'],
            'thermal_footer' => $s['footer_thermal'],
        ];
    }

    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, array_keys(self::FIELDS));
        self::removeLogo();
        $dir = dirname(self::logoPath());
        if (is_dir($dir)) {
            @rmdir($dir);
        }
    }

    /** @return array<string, int> */
    public static function maxLengths(): array
    {
        return array_map(static fn(array $f): int => $f[0], self::FIELDS);
    }
}
