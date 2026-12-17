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
use CronTask;
use DateTimeImmutable;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use Html;
use Log;
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of Preventive for GLPI 12. */
    abstract class PreventiveBase extends CommonDBTM
    {
        public static string $rightname = 'plugin_serviceorder';
        public bool $dohistory = true;
        public array $history_blacklist = ['date_mod', 'date_next', 'date_last_visit', 'date_last_run', 'generated_count'];
    }
} else {
    /** @internal Properties of Preventive for GLPI 11. */
    abstract class PreventiveBase extends CommonDBTM
    {
        public static $rightname = 'plugin_serviceorder';
        public $dohistory = true;
        public $history_blacklist = ['date_mod', 'date_next', 'date_last_visit', 'date_last_run', 'generated_count'];
    }
}

/**
 * Preventive plan: a visit that repeats (every month at the branch, every 3 months on the UPS...).
 * The automatic action serviceorderpreventive creates the service order and schedules its visit some days
 * before the date (days_ahead), with the technician, the checklist, the place and the equipment of the plan.
 * Missed dates (plan paused, GLPI off) are skipped: only dates still to come are created.
 */
class Preventive extends PreventiveBase
{
    // Whoever creates service orders keeps the plans that create them.

    public const UNIT_DAY   = 'day';
    public const UNIT_WEEK  = 'week';
    public const UNIT_MONTH = 'month';

    /** Dates of a plan created in one run (with many days ahead and a short frequency). */
    private const MAX_PER_RUN = 12;
    /** Next dates shown on the form of the plan. */
    private const PREVIEW = 6;
    /** Orders listed in the tab of the plan. */
    private const TAB_LIMIT = 100;

    /** Fields that change the dates of the plan: saving one of them computes the next date again. */
    private const SCHEDULE_FIELDS = ['frequency', 'frequency_unit', 'date_start', 'visit_time', 'date_end', 'skip_weekend', 'is_active'];

