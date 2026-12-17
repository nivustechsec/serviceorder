<?php

/**
 * Service Order plugin for GLPI - photos of an order (upload, caption/visibility, removal).
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Serviceorder\Photo;
use GlpiPlugin\Serviceorder\ServiceOrder;

Session::checkRight(ServiceOrder::$rightname, UPDATE);

if (isset($_POST['upload'])) {
    $order = new ServiceOrder();
    $order->check((int) ($_POST['plugin_serviceorder_serviceorders_id'] ?? 0), UPDATE);
    $files = $_FILES['photos'] ?? [];
    // The camera button of phones posts its picture in a second field.
    if (!empty($_FILES['camera']['name'])) {
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
            $files[$key] = array_merge((array) ($files[$key] ?? []), (array) $_FILES['camera'][$key]);
        }
    }
    [$saved, $errors] = Photo::addUploads(
        $order,
        $files,
        (string) ($_POST['stage'] ?? ''),
        (string) ($_POST['caption'] ?? ''),
        !empty($_POST['is_public']),
    );
    foreach ($errors as $error) {
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    }
    if ($saved > 0) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(_n('%d photo added.', '%d photos added.', $saved, 'serviceorder'), $saved)));
    } elseif ($errors === []) {
        Session::addMessageAfterRedirect(htmlescape(__('Choose at least one photo.', 'serviceorder')), false, WARNING);
    }
} elseif (isset($_POST['update'])) {
    $photo = new Photo();
    $photo->check((int) $_POST['id'], UPDATE);
    $photo->update([
        'id'        => (int) $_POST['id'],
        'caption'   => (string) ($_POST['caption'] ?? ''),
        'stage'     => (string) ($_POST['stage'] ?? ''),
        'is_public' => !empty($_POST['is_public']) ? 1 : 0,
    ]);
} elseif (isset($_POST['purge'])) {
    $photo = new Photo();
    $photo->check((int) $_POST['id'], PURGE);
    $photo->delete(['id' => (int) $_POST['id']], true);
}
Html::back();
