<?php

/**
 * Service Order plugin for GLPI - customer page, opened without a GLPI account.
 *
 * Access: the random token of the order (48 hex characters) in "t" and, when enabled in the settings,
 * a one-time code sent to the e-mail of the order (AccessCode): until then only number and status are shown. The customer sees the order,
 * the next visit, the visits done and, with the values on, the quote, and approves or rejects a quote waiting for approval. The POST goes through the CSRF
 * check of GLPI (token of this anonymous session).
 * @license GPL-3.0-or-later
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Serviceorder\AccessCode;
use GlpiPlugin\Serviceorder\Compat;
use GlpiPlugin\Serviceorder\Photo;
use GlpiPlugin\Serviceorder\ServiceOrder;

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=UTF-8');

global $CFG_GLPI;

// Fixed address of this page: in GLPI 11 SCRIPT_NAME is the front controller (index.php).
$self = $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/public.php';
$token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
$order = new ServiceOrder();
$found = $order->getFromToken($token);
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$unlocked = $found && AccessCode::isVerified($order);
$back = static fn(string $r): string => $self . '?t=' . rawurlencode($token) . '&r=' . $r;

// Photo of the order marked as visible to the customer.
if (isset($_GET['photo'])) {
    $photos = $unlocked ? Photo::getForOrder($order->getID(), true) : [];
    $row = $photos[(int) $_GET['photo']] ?? null;
    if ($row === null) {
        http_response_code(404);
        return;
    }
    Photo::send($row, !empty($_GET['thumb']));
}

$message = null;
// Access code: send / check. Messages travel in the session (post/redirect/get).
if ($found && !$unlocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['send_code'])) {
        $error = AccessCode::send($order, $ip);
        $_SESSION['plugin_serviceorder_flash'] = $error ?? '';
        header('Location: ' . $back($error === null ? 'sent' : 'code_error'), true, 303);
        return;
    }
    if (isset($_POST['verify_code'])) {
        $error = AccessCode::verify($order, (string) ($_POST['code'] ?? ''), $ip);
        $_SESSION['plugin_serviceorder_flash'] = $error ?? '';
        header('Location: ' . ($error === null ? $self . '?t=' . rawurlencode($token) : $back('code_error')), true, 303);
        return;
    }
    http_response_code(403);
    return;
}
if ($unlocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['answer'] ?? '');
    $ok = in_array($action, ['approve', 'reject'], true) && $order->recordCustomerAnswer(
        $action === 'approve',
        (string) ($_POST['name'] ?? ''),
        (string) ($_POST['comment'] ?? ''),
        (string) ($_POST['signature'] ?? ''),
        $ip,
    );
    // Post/redirect/get: a reload never answers twice.
    header('Location: ' . $back($ok ? 'ok' : 'error'), true, 303);
    return;
}
$flash = (string) ($_SESSION['plugin_serviceorder_flash'] ?? '');
unset($_SESSION['plugin_serviceorder_flash']);
if (isset($_GET['r'])) {
    $message = in_array($_GET['r'], ['ok', 'error', 'sent', 'code_error'], true) ? $_GET['r'] : null;
}
$email = $found ? AccessCode::emailFor($order) : '';

if (!$found) {
    http_response_code(404);
}
TemplateRenderer::getInstance()->display('@serviceorder/public.html.twig', [
    'found'     => $found,
    'locked'    => $found && !$unlocked,
    'gate'      => $found && !$unlocked ? [
        'email'      => $email !== '' ? AccessCode::mask($email) : '',
        'has_code'   => AccessCode::hasActiveCode($order),
        'wait'       => AccessCode::waitSeconds($order),
        'flash'      => $flash,
        'minutes'    => AccessCode::VALID_MINUTES,
    ] : null,
    'os'        => $found ? ($unlocked ? $order->getPrintableData() : $order->getLockedData()) : null,
    'token'     => $token,
    'csrf'      => Compat::csrfToken(),
    'message'   => $message,
    'can_answer' => $unlocked && (int) $order->fields['approval_status'] === ServiceOrder::APPROVAL_PENDING,
    'css'       => ServiceOrder::assetUrl('css/public.css'),
    'js'        => ServiceOrder::assetUrl('js/signature.js'),
    'js_public' => ServiceOrder::assetUrl('js/public.js'),
    'action'    => $self,
    'photos'    => $unlocked ? Photo::groupByStage(
        Photo::getForOrder($order->getID(), true),
        static fn(int $id, bool $thumb): string => $self . '?t=' . rawurlencode($token) . '&photo=' . $id . ($thumb ? '&thumb=1' : ''),
    ) : [],
]);
