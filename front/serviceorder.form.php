<?php

/**
 * Service Order plugin for GLPI - form of a service order.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, READ);

$order = new ServiceOrder();

if (isset($_POST['add'])) {
    $order->check(-1, CREATE, $_POST);
    if ($id = $order->add($_POST)) {
        Html::redirect($order->getFormURLWithID($id));
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $order->check((int) $_POST['id'], UPDATE);
    $order->update($_POST);
    Html::back();
} elseif (isset($_POST['delete'])) {
    $order->check((int) $_POST['id'], DELETE);
    $order->delete($_POST);
    $order->redirectToList();
} elseif (isset($_POST['restore'])) {
    $order->check((int) $_POST['id'], DELETE);
    $order->restore($_POST);
    Html::back();
} elseif (isset($_POST['purge'])) {
    $order->check((int) $_POST['id'], PURGE);
    $order->delete($_POST, true);
    $order->redirectToList();
}

$id = (int) ($_GET['id'] ?? 0);
Html::header(ServiceOrder::getTypeName(Session::getPluralNumber()), '', 'helpdesk', ServiceOrder::class);
$order->display([
    'id'         => $id,
    'tickets_id' => (int) ($_GET['tickets_id'] ?? 0),
    // "New service order" from the Field visits tab of an asset.
    'itemtype'   => (string) ($_GET['itemtype'] ?? ''),
    'items_id'   => (int) ($_GET['items_id'] ?? 0),
]);
Html::footer();
