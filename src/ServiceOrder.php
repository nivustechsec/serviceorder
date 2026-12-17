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

use CommonDBTM;
use CommonGLPI;
use CommonITILActor;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Item_Ticket;
use Log;
use Session;
use Ticket;
use User;
use UserEmail;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of ServiceOrder for GLPI 12. */
    abstract class ServiceOrderBase extends CommonDBTM
    {
        public static string $rightname = 'plugin_serviceorder';
        public bool $dohistory = true;
        /** Signature images and the token of the customer page stay out of the history. */
        public array $history_blacklist = ['approval_signature', 'signature_in', 'signature_out', 'public_token', 'date_mod'];
    }
} else {
    /** @internal Properties of ServiceOrder for GLPI 11. */
    abstract class ServiceOrderBase extends CommonDBTM
    {
        public static $rightname = 'plugin_serviceorder';
        public $dohistory = true;
        /** Signature images and the token of the customer page stay out of the history. */
        public $history_blacklist = ['approval_signature', 'signature_in', 'signature_out', 'public_token', 'date_mod'];
    }
}

/**
 * Field service order: the IT team goes to the user or the customer. Visits (Visit) with schedule,
 * check-in/check-out, travel and a report signed on site; parts and services used; optional values
 * (quote with customer approval by public link or in person, see Settings::pricing()); printing.
 */
class ServiceOrder extends ServiceOrderBase
{
    // Stages of an order. CLOSED_STATUSES lock the lines and the visits.
    // 7 ("Delivered", bench service) is no longer used since 0.6.0.
    public const STATUS_OPEN        = 1;
    public const STATUS_SCHEDULED   = 2;
    public const STATUS_APPROVAL    = 3;
    public const STATUS_IN_PROGRESS = 4;
    public const STATUS_ON_HOLD     = 5;
    public const STATUS_DONE        = 6;
    public const STATUS_CANCELLED   = 8;

    public const CLOSED_STATUSES = [self::STATUS_DONE, self::STATUS_CANCELLED];

    public const APPROVAL_NONE     = 0;
    public const APPROVAL_PENDING  = 1;
    public const APPROVAL_APPROVED = 2;
    public const APPROVAL_REJECTED = 3;

    /** Largest signature image accepted (bytes of the decoded PNG). */
    private const SIGNATURE_MAX_BYTES = 400000;

