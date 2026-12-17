<?php

/**
 * Service Order plugin for GLPI - list of preventive plans.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Preventive;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(Preventive::$rightname, READ);

Html::header(Preventive::getTypeName(Session::getPluralNumber()), '', 'helpdesk', ServiceOrder::class, 'preventive');
Search::show(Preventive::class);
Html::footer();
