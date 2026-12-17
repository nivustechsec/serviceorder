<?php

/**
 * Service Order plugin for GLPI - sends a photo of an order to a logged user who can see the order.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Photo;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, READ);

$photo = new Photo();
if (!$photo->getFromDB((int) ($_GET['id'] ?? 0))) {
    http_response_code(404);
    exit;
}
$order = new ServiceOrder();
if (!$order->getFromDB((int) $photo->fields['plugin_serviceorder_serviceorders_id']) || !$order->canViewItem()) {
    http_response_code(403);
    exit;
}
Photo::send($photo->fields, !empty($_GET['thumb']));