    public static function getTypeName($nb = 0)
    {
        return _n('Service order', 'Service orders', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-clipboard-list';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(static::$rightname, READ);
    }

    /**
     * @return array<int, string>
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_OPEN        => __('Open', 'serviceorder'),
            self::STATUS_SCHEDULED   => __('Scheduled', 'serviceorder'),
            self::STATUS_APPROVAL    => __('Waiting for approval', 'serviceorder'),
            self::STATUS_IN_PROGRESS => __('In progress', 'serviceorder'),
            self::STATUS_ON_HOLD     => __('On hold', 'serviceorder'),
            self::STATUS_DONE        => __('Completed', 'serviceorder'),
            self::STATUS_CANCELLED   => __('Cancelled', 'serviceorder'),
        ];
    }

    /**
     * Stages offered in the form: "Waiting for approval" only with the values on (or when the order is in it).
     *
     * @return array<int, string>
     */
    public static function getSelectableStatuses(int $current = 0): array
    {
        $statuses = self::getStatuses();
        if (!Settings::pricing() && $current !== self::STATUS_APPROVAL) {
            unset($statuses[self::STATUS_APPROVAL]);
        }
        return $statuses;
    }

    /** CSS colour of a stage (badges in forms, lists and the customer page). */
    public static function getStatusColor(int $status): string
    {
        return match ($status) {
            self::STATUS_OPEN        => '#1e88f0',
            self::STATUS_SCHEDULED   => '#7c4dff',
            self::STATUS_APPROVAL    => '#f59f00',
            self::STATUS_IN_PROGRESS => '#0ca678',
            self::STATUS_ON_HOLD     => '#868e96',
            self::STATUS_DONE        => '#2b8a3e',
            self::STATUS_CANCELLED   => '#e03131',
            default                  => '#868e96',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function getApprovalStatuses(): array
    {
        return [
            self::APPROVAL_NONE     => __('Not requested', 'serviceorder'),
            self::APPROVAL_PENDING  => __('Pending', 'serviceorder'),
            self::APPROVAL_APPROVED => __('Approved', 'serviceorder'),
            self::APPROVAL_REJECTED => __('Rejected', 'serviceorder'),
        ];
    }

    public function isClosed(): bool
    {
        return in_array((int) ($this->fields['status'] ?? 0), self::CLOSED_STATUSES, true);
    }

    // ------------------------------------------------------------------
    // Menu and tabs
    // ------------------------------------------------------------------

    public static function getAdditionalMenuLinks()
    {
        $links = [];
        if (self::canView()) {
            $label = htmlescape(__('Agenda', 'serviceorder'));
            $links['<i class="ti ti-calendar-event" title="' . $label . '"></i><span class="d-none d-xxl-block ps-1">' . $label . '</span>']
                = '/plugins/serviceorder/front/agenda.php';
        }
        if (CatalogItem::canView()) {
            $links['<i class="ti ti-tools" title="' . htmlescape(CatalogItem::getTypeName(Session::getPluralNumber())) . '"></i>'
                . '<span class="d-none d-xxl-block ps-1">' . htmlescape(CatalogItem::getTypeName(Session::getPluralNumber())) . '</span>']
                = CatalogItem::getSearchURL(false);
        }
        if (Checklist::canView()) {
            $label = htmlescape(Checklist::getTypeName(Session::getPluralNumber()));
            $links['<i class="ti ti-list-check" title="' . $label . '"></i><span class="d-none d-xxl-block ps-1">' . $label . '</span>']
                = Checklist::getSearchURL(false);
        }
        if (Preventive::canView()) {
            $label = htmlescape(Preventive::getTypeName(Session::getPluralNumber()));
            $links['<i class="ti ti-calendar-repeat" title="' . $label . '"></i><span class="d-none d-xxl-block ps-1">' . $label . '</span>']
                = '/plugins/serviceorder/front/preventive.php';
        }
        if (self::canView()) {
            $label = htmlescape(Refund::getTypeName(Session::getPluralNumber()));
            $links['<i class="ti ti-cash" title="' . $label . '"></i><span class="d-none d-xxl-block ps-1">' . $label . '</span>']
                = '/plugins/serviceorder/front/refund.php';
        }
        if (self::canView()) {
            $label = htmlescape(__('Reports', 'serviceorder'));
            $links['<i class="ti ti-chart-bar" title="' . $label . '"></i><span class="d-none d-xxl-block ps-1">' . $label . '</span>']
                = '/plugins/serviceorder/front/report.php';
        }
        if (Session::haveRight('config', UPDATE)) {
            $label = htmlescape(__('Settings', 'serviceorder'));
            $links['<i class="ti ti-settings" title="' . $label . '"></i><span class="d-none d-xxl-block ps-1">' . $label . '</span>']
                = '/plugins/serviceorder/front/config.form.php';
        }
        return $links;
    }

    public static function getAdditionalMenuOptions()
    {
        $options = [];
        if (self::canView()) {
            $options['refund'] = [
                'title' => Refund::getTypeName(Session::getPluralNumber()),
                'page'  => '/plugins/serviceorder/front/refund.php',
                'icon'  => Refund::getIcon(),
            ];
        }
        if (Preventive::canView()) {
            $options['preventive'] = [
                'title' => Preventive::getTypeName(Session::getPluralNumber()),
                'page'  => '/plugins/serviceorder/front/preventive.php',
                'icon'  => Preventive::getIcon(),
                'links' => [
                    'search' => '/plugins/serviceorder/front/preventive.php',
                ] + (Preventive::canCreate() ? ['add' => '/plugins/serviceorder/front/preventive.form.php'] : []),
            ];
        }
        if (!CatalogItem::canView()) {
            return $options ?: false;
        }
        return $options + [
            'catalogitem' => [
                'title' => CatalogItem::getTypeName(Session::getPluralNumber()),
                'page'  => CatalogItem::getSearchURL(false),
                'icon'  => CatalogItem::getIcon(),
                'links' => [
                    'search' => CatalogItem::getSearchURL(false),
                ] + (CatalogItem::canCreate() ? ['add' => CatalogItem::getFormURL(false)] : []),
            ],
            'checklist' => [
                'title' => Checklist::getTypeName(Session::getPluralNumber()),
                'page'  => Checklist::getSearchURL(false),
                'icon'  => Checklist::getIcon(),
                'links' => [
                    'search' => Checklist::getSearchURL(false),
                ] + (Checklist::canCreate() ? ['add' => Checklist::getFormURL(false)] : []),
            ],
        ];
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs);
        $this->addStandardTab(Visit::class, $tabs, $options);
        $this->addStandardTab(ServiceOrderItem::class, $tabs, $options);
        $this->addStandardTab(Photo::class, $tabs, $options);
        $this->addStandardTab(Document_Item::class, $tabs, $options);
        $this->addStandardTab(Log::class, $tabs, $options);
        return $tabs;
    }

    // ------------------------------------------------------------------
    // Form
    // ------------------------------------------------------------------

    public function post_getEmpty()
    {
        $this->fields['status']          = self::STATUS_OPEN;
        $this->fields['approval_status'] = self::APPROVAL_NONE;
        $this->fields['date_open']       = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);

        if ($this->isNewItem()) {
            $this->prefillFromTicket((int) ($options['tickets_id'] ?? 0));
            if ((int) ($options['tickets_id'] ?? 0) <= 0) {
                $this->prefillFromAsset((string) ($options['itemtype'] ?? ''), (int) ($options['items_id'] ?? 0));
            }
        }

        $itemtypes = $this->getEquipmentItemtypes();
        TemplateRenderer::getInstance()->display('@serviceorder/serviceorder.html.twig', [
            'item'             => $this,
            'params'           => $options,
            'statuses'         => self::getSelectableStatuses((int) ($this->fields['status'] ?? 0)),
            'approvals'        => self::getApprovalStatuses(),
            'equipment_types'  => $itemtypes,
            'summary'          => $this->isNewItem() ? null : $this->getSummary(),
            'pricing'          => Settings::pricing(),
            'location_address' => $this->getLocationAddress(),
            'money_total'      => Money::format((float) ($this->fields['total'] ?? 0)),
            'discount_input'   => Money::input((float) ($this->fields['discount'] ?? 0)),
            'signature_js'     => self::assetUrl('js/signature.js'),
        ]);
        return true;
    }

    /**
     * Fills a new order from a ticket: entity, customer (first requester), location, first linked asset,
     * defect (ticket content) and technician (first assigned user).
     */
    private function prefillFromTicket(int $tickets_id): void
    {
        $ticket = new Ticket();
        if ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id) || !$ticket->canViewItem()) {
            return;
        }
        $this->fields['tickets_id']   = $tickets_id;
        $this->fields['entities_id']  = $ticket->fields['entities_id'];
        $this->fields['locations_id'] = $ticket->fields['locations_id'];
        $text = trim(html_entity_decode(strip_tags((string) $ticket->fields['content']), ENT_QUOTES | ENT_HTML5));
        $this->fields['reported_defect'] = $ticket->fields['name'] . ($text !== '' ? "\n\n" . $text : '');

