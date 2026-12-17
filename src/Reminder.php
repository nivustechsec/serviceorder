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
use CronTask;
use Log;

/**
 * Automatic reminders (Setup > Automatic actions > serviceorderreminders): order past its due date
 * (to the technician and group in charge, once per due date). Each reminder is written in the history
 * of the order. Nothing is sent while the notifications of GLPI are off.
 * The pickup and warranty reminders of the bench service were removed in 0.6.0.
 */
class Reminder extends CommonGLPI
{
    /** Orders handled per kind of reminder in one run (the next run continues). */
    private const BATCH = 200;

    public static function getTypeName($nb = 0)
    {
        return __('Service order reminders', 'serviceorder');
    }

    public static function cronInfo($name)
    {
        if ($name === 'serviceorderreminders') {
            return ['description' => __('Service order reminders (overdue orders)', 'serviceorder')];
        }
        return [];
    }

    public static function cronServiceorderreminders(CronTask $task): int
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;
        if (empty($CFG_GLPI['use_notifications'])) {
            $task->log(__('Notifications are disabled in GLPI: no reminder sent.', 'serviceorder'));
            return 0;
        }

        $sent = self::overdue($task);
        $task->addVolume($sent);
        return $sent > 0 ? 1 : 0;
    }

    private static function now(): string
    {
        return $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
    }

    /** Orders past the due date and not completed (to the team, once per due date). */
    private static function overdue(CronTask $task): int
    {
        /** @var \DBmysql $DB */
        global $DB;
        if (Settings::value('reminder_overdue') !== '1') {
            return 0;
        }
        $iterator = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => ServiceOrder::getTable(),
            'WHERE'  => [
                'NOT'                   => ['status' => ServiceOrder::CLOSED_STATUSES],
                'is_deleted'            => 0,
                'date_reminder_overdue' => null,
                ['NOT' => ['date_due' => null]],
                ['date_due' => ['<', self::now()]],
            ],
            'ORDER'  => 'date_due',
            'LIMIT'  => self::BATCH,
        ]);
        $sent = 0;
        foreach ($iterator as $row) {
            $order = new ServiceOrder();
            if (!$order->getFromDB((int) $row['id'])) {
                continue;
            }
            $DB->update(ServiceOrder::getTable(), ['date_reminder_overdue' => self::now()], ['id' => $order->getID()]);
            Notifications::raise(NotificationTargetServiceOrder::EVENT_OVERDUE, $order);
            self::history($order->getID(), __('Overdue reminder sent to the team.', 'serviceorder'));
            $sent++;
        }
        if ($sent > 0) {
            $task->log(sprintf(__('%d overdue reminder(s) sent.', 'serviceorder'), $sent));
        }
        return $sent;
    }

    private static function history(int $orders_id, string $message): void
    {
        Log::history($orders_id, ServiceOrder::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }
}
