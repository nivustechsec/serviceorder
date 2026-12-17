<?php

/**
 * Service Order plugin for GLPI - refund of the technicians: km × value of the km + expenses of the visits
 * of a month, with the receipts; PDF for the finance team; mark as paid (and undo).
 * @license GPL-3.0-or-later
 */

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Serviceorder\Refund;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, READ);

/** @var array<string, mixed> $CFG_GLPI */
global $CFG_GLPI;
$base = $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/refund.php';
$me = (int) Session::getLoginUserID();
// Without the refund right a technician sees only the own refund.
$all = Refund::canView();
$period = Refund::validPeriod($_REQUEST['period'] ?? null);
$users_id = $all ? (int) ($_REQUEST['users_id'] ?? 0) : $me;

if (isset($_POST['pay'])) {
    if (!Refund::canPay()) {
        throw new AccessDeniedHttpException();
    }
    $id = Refund::pay((int) $_POST['users_id'], $period, (string) ($_POST['comment'] ?? ''));
    if ($id > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Refund recorded as paid. Its visits and expenses can no longer change.', 'serviceorder')));
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Nothing pending to pay in this month.', 'serviceorder')), false, ERROR);
    }
    Html::back();
} elseif (isset($_POST['undo'])) {
    if (!Refund::canPay()) {
        throw new AccessDeniedHttpException();
    }
    if (Refund::undo((int) $_POST['refunds_id'])) {
        Session::addMessageAfterRedirect(htmlescape(__('Refund undone: its visits and expenses are pending again.', 'serviceorder')));
    }
    Html::back();
}

if (!empty($_GET['pdf']) && $users_id > 0) {
    $pdf = Refund::buildPdf($users_id, $period, (int) ($_GET['refund'] ?? 0));
    if ($pdf === '') {
        throw new NotFoundHttpException();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . (new Refund())->getPdfFilename($users_id, $period) . '"');
    header('Cache-Control: private, no-store');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    return;
}

$technicians = $all ? Refund::technicians($period) : [$me => getUserName($me)];
$months = [];
for ($i = 0; $i < 4; $i++) {
    $p = date('Y-m', strtotime(date('Y-m-01') . ' -' . $i . ' months'));
    $months[] = ['label' => Refund::periodLabel($p), 'url' => $base . '?' . http_build_query(['period' => $p, 'users_id' => $users_id ?: null]), 'active' => $p === $period];
}
$people = [];
foreach ($users_id > 0 ? [$users_id => getUserName($users_id)] : $technicians as $id => $name) {
    $people[] = Refund::month((int) $id, $period);
}

Html::header(Refund::getTypeName(Session::getPluralNumber()), '', 'helpdesk', ServiceOrder::class, 'refund');
TemplateRenderer::getInstance()->display('@serviceorder/refund.html.twig', [
    'action'      => $base,
    'period'      => $period,
    'period_label' => Refund::periodLabel($period),
    'months'      => $months,
    'users_id'    => $users_id,
    'technicians' => $technicians,
    'all'         => $all,
    'can_pay'     => Refund::canPay(),
    'people'      => $people,
]);
Html::footer();
