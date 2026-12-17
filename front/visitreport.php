<?php

/**
 * Service Order plugin for GLPI - PDF report of a visit (opened in the browser, to print or share).
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Visit;

Session::checkRight(Visit::$rightname, READ);

$visit = new Visit();
$visit->check((int) ($_GET['id'] ?? 0), READ);

$pdf = $visit->buildReportPdf();
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $visit->getReportFilename() . '"');
header('Cache-Control: private, no-store');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
