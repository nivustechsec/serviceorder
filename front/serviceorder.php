<?php

/**
 * Service Order plugin for GLPI - list of service orders.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, READ);

Html::header(ServiceOrder::getTypeName(Session::getPluralNumber()), '', 'helpdesk', ServiceOrder::class);
Search::show(ServiceOrder::class);
Html::footer();
