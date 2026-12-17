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
use Glpi\Application\View\TemplateRenderer;
use Html;
use Session;
use TCPDF;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of Refund for GLPI 12. */
    abstract class RefundBase extends CommonDBTM
    {
        public static string $rightname = 'plugin_serviceorder_refund';
    }
} else {
    /** @internal Properties of Refund for GLPI 11. */
    abstract class RefundBase extends CommonDBTM
    {
        public static $rightname = 'plugin_serviceorder_refund';
    }
}

/**
 * Refund of a technician for a month: km driven × value of the km (kept at each check-out) plus the expenses
 * of the visits checked out in the month. Marking the month as paid keeps a Refund with the totals and links
 * it to the visits (km) and to the expenses it paid, which can then no longer change. Expenses added later
 * stay pending and go into a new refund. The PDF of the month is the report for the finance team.
 *
 * Right plugin_serviceorder_refund: READ = see every technician; UPDATE = mark as paid (and undo).
 * Without it, a technician sees only the own refund.
 */
class Refund extends RefundBase
{
    /** Visits listed in one month of one technician. */
    private const MAX_VISITS = 500;
    /** Pictures of receipts printed in the PDF. */
    private const PDF_RECEIPTS = 60;

    public static function getTypeName($nb = 0)
    {
        return _n('Refund', 'Refunds', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-cash';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(static::$rightname, READ);
    }

    public static function canPay(): bool
    {
        return (bool) Session::haveRight(static::$rightname, UPDATE);
    }

    private static function now(): string
    {
        return $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    /** "2026-12" when valid, otherwise the current month. */
    public static function validPeriod(?string $period): string
    {
        return is_string($period) && preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $period) ? $period : date('Y-m', strtotime(self::now()));
    }

    /** "December 2026" in the language of the user. */
    public static function periodLabel(string $period): string
    {
        $months = [
            1 => __('January'), 2 => __('February'), 3 => __('March'), 4 => __('April'), 5 => __('May'), 6 => __('June'),
            7 => __('July'), 8 => __('August'), 9 => __('September'), 10 => __('October'), 11 => __('November'), 12 => __('December'),
        ];
        [$y, $m] = array_map('intval', explode('-', $period));
        return sprintf('%s %d', $months[$m] ?? $m, $y);
    }

    /** @return array{0: string, 1: string} first and last second of the month */
    private static function range(string $period): array
    {
        $start = $period . '-01 00:00:00';
        return [$start, date('Y-m-t 23:59:59', strtotime($start))];
    }

    // ------------------------------------------------------------------
    // Data of a month
    // ------------------------------------------------------------------

    /**
     * Technicians with visits checked out in the month (visible entities).
     *
     * @return array<int, string>
     */
    public static function technicians(string $period): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        [$start, $end] = self::range($period);
        $techs = [];
        foreach (
            $DB->request([
                'SELECT'     => ['v.users_id_tech'],
                'DISTINCT'   => true,
                'FROM'       => Visit::getTable() . ' AS v',
                'INNER JOIN' => [ServiceOrder::getTable() . ' AS o' => ['ON' => ['v' => Visit::$items_id, 'o' => 'id']]],
                'WHERE'      => [
                    'o.is_deleted' => 0,
                    'v.status'     => Visit::STATUS_DONE,
                    ['v.users_id_tech' => ['>', 0]],
                    ['v.date_checkout' => ['>=', $start]],
                    ['v.date_checkout' => ['<=', $end]],
                ] + getEntitiesRestrictCriteria('o', '', '', true),
            ]) as $row
        ) {
            $techs[(int) $row['users_id_tech']] = getUserName((int) $row['users_id_tech']);
        }
        asort($techs);
        return $techs;
    }

    /**
     * Visits of a technician checked out in the month, with the km, the cost of the km and the expenses,
     * what is pending and what was already paid.
     *
     * @return array<string, mixed>
     */
    public static function month(int $users_id, string $period): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        [$start, $end] = self::range($period);
        $current_rate = Settings::kmRate();
        $lines = [];
        $tot = [
            'visits' => 0, 'km' => 0.0, 'km_cost' => 0.0, 'expense' => 0.0, 'total' => 0.0,
            'pending_km_cost' => 0.0, 'pending_expense' => 0.0, 'pending' => 0.0, 'missing' => 0,
        ];
        $pending_visits = [];
        $pending_expenses = [];
        $receipts = [];

