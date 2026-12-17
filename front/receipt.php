<?php

/**
 * Service Order plugin for GLPI - sends the receipt of an expense (picture or PDF) to a logged user who can see it.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Expense;

Session::checkLoginUser();

$expense = new Expense();
if (!$expense->getFromDB((int) ($_GET['id'] ?? 0))) {
    http_response_code(404);
    exit;
}
if (!$expense->canViewItem()) {
    http_response_code(403);
    exit;
}
Expense::send($expense->fields, !empty($_GET['thumb']));
