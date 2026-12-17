<?php

/**
 * Service Order plugin for GLPI - reports of the service orders for a period (and CSV export).
 * @license GPL-3.0-or-later
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Serviceorder\Report;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, READ);

$report = new Report($_GET['from'] ?? null, $_GET['to'] ?? null);

if (($_GET['export'] ?? '') === 'csv') {
    $report->sendCsv();
    return;
}

/** @var array<string, mixed> $CFG_GLPI */
global $CFG_GLPI;
$base = $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/report.php';
$today = date('Y-m-d');
$presets = [
    __('This month', 'serviceorder')    => [date('Y-m-01'), $today],
    __('Last month', 'serviceorder')    => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    __('Last 30 days', 'serviceorder')  => [date('Y-m-d', strtotime('-29 days')), $today],
    __('This year', 'serviceorder')     => [date('Y-01-01'), $today],
];
$preset_links = [];
foreach ($presets as $label => [$from, $to]) {
    $preset_links[] = [
        'label'  => $label,
        'url'    => $base . '?' . http_build_query(['from' => $from, 'to' => $to]),
        'active' => $from === $report->from() && $to === $report->to(),
    ];
}

Html::header(__('Service order reports', 'serviceorder'), '', 'helpdesk', ServiceOrder::class);
TemplateRenderer::getInstance()->display('@serviceorder/report.html.twig', [
    'action'   => $base,
    'csv_url'  => $base . '?' . http_build_query(['from' => $report->from(), 'to' => $report->to(), 'export' => 'csv']),
    'presets'  => $preset_links,
    'r'        => $report->data(),
    'list_url' => ServiceOrder::getSearchURL(),
]);
Html::footer();
