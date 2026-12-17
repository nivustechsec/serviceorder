<?php

/**
 * -------------------------------------------------------------------------
 * Service Order plugin for GLPI
 * Field service orders for IT teams that go to the user or the customer: visits with schedule,
 * check-in and check-out, travel, visit report signed on site and attached to the ticket,
 * optional values (quote and customer approval by public link) and printing.
 * -------------------------------------------------------------------------
 * @license   GPL-3.0-or-later
 * @copyright Copyright (C) 2026 NivusTec
 * -------------------------------------------------------------------------
 */

use Glpi\Http\Firewall;
use GlpiPlugin\Serviceorder\AssetTab;
use GlpiPlugin\Serviceorder\CatalogItem;
use GlpiPlugin\Serviceorder\Profile;
use GlpiPlugin\Serviceorder\ServiceOrder;
use GlpiPlugin\Serviceorder\TicketTab;
use GlpiPlugin\Serviceorder\Visit;

define('PLUGIN_SERVICEORDER_VERSION', '1.0.0-rc.2');
define('PLUGIN_SERVICEORDER_MIN_GLPI', '11.0.0');
define('PLUGIN_SERVICEORDER_MAX_GLPI', '12.99.99');

/**
 * Plugin initialization: hooks and class registration.
 */
function plugin_init_serviceorder(): void
{
    global $PLUGIN_HOOKS;

    // Required by GLPI 11; GLPI 12 checks CSRF by browser headers and ignores this hook.
    $PLUGIN_HOOKS['csrf_compliant']['serviceorder'] = true;

    // Customer page (follow-up and approval of the quote) is opened without a GLPI account:
    // access is granted by the random token of the order, checked by the script itself.
    Firewall::addPluginStrategyForLegacyScripts('serviceorder', '#^/front/public\.php$#', Firewall::STRATEGY_NO_CHECK);

    Plugin::registerClass(ServiceOrder::class, ['document_types' => true, 'notificationtemplates_types' => true]);
    Plugin::registerClass(TicketTab::class, ['addtabon' => ['Ticket']]);
    // Not every ticket needs a visit: the tab only shows on tickets with an order, and a discreet
    // "Service order" button next to Answer opens a new one.
    $PLUGIN_HOOKS['timeline_actions']['serviceorder'] = [TicketTab::class, 'timelineAction'];
    Plugin::registerClass(Profile::class, ['addtabon' => ['Profile']]);
    // "Field visits" tab on the assets (computers, printers...): history of orders and visits of the asset.
    Plugin::registerClass(AssetTab::class, ['addtabon' => AssetTab::getItemtypes()]);
    // Visits in Assistance > Planning (and "Your planning", iCal and CSV exports of the planning).
    Plugin::registerClass(Visit::class, ['planning_types' => true]);

    // Menu: Assistance > Service orders (the catalog is a link of the same menu).
    if (ServiceOrder::canView() || CatalogItem::canView()) {
        $PLUGIN_HOOKS['menu_toadd']['serviceorder'] = ['helpdesk' => ServiceOrder::class];
    }

    // Catalog of services and parts in Setup > Dropdowns.
    $PLUGIN_HOOKS['plugin_dropdowns']['serviceorder'] = 'plugin_serviceorder_getDropdown';

    $PLUGIN_HOOKS['add_css']['serviceorder'] = ['css/serviceorder.css'];

    // Settings (company data, logo, printout texts): link "Configure" in Setup > Plugins.
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS['config_page']['serviceorder'] = 'front/config.form.php';
    }
}

/**
 * Plugin description and requirements.
 *
 * @return array<string, mixed>
 */
function plugin_version_serviceorder(): array
{
    return [
        'name'         => 'Service Order',
        'version'      => PLUGIN_SERVICEORDER_VERSION,
        'author'       => 'NivusTec',
        'license'      => 'GPLv3+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_SERVICEORDER_MIN_GLPI,
                'max' => PLUGIN_SERVICEORDER_MAX_GLPI,
            ],
            'php' => [
                'min'  => '8.2',
                'exts' => ['gd' => ['required' => true]],
            ],
        ],
    ];
}

function plugin_serviceorder_check_prerequisites(): bool
{
    return true;
}

/**
 * @param bool $verbose
 */
function plugin_serviceorder_check_config($verbose = false): bool
{
    return true;
}
