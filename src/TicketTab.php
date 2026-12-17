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

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;
use Ticket;

/**
 * "Service orders" tab on the ticket: orders of the ticket and a button to open a new one,
 * pre-filled from the ticket.
 */
class TicketTab extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return ServiceOrder::getTypeName($nb);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Ticket && !$item->isNewItem() && ServiceOrder::canView()) {
            // Most tickets are solved without going on site: the tab only shows when the ticket has an order.
            // A new order is opened by the "Service order" button next to Answer (timelineAction()).
            $count = countElementsInTable(ServiceOrder::getTable(), ['tickets_id' => $item->getID(), 'is_deleted' => 0]);
            if ($count === 0) {
                return '';
            }
            return self::createTabEntry(
                ServiceOrder::getTypeName(Session::getPluralNumber()),
                $_SESSION['glpishow_count_on_tabs'] ? $count : 0,
                $item::getType(),
                ServiceOrder::getIcon()
            );
        }
        return '';
    }

    /**
     * Button "Service order" in the footer of the ticket, next to Answer (hook timeline_actions):
     * opens a new order already filled from the ticket. Not shown on closed tickets nor in the self-service.
     *
     * @param array{item?: mixed, rand?: int} $params
     */
    public static function timelineAction(array $params): void
    {
        $item = $params['item'] ?? null;
        if (
            !$item instanceof Ticket
            || $item->isNewItem()
            || Session::getCurrentInterface() !== 'central'
            || !ServiceOrder::canCreate()
            || in_array((int) $item->fields['status'], Ticket::getClosedStatusArray(), true)
        ) {
            return;
        }
        $url = ServiceOrder::getFormURL() . '?tickets_id=' . $item->getID();
        $label = __('Service order', 'serviceorder');
        $title = __('New service order from this ticket (field visit)', 'serviceorder');
        echo '<li class="list-inline-item">'
            . '<a class="btn btn-outline-secondary serviceorder-ticket-action" href="' . htmlescape($url) . '"'
            . ' title="' . htmlescape($title) . '" aria-label="' . htmlescape($title) . '" data-bs-toggle="tooltip">'
            . '<i class="' . htmlescape(ServiceOrder::getIcon()) . ' me-1"></i><span>' . htmlescape($label) . '</span></a>'
            . '</li>';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Ticket) {
            return false;
        }
        $orders = [];
        foreach (ServiceOrder::getTicketOrders($item->getID()) as $row) {
            $orders[] = [
                'url'       => ServiceOrder::getFormURLWithID((int) $row['id']),
                'number'    => sprintf('OS-%06d', $row['id']),
                'status'    => ServiceOrder::statusBadge((int) $row['status']),
                'next_visit' => \Html::convDateTime($row['date_next_visit']),
                'tech'      => $row['users_id_tech'] ? getUserName((int) $row['users_id_tech']) : '',
                'total'     => Money::format((float) $row['total']),
                'date_open' => \Html::convDateTime($row['date_open']),
            ];
        }
        TemplateRenderer::getInstance()->display('@serviceorder/ticket_tab.html.twig', [
            'orders'  => $orders,
            'can_add' => ServiceOrder::canCreate(),
            'pricing' => Settings::pricing(),
            'add_url' => ServiceOrder::getFormURL() . '?tickets_id=' . $item->getID(),
        ]);
        return true;
    }
}
