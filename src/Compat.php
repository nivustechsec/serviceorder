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

use Session;

/**
 * Differences between GLPI 11 and GLPI 12 that the plugin has to bridge, so that one package runs on both.
 *
 * - GLPI 12 gives native types to the properties the plugin classes redeclare ($rightname, $itemtype,
 *   $items_id, $dohistory, $history_blacklist), and GLPI 11 forbids those types: each such class extends a
 *   small base declared in its own file in the form the running GLPI expects (see typedProperties()).
 * - GLPI 12 checks CSRF with the browser's Sec-Fetch-Site/Origin headers and deprecates the form token
 *   that GLPI 11 still requires (see csrfToken() and templates/csrf.html.twig).
 * - GLPI 12 deprecates DBmysql::affectedRows() in favour of getAffectedRows().
 */
final class Compat
{
    /** Running on GLPI 12 or later (also true for 12.0.0-dev builds). */
    public static function isGlpi12(): bool
    {
        return version_compare(GLPI_VERSION, '11.99.99', '>');
    }

    /** Whether the inherited GLPI properties must be redeclared with native types. */
    public static function typedProperties(): bool
    {
        return self::isGlpi12();
    }

    /** CSRF token for a form posted outside a Twig template: empty on GLPI 12, which does not use tokens. */
    public static function csrfToken(): string
    {
        return self::isGlpi12() ? '' : (string) Session::getNewCSRFToken();
    }

    /** Rows changed by the last write query. */
    public static function affectedRows(): int
    {
        global $DB;

        return method_exists($DB, 'getAffectedRows') ? (int) $DB->getAffectedRows() : (int) $DB->affectedRows();
    }
}
