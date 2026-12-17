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

use Group_User;
use Planning;
use Session;

/**
 * Visits in the GLPI Planning (Assistance > Planning, "Your planning" on the home page, iCal and CSV exports).
 *
 * The class is registered in $CFG_GLPI['planning_types'] (setup.php). GLPI then asks it for the events of each
 * technician shown in the planning, and for the busy periods when a task, a reminder or a visit is scheduled.
 * A visit still to happen can be dragged to another time, resized or moved to another technician; done and
 * cancelled visits are read only.
 */
trait VisitPlanning
{
    /** Shortest block drawn for a visit (a check-in and check-out a few minutes apart stays visible). */
    private static int $planning_min_minutes = 15;

    /**
     * Events of the visits of one technician (or of the users of a group) between two dates.
     *
     * @param array<string, mixed> $options who, whogroup, begin, end, color, event_type_color, state_done,
     *                                      genical, check_planned
     * @return array<int|string, mixed>
     */
    public static function populatePlanning($options = []): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;

        $options += [
            'who' => 0, 'whogroup' => 0, 'begin' => '', 'end' => '', 'color' => '', 'event_type_color' => '',
            'state_done' => true, 'genical' => false, 'check_planned' => false,
        ];
        $events = [];
        $begin = (string) $options['begin'];
        $end = (string) $options['end'];
        if ($begin === '' || $end === '' || !self::canView()) {
            return $options['check_planned'] ? ['items' => []] : [];
        }

        $techs = [];
        if ((int) $options['who'] > 0) {
            $techs = [(int) $options['who']];
        } elseif ((int) $options['whogroup'] > 0) {
            foreach (Group_User::getGroupUsers((int) $options['whogroup']) as $user) {
                $techs[] = (int) $user['id'];
            }
        }
        if ($techs === []) {
            return $options['check_planned'] ? ['items' => []] : [];
        }

        $statuses = [self::STATUS_SCHEDULED, self::STATUS_ON_SITE];
        if ($options['state_done'] || $options['check_planned']) {
            $statuses[] = self::STATUS_DONE;
        }
        // Wide window on the start (a visit can begin the day before and end inside the range);
        // the exact overlap is checked below with the real start and end of each visit.
        $from = date('Y-m-d H:i:s', strtotime($begin) - DAY_TIMESTAMP);
        $rows = $DB->request([
            'SELECT'     => ['v.*', 'o.customer_name AS so_customer'],
            'FROM'       => self::getTable() . ' AS v',
            'INNER JOIN' => [ServiceOrder::getTable() . ' AS o' => ['ON' => ['v' => self::$items_id, 'o' => 'id']]],
            'WHERE'      => [
                'o.is_deleted'    => 0,
                'v.users_id_tech' => $techs,
                'v.status'        => $statuses,
                'OR'              => [
                    ['AND' => [['v.date_scheduled' => ['>=', $from]], ['v.date_scheduled' => ['<', $end]]]],
                    ['AND' => [['v.date_checkin' => ['>=', $from]], ['v.date_checkin' => ['<', $end]]]],
                ],
            ] + getEntitiesRestrictCriteria('o', '', '', true),
            'ORDER'      => ['v.date_scheduled'],
            'LIMIT'      => 2000,
        ]);

