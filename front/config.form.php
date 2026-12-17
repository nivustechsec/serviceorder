<?php

/**
 * Service Order plugin for GLPI - settings: company data, logo and texts of the printouts.
 * @license GPL-3.0-or-later
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Serviceorder\Money;
use GlpiPlugin\Serviceorder\ServiceOrder;
use GlpiPlugin\Serviceorder\Settings;

Session::checkRight('config', UPDATE);

if (isset($_POST['save'])) {
    $errors = Settings::save($_POST, $_FILES['logo'] ?? null);
    foreach ($errors as $error) {
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    }
    if ($errors === []) {
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'serviceorder')));
    }
    Html::back();
}

/** @var DBmysql $DB */
/** @var array<string, mixed> $CFG_GLPI */
global $DB, $CFG_GLPI;
$last = $DB->request([
    'SELECT' => ['id'],
    'FROM'   => ServiceOrder::getTable(),
    'WHERE'  => ['is_deleted' => 0],
    'ORDER'  => 'id DESC',
    'LIMIT'  => 1,
])->current();

Html::header(__('Service order settings', 'serviceorder'), '', 'config', 'plugin');
TemplateRenderer::getInstance()->display('@serviceorder/settings.html.twig', [
    'action'   => $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/config.form.php',
    'values'   => Settings::get(),
    'km_rate_display' => Settings::kmRate() > 0 ? Money::format(Settings::kmRate()) : '',
    'max'      => Settings::maxLengths(),
    'logo'     => Settings::logoDataUri(),
    'preview'  => $last ? [
        'a4'      => ServiceOrder::printUrl((int) $last['id'], 'a4'),
        'thermal' => ServiceOrder::printUrl((int) $last['id'], 'thermal'),
    ] : null,
]);
Html::footer();