        $iterator = $DB->request([
            'SELECT'     => ['v.*', 'o.entities_id AS order_entity'],
            'FROM'       => Visit::getTable() . ' AS v',
            'INNER JOIN' => [ServiceOrder::getTable() . ' AS o' => ['ON' => ['v' => Visit::$items_id, 'o' => 'id']]],
            'WHERE'      => [
                'o.is_deleted'    => 0,
                'v.status'        => Visit::STATUS_DONE,
                'v.users_id_tech' => $users_id,
                ['v.date_checkout' => ['>=', $start]],
                ['v.date_checkout' => ['<=', $end]],
            ] + getEntitiesRestrictCriteria('o', '', '', true),
            'ORDER'      => ['v.date_checkout', 'v.id'],
            'LIMIT'      => self::MAX_VISITS,
        ]);
        foreach ($iterator as $row) {
            $orders_id = (int) $row[Visit::$items_id];
            $km = (float) $row['travel_km'];
            $rate = (float) $row['km_rate'] > 0 ? (float) $row['km_rate'] : $current_rate;
            $km_cost = round($km * $rate, 2);
            $visit_paid = (int) $row['plugin_serviceorder_refunds_id'] > 0;
            $order = new ServiceOrder();
            $order->getFromDB($orders_id);
            $expenses = [];
            $exp_total = 0.0;
            foreach (Expense::getForVisit((int) $row['id']) as $e) {
                $item = Expense::present($e);
                $expenses[] = $item;
                $exp_total += $item['amount'];
                if (!$item['refunded']) {
                    $tot['pending_expense'] += $item['amount'];
                    $pending_expenses[] = $item['id'];
                }
                if (!$item['has_receipt']) {
                    $tot['missing']++;
                } elseif (!$item['receipt_pdf']) {
                    $receipts[] = ['row' => $e, 'label' => sprintf('%s · %s · %s · %s', $order->getNumber(), $item['date'], $item['type_label'], $item['amount_display'])];
                }
            }
            if (!$visit_paid) {
                $tot['pending_km_cost'] += $km_cost;
                $pending_visits[] = (int) $row['id'];
            }
            $tot['visits']++;
            $tot['km'] += $km;
            $tot['km_cost'] += $km_cost;
            $tot['expense'] += $exp_total;
            $lines[] = [
                'visit_id'     => (int) $row['id'],
                'visit_url'    => Visit::getFormURLWithID((int) $row['id']),
                'order'        => $order->getNumber(),
                'order_url'    => ServiceOrder::getFormURLWithID($orders_id),
                'customer'     => (string) ($order->fields['customer_name'] ?? ''),
                'address'      => $order->isNewItem() ? '' : $order->getServiceAddress(),
                'date'         => Html::convDateTime($row['date_checkout']),
                'day'          => date('d/m', strtotime((string) $row['date_checkout'])),
                'km'           => $km,
                'km_display'   => $km > 0 ? Visit::formatKm($km) : '—',
                'rate_display' => $rate > 0 ? Money::format($rate) : '—',
                'km_cost'      => $km_cost,
                'km_cost_display' => $km_cost > 0 ? Money::format($km_cost) : '—',
                'expenses'     => $expenses,
                'expense_display' => $exp_total > 0 ? Money::format($exp_total) : '—',
                'total_display' => Money::format($km_cost + $exp_total),
                'km_paid'      => $visit_paid,
            ];
        }
        $tot['total'] = $tot['km_cost'] + $tot['expense'];
        $tot['pending'] = $tot['pending_km_cost'] + $tot['pending_expense'];

        $refunds = [];
        foreach ((new self())->find(['users_id' => $users_id, 'period' => $period], ['date_paid']) as $r) {
            $refunds[] = [
                'id'      => (int) $r['id'],
                'date'    => Html::convDateTime($r['date_paid']),
                'by'      => $r['users_id_paid'] ? getUserName((int) $r['users_id_paid']) : '',
                'total'   => Money::format((float) $r['total']),
                'km'      => Money::format((float) $r['km_amount']),
                'expense' => Money::format((float) $r['expense_amount']),
                'comment' => (string) $r['comment'],
                'pdf_url' => self::pdfUrl($users_id, $period, (int) $r['id']),
            ];
        }