        $orders = [];
        foreach ($rows as $row) {
            [$start, $stop] = self::planningPeriod($row);
            if ($start === null || $stop <= $begin || $start >= $end) {
                continue;
            }
            $orders_id = (int) $row[self::$items_id];
            if (!array_key_exists($orders_id, $orders)) {
                $order = new ServiceOrder();
                $orders[$orders_id] = $order->getFromDB($orders_id) ? $order : null;
            }
            $order = $orders[$orders_id];
            if ($order === null) {
                continue;
            }

            $visit = new self();
            $visit->fields = $row;
            $id = (int) $row['id'];
            $status = (int) $row['status'];
            $number = $order->getNumber();
            $customer = trim((string) $row['so_customer']);
            $defect = trim((string) $order->fields['reported_defect']);
            $url = $options['genical']
                ? $CFG_GLPI['url_base'] . self::getFormURLWithID($id, false)
                : self::getFormURLWithID($id);

            $events[self::class . $id] = [
                'itemtype'         => self::class,
                'id'               => $id,
                self::getForeignKeyField() => $id,
                'users_id'         => (int) $row['users_id_tech'],
                'users_id_tech'    => (int) $row['users_id_tech'],
                'name'             => $customer !== '' ? sprintf('%s · %s', $number, $customer) : $number,
                'text'             => $defect,
                'content'          => $defect,
                'begin'            => $start,
                'end'              => $stop,
                'url'              => $url,
                'editable'         => $status === self::STATUS_SCHEDULED && $visit->canUpdateItem(),
                'state'            => $status === self::STATUS_DONE ? Planning::DONE : Planning::TODO,
                'color'            => $options['color'],
                'event_type_color' => $options['event_type_color'],
                'background'       => false,
                // Shown by displayPlanningItem()
                'so_number'        => $number,
                'so_rank'          => $visit->getRank(),
                'so_status'        => $status,
                'so_customer'      => $customer,
                'so_address'       => $order->getServiceAddress(),
                'so_phone'         => trim((string) $order->fields['customer_phone']),
                'so_equipment'     => trim((string) $order->fields['equipment']),
                'so_problem'       => mb_strlen($defect) > 240 ? mb_substr($defect, 0, 240) . '…' : $defect,
                'so_scheduled'     => (string) $row['date_scheduled'],
                'so_duration'      => (int) $row['duration_planned'],
            ];
        }

