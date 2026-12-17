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

use Glpi\DBAL\QueryExpression;
use Html;

/**
 * Reports of the service orders for a period, limited to the entities of the session:
 * orders opened and completed, average time to complete, visits, time on site, km and expenses,
 * current backlog, technicians, most used parts and services, next visits and overdue orders
 * (revenue and approval rate only with the values on). CSV export.
 */
class Report
{
    private string $from;
    private string $to;

    public function __construct(?string $from, ?string $to)
    {
        $today = date('Y-m-d');
        $this->from = self::validDate($from) ?? date('Y-m-01');
        $this->to = self::validDate($to) ?? $today;
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
    }

    private static function validDate(?string $value): ?string
    {
        $value = trim((string) $value);
        $date = \DateTime::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    public function from(): string
    {
        return $this->from;
    }

    public function to(): string
    {
        return $this->to;
    }

    /** @return array<string, string> period start and end as datetimes */
    private function range(): array
    {
        return [$this->from . ' 00:00:00', $this->to . ' 23:59:59'];
    }

    /** @return array<int|string, mixed> WHERE of the visible, not deleted orders */
    private static function visible(string $alias = ''): array
    {
        $table = ServiceOrder::getTable();
        $prefix = $alias !== '' ? $alias . '.' : '';
        return [$prefix . 'is_deleted' => 0] + getEntitiesRestrictCriteria($alias !== '' ? $alias : $table, '', '', true);
    }

    /** @return array<string, mixed> */
    private function between(string $field): array
    {
        [$start, $end] = $this->range();
        return [[$field => ['>=', $start]], [$field => ['<=', $end]]];
    }

    /** @return array<string, mixed> all the data shown on the page */
    public function data(): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $t = ServiceOrder::getTable();
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $pricing = Settings::pricing();
        [$start, $end] = $this->range();

        $opened = (int) $DB->request([
            'COUNT' => 'n',
            'FROM'  => $t,
            'WHERE' => self::visible() + $this->between('date_open'),
        ])->current()['n'];

        $completed = $DB->request([
            'SELECT' => [
                new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n')),
                new QueryExpression('COALESCE(SUM(' . $DB->quoteName('total') . '), 0) AS ' . $DB->quoteName('revenue')),
                new QueryExpression('AVG(TIMESTAMPDIFF(HOUR, ' . $DB->quoteName('date_open') . ', ' . $DB->quoteName('date_done') . ')) AS ' . $DB->quoteName('hours')),
            ],
            'FROM'   => $t,
            'WHERE'  => self::visible() + ['status' => ServiceOrder::STATUS_DONE] + $this->between('date_done'),
        ])->current();
        $completed_count = (int) $completed['n'];
        $revenue = (float) $completed['revenue'];

        $answers = [ServiceOrder::APPROVAL_APPROVED => 0, ServiceOrder::APPROVAL_REJECTED => 0];
        if ($pricing) {
            foreach (
                $DB->request([
                    'SELECT'  => ['approval_status', new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n'))],
                    'FROM'    => $t,
                    'WHERE'   => self::visible() + ['approval_status' => array_keys($answers)] + $this->between('approval_date'),
                    'GROUPBY' => 'approval_status',
                ]) as $row
            ) {
                $answers[(int) $row['approval_status']] = (int) $row['n'];
            }
        }
        $answered = array_sum($answers);

        // Backlog: orders not completed nor cancelled, whatever the period.
        $backlog = [];
        foreach (ServiceOrder::getSelectableStatuses() as $status => $label) {
            if (!in_array($status, ServiceOrder::CLOSED_STATUSES, true)) {
                $backlog[$status] = ['label' => $label, 'color' => ServiceOrder::getStatusColor($status), 'count' => 0];
            }
        }
        foreach (
            $DB->request([
                'SELECT'  => ['status', new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n'))],
                'FROM'    => $t,
                'WHERE'   => self::visible() + ['NOT' => ['status' => ServiceOrder::CLOSED_STATUSES]],
                'GROUPBY' => 'status',
            ]) as $row
        ) {
            $status = (int) $row['status'];
            $backlog[$status] ??= ['label' => ServiceOrder::getStatuses()[$status] ?? (string) $status, 'color' => ServiceOrder::getStatusColor($status), 'count' => 0];
            $backlog[$status]['count'] = (int) $row['n'];
        }
        $backlog_total = array_sum(array_column($backlog, 'count'));
        $backlog_max = max([1, ...array_column($backlog, 'count')]);
        foreach ($backlog as &$row) {
            $row['pct'] = round(100 * $row['count'] / $backlog_max, 1);
        }
        unset($row);

        $visits = Visit::totalsBetween($start, $end);

        return [
            'from'            => $this->from,
            'to'              => $this->to,
            'pricing'         => $pricing,
            'opened'          => $opened,
            'completed'       => $completed_count,
            'turnaround_days' => $completed['hours'] !== null ? Html::formatNumber((float) $completed['hours'] / 24, false, 1) : '—',
            'visits_done'     => $visits['done'],
            'on_site'         => Visit::formatMinutes($visits['minutes']),
            'travel'          => Visit::formatMinutes($visits['travel']),
            'km'              => $visits['km'] > 0 ? Visit::formatKm($visits['km']) : '—',
            'expense'         => Money::format($visits['expense']),
            // Cost of the km: shown when a value of the km is set (or visits kept one at their check-out).
            'km_costing'      => Settings::kmRate() > 0 || $visits['km_cost'] > 0,
            'km_rate'         => Money::format(Settings::kmRate()),
            'km_cost'         => Money::format($visits['km_cost']),
            'travel_cost'     => Money::format($visits['km_cost'] + $visits['expense']),
            'revenue'         => Money::format($revenue),
            'approval_rate'   => $answered > 0 ? Html::formatNumber(100 * $answers[ServiceOrder::APPROVAL_APPROVED] / $answered, false, 0) . '%' : '—',
            'approved'        => $answers[ServiceOrder::APPROVAL_APPROVED],
            'rejected'        => $answers[ServiceOrder::APPROVAL_REJECTED],
            'backlog'         => array_values($backlog),
            'backlog_total'   => $backlog_total,
            'technicians'     => $this->technicians($visits['per_tech'], $pricing),
            'top_items'       => $this->topItems($pricing),
            'upcoming'        => Visit::upcoming(7),
            'overdue'         => $this->overdue($now),
        ];
    }

    /**
     * Per technician: orders opened and completed in the period, visits done, time on site, km and expenses (and revenue with values on).
     *
     * @param array<int, array<string, int|float>> $per_tech visit totals per technician (Visit::totalsBetween)
     * @return array<int, array<string, mixed>>
     */
    private function technicians(array $per_tech, bool $pricing): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $t = ServiceOrder::getTable();
        $blank = ['opened' => 0, 'completed' => 0, 'revenue' => 0.0, 'done' => 0, 'minutes' => 0, 'km' => 0.0, 'expense' => 0.0, 'km_cost' => 0.0];
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'  => ['users_id_tech', new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n'))],
                'FROM'    => $t,
                'WHERE'   => self::visible() + $this->between('date_open'),
                'GROUPBY' => 'users_id_tech',
            ]) as $row
        ) {
            $rows[(int) $row['users_id_tech']] = ['opened' => (int) $row['n']] + $blank;
        }
        foreach (
            $DB->request([
                'SELECT'  => [
                    'users_id_tech',
                    new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n')),
                    new QueryExpression('COALESCE(SUM(' . $DB->quoteName('total') . '), 0) AS ' . $DB->quoteName('revenue')),
                ],
                'FROM'    => $t,
                'WHERE'   => self::visible() + ['status' => ServiceOrder::STATUS_DONE] + $this->between('date_done'),
                'GROUPBY' => 'users_id_tech',
            ]) as $row
        ) {
            $id = (int) $row['users_id_tech'];
            $rows[$id] ??= $blank;
            $rows[$id]['completed'] = (int) $row['n'];
            $rows[$id]['revenue'] = (float) $row['revenue'];
        }
        foreach ($per_tech as $id => $v) {
            $rows[$id] ??= $blank;
            $rows[$id]['done'] = (int) $v['done'];
            $rows[$id]['minutes'] = (int) $v['minutes'];
            $rows[$id]['km'] = (float) $v['km'];
            $rows[$id]['expense'] = (float) $v['expense'];
            $rows[$id]['km_cost'] = (float) $v['km_cost'];
        }
        uasort($rows, static fn($a, $b) => [$b['minutes'], $b['done'], $b['completed'], $b['opened']] <=> [$a['minutes'], $a['done'], $a['completed'], $a['opened']]);
        $max = max([0, ...array_column($rows, 'minutes')]);
        $out = [];
        foreach ($rows as $id => $row) {
            $out[] = [
                'name'      => $id > 0 ? getUserName($id) : __('Without technician', 'serviceorder'),
                'opened'    => $row['opened'],
                'completed' => $row['completed'],
                'visits'    => $row['done'],
                'on_site'   => Visit::formatMinutes($row['minutes']),
                'km'        => $row['km'] > 0 ? Visit::formatKm($row['km']) : '—',
                'expense'   => $row['expense'] > 0 ? Money::format($row['expense']) : '—',
                'km_cost'   => $row['km_cost'] > 0 ? Money::format($row['km_cost']) : '—',
                'travel_cost' => $row['km_cost'] + $row['expense'] > 0 ? Money::format($row['km_cost'] + $row['expense']) : '—',
                'revenue'   => $pricing ? Money::format($row['revenue']) : '',
                'pct'       => $max > 0 ? round(100 * $row['minutes'] / $max, 1) : 0,
            ];
        }
        return $out;
    }

    /** @return array<int, array<string, mixed>> parts and services of the orders completed in the period, by amount (values on) or quantity */
    private function topItems(bool $pricing): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $o = ServiceOrder::getTable();
        $l = ServiceOrderItem::getTable();
        $amount = 'GREATEST(' . $DB->quoteName('l.quantity') . ' * ' . $DB->quoteName('l.unit_price') . ' - ' . $DB->quoteName('l.discount') . ', 0)';
        $iterator = $DB->request([
            'SELECT'    => [
                'l.description',
                'l.type',
                new QueryExpression('SUM(' . $DB->quoteName('l.quantity') . ') AS ' . $DB->quoteName('qty')),
                new QueryExpression('SUM(' . $amount . ') AS ' . $DB->quoteName('amount')),
                new QueryExpression('COUNT(DISTINCT ' . $DB->quoteName('o.id') . ') AS ' . $DB->quoteName('orders')),
            ],
            'FROM'      => $l . ' AS l',
            'INNER JOIN' => [
                $o . ' AS o' => ['ON' => ['l' => 'plugin_serviceorder_serviceorders_id', 'o' => 'id']],
            ],
            'WHERE'     => self::visible('o') + ['o.status' => ServiceOrder::STATUS_DONE] + $this->between('o.date_done'),
            'GROUPBY'   => ['l.description', 'l.type'],
            'ORDER'     => $pricing ? ['amount DESC', 'qty DESC'] : ['qty DESC', 'orders DESC'],
            'LIMIT'     => 10,
        ]);
        $rows = iterator_to_array($iterator, false);
        $key = $pricing ? 'amount' : 'qty';
        $max = max([0.0, ...array_map(static fn($r) => (float) $r[$key], $rows)]);
        $types = CatalogItem::getTypes();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'description' => (string) $row['description'],
                'type'        => $types[$row['type']] ?? (string) $row['type'],
                'qty'         => Html::formatNumber((float) $row['qty'], false, (float) $row['qty'] == floor((float) $row['qty']) ? 0 : 2),
                'orders'      => (int) $row['orders'],
                'amount'      => $pricing ? Money::format((float) $row['amount']) : '',
                'pct'         => $max > 0 ? round(100 * (float) $row[$key] / $max, 1) : 0,
            ];
        }
        return $out;
    }

    /** @return array<int, array<string, mixed>> open orders past the due date */
    private function overdue(string $now): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $out = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'status', 'customer_name', 'equipment', 'date_due', 'users_id_tech'],
                'FROM'   => ServiceOrder::getTable(),
                'WHERE'  => self::visible() + [
                    'NOT' => ['status' => ServiceOrder::CLOSED_STATUSES],
                    ['NOT' => ['date_due' => null]],
                    ['date_due' => ['<', $now]],
                ],
                'ORDER'  => 'date_due',
                'LIMIT'  => 50,
            ]) as $row
        ) {
            $out[] = [
                'url'        => ServiceOrder::getFormURLWithID((int) $row['id']),
                'number'     => (string) $row['name'],
                'status'     => ServiceOrder::getStatuses()[(int) $row['status']] ?? '',
                'color'      => ServiceOrder::getStatusColor((int) $row['status']),
                'customer'   => (string) $row['customer_name'],
                'equipment'  => (string) $row['equipment'],
                'due'        => Html::convDateTime($row['date_due']),
                'days'       => max(0, (int) floor((strtotime($now) - strtotime((string) $row['date_due'])) / DAY_TIMESTAMP)),
                'technician' => $row['users_id_tech'] ? getUserName((int) $row['users_id_tech']) : '',
            ];
        }
        return $out;
    }

    /** Sends the orders opened or completed in the period as CSV (";" separated, UTF-8 with BOM for Excel). */
    public function sendCsv(): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        [$start, $end] = $this->range();
        $pricing = Settings::pricing();
        $orders = iterator_to_array($DB->request([
            'FROM'  => ServiceOrder::getTable(),
            'WHERE' => self::visible() + [
                'OR' => [
                    [['date_open' => ['>=', $start]], ['date_open' => ['<=', $end]]],
                    [['date_done' => ['>=', $start]], ['date_done' => ['<=', $end]]],
                ],
            ],
            'ORDER' => 'id',
        ]), false);

        // Visits done of these orders, summed per order.
        $visits = [];
        if ($orders !== []) {
            $fk = 'plugin_serviceorder_serviceorders_id';
            foreach (
                $DB->request([
                    'SELECT'  => [
                        $fk,
                        new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n')),
                        new QueryExpression('COALESCE(SUM(GREATEST(1, TIMESTAMPDIFF(MINUTE, ' . $DB->quoteName('date_checkin') . ', ' . $DB->quoteName('date_checkout') . '))), 0) AS ' . $DB->quoteName('minutes')),
                        new QueryExpression('COALESCE(SUM(' . $DB->quoteName('travel_km') . '), 0) AS ' . $DB->quoteName('km')),
                        new QueryExpression('COALESCE(SUM(' . $DB->quoteName('expense_amount') . '), 0) AS ' . $DB->quoteName('expense')),
                        new QueryExpression('COALESCE(SUM(' . Visit::kmCostSql() . '), 0) AS ' . $DB->quoteName('km_cost')),
                    ],
                    'FROM'    => Visit::getTable(),
                    'WHERE'   => [$fk => array_column($orders, 'id'), 'status' => Visit::STATUS_DONE],
                    'GROUPBY' => $fk,
                ]) as $row
            ) {
                $visits[(int) $row[$fk]] = $row;
            }
        }

        $filename = sprintf('ordens-de-servico_%s_%s.csv', $this->from, $this->to);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $head = [
            __('Number', 'serviceorder'), __('Status'), __('Customer', 'serviceorder'), __('Phone'), __('Email'),
            __('Service address', 'serviceorder'), __('Equipment', 'serviceorder'), __('Technician'), __('Opening date'),
            __('Due date', 'serviceorder'), __('Completion date', 'serviceorder'), __('Visits done', 'serviceorder'),
            __('Time on site (min)', 'serviceorder'), __('Km', 'serviceorder'), __('Cost of the km', 'serviceorder'),
            __('Expenses', 'serviceorder'), __('Travel cost', 'serviceorder'),
        ];
        if ($pricing) {
            $head[] = __('Approval', 'serviceorder');
            $head[] = __('Total', 'serviceorder');
        }
        fputcsv($out, $head, ';', '"', '');
        $statuses = ServiceOrder::getStatuses();
        $approvals = ServiceOrder::getApprovalStatuses();
        $order = new ServiceOrder();
        foreach ($orders as $row) {
            $order->fields = $row;
            $v = $visits[(int) $row['id']] ?? ['n' => 0, 'minutes' => 0, 'km' => 0, 'expense' => 0, 'km_cost' => 0];
            $cells = [
                $row['name'], $statuses[(int) $row['status']] ?? '', $row['customer_name'], $row['customer_phone'], $row['customer_email'],
                $order->getServiceAddress(), $row['equipment'],
                $row['users_id_tech'] ? getUserName((int) $row['users_id_tech']) : '',
                Html::convDateTime($row['date_open']), Html::convDateTime($row['date_due']), Html::convDateTime($row['date_done']),
                (int) $v['n'], (int) $v['minutes'], Html::formatNumber((float) $v['km'], false, 1),
                Money::format((float) $v['km_cost']), Money::format((float) $v['expense']),
                Money::format((float) $v['km_cost'] + (float) $v['expense']),
            ];
            if ($pricing) {
                $cells[] = $approvals[(int) $row['approval_status']] ?? '';
                $cells[] = Money::format((float) $row['total']);
            }
            fputcsv($out, array_map([self::class, 'csvCell'], $cells), ';', '"', '');
        }
        fclose($out);
    }

    /** Text of a CSV cell, protected against formulas when opened in a spreadsheet. */
    private static function csvCell(mixed $value): string
    {
        $value = (string) ($value ?? '');
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