        $requesters = $ticket->getUsers(CommonITILActor::REQUESTER);
        $first = reset($requesters);
        if ($first && (int) $first['users_id'] > 0) {
            $this->fields['users_id_customer'] = (int) $first['users_id'];
        }
        $techs = $ticket->getUsers(CommonITILActor::ASSIGN);
        $tech = reset($techs);
        if ($tech && (int) $tech['users_id'] > 0) {
            $this->fields['users_id_tech'] = (int) $tech['users_id'];
        }
        $link = (new Item_Ticket())->find(['tickets_id' => $tickets_id], ['id'], 1);
        $first_item = reset($link);
        if ($first_item && in_array($first_item['itemtype'], $this->getEquipmentItemtypes(), true)) {
            $this->fields['itemtype'] = $first_item['itemtype'];
            $this->fields['items_id'] = (int) $first_item['items_id'];
        }
    }

    /**
     * Fills a new order from an asset ("New service order" in the Field visits tab of the asset):
     * entity, location, the asset itself, its serial number and its user as the customer.
     */
    private function prefillFromAsset(string $itemtype, int $items_id): void
    {
        if ($items_id <= 0 || !in_array($itemtype, $this->getEquipmentItemtypes(), true)) {
            return;
        }
        $asset = getItemForItemtype($itemtype);
        if (!$asset || !$asset->getFromDB($items_id) || !$asset->canViewItem()) {
            return;
        }
        $this->fields['itemtype']     = $itemtype;
        $this->fields['items_id']     = $items_id;
        $this->fields['entities_id']  = $asset->fields['entities_id'] ?? $this->fields['entities_id'];
        $this->fields['locations_id'] = (int) ($asset->fields['locations_id'] ?? 0);
        $this->fields['serial']       = (string) ($asset->fields['serial'] ?? '');
        if ((int) ($asset->fields['users_id'] ?? 0) > 0) {
            $this->fields['users_id_customer'] = (int) $asset->fields['users_id'];
        }
    }

    /**
     * Asset types that can be the equipment of an order (the ones that can be linked to tickets).
     *
     * @return list<string>
     */
    public function getEquipmentItemtypes(): array
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return array_values(array_filter(
            (array) ($CFG_GLPI['ticket_types'] ?? []),
            static fn($type) => is_string($type) && class_exists($type),
        ));
    }

    /**
     * Data shown on top of the form: links, next visit, address and approval.
     *
     * @return array<string, mixed>
     */
    public function getSummary(): array
    {
        $next = Visit::getNextForOrder($this->getID());
        return [
            'number'         => $this->getNumber(),
            'status_label'   => self::getStatuses()[(int) $this->fields['status']] ?? '',
            'status_color'   => self::getStatusColor((int) $this->fields['status']),
            'public_url'     => $this->getPublicUrl(),
            'whatsapp_url'   => $this->getWhatsappUrl(),
            'code_without_email' => AccessCode::isRequired() && AccessCode::emailFor($this) === '',
            'print_a4'       => self::printUrl($this->getID(), 'a4'),
            'print_thermal'  => self::printUrl($this->getID(), 'thermal'),
            'ticket_link'    => $this->fields['tickets_id'] > 0 ? Ticket::getFormURLWithID((int) $this->fields['tickets_id']) : null,
            'approval_label' => self::getApprovalStatuses()[(int) $this->fields['approval_status']] ?? '',
            'closed'         => $this->isClosed(),
            'address'        => $this->getServiceAddress(),
            'map_url'        => $this->getMapUrl(),
            'next_visit'     => $next === null ? null : [
                'date'  => \Html::convDateTime($next['date_scheduled']),
                'tech'  => $next['users_id_tech'] ? getUserName((int) $next['users_id_tech']) : '',
                'url'   => Visit::getFormURLWithID((int) $next['id']),
            ],
            'visits_url'     => self::getFormURLWithID($this->getID()) . '&forcetab=' . rawurlencode(Visit::class . '$1'),
            'preventive'     => $this->getPreventiveLink(),
        ];
    }

    /**
     * Preventive plan that created the order (name and link), null for an order made by hand.
     *
     * @return array{name: string, url: string}|null
     */
    private function getPreventiveLink(): ?array
    {
        $plan = new Preventive();
        if ((int) ($this->fields['plugin_serviceorder_preventives_id'] ?? 0) <= 0 || !$plan->getFromDB((int) $this->fields['plugin_serviceorder_preventives_id'])) {
            return null;
        }
        return ['name' => (string) $plan->fields['name'], 'url' => Preventive::getFormURLWithID($plan->getID())];
    }

    /** Address of the location of the order (street, town, state, postcode), '' without location. */
    public function getLocationAddress(): string
    {
        $location = new \Location();
        if ((int) ($this->fields['locations_id'] ?? 0) <= 0 || !$location->getFromDB((int) $this->fields['locations_id'])) {
            return '';
        }
        $f = $location->fields;
        $town = trim(implode(' - ', array_filter([trim((string) ($f['town'] ?? '')), trim((string) ($f['state'] ?? ''))])));
        return trim(implode(', ', array_filter([trim((string) ($f['address'] ?? '')), $town, trim((string) ($f['postcode'] ?? ''))])));
    }

    /** Address of the service: the one typed in the order, otherwise the address of the location. */
    public function getServiceAddress(): string
    {
        $typed = trim((string) ($this->fields['address'] ?? ''));
        return $typed !== '' ? $typed : $this->getLocationAddress();
    }

    /**
     * Map link of the service place: coordinates of the location when the order has no typed address,
     * otherwise a search of the address. '' when there is nothing to search.
     */
    public function getMapUrl(): string
    {
        $point = $this->getRoutePoint();
        return $point === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($point);
    }

    /**
     * Place of the service for Google Maps: "lat,long" of the GLPI location when the order has no address
     * typed and the location has coordinates, otherwise the address in one line ('' when there is none).
     */
    public function getRoutePoint(): string
    {
        if (trim((string) ($this->fields['address'] ?? '')) === '' && (int) ($this->fields['locations_id'] ?? 0) > 0) {
            $location = new \Location();
            if ($location->getFromDB((int) $this->fields['locations_id'])) {
                $lat = trim((string) ($location->fields['latitude'] ?? ''));
                $lng = trim((string) ($location->fields['longitude'] ?? ''));
                if (is_numeric($lat) && is_numeric($lng)) {
                    return $lat . ',' . $lng;
                }
            }
        }
        $address = trim(preg_replace('/\s*\n\s*/', ', ', $this->getServiceAddress()) ?? '');
        return $address;
    }

    public function getNumber(): string
    {
        return sprintf('OS-%06d', $this->getID());
    }

    public static function assetUrl(string $path): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/serviceorder/' . $path . '?v=' . PLUGIN_SERVICEORDER_VERSION;
    }

    public static function printUrl(int $id, string $layout): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/print.php?id=' . $id . '&layout=' . rawurlencode($layout);
    }

    /** Address of the customer page (absolute, to be sent to the customer). */
    public function getPublicUrl(): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        return $base . '/plugins/serviceorder/front/public.php?t=' . rawurlencode((string) $this->fields['public_token']);
    }

    /** Digits of the customer phone with the country code (Brazil when the number has 10 or 11 digits). */
    public static function whatsappNumber(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $digits = ltrim($digits, '0');
        if (strlen($digits) === 10 || strlen($digits) === 11) {
            $digits = '55' . $digits;
        }
        return strlen($digits) >= 12 ? $digits : '';
    }

    /** wa.me link with a ready message for the customer, or '' without a usable phone. */
    public function getWhatsappUrl(): string
    {
        $number = self::whatsappNumber((string) ($this->fields['customer_phone'] ?? ''));
        if ($number === '') {
            return '';
        }
        $message = sprintf(
            __("Hello %1\$s! Your service order %2\$s is now: %3\$s.\nFollow it up here: %4\$s", 'serviceorder'),
            trim((string) $this->fields['customer_name']) ?: __('customer', 'serviceorder'),
            $this->getNumber(),
            self::getStatuses()[(int) $this->fields['status']] ?? '',
            $this->getPublicUrl(),
        );
        return 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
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
        $input['public_token'] = bin2hex(random_bytes(24));
        unset($input['date_reminder_overdue']);
        $input['status'] ??= self::STATUS_OPEN;
        if (empty($input['date_open'])) {
            $input['date_open'] = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        }
        // The order follows the entity of its ticket.
        if (!empty($input['tickets_id'])) {
            $ticket = new Ticket();
            if ($ticket->getFromDB((int) $input['tickets_id'])) {
                $input['entities_id'] = $ticket->fields['entities_id'];
            }
        }
        $input = $this->fillCustomer($input);
        return $this->applyStatusChange($input, []);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        unset($input['public_token']);
        $input = $this->cleanInput($input);
        // A new due date gives a new overdue reminder.
        if (array_key_exists('date_due', $input) && (string) $input['date_due'] !== (string) $this->fields['date_due']) {
            $input['date_reminder_overdue'] = null;
        }
        if (array_key_exists('users_id_customer', $input) && (int) $input['users_id_customer'] !== (int) $this->fields['users_id_customer']) {
            $input = $this->fillCustomer($input, true);
        }
        return $this->applyStatusChange($input, $this->fields);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function cleanInput(array $input): array
    {
        if (array_key_exists('status', $input) && !array_key_exists((int) $input['status'], self::getStatuses())) {
            unset($input['status']);
        }
        if (array_key_exists('approval_status', $input) && !array_key_exists((int) $input['approval_status'], self::getApprovalStatuses())) {
            unset($input['approval_status']);
        }
        // Without values there is no quote: no approval stage nor approval answer from the form.
        if (!Settings::pricing()) {
            unset($input['approval_status'], $input['discount']);
            if ((int) ($input['status'] ?? 0) === self::STATUS_APPROVAL && (int) ($this->fields['status'] ?? 0) !== self::STATUS_APPROVAL) {
                unset($input['status']);
            }
        }
        if (array_key_exists('discount', $input)) {
            $input['discount'] = max(0, Money::parse($input['discount']));
        }
        if (array_key_exists('address', $input)) {
            $input['address'] = mb_substr(trim(str_replace("\r\n", "\n", (string) $input['address'])), 0, 1000);
        }
        if (array_key_exists('itemtype', $input) && !in_array($input['itemtype'], $this->getEquipmentItemtypes(), true)) {
            $input['itemtype'] = null;
            $input['items_id'] = 0;
        }
        $input = $this->checkLinks($input);
        // Computed fields are never taken from the form (the signatures are in the visits since 0.6.0).
        unset($input['total'], $input['approval_ip'], $input['approval_signature'], $input['date_next_visit'], $input['date_done']);
        unset($input['reminder_pickup_count'], $input['date_reminder_pickup'], $input['date_reminder_warranty'], $input['date_reminder_overdue']);
        unset($input['warranty_until'], $input['date_delivered']);
        foreach (['in', 'out'] as $moment) {
            unset($input['signature_' . $moment], $input['signature_' . $moment . '_name'], $input['signature_' . $moment . '_date']);
        }
        return $input;
    }

    /**
     * A ticket or an asset is linked only when the user can see it: the visits write tasks and attach reports
     * to the ticket, and the order would show in the asset, so a typed id of another entity is refused.
     * Links that do not change are kept as they are.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function checkLinks(array $input): array
    {
        if (array_key_exists('tickets_id', $input)) {
            $tickets_id = max(0, (int) $input['tickets_id']);
            $input['tickets_id'] = $tickets_id;
            $ticket = new Ticket();
            if (
                $tickets_id > 0
                && $tickets_id !== (int) ($this->fields['tickets_id'] ?? 0)
                && (!$ticket->getFromDB($tickets_id) || !$ticket->canViewItem())
            ) {
                unset($input['tickets_id']);
                Session::addMessageAfterRedirect(htmlescape(sprintf(__('Ticket %d not linked: you cannot see it.', 'serviceorder'), $tickets_id)), false, ERROR);
            }
        }
        $itemtype = (string) ($input['itemtype'] ?? $this->fields['itemtype'] ?? '');
        $items_id = (int) ($input['items_id'] ?? $this->fields['items_id'] ?? 0);
        $changed = (array_key_exists('itemtype', $input) && (string) $input['itemtype'] !== (string) ($this->fields['itemtype'] ?? ''))
            || (array_key_exists('items_id', $input) && (int) $input['items_id'] !== (int) ($this->fields['items_id'] ?? 0));
        if ($changed && $itemtype !== '' && $items_id > 0) {
            $asset = getItemForItemtype($itemtype);
            if (!$asset || !$asset->getFromDB($items_id) || !$asset->canViewItem()) {
                unset($input['itemtype'], $input['items_id']);
                Session::addMessageAfterRedirect(htmlescape(__('Equipment not linked: you cannot see it.', 'serviceorder')), false, ERROR);
            }
        }
        return $input;
    }

    /**
     * Customer name, phone and e-mail from the GLPI user when the form does not give them.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function fillCustomer(array $input, bool $overwrite = false): array
    {
        $users_id = (int) ($input['users_id_customer'] ?? 0);
        $user = new User();
        if ($users_id <= 0 || !$user->getFromDB($users_id)) {
            return $input;
        }
        $values = [
            'customer_name'  => $user->getFriendlyName(),
            'customer_phone' => (string) ($user->fields['mobile'] ?: $user->fields['phone']),
            'customer_email' => (string) UserEmail::getDefaultForUser($users_id),
        ];
        foreach ($values as $field => $value) {
            if ($value !== '' && ($overwrite || trim((string) ($input[$field] ?? '')) === '')) {
                $input[$field] = $value;
            }
        }
        return $input;
    }

    /**
     * Side effects of a change of stage or of the approval:
     *  - "Waiting for approval" opens the approval (pending);
     *  - an approval recorded by the staff moves a waiting order to "Scheduled" when a visit is booked,
     *    otherwise to "Open" (a rejection to "On hold");
     *  - "Completed" records the completion date.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $old
     * @return array<string, mixed>
     */
    private function applyStatusChange(array $input, array $old): array
    {
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $old_status = (int) ($old['status'] ?? 0);
        $status = (int) ($input['status'] ?? $old_status);
        $old_approval = (int) ($old['approval_status'] ?? self::APPROVAL_NONE);
        $approval = (int) ($input['approval_status'] ?? $old_approval);

        // Entering "waiting for approval" opens a new approval, unless the approval itself was changed in the
        // same save (the form always posts the approval field, with its current value).
        if ($status === self::STATUS_APPROVAL && $old_status !== self::STATUS_APPROVAL && $approval === $old_approval) {
            $approval = self::APPROVAL_PENDING;
            $input['approval_status'] = $approval;
        }
        if ($approval !== $old_approval && in_array($approval, [self::APPROVAL_APPROVED, self::APPROVAL_REJECTED], true)) {
            $input['approval_date'] = $now;
            if (empty($input['approval_name']) && empty($old['approval_name'])) {
                $input['approval_name'] = sprintf(__('Recorded by %s', 'serviceorder'), getUserName(Session::getLoginUserID()));
            }
            if ($status === self::STATUS_APPROVAL) {
                $status = $approval === self::APPROVAL_APPROVED ? self::statusAfterApproval($old) : self::STATUS_ON_HOLD;
                $input['status'] = $status;
            }
        }
        if ($status !== $old_status && $status === self::STATUS_DONE) {
            // Completion date: the last time the order was completed (after a reopening too).
            $input['date_done'] = $now;
        }
        return $input;
    }

    /**
     * Stage after an approved quote: "Scheduled" when a visit is booked, otherwise "Open" (to be scheduled).
     *
     * @param array<string, mixed> $fields
     */
    private static function statusAfterApproval(array $fields): int
    {
        return !empty($fields['date_next_visit']) ? self::STATUS_SCHEDULED : self::STATUS_OPEN;
    }

    public function post_addItem()
    {
        // The number is the id: "OS-000123".
        $this->update(['id' => $this->getID(), 'name' => $this->getNumber()], false);
        parent::post_addItem();
        Notifications::raise(NotificationTargetServiceOrder::EVENT_NEW, $this);
    }

    public function cleanDBonPurge()
    {
        $this->deleteChildrenAndRelationsFromDb([ServiceOrderItem::class, Visit::class]);
        Photo::purgeForOrder($this->getID());
        /** @var \DBmysql $DB */
        global $DB;
        $DB->delete(AccessCode::getTable(), ['plugin_serviceorder_serviceorders_id' => $this->getID()]);
    }

    /**
     * Re-validates a signature drawn in the browser (data URL of a PNG) by decoding and encoding it again
     * with GD: only a real image of a reasonable size is stored, as a PNG data URL.
     */
    public static function sanitizeSignature(string $data_url): ?string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $data_url, $m)) {
            return null;
        }
        $bytes = base64_decode($m[1], true);
        if ($bytes === false || strlen($bytes) > self::SIGNATURE_MAX_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_PNG || $info[0] > 1600 || $info[1] > 800 || $info[0] < 50 || $info[1] < 30) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);
        $png = (string) ob_get_clean();
        unset($image);
        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Recomputes the total of an order from its lines (quantity x unit price - discount of each line,
     * minus the discount of the order, never below zero).
     */
    public static function recalculateTotal(int $id): void
    {
        /** @var \DBmysql $DB */
        global $DB;

        $order = new self();
        if (!$order->getFromDB($id)) {
            return;
        }
        $sum = 0.0;
        foreach ($DB->request(['FROM' => ServiceOrderItem::getTable(), 'WHERE' => ['plugin_serviceorder_serviceorders_id' => $id]]) as $line) {
            $sum += ServiceOrderItem::lineTotal($line);
        }
        $total = max(0, round($sum - (float) $order->fields['discount'], 4));
        if (abs($total - (float) $order->fields['total']) > 0.00001) {
            $DB->update(self::getTable(), ['total' => $total], ['id' => $id]);
        }
    }

    public function post_updateItem($history = true)
    {
        if (in_array('discount', $this->updates, true)) {
            self::recalculateTotal($this->getID());
        }
        parent::post_updateItem($history);
        // Closed: the visits still to happen are cancelled (otherwise they stay in the agenda, locked).
        if (in_array('status', $this->updates, true) && $this->isClosed()) {
            $reason = (int) $this->fields['status'] === self::STATUS_DONE
                ? __('the order was completed.', 'serviceorder')
                : __('the order was cancelled.', 'serviceorder');
            $count = Visit::cancelPendingForOrder($this->getID(), $reason);
            if ($count > 0) {
                Session::addMessageAfterRedirect(htmlescape(sprintf(
                    _n('%d scheduled visit of this order was cancelled.', '%d scheduled visits of this order were cancelled.', $count, 'serviceorder'),
                    $count
                )), false, WARNING);
            }
        }
        // Customer notices when the order enters some stages (Setup > Notifications).
        if (in_array('status', $this->updates, true)) {
            $event = NotificationTargetServiceOrder::STATUS_EVENTS[(int) $this->fields['status']] ?? null;
            if ($event !== null) {
                Notifications::raise($event, $this);
            }
        }
    }

    // ------------------------------------------------------------------
    // Search
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $t = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = ['id' => 1, 'table' => $t, 'field' => 'name', 'name' => __('Number', 'serviceorder'), 'datatype' => 'itemlink', 'massiveaction' => false];
        $tab[] = ['id' => 2, 'table' => $t, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false];
        $tab[] = ['id' => 3, 'table' => $t, 'field' => 'status', 'name' => __('Status'), 'datatype' => 'specific', 'searchtype' => ['equals', 'notequals']];
        $tab[] = ['id' => 5, 'table' => $t, 'field' => 'customer_name', 'name' => __('Customer', 'serviceorder'), 'datatype' => 'string'];
        $tab[] = ['id' => 6, 'table' => $t, 'field' => 'customer_phone', 'name' => __('Phone'), 'datatype' => 'string'];
        $tab[] = ['id' => 7, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_tech', 'name' => __('Technician'), 'datatype' => 'dropdown', 'right' => 'own_ticket'];
        $tab[] = ['id' => 8, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'groups_id_tech', 'name' => __('Group in charge'), 'datatype' => 'dropdown'];
        $tab[] = ['id' => 9, 'table' => 'glpi_tickets', 'field' => 'id', 'linkfield' => 'tickets_id', 'name' => Ticket::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false];
        $tab[] = ['id' => 10, 'table' => $t, 'field' => 'equipment', 'name' => __('Equipment', 'serviceorder'), 'datatype' => 'string'];
        $tab[] = ['id' => 11, 'table' => $t, 'field' => 'serial', 'name' => __('Serial number'), 'datatype' => 'string'];
        $tab[] = ['id' => 12, 'table' => $t, 'field' => 'reported_defect', 'name' => __('Reported defect', 'serviceorder'), 'datatype' => 'text'];
        $tab[] = ['id' => 13, 'table' => $t, 'field' => 'date_open', 'name' => __('Opening date'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 14, 'table' => $t, 'field' => 'date_due', 'name' => __('Due date', 'serviceorder'), 'datatype' => 'datetime'];
        $tab[] = ['id' => 17, 'table' => $t, 'field' => 'total', 'name' => __('Total', 'serviceorder'), 'datatype' => 'decimal', 'massiveaction' => false];
        $tab[] = ['id' => 18, 'table' => $t, 'field' => 'approval_status', 'name' => __('Approval', 'serviceorder'), 'datatype' => 'specific', 'searchtype' => ['equals', 'notequals']];
        $tab[] = ['id' => 19, 'table' => $t, 'field' => 'date_mod', 'name' => __('Last update'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 20, 'table' => 'glpi_locations', 'field' => 'completename', 'name' => \Location::getTypeName(1), 'datatype' => 'dropdown'];
        $tab[] = ['id' => 21, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_customer', 'name' => __('Customer (user)', 'serviceorder'), 'datatype' => 'dropdown', 'right' => 'all'];
        $tab[] = ['id' => 22, 'table' => $t, 'field' => 'date_next_visit', 'name' => __('Next visit', 'serviceorder'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 23, 'table' => $t, 'field' => 'date_done', 'name' => __('Completion date', 'serviceorder'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 24, 'table' => $t, 'field' => 'address', 'name' => __('Service address', 'serviceorder'), 'datatype' => 'text'];
        $tab[] = ['id' => 25, 'table' => Preventive::getTable(), 'field' => 'name', 'linkfield' => 'plugin_serviceorder_preventives_id', 'name' => Preventive::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false];
        $tab[] = ['id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => \Entity::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false];
        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        switch ($field) {
            case 'status':
                $label = self::getStatuses()[(int) $value] ?? (string) $value;
                return '<span class="badge serviceorder-status" style="background:' . self::getStatusColor((int) $value) . ';color:#fff">'
                    . htmlescape($label) . '</span>';
            case 'approval_status':
                return htmlescape(self::getApprovalStatuses()[(int) $value] ?? (string) $value);
        }
        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        $list = match ($field) {
            'status'          => self::getStatuses(),
            'approval_status' => self::getApprovalStatuses(),
            default           => null,
        };
        if ($list !== null) {
            return Dropdown::showFromArray($name, $list, ['value' => $value, 'display' => false]);
        }
        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    // ------------------------------------------------------------------
    // Customer page
    // ------------------------------------------------------------------

    public function getFromToken(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return false;
        }
        return $this->getFromDBByCrit(['public_token' => $token, 'is_deleted' => 0]);
    }

    /**
     * Answer of the customer on the public page. Only a pending approval can be answered.
     */
    public function recordCustomerAnswer(bool $approved, string $name, string $comment, string $signature, string $ip): bool
    {
        if ((int) $this->fields['approval_status'] !== self::APPROVAL_PENDING || trim($name) === '') {
            return false;
        }
        $png = $signature !== '' ? self::sanitizeSignature($signature) : null;
        $now = date('Y-m-d H:i:s');
        $input = [
            'id'                 => $this->getID(),
            'approval_status'    => $approved ? self::APPROVAL_APPROVED : self::APPROVAL_REJECTED,
            'approval_date'      => $now,
            'approval_name'      => mb_substr(trim($name), 0, 255),
            'approval_comment'   => mb_substr(trim($comment), 0, 2000),
            'approval_ip'        => mb_substr($ip, 0, 45),
            'approval_signature' => $png,
        ];
        if ((int) $this->fields['status'] === self::STATUS_APPROVAL) {
            $input['status'] = $approved ? self::statusAfterApproval($this->fields) : self::STATUS_ON_HOLD;
        }
        // Direct write: the visitor has no GLPI session; the change is logged below.
        /** @var \DBmysql $DB */
        global $DB;
        $id = $input['id'];
        unset($input['id']);
        $DB->update(self::getTable(), $input + ['date_mod' => $now], ['id' => $id]);
        Log::history($id, self::class, [0, '', sprintf(
            $approved ? __('Quote approved by the customer (%1$s, IP %2$s)', 'serviceorder') : __('Quote rejected by the customer (%1$s, IP %2$s)', 'serviceorder'),
            $input['approval_name'],
            $input['approval_ip'],
        )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        $this->getFromDB($id);
        Notifications::raise($approved ? NotificationTargetServiceOrder::EVENT_APPROVED : NotificationTargetServiceOrder::EVENT_REJECTED, $this);
        return true;
    }

    /**
     * Lines of the quote, for the customer page and the printouts.
     *
     * @return list<array<string, mixed>>
     */
    public function getLines(): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $lines = [];
        foreach ($DB->request(['FROM' => ServiceOrderItem::getTable(), 'WHERE' => ['plugin_serviceorder_serviceorders_id' => $this->getID()], 'ORDER' => ['type DESC', 'id']]) as $row) {
            $row['total_display'] = Money::format(ServiceOrderItem::lineTotal($row));
            $row['unit_display']  = Money::format((float) $row['unit_price']);
            $row['qty_display']   = rtrim(rtrim(number_format((float) $row['quantity'], 2, ',', ''), '0'), ',');
            $row['type_label']    = CatalogItem::getTypes()[$row['type']] ?? $row['type'];
            $lines[] = $row;
        }
        return $lines;
    }

    /**
     * What the customer page shows before the access code: company, number and status only
     * (no name, phone, equipment, defect or values).
     *
     * @return array<string, mixed>
     */
    public function getLockedData(): array
    {
        return [
            'number'       => $this->getNumber(),
            'status'       => (int) $this->fields['status'],
            'status_label' => self::getStatuses()[(int) $this->fields['status']] ?? '',
            'status_color' => self::getStatusColor((int) $this->fields['status']),
            'company'      => Settings::company((int) $this->fields['entities_id']),
        ];
    }

    /**
     * Everything the customer page, the printouts and the notifications show (no internal comment).
     *
     * @return array<string, mixed>
     */
    public function getPrintableData(): array
    {
        $equipment = trim((string) $this->fields['equipment']);
        if (!empty($this->fields['itemtype']) && (int) $this->fields['items_id'] > 0 && ($asset = getItemForItemtype($this->fields['itemtype'])) && $asset->getFromDB((int) $this->fields['items_id'])) {
            $equipment = trim($asset->getName() . ($equipment !== '' ? ' — ' . $equipment : ''));
            if (trim((string) $this->fields['serial']) === '' && !empty($asset->fields['serial'])) {
                $this->fields['serial'] = $asset->fields['serial'];
            }
        }
        $sum = 0.0;
        $lines = $this->getLines();
        foreach ($lines as $line) {
            $sum += ServiceOrderItem::lineTotal($line);
        }
        $visits = Visit::getPrintableForOrder($this->getID());
        $next = Visit::getNextForOrder($this->getID());
        return [
            'number'          => $this->getNumber(),
            'status'          => (int) $this->fields['status'],
            'status_label'    => self::getStatuses()[(int) $this->fields['status']] ?? '',
            'status_color'    => self::getStatusColor((int) $this->fields['status']),
            'pricing'         => Settings::pricing(),
            'company'         => Settings::company((int) $this->fields['entities_id']),
            'customer_name'   => (string) $this->fields['customer_name'],
            'customer_phone'  => (string) $this->fields['customer_phone'],
            'customer_email'  => (string) $this->fields['customer_email'],
            'technician'      => $this->fields['users_id_tech'] ? getUserName((int) $this->fields['users_id_tech']) : '',
            'equipment'       => $equipment,
            'serial'          => (string) $this->fields['serial'],
            'address'         => $this->getServiceAddress(),
            'map_url'         => $this->getMapUrl(),
            'reported_defect' => (string) $this->fields['reported_defect'],
            'diagnosis'       => (string) $this->fields['diagnosis'],
            'date_open'       => \Html::convDateTime($this->fields['date_open']),
            'date_due'        => \Html::convDateTime($this->fields['date_due']),
            'date_done'       => \Html::convDateTime($this->fields['date_done']),
            'next_visit'      => $next === null ? null : [
                'date' => \Html::convDateTime($next['date_scheduled']),
                'tech' => $next['users_id_tech'] ? getUserName((int) $next['users_id_tech']) : '',
                'on_the_way' => Visit::isOnTheWay($next),
                'eta'  => !empty($next['date_eta']) ? date('H:i', strtotime((string) $next['date_eta'])) : '',
            ],
            'visits'          => $visits['visits'],
            'visit_totals'    => $visits['totals'],
            'lines'           => $lines,
            'subtotal'        => Money::format($sum),
            'discount'        => (float) $this->fields['discount'] > 0 ? Money::format((float) $this->fields['discount']) : '',
            'total'           => Money::format((float) $this->fields['total']),
            'approval_status' => (int) $this->fields['approval_status'],
            'approval_label'  => self::getApprovalStatuses()[(int) $this->fields['approval_status']] ?? '',
            'approval_name'   => (string) $this->fields['approval_name'],
            'approval_date'   => \Html::convDateTime($this->fields['approval_date']),
            'approval_comment' => (string) $this->fields['approval_comment'],
            'approval_signature' => (string) $this->fields['approval_signature'],
            'public_url'      => $this->getPublicUrl(),
            'qr_svg'          => Qr::svg($this->getPublicUrl()),
        ];
    }

    public static function getTicketOrders(int $tickets_id): array
    {
        return (new self())->find(['tickets_id' => $tickets_id, 'is_deleted' => 0], ['id DESC']);
    }

    /**
     * Status badge for lists outside the search engine.
     */
    public static function statusBadge(int $status): string
    {
        return self::getSpecificValueToDisplay('status', $status);
    }
}
