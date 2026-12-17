<?php

/**
 * Service Order plugin for GLPI - lines of the quote (add, update, remove).
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\ServiceOrderItem;

Session::checkRight(ServiceOrderItem::$rightname, UPDATE);

$line = new ServiceOrderItem();

if (isset($_POST['add'])) {
    $line->check(-1, CREATE, $_POST);
    $line->add($_POST);
} elseif (isset($_POST['update'])) {
    $line->check((int) $_POST['id'], UPDATE);
    $line->update($_POST);
} elseif (isset($_POST['purge'])) {
    $line->check((int) $_POST['id'], PURGE);
    $line->delete(['id' => (int) $_POST['id']], true);
}
Html::back();
