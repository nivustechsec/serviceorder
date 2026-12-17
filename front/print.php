<?php

/**
 * Service Order plugin for GLPI - printouts (A4 and 80 mm thermal receipt).
 * @license GPL-3.0-or-later
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Serviceorder\Photo;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, READ);

$order = new ServiceOrder();
$order->check((int) ($_GET['id'] ?? 0), READ);

$layout = ($_GET['layout'] ?? '') === 'thermal' ? 'thermal' : 'a4';

header('Content-Type: text/html; charset=UTF-8');
TemplateRenderer::getInstance()->display('@serviceorder/print.html.twig', [
    'layout' => $layout,
    'os'     => $order->getPrintableData(),
    'css'    => ServiceOrder::assetUrl('css/print.css'),
    // Printouts go to the customer: only the photos marked as visible to the customer.
    'photos' => Photo::groupByStage(Photo::getForOrder($order->getID(), true), [Photo::class, 'internalUrl']),
    'lang'   => substr((string) ($_SESSION['glpilanguage'] ?? 'en_GB'), 0, 2),
]);
