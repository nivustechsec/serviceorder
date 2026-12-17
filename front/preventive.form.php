<?php

/**
 * Service Order plugin for GLPI - form of a preventive plan.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Preventive;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(Preventive::$rightname, READ);

$plan = new Preventive();

if (isset($_POST['add'])) {
    $plan->check(-1, CREATE, $_POST);
    if ($id = $plan->add($_POST)) {
        Html::redirect($plan->getFormURLWithID($id));
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $plan->check((int) $_POST['id'], UPDATE);
    $plan->update($_POST);
    Html::back();
} elseif (isset($_POST['generate'])) {
    // "Create the next one now": saves the form, then creates the order of the next date.
    $plan->check((int) $_POST['id'], UPDATE);
    Session::checkRight(ServiceOrder::$rightname, CREATE);
    $plan->update($_POST);
    $plan->getFromDB((int) $_POST['id']);
    $orders_id = $plan->generateNext(true);
    if ($orders_id > 0) {
        Session::addMessageAfterRedirect(sprintf(
            htmlescape(__('Order %s created with its visit.', 'serviceorder')),
            '<a href="' . htmlescape(ServiceOrder::getFormURLWithID($orders_id)) . '">' . htmlescape(sprintf('OS-%06d', $orders_id)) . '</a>',
        ));
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('No order created: the plan has no date ahead.', 'serviceorder')), false, ERROR);
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    $plan->check((int) $_POST['id'], PURGE);
    $plan->delete($_POST, true);
    $plan->redirectToList();
}

$id = (int) ($_GET['id'] ?? 0);
Html::header(Preventive::getTypeName(Session::getPluralNumber()), '', 'helpdesk', ServiceOrder::class, 'preventive');
$plan->display(['id' => $id]);
Html::footer();
