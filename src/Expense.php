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
use Html;
use Log;
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of Expense for GLPI 12. */
    abstract class ExpenseBase extends CommonDBChild
    {
        public static string $itemtype = Visit::class;
        public static string $items_id = 'plugin_serviceorder_visits_id';
        public static string $rightname = 'plugin_serviceorder';
        public bool $dohistory = true;
    }
} else {
    /** @internal Properties of Expense for GLPI 11. */
    abstract class ExpenseBase extends CommonDBChild
    {
        public static $itemtype = Visit::class;
        public static $items_id = 'plugin_serviceorder_visits_id';
        public static $rightname = 'plugin_serviceorder';
        public $dohistory = true;
    }
}

/**
 * Expense of a visit (toll, parking, fuel, meal...) with its receipt: a picture (re-encoded as JPEG, like the
 * photos) or a PDF, kept in the plugin documents folder, outside the web root, and served by front/receipt.php.
 * The total of the expenses is kept in the visit (expense_amount). An expense paid back to the technician
 * (Refund) can no longer change.
 */
class Expense extends ExpenseBase
{
    public const TYPE_TOLL      = 'toll';
    public const TYPE_PARKING   = 'parking';
    public const TYPE_FUEL      = 'fuel';
    public const TYPE_MEAL      = 'meal';
    public const TYPE_TRANSPORT = 'transport';
    public const TYPE_LODGING   = 'lodging';
    public const TYPE_OTHER     = 'other';

    private const MAX_UPLOAD = 20 * 1024 * 1024;
    private const MAX_PDF = 10 * 1024 * 1024;
    private const MAX_SIDE = 1800;
    private const THUMB_SIDE = 360;
    /** Most expenses of one visit. */
    public const MAX_PER_VISIT = 30;

