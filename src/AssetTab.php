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
use Glpi\Application\View\TemplateRenderer;
use Html;
use Session;

/**
 * "Field visits" tab on the assets (computers, printers, monitors...: the types that can be linked to a ticket):
 * all the service orders of the asset and their visits, to see whether the problem comes back.
 */
class AssetTab extends CommonGLPI
{
    /** Two or more orders of the asset within this many days show the "recurring problem" warning. */
    public const RECURRENCE_DAYS = 90;

    public static function getTypeName($nb = 0)
    {
        return __('Field visits', 'serviceorder');
    }

    /**
     * Asset types that get the tab: the same list used to link an equipment to an order.
     *
     * @return list<class-string>
     */
    public static function getItemtypes(): array
    {
        return (new ServiceOrder())->getEquipmentItemtypes();
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !$item instanceof CommonDBTM
            || $item->isNewItem()
            || $withtemplate
            || !in_array($item::class, self::getItemtypes(), true)
            || !ServiceOrder::canView()
        ) {
            return '';
        }
        // Like on the ticket, the tab only shows when the asset already had an order.
        $count = count(self::getOrders($item));
        if ($count === 0) {
            return '';
        }
        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            $_SESSION['glpishow_count_on_tabs'] ? $count : 0,
            $item::getType(),
            'ti ti-map-pin-check'
        );
    }

    /**
     * Orders of the asset visible to the user: linked to the asset, or without a linked asset but with the
     * same serial number (equipment typed by hand).
     *
     * @return list<array<string, mixed>>
     */
    public static function getOrders(CommonDBTM $item): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $or = [['itemtype' => $item::class, 'items_id' => $item->getID()]];
        $serial = trim((string) ($item->fields['serial'] ?? ''));
        if ($serial !== '') {
            $or[] = [
                ['OR' => [['itemtype' => null], ['itemtype' => ''], ['items_id' => 0]]],
                'serial' => $serial,
            ];
        }
        $table = ServiceOrder::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => ['is_deleted' => 0, 'OR' => $or] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER' => ['date_open DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }
        return $rows;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !ServiceOrder::canView()) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@serviceorder/asset_tab.html.twig', self::getHistory($item));
        return true;
    }

    /**
     * Orders, visits and totals of the asset.
     *
     * @return array<string, mixed>
     */
    public static function getHistory(CommonDBTM $item): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $orders = self::getOrders($item);
        $ids = array_map(static fn($r) => (int) $r['id'], $orders);
        $visits_by_order = [];
        if ($ids !== []) {
            foreach (
                $DB->request([
                    'FROM'  => Visit::getTable(),
                    'WHERE' => ['plugin_serviceorder_serviceorders_id' => $ids],
                    'ORDER' => ['date_scheduled DESC', 'id DESC'],
                ]) as $row
            ) {
                $visits_by_order[(int) $row['plugin_serviceorder_serviceorders_id']][] = $row;
            }
        }

        $done = 0;
        $minutes = 0;
        $last_visit = null;
        $recent = 0;
        $since = strtotime('-' . self::RECURRENCE_DAYS . ' days');
        $list = [];
        foreach ($orders as $o) {
            $id = (int) $o['id'];
            if (!empty($o['date_open']) && strtotime((string) $o['date_open']) >= $since) {
                $recent++;
            }
            $visits = [];
            foreach ($visits_by_order[$id] ?? [] as $v) {
                if ((int) $v['status'] === Visit::STATUS_CANCELLED) {
                    continue;
                }
                $p = Visit::present($v);
                if ((int) $v['status'] === Visit::STATUS_DONE) {
                    $done++;
                    $minutes += $p['on_site_minutes'];
                    $when = (string) ($v['date_checkout'] ?: $v['date_scheduled']);
                    if ($last_visit === null || strcmp($when, $last_visit) > 0) {
                        $last_visit = $when;
                    }
                }
                $visits[] = [
                    'date'         => $p['checkin'] ?: $p['date_scheduled'],
                    'status_label' => $p['status_label'],
                    'status_color' => $p['status_color'],
                    'technician'   => $p['technician'],
                    'on_site'      => $p['on_site'],
                    'work_done'    => $p['work_done'],
                    'url'          => $p['url'],
                    'report_url'   => (int) $v['status'] === Visit::STATUS_DONE ? $p['report_url'] : '',
                ];
            }
            $list[] = [
                'number'    => sprintf('OS-%06d', $id),
                'url'       => ServiceOrder::getFormURLWithID($id),
                'status'    => ServiceOrder::statusBadge((int) $o['status']),
                'date_open' => Html::convDate($o['date_open']),
                'defect'    => trim((string) $o['reported_defect']),
                'diagnosis' => trim((string) $o['diagnosis']),
                'tech'      => $o['users_id_tech'] ? getUserName((int) $o['users_id_tech']) : '',
                'ticket'    => (int) $o['tickets_id'] > 0 ? [
                    'id'  => (int) $o['tickets_id'],
                    'url' => \Ticket::getFormURLWithID((int) $o['tickets_id']),
                ] : null,
                'by_serial' => empty($o['itemtype']) || (int) $o['items_id'] === 0,
                'visits'    => $visits,
            ];
        }

        return [
            'orders'      => $list,
            'total'       => count($orders),
            'done'        => $done,
            'on_site'     => Visit::formatMinutes($minutes),
            'last_visit'  => $last_visit !== null ? Html::convDateTime($last_visit) : '—',
            'recurring'   => $recent >= 2 ? $recent : 0,
            'days'        => self::RECURRENCE_DAYS,
            'can_add'     => ServiceOrder::canCreate(),
            'add_url'     => ServiceOrder::getFormURL() . '?' . http_build_query(['itemtype' => $item::class, 'items_id' => $item->getID()]),
        ];
    }
}
