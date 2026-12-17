<?php

/**
 * Service Order plugin for GLPI - expenses of a visit: add (with the receipt), attach the receipt later,
 * change and remove.
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Expense;

Session::checkRight(Expense::$rightname, READ);

$expense = new Expense();
$id = (int) ($_POST['id'] ?? 0);
$file = isset($_FILES['receipt']) && is_array($_FILES['receipt']) ? $_FILES['receipt'] : null;
$keep = static function (Expense $expense, ?array $file): void {
    if ($file === null) {
        return;
    }
    $problem = $expense->storeReceipt($file);
    if ($problem !== '') {
        Session::addMessageAfterRedirect(htmlescape($problem), false, ERROR);
    }
};

if (isset($_POST['add'])) {
    $expense->check(-1, CREATE, $_POST);
    if ($expense->add($_POST)) {
        $keep($expense, $file);
        Session::addMessageAfterRedirect(htmlescape(__('Expense added.', 'serviceorder')));
    }
} elseif (isset($_POST['receipt_upload'])) {
    $expense->check($id, UPDATE);
    if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        Session::addMessageAfterRedirect(htmlescape(__('Choose the picture or the PDF of the receipt.', 'serviceorder')), false, ERROR);
    } else {
        $keep($expense, $file);
    }
} elseif (isset($_POST['update'])) {
    $expense->check($id, UPDATE);
    $expense->update($_POST);
} elseif (isset($_POST['purge'])) {
    $expense->check($id, PURGE);
    $expense->delete(['id' => $id], true);
}
Html::back();