    public static function getTypeName($nb = 0)
    {
        return _n('Preventive plan', 'Preventive plans', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-calendar-repeat';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(static::$rightname, READ);
    }

    /** @return array<string, string> */
    public static function getUnits(): array
    {
        return [
            self::UNIT_DAY   => __('days', 'serviceorder'),
            self::UNIT_WEEK  => __('weeks', 'serviceorder'),
            self::UNIT_MONTH => __('months', 'serviceorder'),
        ];
    }

    /** "Every month", "Every 3 months"... */
    public static function frequencyLabel(int $frequency, string $unit): string
    {
        $frequency = max(1, $frequency);
        if ($frequency === 1) {
            return match ($unit) {
                self::UNIT_DAY  => __('Every day', 'serviceorder'),
                self::UNIT_WEEK => __('Every week', 'serviceorder'),
                default         => __('Every month', 'serviceorder'),
            };
        }
        return sprintf(match ($unit) {
            self::UNIT_DAY  => __('Every %d days', 'serviceorder'),
            self::UNIT_WEEK => __('Every %d weeks', 'serviceorder'),
            default         => __('Every %d months', 'serviceorder'),
        }, $frequency);
    }

    private static function now(): string
    {
        return $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------------
    // Dates
    // ------------------------------------------------------------------

    /**
     * Date and time of the occurrence $k of the plan (0 = the first visit), Saturday and Sunday moved to
     * Monday when asked. A monthly plan started on the 31st visits on the last day of the shorter months.
     *
     * @param array<string, mixed> $fields
     */
    public static function occurrence(array $fields, int $k): ?DateTimeImmutable
    {
        $start = self::startOf($fields);
        if ($start === null) {
            return null;
        }
        $step = max(1, (int) ($fields['frequency'] ?? 1)) * $k;
        switch ((string) ($fields['frequency_unit'] ?? self::UNIT_MONTH)) {
            case self::UNIT_DAY:
                $date = $start->modify('+' . $step . ' days');
                break;
            case self::UNIT_WEEK:
                $date = $start->modify('+' . (7 * $step) . ' days');
                break;
            default:
                $months = (int) $start->format('n') - 1 + $step;
                $year = (int) $start->format('Y') + intdiv($months, 12);
                $month = $months % 12 + 1;
                $last = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');
                $date = $start->setDate($year, $month, min((int) $start->format('j'), $last));
        }
        if (!empty($fields['skip_weekend'])) {
            $weekday = (int) $date->format('N');
            if ($weekday >= 6) {
                $date = $date->modify('+' . (8 - $weekday) . ' days');
            }
        }
        return $date;
    }

    /** @param array<string, mixed> $fields */
    private static function startOf(array $fields): ?DateTimeImmutable
    {
        $day = (string) ($fields['date_start'] ?? '');
        $time = (string) ($fields['visit_time'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $day . ' ' . $time);
        return $date === false ? null : $date;
    }

    /**
     * First date of the plan after $after ('Y-m-d H:i:s'), or null when the plan has ended (date_end) or
     * its dates are not valid.
     *
     * @param array<string, mixed> $fields
     */
    public static function nextAfter(array $fields, string $after): ?string
    {
        $start = self::startOf($fields);
        $limit = strtotime($after);
        if ($start === null || $limit === false) {
            return null;
        }
        $end = !empty($fields['date_end']) ? strtotime((string) $fields['date_end'] . ' 23:59:59') : false;

        // Jump close to $after instead of walking from the first visit (daily plan started years ago).
        $frequency = max(1, (int) ($fields['frequency'] ?? 1));
        $elapsed = max(0, intdiv($limit - $start->getTimestamp(), 86400));
        $k = match ((string) ($fields['frequency_unit'] ?? self::UNIT_MONTH)) {
            self::UNIT_DAY  => intdiv($elapsed, $frequency),
            self::UNIT_WEEK => intdiv($elapsed, 7 * $frequency),
            default         => intdiv(intdiv($elapsed, 31), $frequency),
        };
        $k = max(0, $k - 2);
        for ($i = 0; $i < 2000; $i++, $k++) {
            $date = self::occurrence($fields, $k);
            if ($date === null) {
                return null;
            }
            if ($end !== false && $date->getTimestamp() > $end) {
                return null;
            }
            if ($date->getTimestamp() > $limit) {
                return $date->format('Y-m-d H:i:s');
            }
        }
        return null;
    }

    /**
     * Next dates of the plan from its next date (for the form).
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function preview(array $fields, int $count = self::PREVIEW): array
    {
        $dates = [];
        $next = $fields['date_next'] ?? null;
        while ($next !== null && count($dates) < $count) {
            $dates[] = (string) $next;
            $next = self::nextAfter($fields, (string) $next);
        }
        return $dates;
    }

    /** The order of the next date is due to be created (inside the days ahead). */
    public function isDue(): bool
    {
        if (empty($this->fields['is_active']) || empty($this->fields['date_next'])) {
            return false;
        }
        $ahead = max(0, (int) $this->fields['days_ahead']) * 86400;
        return strtotime((string) $this->fields['date_next']) <= strtotime(self::now()) + $ahead;
    }

    /** Day the order of the next date is created ('' when there is no next date). */
    public function creationDate(): string
    {
        if (empty($this->fields['date_next'])) {
            return '';
        }
        $time = strtotime((string) $this->fields['date_next']) - max(0, (int) $this->fields['days_ahead']) * 86400;
        return date('Y-m-d', max($time, strtotime(self::now())));
    }

    // ------------------------------------------------------------------
    // Input
    // ------------------------------------------------------------------

    public function post_getEmpty()
    {
        $this->fields['is_active']        = 1;
        $this->fields['frequency']        = 1;
        $this->fields['frequency_unit']   = self::UNIT_MONTH;
        $this->fields['visit_time']       = '09:00';
        $this->fields['duration_planned'] = Settings::defaultVisitMinutes();
        $this->fields['days_ahead']       = 7;
        $this->fields['skip_weekend']     = 1;
        $this->fields['date_start']       = date('Y-m-d', strtotime(self::now()) + 86400);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = $this->cleanInput($input);
        $input += [
            'is_active'        => 1,
            'frequency'        => 1,
            'frequency_unit'   => self::UNIT_MONTH,
            'visit_time'       => '09:00',
            'duration_planned' => Settings::defaultVisitMinutes(),
            'days_ahead'       => 7,
            'skip_weekend'     => 1,
        ];
        if (trim((string) ($input['name'] ?? '')) === '') {
            Session::addMessageAfterRedirect(htmlescape(__('Give the plan a name, such as "Monthly visit - Branch 2".', 'serviceorder')), false, ERROR);
            return false;
        }
        if (empty($input['date_start'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Choose the date of the first visit.', 'serviceorder')), false, ERROR);
            return false;
        }
        $input['date_next'] = self::nextAfter($input, date('Y-m-d H:i:s', strtotime(self::now())));
        return parent::prepareInputForAdd($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $input = $this->cleanInput($input);
        if (array_key_exists('name', $input) && trim((string) $input['name']) === '') {
            unset($input['name']);
        }
        if (array_key_exists('date_start', $input) && empty($input['date_start'])) {
            unset($input['date_start']);
        }
        $changed = false;
        foreach (self::SCHEDULE_FIELDS as $field) {
            if (array_key_exists($field, $input) && (string) $input[$field] !== (string) ($this->fields[$field] ?? '')) {
                $changed = true;
                break;
            }
        }
        if ($changed) {
            // From now, never again a date already created: a changed plan does not repeat this month's order.
            $after = self::now();
            if (!empty($this->fields['date_last_visit']) && strtotime((string) $this->fields['date_last_visit']) > strtotime($after)) {
                $after = (string) $this->fields['date_last_visit'];
            }
            $input['date_next'] = self::nextAfter(array_merge($this->fields, $input), date('Y-m-d H:i:s', strtotime($after)));
        }
        return parent::prepareInputForUpdate($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function cleanInput(array $input): array
    {
        // Kept by the plugin, never taken from a form.
        unset($input['date_next'], $input['date_last_visit'], $input['date_last_run'], $input['generated_count']);

        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        if (array_key_exists('frequency', $input)) {
            $input['frequency'] = max(1, min(365, (int) $input['frequency']));
        }
        if (array_key_exists('frequency_unit', $input) && !array_key_exists((string) $input['frequency_unit'], self::getUnits())) {
            $input['frequency_unit'] = self::UNIT_MONTH;
        }
        foreach (['date_start', 'date_end'] as $field) {
            if (array_key_exists($field, $input)) {
                $value = substr(trim((string) $input[$field]), 0, 10);
                $input[$field] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
            }
        }
        if (array_key_exists('visit_time', $input)) {
            $value = substr(trim((string) $input['visit_time']), 0, 5);
            $input['visit_time'] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : '09:00';
        }
        if (array_key_exists('duration_planned', $input)) {
            $input['duration_planned'] = max(5, min(1440, (int) $input['duration_planned']));
        }
        if (array_key_exists('days_ahead', $input)) {
            $input['days_ahead'] = max(0, min(90, (int) $input['days_ahead']));
        }
        foreach (['is_active', 'skip_weekend'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = empty($input[$field]) ? 0 : 1;
            }
        }
        foreach (['address' => 1000, 'description' => 10000, 'comment' => 10000] as $field => $max) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim(str_replace("\r\n", "\n", (string) $input[$field])), 0, $max);
            }
        }
        if (array_key_exists('itemtype', $input) && !in_array($input['itemtype'], (new ServiceOrder())->getEquipmentItemtypes(), true)) {
            $input['itemtype'] = null;
            $input['items_id'] = 0;
        }
        return $input;
    }

    public function cleanDBonPurge()
    {
        // The orders already created stay, without the link to the plan.
        /** @var \DBmysql $DB */
        global $DB;
        $DB->update(ServiceOrder::getTable(), ['plugin_serviceorder_preventives_id' => 0], ['plugin_serviceorder_preventives_id' => $this->getID()]);
    }

    // ------------------------------------------------------------------
    // Creation of the orders
    // ------------------------------------------------------------------

    /**
     * Creates the order and the visit of the next date of the plan and moves the plan to the date after.
     * Returns the id of the order (0 when nothing was created).
     */
    public function generateNext(bool $manual = false): int
    {
        /** @var \DBmysql $DB */
        global $DB;

        $date = (string) ($this->fields['date_next'] ?? '');
        if ($date === '') {
            return 0;
        }
        $after = strtotime(self::now()) > strtotime($date) ? date('Y-m-d H:i:s', strtotime(self::now())) : $date;
        $next = self::nextAfter($this->fields, $after);

        // The date is taken before creating anything: two runs at the same time never create it twice.
        $DB->update(self::getTable(), [
            'date_next'       => $next,
            'date_last_visit' => $date,
            'date_last_run'   => self::now(),
            'generated_count' => new QueryExpression($DB->quoteName('generated_count') . ' + 1'),
        ], ['id' => $this->getID(), 'date_next' => $date]);
        if (Compat::affectedRows() !== 1) {
            $this->getFromDB($this->getID());
            return 0;
        }

        $f = $this->fields;
        $minutes = max(5, (int) $f['duration_planned']);
        $defect = sprintf(__('Preventive visit: %s', 'serviceorder'), (string) $f['name']);
        if (trim((string) $f['description']) !== '') {
            $defect .= "\n\n" . trim((string) $f['description']);
        }
        $order = new ServiceOrder();
        $orders_id = (int) $order->add([
            'entities_id'                       => (int) $f['entities_id'],
            'plugin_serviceorder_preventives_id' => $this->getID(),
            'users_id_tech'                     => (int) $f['users_id_tech'],
            'groups_id_tech'                    => (int) $f['groups_id_tech'],
            'users_id_customer'                 => (int) $f['users_id_customer'],
            'locations_id'                      => (int) $f['locations_id'],
            'address'                           => (string) $f['address'],
            'itemtype'                          => (string) ($f['itemtype'] ?? ''),
            'items_id'                          => (int) $f['items_id'],
            'plugin_serviceorder_checklists_id' => (int) $f['plugin_serviceorder_checklists_id'],
            'reported_defect'                   => $defect,
            'date_due'                          => date('Y-m-d H:i:s', strtotime($date) + 60 * $minutes),
        ]);
        if ($orders_id <= 0) {
            $this->getFromDB($this->getID());
            return 0;
        }
        Log::history($orders_id, ServiceOrder::class, [0, '', sprintf(
            __('Created by the preventive plan %1$s (visit of %2$s).', 'serviceorder'),
            (string) $f['name'],
            Html::convDateTime($date),
        )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);

        (new Visit())->add([
            Visit::$items_id   => $orders_id,
            'date_scheduled'   => $date,
            'duration_planned' => $minutes,
            'users_id_tech'    => (int) $f['users_id_tech'],
            // The automatic action has no one to show the "technician busy" warning to.
            '_no_busy_check'   => !$manual,
        ]);

        Log::history($this->getID(), self::class, [0, '', sprintf(
            $manual ? __('Order %1$s created by hand for %2$s.', 'serviceorder') : __('Order %1$s created for %2$s.', 'serviceorder'),
            sprintf('OS-%06d', $orders_id),
            Html::convDateTime($date),
        )], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        $this->getFromDB($this->getID());
        return $orders_id;
    }

    public static function cronInfo($name)
    {
        if ($name === 'serviceorderpreventive') {
            return ['description' => __('Preventive visits: creates the service orders of the preventive plans', 'serviceorder')];
        }
        return [];
    }

    public static function cronServiceorderpreventive(CronTask $task): int
    {
        /** @var \DBmysql $DB */
        global $DB;

        $created = 0;
        $iterator = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['is_active' => 1, ['NOT' => ['date_next' => null]]],
            'ORDER'  => 'date_next',
        ]);
        foreach ($iterator as $row) {
            $plan = new self();
            if (!$plan->getFromDB((int) $row['id'])) {
                continue;
            }
            for ($i = 0; $i < self::MAX_PER_RUN && $plan->isDue(); $i++) {
                if ($plan->generateNext() <= 0) {
                    $task->log(sprintf(__('Plan %s: the order could not be created.', 'serviceorder'), (string) $plan->fields['name']));
                    break;
                }
                $created++;
            }
        }
        if ($created > 0) {
            $task->log(sprintf(__('%d preventive order(s) created.', 'serviceorder'), $created));
        }
        $task->addVolume($created);
        return $created > 0 ? 1 : 0;
    }

    // ------------------------------------------------------------------
    // Form, tabs and lists
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs);
        $this->addStandardTab(self::class, $tabs, $options);
        $this->addStandardTab(Log::class, $tabs, $options);
        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $info = null;
        if (!$this->isNewItem()) {
            $state = empty($this->fields['is_active']) ? 'paused' : (empty($this->fields['date_next']) ? 'ended' : 'active');
            $info = [
                'state'       => $state,
                'state_label' => match ($state) {
                    'paused' => __('Paused', 'serviceorder'),
                    'ended'  => __('Ended', 'serviceorder'),
                    default  => __('Active'),
                },
                'frequency'   => self::frequencyLabel((int) $this->fields['frequency'], (string) $this->fields['frequency_unit']),
                'next'        => array_map(static fn(string $d) => Html::convDateTime($d), self::preview($this->fields)),
                'creation'    => $this->creationDate() !== '' ? Html::convDate($this->creationDate()) : '',
                'last'        => !empty($this->fields['date_last_visit']) ? Html::convDateTime((string) $this->fields['date_last_visit']) : '',
                'count'       => (int) $this->fields['generated_count'],
                'orders_url'  => self::getFormURLWithID($this->getID()) . '&forcetab=' . rawurlencode(self::class . '$1'),
                'can_generate' => !empty($this->fields['date_next']) && $this->canUpdateItem() && ServiceOrder::canCreate(),
            ];
        }
        TemplateRenderer::getInstance()->display('@serviceorder/preventive.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'units'           => self::getUnits(),
            'equipment_types' => (new ServiceOrder())->getEquipmentItemtypes(),
            'info'            => $info,
        ]);
        return true;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof self && !$item->isNewItem()) {
            $count = $_SESSION['glpishow_count_on_tabs']
                ? countElementsInTable(ServiceOrder::getTable(), ['plugin_serviceorder_preventives_id' => $item->getID(), 'is_deleted' => 0])
                : 0;
            return self::createTabEntry(ServiceOrder::getTypeName(Session::getPluralNumber()), $count, null, ServiceOrder::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        /** @var \DBmysql $DB */
        global $DB;
        if (!$item instanceof self) {
            return false;
        }
        $orders = [];
        foreach (
            $DB->request([
                'FROM'  => ServiceOrder::getTable(),
                'WHERE' => ['plugin_serviceorder_preventives_id' => $item->getID(), 'is_deleted' => 0],
                'ORDER' => ['id DESC'],
                'LIMIT' => self::TAB_LIMIT,
            ]) as $row
        ) {
            $visit = $DB->request([
                'FROM'  => Visit::getTable(),
                'WHERE' => [Visit::$items_id => $row['id'], 'NOT' => ['status' => Visit::STATUS_CANCELLED]],
                'ORDER' => ['date_scheduled DESC'],
                'LIMIT' => 1,
            ])->current();
            $orders[] = [
                'number'       => sprintf('OS-%06d', $row['id']),
                'url'          => ServiceOrder::getFormURLWithID((int) $row['id']),
                'status_label' => ServiceOrder::getStatuses()[(int) $row['status']] ?? '',
                'status_color' => ServiceOrder::getStatusColor((int) $row['status']),
                'visit_date'   => $visit ? Html::convDateTime($visit['date_scheduled']) : '',
                'visit_label'  => $visit ? (Visit::getStatuses()[(int) $visit['status']] ?? '') : '',
                'visit_color'  => $visit ? Visit::getStatusColor((int) $visit['status']) : '',
                'visit_url'    => $visit ? Visit::getFormURLWithID((int) $visit['id']) : '',
                'technician'   => $visit && $visit['users_id_tech'] ? getUserName((int) $visit['users_id_tech']) : '',
                'date_done'    => Html::convDateTime($row['date_done']),
            ];
        }
        TemplateRenderer::getInstance()->display('@serviceorder/preventive_orders.html.twig', [
            'orders' => $orders,
            'limit'  => self::TAB_LIMIT,
        ]);
        return true;
    }

    public function rawSearchOptions()
    {
        $t = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = ['id' => 1, 'table' => $t, 'field' => 'name', 'name' => __('Name'), 'datatype' => 'itemlink', 'massiveaction' => false];
        $tab[] = ['id' => 2, 'table' => $t, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false];
        $tab[] = ['id' => 3, 'table' => $t, 'field' => 'is_active', 'name' => __('Active'), 'datatype' => 'bool'];
        $tab[] = ['id' => 4, 'table' => $t, 'field' => 'frequency', 'name' => __('Frequency', 'serviceorder'), 'datatype' => 'specific', 'additionalfields' => ['frequency_unit'], 'massiveaction' => false, 'searchtype' => ['equals']];
        $tab[] = ['id' => 5, 'table' => $t, 'field' => 'date_next', 'name' => __('Next visit', 'serviceorder'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 6, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_tech', 'name' => __('Technician'), 'datatype' => 'dropdown', 'right' => 'own_ticket'];
        $tab[] = ['id' => 7, 'table' => 'glpi_locations', 'field' => 'completename', 'name' => \Location::getTypeName(1), 'datatype' => 'dropdown'];
        $tab[] = ['id' => 8, 'table' => Checklist::getTable(), 'field' => 'name', 'linkfield' => 'plugin_serviceorder_checklists_id', 'name' => Checklist::getTypeName(1), 'datatype' => 'dropdown'];
        $tab[] = ['id' => 9, 'table' => $t, 'field' => 'date_last_visit', 'name' => __('Last visit created', 'serviceorder'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 10, 'table' => $t, 'field' => 'days_ahead', 'name' => __('Days ahead', 'serviceorder'), 'datatype' => 'number', 'min' => 0, 'max' => 90];
        $tab[] = ['id' => 11, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'groups_id_tech', 'name' => __('Group in charge'), 'datatype' => 'dropdown'];
        $tab[] = ['id' => 12, 'table' => $t, 'field' => 'generated_count', 'name' => __('Orders created', 'serviceorder'), 'datatype' => 'number', 'massiveaction' => false];
        $tab[] = ['id' => 19, 'table' => $t, 'field' => 'date_mod', 'name' => __('Last update'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => \Entity::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false];
        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'frequency' && is_array($values)) {
            return htmlescape(self::frequencyLabel((int) ($values['frequency'] ?? 1), (string) ($values['frequency_unit'] ?? self::UNIT_MONTH)));
        }
        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'frequency') {
            $value = is_array($values) ? ($values[$field] ?? '') : $values;
            return Dropdown::showNumber($name, ['value' => (int) $value ?: 1, 'min' => 1, 'max' => 365, 'display' => false]);
        }
        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }
}
