<?php

/**
 * -------------------------------------------------------------------------
 * Service Order plugin for GLPI
 * -------------------------------------------------------------------------
 * @license   GPL-3.0-or-later
 * @copyright Copyright (C) 2026 NivusTec
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Serviceorder;

use CommonDBChild;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of Photo for GLPI 12. */
    abstract class PhotoBase extends CommonDBChild
    {
        public static string $itemtype = ServiceOrder::class;
        public static string $items_id = 'plugin_serviceorder_serviceorders_id';
        public static string $rightname = 'plugin_serviceorder';
        public bool $dohistory = true;
    }
} else {
    /** @internal Properties of Photo for GLPI 11. */
    abstract class PhotoBase extends CommonDBChild
    {
        public static $itemtype = ServiceOrder::class;
        public static $items_id = 'plugin_serviceorder_serviceorders_id';
        public static $rightname = 'plugin_serviceorder';
        public $dohistory = true;
    }
}

/**
 * Photos of an order (equipment at check-in, during the service and at delivery).
 * Each upload is re-encoded as JPEG (EXIF/GPS removed, rotation applied, at most 1600 px)
 * and kept in the plugin documents folder, outside the web root; files are served by
 * front/photo.php (logged users) and front/public.php (customer page, visible photos only).
 */
class Photo extends PhotoBase
{
    public const STAGE_ENTRY = 'entry';
    public const STAGE_SERVICE = 'service';
    public const STAGE_DELIVERY = 'delivery';

    private const MAX_SIDE = 1600;
    private const THUMB_SIDE = 360;
    private const MAX_UPLOAD = 20 * 1024 * 1024;
    public const MAX_PER_ORDER = 60;

    public static function getTypeName($nb = 0)
    {
        return _n('Photo', 'Photos', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-camera';
    }

    /** @return array<string, string> */
    public static function getStages(): array
    {
        return [
            self::STAGE_ENTRY    => __('Before the service', 'serviceorder'),
            self::STAGE_SERVICE  => __('During the service', 'serviceorder'),
            self::STAGE_DELIVERY => __('After the service', 'serviceorder'),
        ];
    }

    // ------------------------------------------------------------------
    // Rights: follow the order (photos can be added at any stage, also after completion)
    // ------------------------------------------------------------------

    private function getParentOrder(): ?ServiceOrder
    {
        $order = new ServiceOrder();
        $id = (int) ($this->fields[static::$items_id] ?? $this->input[static::$items_id] ?? 0);
        return $id > 0 && $order->getFromDB($id) ? $order : null;
    }

    public function canCreateItem(): bool
    {
        $order = $this->getParentOrder();
        return $order !== null && $order->canUpdateItem();
    }

    public function canUpdateItem(): bool
    {
        return $this->canCreateItem();
    }

    public function canDeleteItem(): bool
    {
        return $this->canCreateItem();
    }

    public function canPurgeItem(): bool
    {
        return $this->canCreateItem();
    }

    // ------------------------------------------------------------------
    // Storage
    // ------------------------------------------------------------------

    public static function baseDir(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/serviceorder/photos';
    }

    /** Absolute path of the photo (or of its thumbnail); null when the file name is not valid. */
    public static function path(array $row, bool $thumb = false): ?string
    {
        $name = (string) ($row['filename'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $name)) {
            return null;
        }
        return sprintf('%s/%d/%s%s.jpg', self::baseDir(), (int) $row[static::$items_id], $name, $thumb ? '_t' : '');
    }

    /**
     * Stores the uploaded images in the order. Returns [number saved, problems].
     *
     * @param array<string, mixed> $files entry of $_FILES (multiple)
     * @return array{0: int, 1: string[]}
     */
    public static function addUploads(ServiceOrder $order, array $files, string $stage, string $caption, bool $is_public): array
    {
        $stage = array_key_exists($stage, self::getStages()) ? $stage : self::STAGE_SERVICE;
        $caption = mb_substr(trim($caption), 0, 255);
        $saved = 0;
        $errors = [];
        $current = countElementsInTable(self::getTable(), [static::$items_id => $order->getID()]);

        $names = (array) ($files['name'] ?? []);
        foreach (array_keys($names) as $i) {
            $error = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            $label = (string) $names[$i];
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($current + $saved >= self::MAX_PER_ORDER) {
                $errors[] = sprintf(__('Limit of %d photos per order reached.', 'serviceorder'), self::MAX_PER_ORDER);
                break;
            }
            if ($error !== UPLOAD_ERR_OK || (int) $files['size'][$i] > self::MAX_UPLOAD || !is_uploaded_file((string) $files['tmp_name'][$i])) {
                $errors[] = sprintf(__('%s: the file could not be uploaded (maximum 20 MB).', 'serviceorder'), $label);
                continue;
            }
            $stored = self::storeImage((string) $files['tmp_name'][$i], $order->getID());
            if (is_string($stored)) {
                $errors[] = sprintf('%s: %s', $label, $stored);
                continue;
            }
            $photo = new self();
            $id = $photo->add([
                static::$items_id => $order->getID(),
                'stage'           => $stage,
                'caption'         => $caption,
                'is_public'       => $is_public ? 1 : 0,
                'filename'        => $stored['filename'],
                'width'           => $stored['width'],
                'height'          => $stored['height'],
                'filesize'        => $stored['filesize'],
                'users_id'        => Session::getLoginUserID() ?: 0,
            ]);
            if ($id) {
                $saved++;
            } else {
                self::removeFiles([static::$items_id => $order->getID(), 'filename' => $stored['filename']]);
                $errors[] = sprintf(__('%s: the photo could not be saved.', 'serviceorder'), $label);
            }
        }
        return [$saved, $errors];
    }

    /**
     * Re-encodes an image as JPEG (photo + thumbnail). Returns the file data or an error message.
     *
     * @return array{filename: string, width: int, height: int, filesize: int}|string
     */
    private static function storeImage(string $tmp, int $orders_id): array|string
    {
        $image = self::decodeUpload($tmp);
        if (is_string($image)) {
            return $image;
        }

        $dir = self::baseDir() . '/' . $orders_id;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            unset($image);
            return __('the photo could not be saved.', 'serviceorder');
        }
        $name = bin2hex(random_bytes(16));
        $row = [static::$items_id => $orders_id, 'filename' => $name];
        [$w, $h] = self::writeJpeg($image, self::MAX_SIDE, (string) self::path($row), 82);
        self::writeJpeg($image, self::THUMB_SIDE, (string) self::path($row, true), 75);
        unset($image);

        $size = @filesize((string) self::path($row));
        if ($w === 0 || $size === false) {
            self::removeFiles($row);
            return __('the photo could not be saved.', 'serviceorder');
        }
        return ['filename' => $name, 'width' => $w, 'height' => $h, 'filesize' => $size];
    }

