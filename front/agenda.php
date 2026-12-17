<?php

/**
 * Service Order plugin for GLPI - agenda: visits of a day for a technician (or the whole team),
 * with address, map, phone and check-in/check-out.
 * @license GPL-3.0-or-later
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Serviceorder\ServiceOrder;
use GlpiPlugin\Serviceorder\Settings;
use GlpiPlugin\Serviceorder\Visit;

Session::checkRight(ServiceOrder::$rightname, READ);

/** @var array<string, mixed> $CFG_GLPI */
global $CFG_GLPI;

$date = (string) ($_GET['date'] ?? '');
$parsed = DateTime::createFromFormat('!Y-m-d', $date);
if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
    $date = date('Y-m-d');
}
$tech = isset($_GET['tech']) ? max(0, (int) $_GET['tech']) : (int) Session::getLoginUserID();

$base = $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/agenda.php';
$link = static fn(string $d): string => $base . '?' . http_build_query(['date' => $d, 'tech' => $tech]);
$weekdays = [__('Sunday'), __('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday')];

$agenda = Visit::getAgenda($date, $tech);

Html::header(__('Agenda', 'serviceorder'), '', 'helpdesk', ServiceOrder::class);
TemplateRenderer::getInstance()->display('@serviceorder/agenda.html.twig', [
    'action'    => $base,
    'date'      => $date,
    'title'     => $weekdays[(int) date('w', strtotime($date))] . ', ' . Html::convDate($date),
    'is_today'  => $date === date('Y-m-d'),
    'prev'      => $link(date('Y-m-d', strtotime($date . ' -1 day'))),
    'next'      => $link(date('Y-m-d', strtotime($date . ' +1 day'))),
    'today'     => $link(date('Y-m-d')),
    'tech'      => $tech,
    'techs'     => Visit::getAgendaTechnicians(),
    'agenda'    => $agenda,
    // Route of the day in Google Maps: for one technician (the whole team would mix the routes).
    'route'     => $tech > 0 ? Visit::dayRoute($agenda['day']) : null,
    'form_url'  => Visit::getFormURL(),
    'gps'       => Settings::value('visit_gps') === '1',
    'eta_choices' => Visit::ETA_CHOICES,
    'visit_js'  => ServiceOrder::assetUrl('js/visit.js'),
    'list_url'  => ServiceOrder::getSearchURL(),
    'planning_url' => Session::haveRightsOr('planning', [Planning::READMY, Planning::READGROUP, Planning::READALL])
        ? Planning::getSearchURL()
        : '',
]);
Html::footer();