        // GLPI reads the busy periods of plugin types from the "items" key.
        return $options['check_planned'] ? ['items' => $events] : $events;
    }

    /**
     * Start and end of a visit in the planning: planned time while it is to happen, real times once on site.
     *
     * @param array<string, mixed> $row
     * @return array{0: ?string, 1: string}
     */
    public static function planningPeriod(array $row): array
    {
        $status = (int) $row['status'];
        $planned = 60 * max(1, (int) $row['duration_planned']);
        $start = !empty($row['date_checkin']) && $status !== self::STATUS_SCHEDULED
            ? (string) $row['date_checkin']
            : (string) ($row['date_scheduled'] ?? '');
        if ($start === '') {
            return [null, ''];
        }
        $start_ts = strtotime($start);
        if ($status === self::STATUS_DONE && !empty($row['date_checkout'])) {
            $end_ts = strtotime((string) $row['date_checkout']);
        } elseif ($status === self::STATUS_ON_SITE) {
            // Still on site: until now, or until the planned end if that is later.
            $end_ts = max($start_ts + $planned, strtotime(self::now()));
        } else {
            $end_ts = $start_ts + $planned;
        }
        $end_ts = max($end_ts, $start_ts + 60 * self::$planning_min_minutes);
        return [date('Y-m-d H:i:s', $start_ts), date('Y-m-d H:i:s', $end_ts)];
    }

    /**
     * HTML of a visit in the planning: short in the block, complete in the tooltip.
     *
     * @param array<string, mixed> $val
     */
    public static function displayPlanningItem(array $val, $who, $type = '', $complete = false): string
    {
        $status = (int) ($val['so_status'] ?? 0);
        $label = self::getStatuses()[$status] ?? '';
        $visit = sprintf(__('Visit %d', 'serviceorder'), (int) ($val['so_rank'] ?? 0));
        $address = trim((string) ($val['so_address'] ?? ''));

        if (!$complete) {
            $parts = array_filter([$visit, $label, $address]);
            return '<div class="event-description">' . htmlescape(implode(' · ', $parts)) . '</div>';
        }

        $time = sprintf(
            __('%1$s to %2$s', 'serviceorder'),
            date('H:i', strtotime((string) $val['begin'])),
            date('H:i', strtotime((string) $val['end']))
        );
        $lines = [
            [__('Service order', 'serviceorder'), (string) ($val['so_number'] ?? '') . ' · ' . $visit],
            [__('Status'), $label],
            [__('Time', 'serviceorder'), $time],
            [__('Technician'), getUserName((int) ($val['users_id_tech'] ?? 0))],
            [__('Customer', 'serviceorder'), (string) ($val['so_customer'] ?? '')],
            [__('Phone'), (string) ($val['so_phone'] ?? '')],
            [__('Service address', 'serviceorder'), $address],
            [__('Equipment', 'serviceorder'), (string) ($val['so_equipment'] ?? '')],
            [__('Problem', 'serviceorder'), (string) ($val['so_problem'] ?? '')],
        ];
        $html = '<div class="serviceorder-planning-tip">'
            . '<div class="fw-bold mb-1"><i class="' . htmlescape(self::getIcon()) . ' me-1"></i>'
            . htmlescape((string) ($val['name'] ?? '')) . '</div>';
        foreach ($lines as [$name, $value]) {
            if (trim($value) === '') {
                continue;
            }
            $html .= '<div><span class="text-muted">' . htmlescape($name) . ':</span> '
                . nl2br(htmlescape($value)) . '</div>';
        }
        return $html . '</div>';
    }

    /**
     * Line of the warning "the technician is already planned" when another event overlaps a visit.
     *
     * @param array<string, mixed> $val
     */
    public function getAlreadyPlannedInformation(array $val): string
    {
        return htmlescape(sprintf(
            __('%1$s: %2$s from %3$s to %4$s', 'serviceorder'),
            self::getTypeName(1),
            (string) ($val['name'] ?? ''),
            \Html::convDateTime((string) $val['begin']),
            \Html::convDateTime((string) $val['end'])
        ));
    }

    /**
     * Moving or resizing a visit in the planning sends plan[begin] and plan[end]: they become the new
     * date and planned duration. Only a visit still to happen can be moved.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function planInput(array $input): array
    {
        if (!isset($input['plan']) || !is_array($input['plan'])) {
            return $input;
        }
        $plan = $input['plan'];
        unset($input['plan']);
        if ($this->isNewItem() === false && (int) ($this->fields['status'] ?? 0) !== self::STATUS_SCHEDULED) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Only a visit still to happen can be moved in the planning.', 'serviceorder')),
                false,
                ERROR
            );
            return $input;
        }
        $begin = strtotime((string) ($plan['begin'] ?? ''));
        $end = strtotime((string) ($plan['end'] ?? ''));
        if ($begin === false) {
            return $input;
        }
        $input['date_scheduled'] = date('Y-m-d H:i:00', $begin);
        if ($end !== false && $end > $begin) {
            $input['duration_planned'] = (int) round(($end - $begin) / 60);
        }
        return $input;
    }

    /**
     * Warns (without blocking) when the technician already has a task, a reminder or another visit at that time.
     *
     * @param array<string, mixed> $input
     */
    private function warnIfBusy(array $input): void
    {
        if (!empty($input['_no_busy_check'])) {
            return;
        }
        $tech = (int) ($input['users_id_tech'] ?? $this->fields['users_id_tech'] ?? 0);
        $date = (string) ($input['date_scheduled'] ?? $this->fields['date_scheduled'] ?? '');
        $minutes = (int) ($input['duration_planned'] ?? $this->fields['duration_planned'] ?? 0);
        if ($tech <= 0 || $date === '' || $minutes <= 0) {
            return;
        }
        $begin = strtotime($date);
        if ($begin === false) {
            return;
        }
        $except = $this->isNewItem() ? [] : [self::class => [$this->getID()]];
        Planning::checkAlreadyPlanned($tech, date('Y-m-d H:i:s', $begin), date('Y-m-d H:i:s', $begin + 60 * $minutes), $except);
    }
}
