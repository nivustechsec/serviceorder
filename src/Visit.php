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
use Document;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use Html;
use Log;
use Planning;
use Session;
use TCPDF;
use Ticket;
use TicketTask;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of Visit for GLPI 12. */
    abstract class VisitBase extends CommonDBChild
    {
        public static string $itemtype = ServiceOrder::class;
        public static string $items_id = 'plugin_serviceorder_serviceorders_id';
        public static string $rightname = 'plugin_serviceorder';
        public bool $dohistory = true;
        /** The signature image does not go into the history (only who signed and when). */
        public array $history_blacklist = ['signature', 'date_mod'];
    }
} else {
    /** @internal Properties of Visit for GLPI 11. */
    abstract class VisitBase extends CommonDBChild
    {
        public static $itemtype = ServiceOrder::class;
        public static $items_id = 'plugin_serviceorder_serviceorders_id';
        public static $rightname = 'plugin_serviceorder';
        public $dohistory = true;
        /** The signature image does not go into the history (only who signed and when). */
        public $history_blacklist = ['signature', 'date_mod'];
    }
}

/**
 * Visit of a field service order: schedule (date, technician, planned duration), check-in and check-out
 * on site (time and, when the browser gives it, the GPS position), travel (km, travel time, expenses),
 * work done and signature of who received the service. The signed visit report is a PDF attached to the
 * order and to its ticket.
 */
class Visit extends VisitBase
{
    use VisitPlanning;

    public const STATUS_SCHEDULED = 1;
    public const STATUS_ON_SITE   = 2;
    public const STATUS_DONE      = 3;
    public const STATUS_CANCELLED = 4;

    /** Photos of the visit in the PDF report (taken between check-in and check-out). */
    private const REPORT_PHOTOS = 6;

    /** Set while the plugin itself writes computed fields (check-in/out, report): the form never can. */
    private bool $internal = false;

