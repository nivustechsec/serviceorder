<?php

/**
 * Service Order plugin for GLPI - visits of an order: schedule, update, check-in, check-out,
 * cancel/reopen, report and the page of one visit.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\ServiceOrder;
use GlpiPlugin\Serviceorder\Visit;
use GlpiPlugin\Serviceorder\VisitCheck;

Session::checkRight(Visit::$rightname, READ);

$visit = new Visit();
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
$geo = static fn(): array => [
    $_POST['latitude'] ?? null,
    $_POST['longitude'] ?? null,
    $_POST['accuracy'] ?? null,
    preg_replace('/[^a-z]/', '', (string) ($_POST['geo_error'] ?? '')),
];

if (isset($_POST['add'])) {
    $visit->check(-1, CREATE, $_POST);
    if ($visit->add($_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__('Visit scheduled.', 'serviceorder')));
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $visit->check($id, UPDATE);
    $visit->update($_POST);
    // Answers of the checklist; on a finished visit the task on the ticket follows them.
    if (VisitCheck::saveFromInput($id, $_POST['checks'] ?? null) && $visit->getFromDB($id) && (int) $visit->fields['status'] === Visit::STATUS_DONE) {
        $visit->syncTicketTask();
    }
    Html::back();
} elseif (isset($_POST['apply_checklist'])) {
    $visit->check($id, UPDATE);
    if (VisitCheck::apply($id, (int) ($_POST['plugin_serviceorder_checklists_id'] ?? 0))) {
        Session::addMessageAfterRedirect(htmlescape(__('Checklist added to the visit.', 'serviceorder')));
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('The checklist could not be added: choose a checklist with items, before answering any item.', 'serviceorder')), false, ERROR);
    }
    Html::back();
} elseif (isset($_POST['clear_checklist'])) {
    $visit->check($id, UPDATE);
    VisitCheck::clear($id);
    Html::back();
} elseif (isset($_POST['purge'])) {
    $visit->check($id, PURGE);
    $visit->delete(['id' => $id], true);
    Html::back();
} elseif (isset($_POST['checkin'])) {
    $visit->check($id, UPDATE);
    [$lat, $lng, $acc, $error] = $geo();
    if ($visit->checkIn($lat, $lng, $acc, $error)) {
        Session::addMessageAfterRedirect(htmlescape(__('Check-in recorded. Good work!', 'serviceorder')));
    }
    Html::back();
} elseif (isset($_POST['checkout'])) {
    $visit->check($id, UPDATE);
    [$lat, $lng, $acc, $error] = $geo();
    // What was typed in the visit form (travel, work done, signature, checklist) is saved first.
    $visit->update($_POST);
    VisitCheck::saveFromInput($id, $_POST['checks'] ?? null);
    $visit->getFromDB($id);
    if ($visit->checkOut($lat, $lng, $acc, $error, !empty($_POST['complete_order']))) {
        Session::addMessageAfterRedirect(htmlescape(__('Check-out recorded.', 'serviceorder')));
    }
    Html::back();
} elseif (isset($_POST['onroute'])) {
    // Technician on the way: e-mail to the customer; with "whatsapp", this (new) tab goes to WhatsApp.
    $visit->check($id, UPDATE);
    $minutes = (int) ($_POST['eta_minutes'] ?? 30);
    if ($visit->onTheWay($minutes)) {
        Session::addMessageAfterRedirect(htmlescape(__('Customer told that you are on the way.', 'serviceorder')));
        $order = $visit->getParentOrder();
        if ($_POST['onroute'] === 'whatsapp' && $order !== null) {
            $wa = Visit::onTheWayWhatsapp($order, $visit->fields, $minutes);
            if ($wa !== '') {
                Html::redirect($wa);
            }
        }
    }
    Html::back();
} elseif (isset($_POST['cancel'])) {
    $visit->check($id, UPDATE);
    $visit->cancel();
    Html::back();
} elseif (isset($_POST['reopen'])) {
    $visit->check($id, UPDATE);
    $visit->reopen();
    Html::back();
} elseif (isset($_POST['attach'])) {
    $visit->check($id, UPDATE);
    if ($visit->attachReport()) {
        Session::addMessageAfterRedirect(htmlescape(__('Visit report attached to the order and to the ticket.', 'serviceorder')));
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('The visit report could not be attached.', 'serviceorder')), false, ERROR);
    }
    Html::back();
}

$visit->check($id, READ);
Html::header(Visit::getTypeName(1), '', 'helpdesk', ServiceOrder::class);
$visit->showVisitPage();
Html::footer();