        $fmt = static fn(float $v): string => Money::format($v);
        return [
            'users_id'   => $users_id,
            'technician' => getUserName($users_id),
            'period'     => $period,
            'period_label' => self::periodLabel($period),
            'lines'      => $lines,
            'truncated'  => count($lines) >= self::MAX_VISITS,
            'totals'     => [
                'visits'          => $tot['visits'],
                'km'              => $tot['km'] > 0 ? Visit::formatKm($tot['km']) : '—',
                'km_cost'         => $fmt($tot['km_cost']),
                'expense'         => $fmt($tot['expense']),
                'total'           => $fmt($tot['total']),
                'pending'         => $fmt($tot['pending']),
                'pending_km_cost' => $fmt($tot['pending_km_cost']),
                'pending_expense' => $fmt($tot['pending_expense']),
                'paid'            => $fmt($tot['total'] - $tot['pending']),
                'missing'         => $tot['missing'],
            ],
            'pending_value'    => round($tot['pending'], 2),
            'pending_visits'   => $pending_visits,
            'pending_expenses' => $pending_expenses,
            'has_pending'      => $pending_visits !== [] || $pending_expenses !== [],
            'refunds'          => $refunds,
            'receipts'         => $receipts,
            'km_rate'          => $current_rate > 0 ? $fmt($current_rate) : '',
            'pdf_url'          => self::pdfUrl($users_id, $period),
        ];
    }

    public static function pdfUrl(int $users_id, string $period, int $refunds_id = 0): string
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/serviceorder/front/refund.php?' . http_build_query(array_filter([
            'users_id' => $users_id,
            'period'   => $period,
            'refund'   => $refunds_id ?: null,
            'pdf'      => 1,
        ]));
    }

    // ------------------------------------------------------------------
    // Paying and undoing
    // ------------------------------------------------------------------

    /**
     * Marks what is pending in the month of the technician as paid. Returns the id of the refund (0 when
     * there was nothing pending).
     */
    public static function pay(int $users_id, string $period, string $comment): int
    {
        /** @var \DBmysql $DB */
        global $DB;
        $data = self::month($users_id, $period);
        if (!$data['has_pending']) {
            return 0;
        }
        $km = 0.0;
        $km_amount = 0.0;
        foreach ($data['lines'] as $line) {
            if (in_array($line['visit_id'], $data['pending_visits'], true)) {
                $km += $line['km'];
                $km_amount += $line['km_cost'];
            }
        }
        $expense_amount = round($data['pending_value'] - $km_amount, 2);
        $refund = new self();
        $id = (int) $refund->add([
            'entities_id'     => (int) ($_SESSION['glpiactive_entity'] ?? 0),
            'users_id'        => $users_id,
            'period'          => $period,
            'km'              => round($km, 2),
            'km_amount'       => round($km_amount, 2),
            'expense_amount'  => $expense_amount,
            'total'           => $data['pending_value'],
            'visits_count'    => count($data['pending_visits']),
            'expenses_count'  => count($data['pending_expenses']),
            'date_paid'       => self::now(),
            'users_id_paid'   => (int) Session::getLoginUserID(),
            'comment'         => mb_substr(trim($comment), 0, 1000),
        ]);
        if ($id <= 0) {
            return 0;
        }
        if ($data['pending_visits'] !== []) {
            $DB->update(Visit::getTable(), ['plugin_serviceorder_refunds_id' => $id], ['id' => $data['pending_visits'], 'plugin_serviceorder_refunds_id' => 0]);
        }
        if ($data['pending_expenses'] !== []) {
            $DB->update(Expense::getTable(), ['plugin_serviceorder_refunds_id' => $id], ['id' => $data['pending_expenses'], 'plugin_serviceorder_refunds_id' => 0]);
        }
        return $id;
    }

    /** Undoes a refund: its visits and expenses are pending again. */
    public static function undo(int $id): bool
    {
        /** @var \DBmysql $DB */
        global $DB;
        $refund = new self();
        if (!$refund->getFromDB($id) || !Session::haveAccessToEntity((int) $refund->fields['entities_id'])) {
            return false;
        }
        $DB->update(Visit::getTable(), ['plugin_serviceorder_refunds_id' => 0], ['plugin_serviceorder_refunds_id' => $id]);
        $DB->update(Expense::getTable(), ['plugin_serviceorder_refunds_id' => 0], ['plugin_serviceorder_refunds_id' => $id]);
        return (bool) $refund->delete(['id' => $id], true);
    }

    // ------------------------------------------------------------------
    // PDF for the finance team
    // ------------------------------------------------------------------

    /**
     * PDF of the month of a technician: all the visits of the month, or only what a refund paid.
     * The pictures of the receipts follow the table; PDF receipts are listed (open them in GLPI).
     */
    public static function buildPdf(int $users_id, string $period, int $refunds_id = 0): string
    {
        $data = self::month($users_id, $period);
        $refund = null;
        if ($refunds_id > 0) {
            $r = new self();
            if (
                !$r->getFromDB($refunds_id) || (int) $r->fields['users_id'] !== $users_id || $r->fields['period'] !== $period
                || !Session::haveAccessToEntity((int) $r->fields['entities_id'])
            ) {
                return '';
            }
            $refund = $r->fields;
            $data = self::onlyRefund($data, $refunds_id);
        }
        $company = Settings::company((int) ($_SESSION['glpiactive_entity'] ?? 0));
        $b64 = static fn(string $data_uri): string => (string) preg_replace('#^data:image/[a-z]+;base64,#', '', $data_uri);

        $receipts = [];
        foreach (array_slice($data['receipts'], 0, self::PDF_RECEIPTS) as $receipt) {
            $path = Expense::path($receipt['row']);
            $size = $path !== null && is_file($path) ? @getimagesize($path) : false;
            if ($size !== false) {
                // Fits a box of 300 × 380 px (two receipts per row, long receipts stay on the page).
                $ratio = min(300 / max(1, $size[0]), 380 / max(1, $size[1]), 1);
                $receipts[] = [
                    'data'  => base64_encode((string) file_get_contents($path)),
                    'label' => $receipt['label'],
                    'w'     => (int) round($size[0] * $ratio),
                    'h'     => (int) round($size[1] * $ratio),
                ];
            }
        }

        $html = TemplateRenderer::getInstance()->render('@serviceorder/refund_pdf.html.twig', [
            'd'         => $data,
            'company'   => $company,
            'logo'      => $b64((string) $company['logo']),
            'refund'    => $refund === null ? null : [
                'date'    => Html::convDateTime($refund['date_paid']),
                'by'      => $refund['users_id_paid'] ? getUserName((int) $refund['users_id_paid']) : '',
                'comment' => (string) $refund['comment'],
                'total'   => Money::format((float) $refund['total']),
            ],
            'receipts'  => $receipts,
            'generated' => Html::convDateTime(self::now()),
        ]);

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCreator('Service Order (GLPI)');
        $pdf->SetTitle(sprintf(__('Refund %1$s - %2$s', 'serviceorder'), $data['technician'], $data['period_label']));
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetFont('dejavusans', '', 8.5);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
        return (string) $pdf->Output('', 'S');
    }

    /**
     * Keeps in the data of the month only what a refund paid (km of its visits and its expenses).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function onlyRefund(array $data, int $refunds_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;
        $visit_ids = array_map('intval', array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'], 'FROM' => Visit::getTable(), 'WHERE' => ['plugin_serviceorder_refunds_id' => $refunds_id],
        ])), 'id'));
        $expense_ids = array_map('intval', array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'], 'FROM' => Expense::getTable(), 'WHERE' => ['plugin_serviceorder_refunds_id' => $refunds_id],
        ])), 'id'));
        $lines = [];
        $km = $km_cost = $expense = 0.0;
        $missing = 0;
        foreach ($data['lines'] as $line) {
            $line['expenses'] = array_values(array_filter($line['expenses'], static fn($e) => in_array($e['id'], $expense_ids, true)));
            $with_km = in_array($line['visit_id'], $visit_ids, true);
            if (!$with_km && $line['expenses'] === []) {
                continue;
            }
            if (!$with_km) {
                $line['km'] = 0.0;
                $line['km_cost'] = 0.0;
                $line['km_display'] = '—';
                $line['km_cost_display'] = '—';
            }
            $sum = array_sum(array_column($line['expenses'], 'amount'));
            $line['expense_display'] = $sum > 0 ? Money::format($sum) : '—';
            $line['total_display'] = Money::format($line['km_cost'] + $sum);
            $km += $line['km'];
            $km_cost += $line['km_cost'];
            $expense += $sum;
            $missing += count(array_filter($line['expenses'], static fn($e) => !$e['has_receipt']));
            $lines[] = $line;
        }
        $data['lines'] = $lines;
        $data['receipts'] = array_values(array_filter($data['receipts'], static fn($r) => in_array((int) $r['row']['id'], $expense_ids, true)));
        $data['totals'] = array_merge($data['totals'], [
            'visits'  => count($lines),
            'km'      => $km > 0 ? Visit::formatKm($km) : '—',
            'km_cost' => Money::format($km_cost),
            'expense' => Money::format($expense),
            'total'   => Money::format($km_cost + $expense),
            'missing' => $missing,
        ]);
        return $data;
    }

    public function getPdfFilename(int $users_id, string $period): string
    {
        $user = preg_replace('/[^a-z0-9]+/i', '-', (string) getUserName($users_id)) ?: 'tecnico';
        return sprintf('%s-%s-%s.pdf', __('refund', 'serviceorder'), trim($user, '-'), $period);
    }
}