    public static function getTypeName($nb = 0)
    {
        return _n('Expense', 'Expenses', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-receipt';
    }

    /** @return array<string, string> */
    public static function getTypes(): array
    {
        return [
            self::TYPE_TOLL      => __('Toll', 'serviceorder'),
            self::TYPE_PARKING   => __('Parking', 'serviceorder'),
            self::TYPE_FUEL      => __('Fuel', 'serviceorder'),
            self::TYPE_MEAL      => __('Meal', 'serviceorder'),
            self::TYPE_TRANSPORT => __('Transport (bus, taxi, app)', 'serviceorder'),
            self::TYPE_LODGING   => __('Lodging', 'serviceorder'),
            self::TYPE_OTHER     => __('Other', 'serviceorder'),
        ];
    }

    // ------------------------------------------------------------------
    // Rights: like the photos, expenses can be added after the order is completed (the receipt often
    // comes later), but not on a cancelled visit nor once paid back.
    // ------------------------------------------------------------------

    public function getVisit(): ?Visit
    {
        $visit = new Visit();
        $id = (int) ($this->fields[static::$items_id] ?? $this->input[static::$items_id] ?? 0);
        return $id > 0 && $visit->getFromDB($id) ? $visit : null;
    }

    public static function canEditForVisit(Visit $visit): bool
    {
        $order = $visit->getParentOrder();
        return $order !== null
            && (int) $visit->fields['status'] !== Visit::STATUS_CANCELLED
            && $order->canUpdateItem();
    }

    public function isRefunded(): bool
    {
        return (int) ($this->fields['plugin_serviceorder_refunds_id'] ?? 0) > 0;
    }

    public function canCreateItem(): bool
    {
        $visit = $this->getVisit();
        return $visit !== null && self::canEditForVisit($visit);
    }

    public function canUpdateItem(): bool
    {
        return !$this->isRefunded() && $this->canCreateItem();
    }

    public function canDeleteItem(): bool
    {
        return $this->canUpdateItem();
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }

    public function canViewItem(): bool
    {
        $visit = $this->getVisit();
        if ($visit === null) {
            return false;
        }
        // The technician always sees the receipts of the own visits (refund report), and so do the refund managers.
        if ((int) $visit->fields['users_id_tech'] === (int) Session::getLoginUserID() || Refund::canView()) {
            return true;
        }
        return $visit->canViewItem();
    }

    // ------------------------------------------------------------------
    // Input
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = $this->cleanInput($input);
        if ((float) ($input['amount'] ?? 0) <= 0) {
            Session::addMessageAfterRedirect(htmlescape(__('Type the value of the expense.', 'serviceorder')), false, ERROR);
            return false;
        }
        $visits_id = (int) ($input[static::$items_id] ?? 0);
        if (countElementsInTable(self::getTable(), [static::$items_id => $visits_id]) >= self::MAX_PER_VISIT) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(__('Limit of %d expenses per visit reached.', 'serviceorder'), self::MAX_PER_VISIT)), false, ERROR);
            return false;
        }
        $input['type'] ??= self::TYPE_OTHER;
        $input['users_id'] = (int) Session::getLoginUserID();
        $input['plugin_serviceorder_refunds_id'] = 0;
        if (empty($input['date_expense'])) {
            $visit = $this->getVisit();
            $input['date_expense'] = date('Y-m-d', strtotime((string) ($visit?->fields['date_checkin'] ?: $visit?->fields['date_scheduled'] ?: self::now())));
        }
        return parent::prepareInputForAdd($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        unset($input[static::$items_id], $input['users_id']);
        $input = $this->cleanInput($input);
        if (array_key_exists('amount', $input) && (float) $input['amount'] <= 0) {
            unset($input['amount']);
        }
        return parent::prepareInputForUpdate($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function cleanInput(array $input): array
    {
        // Set by the plugin only (receipt file and refund), straight in the database: never from a form.
        unset($input['receipt_name'], $input['receipt_type'], $input['receipt_size'], $input['plugin_serviceorder_refunds_id']);
        if (array_key_exists('type', $input) && !array_key_exists((string) $input['type'], self::getTypes())) {
            $input['type'] = self::TYPE_OTHER;
        }
        if (array_key_exists('amount', $input)) {
            $input['amount'] = max(0, min(1000000, round(Money::parse($input['amount']), 2)));
        }
        if (array_key_exists('note', $input)) {
            $input['note'] = mb_substr(trim((string) $input['note']), 0, 255);
        }
        if (array_key_exists('date_expense', $input)) {
            $value = substr(trim((string) $input['date_expense']), 0, 10);
            $input['date_expense'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
        }
        return $input;
    }

    private static function now(): string
    {
        return $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    public function post_addItem()
    {
        parent::post_addItem();
        self::syncVisit((int) $this->fields[static::$items_id]);
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        if (array_intersect(['amount', 'type', 'note'], $this->updates) !== []) {
            self::syncVisit((int) $this->fields[static::$items_id]);
        }
    }

    public function post_purgeItem()
    {
        self::removeFiles($this->fields);
        self::syncVisit((int) $this->fields[static::$items_id]);
        parent::post_purgeItem();
    }

    /**
     * Keeps the total and the description of the expenses in the visit (reports, PDF and task on the ticket);
     * on a finished visit the task on the ticket follows.
     */
    public static function syncVisit(int $visits_id): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        $total = 0.0;
        $notes = [];
        foreach (self::getForVisit($visits_id) as $row) {
            $total += (float) $row['amount'];
            $label = self::getTypes()[$row['type']] ?? '';
            $notes[] = trim($label . ((string) $row['note'] !== '' ? ': ' . $row['note'] : ''));
        }
        $DB->update(Visit::getTable(), [
            'expense_amount' => round($total, 4),
            'expense_note'   => mb_substr(implode('; ', $notes), 0, 255),
        ], ['id' => $visits_id]);

        $visit = new Visit();
        if ($visit->getFromDB($visits_id) && (int) $visit->fields['status'] === Visit::STATUS_DONE) {
            $visit->syncTicketTask();
        }
    }

    // ------------------------------------------------------------------
    // Receipt
    // ------------------------------------------------------------------

    public static function baseDir(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/serviceorder/receipts';
    }

    /** Absolute path of the receipt (or of its thumbnail, images only); null without a valid receipt. */
    public static function path(array $row, bool $thumb = false): ?string
    {
        $name = (string) ($row['receipt_name'] ?? '');
        $type = (string) ($row['receipt_type'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $name) || !in_array($type, ['jpg', 'pdf'], true) || ($thumb && $type !== 'jpg')) {
            return null;
        }
        return sprintf('%s/%d/%s%s.%s', self::baseDir(), (int) $row[static::$items_id], $name, $thumb ? '_t' : '', $type);
    }

    public function hasReceipt(): bool
    {
        $path = self::path($this->fields);
        return $path !== null && is_file($path);
    }

    /**
     * Stores the uploaded receipt (picture or PDF) of the expense, replacing the previous one.
     * Returns '' when saved, otherwise the problem.
     *
     * @param array<string, mixed> $file entry of $_FILES (single)
     */
    public function storeReceipt(array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > self::MAX_UPLOAD || !is_uploaded_file($tmp)) {
            return __('The receipt could not be uploaded (maximum 20 MB for pictures, 10 MB for PDF).', 'serviceorder');
        }
        $visits_id = (int) $this->fields[static::$items_id];
        $dir = self::baseDir() . '/' . $visits_id;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return __('The receipt could not be saved.', 'serviceorder');
        }
        $name = bin2hex(random_bytes(16));

        $head = (string) file_get_contents($tmp, false, null, 0, 5);
        if ($head === '%PDF-') {
            if ((int) $file['size'] > self::MAX_PDF) {
                return __('The receipt could not be uploaded (maximum 20 MB for pictures, 10 MB for PDF).', 'serviceorder');
            }
            $row = [static::$items_id => $visits_id, 'receipt_name' => $name, 'receipt_type' => 'pdf'];
            if (!copy($tmp, (string) self::path($row))) {
                return __('The receipt could not be saved.', 'serviceorder');
            }
        } else {
            $image = Photo::decodeUpload($tmp);
            if (is_string($image)) {
                return __('Send a picture (JPG, PNG, WEBP) or a PDF of the receipt.', 'serviceorder');
            }
            $row = [static::$items_id => $visits_id, 'receipt_name' => $name, 'receipt_type' => 'jpg'];
            [$w] = Photo::writeJpeg($image, self::MAX_SIDE, (string) self::path($row), 85);
            Photo::writeJpeg($image, self::THUMB_SIDE, (string) self::path($row, true), 75);
            unset($image);
            if ($w === 0) {
                self::removeFiles($row);
                return __('The receipt could not be saved.', 'serviceorder');
            }
        }
        $size = (int) @filesize((string) self::path($row));

        $old = $this->fields;
        /** @var \DBmysql $DB */
        global $DB;
        $DB->update(self::getTable(), [
            'receipt_name' => $name,
            'receipt_type' => $row['receipt_type'],
            'receipt_size' => $size,
            'date_mod'     => self::now(),
        ], ['id' => $this->getID()]);
        self::removeFiles($old);
        $this->getFromDB($this->getID());
        Log::history($this->getID(), self::class, [0, '', __('Receipt attached.', 'serviceorder')], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        return '';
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

    /** Sends the receipt (picture or PDF) and ends the request. */
    public static function send(array $row, bool $thumb): never
    {
        $path = $thumb ? (self::path($row, true) ?? self::path($row)) : self::path($row);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $pdf = str_ends_with($path, '.pdf');
        header('Content-Type: ' . ($pdf ? 'application/pdf' : 'image/jpeg'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . sprintf('comprovante-%d.%s', (int) $row['id'], $pdf ? 'pdf' : 'jpg') . '"');
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
        readfile($path);
        exit;
    }

    public static function receiptUrl(int $id, bool $thumb = false): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/receipt.php?id=' . $id . ($thumb ? '&thumb=1' : '');
    }

    /** Removes all expenses and receipts of a visit (visit purged). */
    public static function deleteForVisit(int $visits_id): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        $DB->delete(self::getTable(), [static::$items_id => $visits_id]);
        $dir = self::baseDir() . '/' . $visits_id;
        if (is_dir($dir)) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($dir);
        }
    }

    /** Removes the folder of all receipts (plugin uninstall). */
    public static function uninstall(): void
    {
        $base = self::baseDir();
        if (!is_dir($base)) {
            return;
        }
        foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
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
    public static function getForVisit(int $visits_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $rows = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'WHERE' => [static::$items_id => $visits_id], 'ORDER' => ['date_expense', 'id']]) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        return $rows;
    }

    /**
     * Expense as shown in the visit page, the refund report and its PDF.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function present(array $row): array
    {
        $path = self::path($row);
        $has = $path !== null && is_file($path);
        return [
            'id'          => (int) $row['id'],
            'type'        => (string) $row['type'],
            'type_label'  => self::getTypes()[$row['type']] ?? (string) $row['type'],
            'amount'      => (float) $row['amount'],
            'amount_display' => Money::format((float) $row['amount']),
            'amount_input' => number_format((float) $row['amount'], 2, '.', ''),
            'note'        => (string) $row['note'],
            'date'        => Html::convDate($row['date_expense']),
            'has_receipt' => $has,
            'receipt_pdf' => $has && $row['receipt_type'] === 'pdf',
            'receipt_url' => $has ? self::receiptUrl((int) $row['id']) : '',
            'thumb_url'   => $has && $row['receipt_type'] === 'jpg' ? self::receiptUrl((int) $row['id'], true) : '',
            'refunded'    => (int) $row['plugin_serviceorder_refunds_id'] > 0,
        ];
    }

    /**
     * Expenses of a visit for the visit page.
     *
     * @return array{items: list<array<string, mixed>>, total: string, missing: int}
     */
    public static function presentForVisit(int $visits_id): array
    {
        $items = [];
        $total = 0.0;
        $missing = 0;
        foreach (self::getForVisit($visits_id) as $row) {
            $item = self::present($row);
            $items[] = $item;
            $total += $item['amount'];
            $missing += $item['has_receipt'] ? 0 : 1;
        }
        return ['items' => $items, 'total' => Money::format($total), 'missing' => $missing];
    }
}