    public static function getTypeName($nb = 0)
    {
        return _n('Visit', 'Visits', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-map-pin';
    }

    /** @return array<int, string> */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_SCHEDULED => __('Scheduled', 'serviceorder'),
            self::STATUS_ON_SITE   => __('On site', 'serviceorder'),
            self::STATUS_DONE      => __('Done', 'serviceorder'),
            self::STATUS_CANCELLED => __('Cancelled', 'serviceorder'),
        ];
    }

    public static function getStatusColor(int $status): string
    {
        return match ($status) {
            self::STATUS_SCHEDULED => '#7c4dff',
            self::STATUS_ON_SITE   => '#0ca678',
            self::STATUS_DONE      => '#2b8a3e',
            self::STATUS_CANCELLED => '#e03131',
            default                => '#868e96',
        };
    }

    private static function now(): string
    {
        return $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------------
    // Rights: follow the order (no visit is changed once the order is completed or cancelled)
    // ------------------------------------------------------------------

    public function getParentOrder(): ?ServiceOrder
    {
        $order = new ServiceOrder();
        $id = (int) ($this->fields[static::$items_id] ?? $this->input[static::$items_id] ?? 0);
        return $id > 0 && $order->getFromDB($id) ? $order : null;
    }

    public function canCreateItem(): bool
    {
        $order = $this->getParentOrder();
        return $order !== null && !$order->isClosed() && $order->canUpdateItem();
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
        // A visit paid back to the technician stays (the refund points to it).
        return $this->canCreateItem()
            && (int) ($this->fields['plugin_serviceorder_refunds_id'] ?? 0) === 0
            && countElementsInTable(Expense::getTable(), [Expense::$items_id => $this->getID(), ['NOT' => ['plugin_serviceorder_refunds_id' => 0]]]) === 0;
    }

    public function canViewItem(): bool
    {
        $order = $this->getParentOrder();
        return $order !== null && $order->canViewItem();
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
        $order = new ServiceOrder();
        if (!$order->getFromDB((int) ($input[static::$items_id] ?? 0))) {
            return false;
        }
        if (empty($input['date_scheduled'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Choose the date and time of the visit.', 'serviceorder')), false, ERROR);
            return false;
        }
        $input['status'] = self::STATUS_SCHEDULED;
        if (empty($input['users_id_tech'])) {
            $input['users_id_tech'] = (int) $order->fields['users_id_tech'] ?: (int) Session::getLoginUserID();
        }
        $input['duration_planned'] ??= Settings::defaultVisitMinutes();
        $this->warnIfBusy($input);
        return parent::prepareInputForAdd($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        unset($input[static::$items_id]);
        $input = $this->cleanInput($input);
        // New date, duration or technician for a visit still to happen: warn if the technician is busy.
        if ((int) $this->fields['status'] === self::STATUS_SCHEDULED) {
            foreach (['date_scheduled', 'duration_planned', 'users_id_tech'] as $field) {
                if (array_key_exists($field, $input) && (string) $input[$field] !== (string) $this->fields[$field]) {
                    $this->warnIfBusy($input);
                    break;
                }
            }
        }
        return parent::prepareInputForUpdate($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function cleanInput(array $input): array
    {
        if ($this->internal) {
            return $input;
        }
        $input = $this->planInput($input);
        // Computed by the check-in, the check-out and the report: never taken from a form.
        foreach (
            ['status', 'date_onroute', 'date_eta', 'date_checkin', 'checkin_latitude', 'checkin_longitude', 'checkin_accuracy', 'date_checkout',
                'checkout_latitude', 'checkout_longitude', 'checkout_accuracy', 'signature', 'signature_date', 'documents_id', 'tickettasks_id'] as $field
        ) {
            unset($input[$field]);
        }
        if (array_key_exists('date_scheduled', $input)) {
            $value = trim((string) $input['date_scheduled']);
            $time = $value === '' ? false : strtotime($value);
            $input['date_scheduled'] = $time === false ? null : date('Y-m-d H:i:00', $time);
        }
        if (array_key_exists('duration_planned', $input)) {
            $input['duration_planned'] = max(5, min(1440, (int) $input['duration_planned']));
        }
        if (array_key_exists('users_id_tech', $input)) {
            $input['users_id_tech'] = max(0, (int) $input['users_id_tech']);
        }
        // Kept by the expenses (sum and description of each one), since 0.16.0.
        unset($input['expense_amount'], $input['expense_note'], $input['plugin_serviceorder_refunds_id']);
        // The km of a visit already paid back to the technician no longer changes.
        if (
            array_key_exists('travel_km', $input) && (int) ($this->fields['plugin_serviceorder_refunds_id'] ?? 0) > 0
            && round(Money::parse($input['travel_km']), 2) != round((float) $this->fields['travel_km'], 2)
        ) {
            unset($input['travel_km']);
            Session::addMessageAfterRedirect(htmlescape(__('The km of this visit was already paid back to the technician and was not changed.', 'serviceorder')), false, WARNING);
        }
        if (array_key_exists('travel_km', $input)) {
            $input['travel_km'] = max(0, min(100000, round(Money::parse($input['travel_km']), 2)));
        }
        if (array_key_exists('travel_minutes', $input)) {
            $input['travel_minutes'] = max(0, min(1440, (int) $input['travel_minutes']));
        }
        if (array_key_exists('expense_amount', $input)) {
            $input['expense_amount'] = max(0, Money::parse($input['expense_amount']));
        }
        foreach (['expense_note' => 255, 'signature_name' => 255, 'work_done' => 10000, 'comment' => 10000] as $field => $max) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim(str_replace("\r\n", "\n", (string) $input[$field])), 0, $max);
            }
        }

        // Signature drawn on the visit page by who received the service.
        $drawn = (string) ($input['_signature'] ?? '');
        if ($drawn !== '') {
            $png = ServiceOrder::sanitizeSignature($drawn);
            if ($png === null) {
                Session::addMessageAfterRedirect(htmlescape(__('The signature could not be read and was not saved.', 'serviceorder')), false, ERROR);
            } elseif (trim((string) ($input['signature_name'] ?? $this->fields['signature_name'] ?? '')) === '') {
                Session::addMessageAfterRedirect(htmlescape(__('Type the name of who signs: the signature was not saved.', 'serviceorder')), false, ERROR);
            } else {
                $input['signature'] = $png;
                $input['signature_date'] = self::now();
            }
        }
        if (!empty($input['_clear_signature'])) {
            $input['signature'] = null;
            $input['signature_name'] = null;
            $input['signature_date'] = null;
        }
        return $input;
    }

    /** Writes computed fields (status, check-in/out, report) bypassing the form cleaning. */
    private function internalUpdate(array $values): bool
    {
        $this->internal = true;
        try {
            return (bool) $this->update(['id' => $this->getID()] + $values);
        } finally {
            $this->internal = false;
        }
    }

    public function post_addItem()
    {
        parent::post_addItem();
        $orders_id = (int) $this->fields[static::$items_id];
        self::refreshOrder($orders_id);
        $order = new ServiceOrder();
        if ($order->getFromDB($orders_id)) {
            // The checklist of the type of service chosen in the order comes with every new visit.
            if ((int) ($order->fields['plugin_serviceorder_checklists_id'] ?? 0) > 0) {
                VisitCheck::apply($this->getID(), (int) $order->fields['plugin_serviceorder_checklists_id']);
            }
            if ((int) $order->fields['status'] === ServiceOrder::STATUS_OPEN) {
                $order->update(['id' => $orders_id, 'status' => ServiceOrder::STATUS_SCHEDULED]);
            }
            Notifications::raise(NotificationTargetServiceOrder::EVENT_VISIT_SCHEDULED, $order, ['visit_id' => $this->getID()]);
        }
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $orders_id = (int) $this->fields[static::$items_id];
        if (array_intersect(['date_scheduled', 'users_id_tech', 'status'], $this->updates) !== []) {
            self::refreshOrder($orders_id);
        }
        // Moved to another date or technician: the "on the way" of the old schedule no longer applies.
        if (
            !empty($this->fields['date_onroute'])
            && (int) $this->fields['status'] === self::STATUS_SCHEDULED
            && array_intersect(['date_scheduled', 'users_id_tech'], $this->updates) !== []
        ) {
            /** @var \DBmysql $DB */
            global $DB;
            $DB->update(self::getTable(), ['date_onroute' => null, 'date_eta' => null], ['id' => $this->getID()]);
            $this->fields['date_onroute'] = null;
            $this->fields['date_eta'] = null;
        }
        // A new date or technician for a visit still to happen: the customer and the technician are told again.
        if (
            (int) $this->fields['status'] === self::STATUS_SCHEDULED
            && array_intersect(['date_scheduled', 'users_id_tech'], $this->updates) !== []
        ) {
            $order = new ServiceOrder();
            if ($order->getFromDB($orders_id)) {
                Notifications::raise(NotificationTargetServiceOrder::EVENT_VISIT_SCHEDULED, $order, ['visit_id' => $this->getID()]);
            }
        }
        // Signed after the check-out: the report goes to the order and to the ticket (before the check-out
        // it waits for it, so the report has the departure time).
        if (
            in_array('signature', $this->updates, true)
            && (int) $this->fields['status'] === self::STATUS_DONE
            && !$this->internal
        ) {
            $this->autoAttach();
        }
        // Visit corrected after the check-out: the task on the ticket follows.
        if (
            (int) $this->fields['status'] === self::STATUS_DONE
            && !$this->internal
            && array_intersect(['work_done', 'travel_km', 'travel_minutes', 'expense_amount', 'expense_note', 'signature_name'], $this->updates) !== []
        ) {
            $this->syncTicketTask();
        }
    }

    /** Attaches the report when the visit is signed and the setting is on. */
    private function autoAttach(): void
    {
        if (empty($this->fields['signature']) || Settings::value('attach_report') !== '1') {
            return;
        }
        if ($this->attachReport()) {
            Session::addMessageAfterRedirect(htmlescape($this->reportAttachedMessage()));
        }
    }

    /** "Attached to the order", and "to the ticket" only when the order has one. */
    public function reportAttachedMessage(): string
    {
        $order = $this->getParentOrder();
        return $order !== null && (int) $order->fields['tickets_id'] > 0
            ? __('Visit report attached to the order and to the ticket.', 'serviceorder')
            : __('Visit report attached to the order.', 'serviceorder');
    }

    public function post_purgeItem()
    {
        VisitCheck::deleteForVisit($this->getID());
        Expense::deleteForVisit($this->getID());
        self::refreshOrder((int) $this->fields[static::$items_id]);
        parent::post_purgeItem();
    }

    /** Keeps "next visit" of the order up to date (first visit still to happen). */
    public static function refreshOrder(int $orders_id): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        $next = self::getNextForOrder($orders_id);
        $DB->update(ServiceOrder::getTable(), ['date_next_visit' => $next['date_scheduled'] ?? null], ['id' => $orders_id]);
    }

    // ------------------------------------------------------------------
    // Actions on site
    // ------------------------------------------------------------------

    /**
     * Position given by the browser, kept only when it is a real coordinate.
     *
     * @return array{lat: ?float, lng: ?float, acc: int}
     */
    private static function position(mixed $lat, mixed $lng, mixed $acc): array
    {
        $lat = is_numeric($lat) ? (float) $lat : null;
        $lng = is_numeric($lng) ? (float) $lng : null;
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return ['lat' => null, 'lng' => null, 'acc' => 0];
        }
        return ['lat' => round($lat, 7), 'lng' => round($lng, 7), 'acc' => max(0, min(100000, (int) round((float) $acc)))];
    }

    /** Text of the position for the history: accuracy, or why there is none. */
    private static function positionText(array $pos, string $error): string
    {
        if ($pos['lat'] !== null) {
            return sprintf(__('GPS ±%d m', 'serviceorder'), $pos['acc']);
        }
        return match ($error) {
            'off'      => __('GPS off in the settings', 'serviceorder'),
            'insecure' => __('no GPS: the browser only gives the location on HTTPS', 'serviceorder'),
            'denied'   => __('no GPS: location denied in the browser', 'serviceorder'),
            'timeout'  => __('no GPS: the location did not arrive in time', 'serviceorder'),
            default    => __('no GPS', 'serviceorder'),
        };
    }

    private function orderHistory(string $message): void
    {
        Log::history((int) $this->fields[static::$items_id], ServiceOrder::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /** Arrival on site: time and position; the order goes to "In progress". */
    public function checkIn(mixed $lat, mixed $lng, mixed $acc, string $error): bool
    {
        if ((int) $this->fields['status'] !== self::STATUS_SCHEDULED) {
            return false;
        }
        $pos = self::position($lat, $lng, $acc);
        $now = self::now();
        if (
            !$this->internalUpdate([
                'status'            => self::STATUS_ON_SITE,
                'date_checkin'      => $now,
                'checkin_latitude'  => $pos['lat'],
                'checkin_longitude' => $pos['lng'],
                'checkin_accuracy'  => $pos['acc'],
            ])
        ) {
            return false;
        }
        $this->orderHistory(sprintf(
            __('Check-in at %1$s by %2$s (%3$s).', 'serviceorder'),
            Html::convDateTime($now),
            getUserName((int) Session::getLoginUserID()),
            self::positionText($pos, $error),
        ));
        $order = $this->getParentOrder();
        if ($order !== null && in_array((int) $order->fields['status'], [ServiceOrder::STATUS_OPEN, ServiceOrder::STATUS_SCHEDULED, ServiceOrder::STATUS_ON_HOLD], true)) {
            $order->update(['id' => $order->getID(), 'status' => ServiceOrder::STATUS_IN_PROGRESS]);
        }
        return true;
    }

    /** Departure: time and position; with $complete the order becomes "Completed". */
    public function checkOut(mixed $lat, mixed $lng, mixed $acc, string $error, bool $complete): bool
    {
        if ((int) $this->fields['status'] !== self::STATUS_ON_SITE) {
            return false;
        }
        // Required items of the checklist must be done or marked as not applicable before leaving.
        $pending = VisitCheck::pendingRequired($this->getID());
        if ($pending !== []) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Check-out not done: required items of the checklist are pending: %s.', 'serviceorder'),
                implode(', ', $pending)
            )), false, ERROR);
            return false;
        }
        $pos = self::position($lat, $lng, $acc);
        $now = self::now();
        if (
            !$this->internalUpdate([
                'status'             => self::STATUS_DONE,
                'date_checkout'      => $now,
                'km_rate'            => Settings::kmRate(),
                'checkout_latitude'  => $pos['lat'],
                'checkout_longitude' => $pos['lng'],
                'checkout_accuracy'  => $pos['acc'],
            ])
        ) {
            return false;
        }
        $this->orderHistory(sprintf(
            __('Check-out at %1$s by %2$s, %3$s on site (%4$s).', 'serviceorder'),
            Html::convDateTime($now),
            getUserName((int) Session::getLoginUserID()),
            self::formatMinutes(self::onSiteMinutes($this->fields)),
            self::positionText($pos, $error),
        ));
        $this->autoAttach();
        $this->syncTicketTask();
        $order = $this->getParentOrder();
        if ($complete && $order !== null && !$order->isClosed()) {
            $order->update(['id' => $order->getID(), 'status' => ServiceOrder::STATUS_DONE]);
        }
        return true;
    }

    /** Minutes offered for the expected arrival. */
    public const ETA_CHOICES = [10, 15, 20, 30, 45, 60, 90, 120];

    /**
     * Technician on the way: keeps the time and the expected arrival, writes the history of the order and
     * e-mails the customer (notification "Technician on the way"). Pressed again, updates the arrival.
     */
    public function onTheWay(int $minutes): bool
    {
        if ((int) $this->fields['status'] !== self::STATUS_SCHEDULED) {
            return false;
        }
        $minutes = max(5, min(600, $minutes));
        $now = self::now();
        $eta = date('Y-m-d H:i:s', strtotime($now) + 60 * $minutes);
        if (!$this->internalUpdate(['date_onroute' => $now, 'date_eta' => $eta])) {
            return false;
        }
        $this->orderHistory(sprintf(
            __('%1$s on the way at %2$s, expected arrival around %3$s.', 'serviceorder'),
            getUserName((int) ($this->fields['users_id_tech'] ?: Session::getLoginUserID())),
            date('H:i', strtotime($now)),
            date('H:i', strtotime($eta))
        ));
        $order = $this->getParentOrder();
        if ($order !== null) {
            Notifications::raise(NotificationTargetServiceOrder::EVENT_ON_THE_WAY, $order, ['visit_id' => $this->getID()]);
        }
        return true;
    }

    /** True while the technician is on the way (told the customer and not arrived yet). */
    public static function isOnTheWay(array $row): bool
    {
        return (int) $row['status'] === self::STATUS_SCHEDULED && !empty($row['date_onroute']);
    }

    /** wa.me link telling the customer the technician is on the way, or '' without a usable phone. */
    public static function onTheWayWhatsapp(ServiceOrder $order, array $row, int $minutes): string
    {
        $number = ServiceOrder::whatsappNumber((string) $order->fields['customer_phone']);
        if ($number === '') {
            return '';
        }
        $eta = !empty($row['date_eta']) ? strtotime((string) $row['date_eta']) : strtotime(self::now()) + 60 * $minutes;
        $message = sprintf(
            __("Hello %1\$s! This is %2\$s, technician of the service order %3\$s. I am on my way, expected arrival around %4\$s.\nFollow it up here: %5\$s", 'serviceorder'),
            trim((string) $order->fields['customer_name']) ?: __('customer', 'serviceorder'),
            getUserName((int) ($row['users_id_tech'] ?: Session::getLoginUserID())),
            $order->getNumber(),
            date('H:i', $eta),
            $order->getPublicUrl()
        );
        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }

    /**
     * Order completed or cancelled: its visits still to happen are cancelled, so they leave the agenda and the
     * planning (a closed order can no longer change them). Returns how many.
     */
    public static function cancelPendingForOrder(int $orders_id, string $reason): int
    {
        /** @var \DBmysql $DB */
        global $DB;
        $count = 0;
        $visit = new self();
        $rows = iterator_to_array($DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => [static::$items_id => $orders_id, 'status' => self::STATUS_SCHEDULED],
        ]));
        foreach ($rows as $row) {
            if (
                $visit->getFromDB((int) $row['id'])
                && $visit->internalUpdate(['status' => self::STATUS_CANCELLED, 'date_onroute' => null, 'date_eta' => null])
            ) {
                $visit->orderHistory(sprintf(__('Visit #%1$d cancelled: %2$s', 'serviceorder'), $visit->getRank(), $reason));
                $count++;
            }
        }
        if ($count > 0) {
            self::refreshOrder($orders_id);
        }
        return $count;
    }

    /** Fixes data of older versions: visits still "scheduled" in orders already completed or cancelled. */
    public static function cancelPendingOfClosedOrders(): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        $closed = array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'],
            'FROM'   => ServiceOrder::getTable(),
            'WHERE'  => ['status' => ServiceOrder::CLOSED_STATUSES],
        ])), 'id');
        if ($closed === []) {
            return;
        }
        $DB->update(
            self::getTable(),
            ['status' => self::STATUS_CANCELLED, 'date_onroute' => null, 'date_eta' => null],
            [static::$items_id => $closed, 'status' => self::STATUS_SCHEDULED]
        );
        $DB->update(ServiceOrder::getTable(), ['date_next_visit' => null], ['id' => $closed]);
    }

    public function cancel(): bool
    {
        if ((int) $this->fields['status'] !== self::STATUS_SCHEDULED) {
            return false;
        }
        return $this->internalUpdate(['status' => self::STATUS_CANCELLED]);
    }

    public function reopen(): bool
    {
        if ((int) $this->fields['status'] !== self::STATUS_CANCELLED) {
            return false;
        }
        return $this->internalUpdate(['status' => self::STATUS_SCHEDULED]);
    }

    // ------------------------------------------------------------------
    // Reading
    // ------------------------------------------------------------------

    /** Minutes between check-in and check-out (0 while not both). */
    public static function onSiteMinutes(array $row): int
    {
        if (empty($row['date_checkin']) || empty($row['date_checkout'])) {
            return 0;
        }
        // A finished visit counts at least 1 minute, so it never shows as "no time on site".
        return max(1, (int) round((strtotime((string) $row['date_checkout']) - strtotime((string) $row['date_checkin'])) / 60));
    }

    public static function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '—';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $h > 0 ? sprintf('%dh %02dmin', $h, $m) : sprintf('%d min', $m);
    }

    public static function formatKm(float $km): string
    {
        return Html::formatNumber($km, false, $km == floor($km) ? 0 : 1) . ' km';
    }

    /** Map of a recorded position (check-in or check-out), '' without position. */
    public static function positionUrl(mixed $lat, mixed $lng): string
    {
        return is_numeric($lat) && is_numeric($lng)
            ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat . ',' . $lng)
            : '';
    }

    /**
     * First visit still to happen of an order, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function getNextForOrder(int $orders_id): ?array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $row = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [static::$items_id => $orders_id, 'status' => self::STATUS_SCHEDULED, ['NOT' => ['date_scheduled' => null]]],
            'ORDER' => ['date_scheduled', 'id'],
            'LIMIT' => 1,
        ])->current();
        return $row ?: null;
    }

    /** Number of the visit inside its order (1, 2, 3…). */
    public function getRank(): int
    {
        return countElementsInTable(self::getTable(), [
            static::$items_id => (int) $this->fields[static::$items_id],
            'id'              => ['<=', $this->getID()],
        ]);
    }

    /**
     * Visit as shown in lists, printouts and the customer page.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function present(array $row, int $rank = 0): array
    {
        $status = (int) $row['status'];
        $minutes = self::onSiteMinutes($row);
        $end = !empty($row['date_scheduled']) ? date('Y-m-d H:i:s', strtotime((string) $row['date_scheduled']) + 60 * (int) $row['duration_planned']) : null;
        return [
            'id'             => (int) $row['id'],
            'rank'           => $rank,
            'status'         => $status,
            'status_label'   => self::getStatuses()[$status] ?? '',
            'status_color'   => self::getStatusColor($status),
            'date_scheduled' => Html::convDateTime($row['date_scheduled']),
            'time_start'     => !empty($row['date_scheduled']) ? date('H:i', strtotime((string) $row['date_scheduled'])) : '',
            'time_end'       => $end !== null ? date('H:i', strtotime($end)) : '',
            'duration'       => self::formatMinutes((int) $row['duration_planned']),
            'technician'     => $row['users_id_tech'] ? getUserName((int) $row['users_id_tech']) : '',
            'checkin'        => Html::convDateTime($row['date_checkin']),
            'checkin_map'    => self::positionUrl($row['checkin_latitude'], $row['checkin_longitude']),
            'checkin_acc'    => (int) $row['checkin_accuracy'],
            'checkout'       => Html::convDateTime($row['date_checkout']),
            'checkout_map'   => self::positionUrl($row['checkout_latitude'], $row['checkout_longitude']),
            'checkout_acc'   => (int) $row['checkout_accuracy'],
            'on_site'        => self::formatMinutes($minutes),
            'on_site_minutes' => $minutes,
            'travel_km'      => (float) $row['travel_km'],
            'travel_km_display' => (float) $row['travel_km'] > 0 ? self::formatKm((float) $row['travel_km']) : '—',
            'travel_minutes' => (int) $row['travel_minutes'],
            'travel_display' => self::formatMinutes((int) $row['travel_minutes']),
            'expense'        => (float) $row['expense_amount'],
            'expense_display' => (float) $row['expense_amount'] > 0 ? Money::format((float) $row['expense_amount']) : '—',
            'expense_note'   => (string) $row['expense_note'],
            'work_done'      => (string) $row['work_done'],
            'signature'      => (string) $row['signature'],
            'signature_name' => (string) $row['signature_name'],
            'signature_date' => Html::convDateTime($row['signature_date']),
            'documents_id'   => (int) $row['documents_id'],
            'on_the_way'     => self::isOnTheWay($row),
            'onroute_time'   => !empty($row['date_onroute']) ? date('H:i', strtotime((string) $row['date_onroute'])) : '',
            'eta_time'       => !empty($row['date_eta']) ? date('H:i', strtotime((string) $row['date_eta'])) : '',
            'url'            => self::getFormURLWithID((int) $row['id']),
            'report_url'     => self::reportUrl((int) $row['id']),
        ];
    }

    public static function reportUrl(int $id): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/visitreport.php?id=' . $id;
    }

    /**
     * Visits of an order (not cancelled) and their totals, for printouts and the customer page.
     *
     * @return array{visits: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public static function getPrintableForOrder(int $orders_id, bool $with_cancelled = false): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $where = [static::$items_id => $orders_id];
        if (!$with_cancelled) {
            $where['NOT'] = ['status' => self::STATUS_CANCELLED];
        }
        $visits = [];
        $rank = 0;
        $minutes = $travel = 0;
        $km = $expense = 0.0;
        $done = 0;
        foreach ($DB->request(['FROM' => self::getTable(), 'WHERE' => $where, 'ORDER' => 'id']) as $row) {
            $rank++;
            $visit = self::present($row, $rank);
            $visits[] = $visit;
            $minutes += $visit['on_site_minutes'];
            $travel += $visit['travel_minutes'];
            $km += $visit['travel_km'];
            $expense += $visit['expense'];
            $done += $visit['status'] === self::STATUS_DONE ? 1 : 0;
        }
        return [
            'visits' => $visits,
            'totals' => [
                'count'    => count($visits),
                'done'     => $done,
                'on_site'  => self::formatMinutes($minutes),
                'travel'   => self::formatMinutes($travel),
                'km'       => $km > 0 ? self::formatKm($km) : '—',
                'expense'  => $expense > 0 ? Money::format($expense) : '—',
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Tab of the order and page of a visit
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof ServiceOrder && !$item->isNewItem() && ServiceOrder::canView()) {
            $count = $_SESSION['glpishow_count_on_tabs']
                ? countElementsInTable(self::getTable(), [static::$items_id => $item->getID(), 'NOT' => ['status' => self::STATUS_CANCELLED]])
                : 0;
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
        $data = self::getPrintableForOrder($item->getID(), true);
        TemplateRenderer::getInstance()->display('@serviceorder/visits.html.twig', [
            'order'     => $item,
            'visits'    => $data['visits'],
            'totals'    => $data['totals'],
            'canedit'   => $check->canCreateItem(),
            'closed'    => $item->isClosed(),
            'form_url'  => self::getFormURL(),
            'default_minutes' => Settings::defaultVisitMinutes(),
            'default_tech'    => (int) $item->fields['users_id_tech'] ?: (int) Session::getLoginUserID(),
        ]);
        return true;
    }

    /** Page of one visit: check-in/out, travel, work done, signature and report. */
    public function showVisitPage(): void
    {
        $order = $this->getParentOrder();
        if ($order === null) {
            return;
        }
        $os = $order->getPrintableData();
        TemplateRenderer::getInstance()->display('@serviceorder/visit.html.twig', [
            'item'        => $this,
            'v'           => self::present($this->fields, $this->getRank()),
            'os'          => $os,
            'order_url'   => ServiceOrder::getFormURLWithID($order->getID()),
            'os_entity'   => (int) $order->fields['entities_id'],
            'canedit'     => $this->canUpdateItem(),
            'form_url'    => self::getFormURL(),
            'gps'         => Settings::value('visit_gps') === '1',
            'eta_choices' => self::ETA_CHOICES,
            'has_whatsapp' => ServiceOrder::whatsappNumber((string) $order->fields['customer_phone']) !== '',
            'ticket_id'   => (int) $order->fields['tickets_id'],
            'document_url' => (int) $this->fields['documents_id'] > 0 ? Document::getFormURLWithID((int) $this->fields['documents_id']) : '',
            'visit_js'    => ServiceOrder::assetUrl('js/visit.js'),
            'signature_js' => ServiceOrder::assetUrl('js/signature.js'),
            'checklist'   => VisitCheck::present($this->getID()),
            'checklists'  => Checklist::getActiveForEntity((int) $order->fields['entities_id']),
            'checklist_locked' => VisitCheck::hasAnswers($this->getID()),
            'expenses'     => Expense::presentForVisit($this->getID()),
            'expense_edit' => Expense::canEditForVisit($this),
            'expense_types' => Expense::getTypes(),
            'expense_url'  => Expense::getFormURL(),
            'expense_date' => date('Y-m-d', strtotime((string) ($this->fields['date_checkin'] ?: $this->fields['date_scheduled'] ?: self::now()))),
            'visit_refunded' => (int) ($this->fields['plugin_serviceorder_refunds_id'] ?? 0) > 0,
        ]);
    }

    // ------------------------------------------------------------------
    // Agenda
    // ------------------------------------------------------------------

    /**
     * Visits of a day (and, for today, visits of past days never checked in), for one technician or all.
     *
     * @return array{day: list<array<string, mixed>>, late: list<array<string, mixed>>}
     */
    public static function getAgenda(string $date, int $users_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $v = self::getTable();
        $o = ServiceOrder::getTable();
        $base = ['o.is_deleted' => 0] + getEntitiesRestrictCriteria('o', '', '', true);
        if ($users_id > 0) {
            $base['v.users_id_tech'] = $users_id;
        }
        $query = static fn(array $where): array => [
            'SELECT'     => ['v.*'],
            'FROM'       => $v . ' AS v',
            'INNER JOIN' => [$o . ' AS o' => ['ON' => ['v' => static::$items_id, 'o' => 'id']]],
            'WHERE'      => $base + $where,
            'ORDER'      => ['v.date_scheduled', 'v.id'],
            'LIMIT'      => 200,
        ];
        $day = $DB->request($query([
            ['v.date_scheduled' => ['>=', $date . ' 00:00:00']],
            ['v.date_scheduled' => ['<=', $date . ' 23:59:59']],
            'NOT' => ['v.status' => self::STATUS_CANCELLED],
        ]));
        $late = [];
        if ($date === date('Y-m-d')) {
            $late = $DB->request($query([
                'v.status' => [self::STATUS_SCHEDULED, self::STATUS_ON_SITE],
                ['v.date_scheduled' => ['<', $date . ' 00:00:00']],
            ]));
        }
        return ['day' => self::agendaRows($day), 'late' => self::agendaRows($late)];
    }

    /** @return list<array<string, mixed>> */
    private static function agendaRows(iterable $rows): array
    {
        $out = [];
        $orders = [];
        foreach ($rows as $row) {
            $id = (int) $row[static::$items_id];
            if (!isset($orders[$id])) {
                $order = new ServiceOrder();
                $orders[$id] = $order->getFromDB($id) ? $order : null;
            }
            $order = $orders[$id];
            if ($order === null) {
                continue;
            }
            $visit = self::present($row);
            $defect = trim((string) $order->fields['reported_defect']);
            $phone = trim((string) $order->fields['customer_phone']);
            $wa = ServiceOrder::whatsappNumber($phone);
            $check = new self();
            $check->fields = $row;
            $out[] = $visit + [
                'order_number' => $order->getNumber(),
                'order_url'    => ServiceOrder::getFormURLWithID($id),
                'order_status' => ServiceOrder::getStatuses()[(int) $order->fields['status']] ?? '',
                'customer'     => (string) $order->fields['customer_name'],
                'phone'        => $phone,
                'phone_link'   => $phone !== '' ? 'tel:' . preg_replace('/[^0-9+]/', '', $phone) : '',
                'whatsapp'     => $wa !== '' ? 'https://wa.me/' . $wa : '',
                'address'      => $order->getServiceAddress(),
                'map_url'      => $order->getMapUrl(),
                'route_point'  => $order->getRoutePoint(),
                'problem'      => mb_strlen($defect) > 180 ? mb_substr($defect, 0, 180) . '…' : $defect,
                'equipment'    => trim((string) $order->fields['equipment']),
                'date_short'   => !empty($row['date_scheduled']) ? date('d/m', strtotime((string) $row['date_scheduled'])) : '',
                'canedit'      => $check->canUpdateItem(),
                'has_whatsapp' => $wa !== '',
            ];
        }
        return $out;
    }

    /** Stops of one Google Maps link: destination + 9 waypoints (Maps URLs limit). */
    private const ROUTE_STOPS = 10;

    /**
     * Route of the day in Google Maps: the visits still to do (scheduled or on site) in the order of the
     * agenda, starting from where the device is. More than 10 stops are split into several links, each one
     * starting from the last stop of the previous. Visits without an address stay out of the route.
     *
     * @param list<array<string, mixed>> $rows rows of getAgenda()
     * @return array{links: list<array{url: string, from: int, to: int}>, stops: int, skipped: list<string>}
     */
    public static function dayRoute(array $rows): array
    {
        $points = [];
        $skipped = [];
        foreach ($rows as $row) {
            if (!in_array((int) $row['status'], [self::STATUS_SCHEDULED, self::STATUS_ON_SITE], true)) {
                continue;
            }
            $point = trim((string) ($row['route_point'] ?? ''));
            if ($point === '') {
                $skipped[] = (string) $row['order_number'];
                continue;
            }
            // The same place twice in a row (two orders at the same address) is one stop.
            if ($points === [] || end($points) !== $point) {
                $points[] = $point;
            }
        }

        // Up to 10 stops per link; Maps URLs are limited to 2,048 characters, so long addresses mean fewer
        // stops in a link. Each next link starts from the last stop of the previous one.
        $links = [];
        $origin = '';
        $i = 0;
        $n = count($points);
        while ($i < $n) {
            $take = min(self::ROUTE_STOPS, $n - $i);
            do {
                $stops = array_slice($points, $i, $take);
                $url = self::routeUrl($origin, $stops);
                $take--;
            } while (strlen($url) > 2048 && $take >= 1);
            $count = count($stops);
            $links[] = ['url' => $url, 'from' => $i + 1, 'to' => $i + $count];
            $origin = (string) end($stops);
            $i += $count;
        }
        return ['links' => $links, 'stops' => count($points), 'skipped' => $skipped];
    }

    /** Google Maps directions link (no origin: Maps starts from the location of the device). */
    private static function routeUrl(string $origin, array $stops): string
    {
        if ($stops === []) {
            return '';
        }
        $params = ['api' => '1'];
        if ($origin !== '') {
            $params['origin'] = $origin;
        }
        $params['destination'] = (string) end($stops);
        $waypoints = array_slice($stops, 0, -1);
        if ($waypoints !== []) {
            $params['waypoints'] = implode('|', $waypoints);
        }
        $params['travelmode'] = 'driving';
        return 'https://www.google.com/maps/dir/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Technicians offered in the filter of the agenda: those with visits in the visible entities, and the user.
     *
     * @return array<int, string>
     */
    public static function getAgendaTechnicians(): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $techs = [];
        $me = (int) Session::getLoginUserID();
        $techs[$me] = getUserName($me);
        foreach (
            $DB->request([
                'SELECT'     => ['v.users_id_tech'],
                'DISTINCT'   => true,
                'FROM'       => self::getTable() . ' AS v',
                'INNER JOIN' => [ServiceOrder::getTable() . ' AS o' => ['ON' => ['v' => static::$items_id, 'o' => 'id']]],
                'WHERE'      => ['o.is_deleted' => 0, ['v.users_id_tech' => ['>', 0]]] + getEntitiesRestrictCriteria('o', '', '', true),
            ]) as $row
        ) {
            $techs[(int) $row['users_id_tech']] = getUserName((int) $row['users_id_tech']);
        }
        asort($techs);
        return $techs;
    }

    // ------------------------------------------------------------------
    // Visit report (PDF)
    // ------------------------------------------------------------------

    /** PDF of the visit report: order, visit, work done, parts used, photos of the visit and signature. */
    public function buildReportPdf(): string
    {
        $order = $this->getParentOrder();
        if ($order === null) {
            return '';
        }
        $os = $order->getPrintableData();
        $visit = self::present($this->fields, $this->getRank());
        $b64 = static fn(string $data_uri): string => (string) preg_replace('#^data:image/[a-z]+;base64,#', '', $data_uri);

        $photos = [];
        if (!empty($this->fields['date_checkin'])) {
            $from = strtotime((string) $this->fields['date_checkin']) - 15 * 60;
            $to = strtotime((string) ($this->fields['date_checkout'] ?: self::now())) + 15 * 60;
            foreach (Photo::getForOrder($order->getID(), true) as $row) {
                $time = strtotime((string) $row['date_creation']);
                $path = Photo::path($row, true);
                if ($time >= $from && $time <= $to && $path !== null && is_file($path)) {
                    $photos[] = ['data' => base64_encode((string) file_get_contents($path)), 'caption' => (string) $row['caption']];
                    if (count($photos) >= self::REPORT_PHOTOS) {
                        break;
                    }
                }
            }
        }

        $html = TemplateRenderer::getInstance()->render('@serviceorder/visit_report.html.twig', [
            'os'        => $os,
            'v'         => $visit,
            'logo'      => $b64($os['company']['logo']),
            'signature' => $b64($visit['signature']),
            'photos'    => $photos,
            'checklist' => VisitCheck::present($this->getID()),
            'generated' => Html::convDateTime(self::now()),
        ]);

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCreator('Service Order (GLPI)');
        $pdf->SetTitle(sprintf(__('Visit report %1$s #%2$d', 'serviceorder'), $os['number'], $visit['rank']));
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
        return (string) $pdf->Output('', 'S');
    }

    public function getReportFilename(): string
    {
        $order = $this->getParentOrder();
        return sprintf('%s-%s-%d.pdf', $order !== null ? $order->getNumber() : 'OS', __('visit', 'serviceorder'), $this->getRank());
    }

    /**
     * Saves the PDF report as a GLPI document linked to the order and to its ticket (the same document is
     * updated when the report is generated again). Returns false when it could not be saved.
     */
    /**
     * Done task on the ticket of the order: duration = time on site, text = visit, times, travel and work done.
     * Created at the check-out and updated when the visit is corrected later (never a second task).
     */
    public function syncTicketTask(): bool
    {
        /** @var \DBmysql $DB */
        global $DB;
        if (Settings::value('ticket_task') !== '1' || (int) $this->fields['status'] !== self::STATUS_DONE) {
            return false;
        }
        $order = $this->getParentOrder();
        $tickets_id = $order !== null ? (int) $order->fields['tickets_id'] : 0;
        $ticket = new Ticket();
        if ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id) || (int) $ticket->fields['is_deleted'] === 1) {
            return false;
        }
        $task = new TicketTask();
        $tasks_id = (int) ($this->fields['tickettasks_id'] ?? 0);
        $exists = $tasks_id > 0 && $task->getFromDB($tasks_id) && (int) $task->fields['tickets_id'] === $tickets_id;
        if (!$exists && in_array((int) $ticket->fields['status'], Ticket::getClosedStatusArray(), true)) {
            Session::addMessageAfterRedirect(
                htmlescape(__('The ticket is closed: no task was created for this visit.', 'serviceorder')),
                false,
                WARNING
            );
            return false;
        }

        $input = [
            'tickets_id' => $tickets_id,
            'content'    => $this->ticketTaskContent($order),
            'actiontime' => 60 * self::onSiteMinutes($this->fields),
            'state'      => Planning::DONE,
        ];
        if ($exists) {
            $ok = (bool) $task->update(['id' => $tasks_id] + $input);
        } else {
            $tech = (int) $this->fields['users_id_tech'] ?: (int) Session::getLoginUserID();
            $tasks_id = (int) $task->add($input + [
                'users_id_tech' => $tech,
                'is_private'    => !empty($_SESSION['glpitask_private']) ? 1 : 0,
            ]);
            $ok = $tasks_id > 0;
            if ($ok) {
                $DB->update(self::getTable(), ['tickettasks_id' => $tasks_id], ['id' => $this->getID()]);
                $this->fields['tickettasks_id'] = $tasks_id;
                $this->orderHistory(sprintf(
                    __('Task added to ticket %1$d for visit #%2$d (%3$s).', 'serviceorder'),
                    $tickets_id,
                    $this->getRank(),
                    self::formatMinutes(self::onSiteMinutes($this->fields))
                ));
                Session::addMessageAfterRedirect(htmlescape(sprintf(__('Task added to ticket %d.', 'serviceorder'), $tickets_id)));
            }
        }
        return $ok;
    }

    /** HTML text of the task on the ticket. */
    private function ticketTaskContent(ServiceOrder $order): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        $v = self::present($this->fields, $this->getRank());
        $url = rtrim((string) $CFG_GLPI['url_base'], '/') . ServiceOrder::getFormURLWithID($order->getID(), false);
        $p = static fn(string $label, string $value): string => '<p><strong>' . htmlescape($label) . ':</strong> ' . htmlescape($value) . '</p>';

        $html = '<p><strong>' . htmlescape(sprintf(__('Field visit #%1$d of %2$s', 'serviceorder'), $v['rank'], $order->getNumber()))
            . '</strong> · <a href="' . htmlescape($url) . '">' . htmlescape(__('Open the order', 'serviceorder')) . '</a></p>';
        $html .= $p(__('On site', 'serviceorder'), sprintf(
            __('%1$s to %2$s (%3$s)', 'serviceorder'),
            $v['checkin'],
            $v['checkout'],
            $v['on_site']
        ));
        $address = $order->getServiceAddress();
        if ($address !== '') {
            $html .= $p(__('Service address', 'serviceorder'), $address);
        }
        $travel = [];
        if ($v['travel_km'] > 0) {
            $travel[] = self::formatKm((float) $v['travel_km']);
        }
        if ($v['travel_minutes'] > 0) {
            $travel[] = $v['travel_display'];
        }
        if ($v['expense'] > 0) {
            $travel[] = sprintf(__('expenses %s', 'serviceorder'), $v['expense_display'])
                . ($v['expense_note'] !== '' ? ' (' . $v['expense_note'] . ')' : '');
        }
        if ($travel !== []) {
            $html .= $p(__('Travel', 'serviceorder'), implode(' · ', $travel));
        }
        $work = trim($v['work_done']);
        $html .= '<p><strong>' . htmlescape(__('Work done', 'serviceorder')) . ':</strong><br>'
            . ($work !== '' ? nl2br(htmlescape($work)) : '—') . '</p>';
        $checklist = VisitCheck::present($this->getID());
        if ($checklist['total'] > 0) {
            $lines = [];
            foreach ($checklist['items'] as $item) {
                $mark = match ($item['state']) {
                    VisitCheck::STATE_DONE => '✔',
                    VisitCheck::STATE_NA   => '—',
                    default                => '☐',
                };
                $lines[] = $mark . ' ' . htmlescape($item['name'])
                    . ($item['state'] === VisitCheck::STATE_NA ? ' (' . htmlescape($item['state_label']) . ')' : '')
                    . ($item['note'] !== '' ? ': ' . htmlescape($item['note']) : '');
            }
            $html .= '<p><strong>' . htmlescape(sprintf(
                __('Checklist %1$s: %2$d of %3$d done', 'serviceorder'),
                $checklist['name'],
                $checklist['done'],
                $checklist['total']
            )) . '</strong><br>' . implode('<br>', $lines) . '</p>';
        }
        if ($v['signature_name'] !== '') {
            $html .= $p(__('Received by', 'serviceorder'), $v['signature_name']);
        }
        return $html;
    }

    /**
     * Puts back the messages of the session as they were, plus only the errors added since.
     *
     * @param array<int, array<int, string>> $before
     */
    private static function keepOnlyNewErrors(array $before): void
    {
        $now = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $errors = array_values(array_diff($now[ERROR] ?? [], $before[ERROR] ?? []));
        if ($errors !== []) {
            $before[ERROR] = array_merge($before[ERROR] ?? [], $errors);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $before;
    }

    public function attachReport(): bool
    {
        /** @var \DBmysql $DB */
        global $DB;
        $order = $this->getParentOrder();
        $pdf = $this->buildReportPdf();
        if ($order === null || $pdf === '') {
            return false;
        }
        $prefix = bin2hex(random_bytes(8)) . '_';
        $filename = $this->getReportFilename();
        if (file_put_contents(GLPI_TMP_DIR . '/' . $prefix . $filename, $pdf) === false) {
            return false;
        }
        $files = ['_filename' => [$prefix . $filename], '_prefix_filename' => [$prefix]];

        // GLPI tells about the folder it creates and the file it copies ("Document copy succeeded."): of no use
        // to the technician, so only its errors are kept.
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $doc = new Document();
        $docs_id = (int) $this->fields['documents_id'];
        try {
            if ($docs_id > 0 && $doc->getFromDB($docs_id)) {
                $ok = (bool) $doc->update(['id' => $docs_id] + $files);
            } else {
                $docs_id = (int) $doc->add($files + [
                    'name'         => sprintf(__('Visit report %1$s #%2$d', 'serviceorder'), $order->getNumber(), $this->getRank()),
                    'entities_id'  => (int) $order->fields['entities_id'],
                    'is_recursive' => 0,
                    'itemtype'     => ServiceOrder::class,
                    'items_id'     => $order->getID(),
                ]);
                $ok = $docs_id > 0;
            }
        } finally {
            self::keepOnlyNewErrors($messages);
        }
        if (!$ok) {
            return false;
        }
        if ((int) $this->fields['documents_id'] !== $docs_id) {
            $DB->update(self::getTable(), ['documents_id' => $docs_id], ['id' => $this->getID()]);
            $this->fields['documents_id'] = $docs_id;
        }

        // Also on the ticket of the order (once).
        $tickets_id = (int) $order->fields['tickets_id'];
        if ($tickets_id > 0 && !countElementsInTable(Document_Item::getTable(), ['documents_id' => $docs_id, 'itemtype' => Ticket::class, 'items_id' => $tickets_id])) {
            (new Document_Item())->add(['documents_id' => $docs_id, 'itemtype' => Ticket::class, 'items_id' => $tickets_id]);
        }
        $this->orderHistory(sprintf(__('Report of visit #%d attached.', 'serviceorder'), $this->getRank()));
        return true;
    }

    // ------------------------------------------------------------------
    // Reports
    // ------------------------------------------------------------------

    /**
     * Totals of the visits checked out in a period (visible entities), overall and per technician.
     *
     * @return array{done: int, minutes: int, travel: int, km: float, expense: float, per_tech: array<int, array<string, float|int>>}
     */
    /**
     * SQL of the cost of the km of a visit: km × value saved at its check-out, or the current value for
     * visits done before a value was set.
     */
    public static function kmCostSql(string $alias = ''): string
    {
        /** @var \DBmysql $DB */
        global $DB;
        $p = $alias !== '' ? $alias . '.' : '';
        $current = number_format(Settings::kmRate(), 4, '.', '');
        $rate = 'CASE WHEN ' . $DB->quoteName($p . 'km_rate') . ' > 0 THEN ' . $DB->quoteName($p . 'km_rate') . ' ELSE ' . $current . ' END';
        return $DB->quoteName($p . 'travel_km') . ' * ' . $rate;
    }

    public static function totalsBetween(string $start, string $end): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $minutes = 'GREATEST(1, TIMESTAMPDIFF(MINUTE, ' . $DB->quoteName('v.date_checkin') . ', ' . $DB->quoteName('v.date_checkout') . '))';
        $iterator = $DB->request([
            'SELECT'     => [
                'v.users_id_tech',
                new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n')),
                new QueryExpression('COALESCE(SUM(' . $minutes . '), 0) AS ' . $DB->quoteName('minutes')),
                new QueryExpression('COALESCE(SUM(' . $DB->quoteName('v.travel_minutes') . '), 0) AS ' . $DB->quoteName('travel')),
                new QueryExpression('COALESCE(SUM(' . $DB->quoteName('v.travel_km') . '), 0) AS ' . $DB->quoteName('km')),
                new QueryExpression('COALESCE(SUM(' . $DB->quoteName('v.expense_amount') . '), 0) AS ' . $DB->quoteName('expense')),
                new QueryExpression('COALESCE(SUM(' . self::kmCostSql('v') . '), 0) AS ' . $DB->quoteName('km_cost')),
            ],
            'FROM'       => self::getTable() . ' AS v',
            'INNER JOIN' => [ServiceOrder::getTable() . ' AS o' => ['ON' => ['v' => static::$items_id, 'o' => 'id']]],
            'WHERE'      => [
                'o.is_deleted' => 0,
                'v.status'     => self::STATUS_DONE,
                ['v.date_checkout' => ['>=', $start]],
                ['v.date_checkout' => ['<=', $end]],
            ] + getEntitiesRestrictCriteria('o', '', '', true),
            'GROUPBY'    => 'v.users_id_tech',
        ]);
        $out = ['done' => 0, 'minutes' => 0, 'travel' => 0, 'km' => 0.0, 'expense' => 0.0, 'km_cost' => 0.0, 'per_tech' => []];
        foreach ($iterator as $row) {
            $t = [
                'done'    => (int) $row['n'],
                'minutes' => (int) $row['minutes'],
                'travel'  => (int) $row['travel'],
                'km'      => (float) $row['km'],
                'expense' => (float) $row['expense'],
                'km_cost' => (float) $row['km_cost'],
            ];
            $out['per_tech'][(int) $row['users_id_tech']] = $t;
            foreach (['done', 'minutes', 'travel', 'km', 'expense', 'km_cost'] as $k) {
                $out[$k] += $t[$k];
            }
        }
        return $out;
    }

    /**
     * Visits still to happen in the next days (visible entities), for the reports page.
     *
     * @return list<array<string, mixed>>
     */
    public static function upcoming(int $days): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $now = self::now();
        $rows = $DB->request([
            'SELECT'     => ['v.*'],
            'FROM'       => self::getTable() . ' AS v',
            'INNER JOIN' => [ServiceOrder::getTable() . ' AS o' => ['ON' => ['v' => static::$items_id, 'o' => 'id']]],
            'WHERE'      => [
                'o.is_deleted' => 0,
                'v.status'     => self::STATUS_SCHEDULED,
                ['v.date_scheduled' => ['>=', date('Y-m-d 00:00:00', strtotime($now))]],
                ['v.date_scheduled' => ['<=', date('Y-m-d 23:59:59', strtotime($now . ' +' . $days . ' days'))]],
            ] + getEntitiesRestrictCriteria('o', '', '', true),
            'ORDER'      => ['v.date_scheduled'],
            'LIMIT'      => 50,
        ]);
        return self::agendaRows($rows);
    }
}