    /**
     * Reads an uploaded image (JPG, PNG, WEBP or GIF) and applies the rotation of phone pictures.
     * Returns the image or an error message. Also used by the receipts of the expenses.
     */
    public static function decodeUpload(string $tmp): \GdImage|string
    {
        $content = file_get_contents($tmp);
        $info = $content === false ? false : @getimagesizefromstring($content);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return __('only JPG, PNG, WEBP or GIF images are accepted.', 'serviceorder');
        }
        if ($info[0] * $info[1] > 50_000_000) {
            return __('image too large.', 'serviceorder');
        }
        $image = @imagecreatefromstring($content);
        if ($image === false) {
            return __('only JPG, PNG, WEBP or GIF images are accepted.', 'serviceorder');
        }

        // Phone pictures carry the rotation in EXIF: apply it, since EXIF is not kept.
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmp);
            $rotate = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($rotate !== 0 && ($rotated = imagerotate($image, $rotate, 0)) !== false) {
                unset($image);
                $image = $rotated;
            }
        }
        return $image;
    }

    /** @return array{0: int, 1: int} final width and height (0 on failure) */
    public static function writeJpeg(\GdImage $image, int $max, string $path, int $quality): array
    {
        [$w, $h] = [imagesx($image), imagesy($image)];
        $ratio = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $target = imagecreatetruecolor($nw, $nh);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255)); // transparent PNG on white
        imagecopyresampled($target, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = imagejpeg($target, $path, $quality);
        unset($target);
        return $ok ? [$nw, $nh] : [0, 0];
    }

    /** @param array<string, mixed> $row */
    private static function removeFiles(array $row): void
    {
        foreach ([false, true] as $thumb) {
            $path = self::path($row, $thumb);
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        // Only caption, stage and visibility can change; the file stays the same.
        $clean = ['id' => (int) $input['id']];
        if (array_key_exists('caption', $input)) {
            $clean['caption'] = mb_substr(trim((string) $input['caption']), 0, 255);
        }
        if (isset($input['stage']) && array_key_exists($input['stage'], self::getStages())) {
            $clean['stage'] = $input['stage'];
        }
        if (array_key_exists('is_public', $input)) {
            $clean['is_public'] = (int) (bool) $input['is_public'];
        }
        return $clean;
    }

    public function post_purgeItem()
    {
        self::removeFiles($this->fields);
        parent::post_purgeItem();
    }

    /** Removes all photo files of an order (used when the order is purged). */
    public static function purgeForOrder(int $orders_id): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        $DB->delete(self::getTable(), [static::$items_id => $orders_id]);
        $dir = self::baseDir() . '/' . $orders_id;
        if (is_dir($dir)) {
            foreach (glob($dir . '/*.jpg') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($dir);
        }
    }

    /** Removes the folder of all photos (plugin uninstall). */
    public static function uninstall(): void
    {
        $base = self::baseDir();
        if (!is_dir($base)) {
            return;
        }
        foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            foreach (glob($dir . '/*.jpg') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($dir);
        }
        @rmdir($base);
    }

    // ------------------------------------------------------------------
    // Reading
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    public static function getForOrder(int $orders_id, bool $public_only = false): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $where = [static::$items_id => $orders_id];
        if ($public_only) {
            $where['is_public'] = 1;
        }
        $rows = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'WHERE' => $where, 'ORDER' => ['date_creation', 'id']]) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        return $rows;
    }

    /**
     * Photos grouped by stage for the templates.
     *
     * @param callable(int, bool): string $url builds the address of a photo (id, thumbnail)
     * @return array<int, array<string, mixed>>
     */
    public static function groupByStage(array $rows, callable $url): array
    {
        $groups = [];
        foreach (self::getStages() as $key => $label) {
            $items = [];
            foreach ($rows as $row) {
                if ($row['stage'] === $key) {
                    $items[] = [
                        'id'        => (int) $row['id'],
                        'caption'   => (string) $row['caption'],
                        'is_public' => (int) $row['is_public'],
                        'stage'     => $key,
                        'date'      => \Html::convDateTime($row['date_creation']),
                        'user'      => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                        'url'       => $url((int) $row['id'], false),
                        'thumb'     => $url((int) $row['id'], true),
                    ];
                }
            }
            if ($items !== []) {
                $groups[] = ['stage' => $key, 'label' => $label, 'items' => $items];
            }
        }
        return $groups;
    }

    /** Sends the JPEG of a photo (thumbnail or full size) and ends the request. */
    public static function send(array $row, bool $thumb): never
    {
        $path = self::path($row, $thumb);
        if ($path === null || !is_file($path)) {
            $path = self::path($row, false);
        }
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    public static function internalUrl(int $id, bool $thumb): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/photo.php?id=' . $id . ($thumb ? '&thumb=1' : '');
    }

    // ------------------------------------------------------------------
    // Tab of the order
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof ServiceOrder && !$item->isNewItem() && ServiceOrder::canView()) {
            $count = $_SESSION['glpishow_count_on_tabs'] ? countElementsInTable(self::getTable(), [static::$items_id => $item->getID()]) : 0;
            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, $item::getType(), self::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof ServiceOrder) {
            return false;
        }
        $check = new self();
        $check->fields[static::$items_id] = $item->getID();
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        TemplateRenderer::getInstance()->display('@serviceorder/photos.html.twig', [
            'order'      => $item,
            'canedit'    => $check->canCreateItem(),
            'groups'     => self::groupByStage(self::getForOrder($item->getID()), [self::class, 'internalUrl']),
            'stages'     => self::getStages(),
            'default_stage' => $item->isClosed() ? self::STAGE_DELIVERY : (in_array((int) $item->fields['status'], [ServiceOrder::STATUS_OPEN, ServiceOrder::STATUS_SCHEDULED], true) ? self::STAGE_ENTRY : self::STAGE_SERVICE),
            'action'     => $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/photo.form.php',
            'max'        => self::MAX_PER_ORDER,
            'js'         => ServiceOrder::assetUrl('js/photos.js'),
        ]);
        return true;
    }
}
