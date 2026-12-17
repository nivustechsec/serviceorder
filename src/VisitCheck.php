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
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of VisitCheck for GLPI 12. */
    abstract class VisitCheckBase extends CommonDBTM
    {
        public static string $rightname = 'plugin_serviceorder';
    }
} else {
    /** @internal Properties of VisitCheck for GLPI 11. */
    abstract class VisitCheckBase extends CommonDBTM
    {
        public static $rightname = 'plugin_serviceorder';
    }
}

/**
 * Checklist items of one visit, copied from a Checklist when it is applied (later changes to the checklist do
 * not change visits already started), and the answer of the technician: pending, done or not applicable.
 */
class VisitCheck extends VisitCheckBase
{
    public const STATE_PENDING = 0;
    public const STATE_DONE    = 1;
    public const STATE_NA      = 2;

    public static function getTypeName($nb = 0)
    {
        return _n('Checklist item', 'Checklist items', $nb, 'serviceorder');
    }

    /**
     * @return array<int, string>
     */
    public static function getStates(): array
    {
        return [
            self::STATE_PENDING => __('Pending', 'serviceorder'),
            self::STATE_DONE    => __('Checked', 'serviceorder'),
            self::STATE_NA      => __('N/A', 'serviceorder'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getForVisit(int $visits_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['plugin_serviceorder_visits_id' => $visits_id],
                'ORDER' => ['rank', 'id'],
            ]) as $row
        ) {
            $rows[] = $row;
        }
        return $rows;
    }

    /** True when some item of the visit was already answered (the checklist can no longer be replaced). */
    public static function hasAnswers(int $visits_id): bool
    {
        return countElementsInTable(self::getTable(), [
            'plugin_serviceorder_visits_id' => $visits_id,
            'OR' => [['state' => ['<>', self::STATE_PENDING]], ['note' => ['<>', '']]],
        ]) > 0;
    }

    /**
     * Copies the items of a checklist to the visit, replacing the current ones (only while nothing is answered).
     */
    public static function apply(int $visits_id, int $checklists_id): bool
    {
        /** @var \DBmysql $DB */
        global $DB;

        $checklist = new Checklist();
        if ($visits_id <= 0 || !$checklist->getFromDB($checklists_id) || self::hasAnswers($visits_id)) {
            return false;
        }
        $items = Checklist::parseItems((string) $checklist->fields['items_text']);
        if ($items === []) {
            return false;
        }
        $DB->delete(self::getTable(), ['plugin_serviceorder_visits_id' => $visits_id]);
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach ($items as $rank => $item) {
            $DB->insert(self::getTable(), [
                'plugin_serviceorder_visits_id'     => $visits_id,
                'plugin_serviceorder_checklists_id' => $checklists_id,
                'name'                              => $item['name'],
                'is_required'                       => $item['is_required'] ? 1 : 0,
                'rank'                              => $rank,
                'state'                             => self::STATE_PENDING,
                'note'                              => '',
                'date_creation'                     => $now,
                'date_mod'                          => $now,
            ]);
        }
        return true;
    }

    /** Removes the checklist of the visit (only while nothing is answered). */
    public static function clear(int $visits_id): bool
    {
        /** @var \DBmysql $DB */
        global $DB;

        if (self::hasAnswers($visits_id)) {
            return false;
        }
        return (bool) $DB->delete(self::getTable(), ['plugin_serviceorder_visits_id' => $visits_id]);
    }

    public static function deleteForVisit(int $visits_id): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        $DB->delete(self::getTable(), ['plugin_serviceorder_visits_id' => $visits_id]);
    }

    /**
     * Answers sent by the visit form: checks[<id>][state] and checks[<id>][note]. Only items of this visit
     * are changed. Returns true when something changed.
     *
     * @param mixed $checks
     */
    public static function saveFromInput(int $visits_id, mixed $checks): bool
    {
        /** @var \DBmysql $DB */
        global $DB;

        if (!is_array($checks) || $checks === []) {
            return false;
        }
        $changed = false;
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach (self::getForVisit($visits_id) as $row) {
            $answer = $checks[(int) $row['id']] ?? null;
            if (!is_array($answer)) {
                continue;
            }
            $state = (int) ($answer['state'] ?? $row['state']);
            if (!array_key_exists($state, self::getStates())) {
                $state = (int) $row['state'];
            }
            $note = mb_substr(trim((string) ($answer['note'] ?? $row['note'])), 0, 255);
            if ($state === (int) $row['state'] && $note === (string) $row['note']) {
                continue;
            }
            $DB->update(self::getTable(), [
                'state'    => $state,
                'note'     => $note,
                'users_id' => (int) Session::getLoginUserID(),
                'date_mod' => $now,
            ], ['id' => (int) $row['id']]);
            $changed = true;
        }
        return $changed;
    }

    /**
     * Required items still pending.
     *
     * @return list<string>
     */
    public static function pendingRequired(int $visits_id): array
    {
        $names = [];
        foreach (self::getForVisit($visits_id) as $row) {
            if ((int) $row['is_required'] === 1 && (int) $row['state'] === self::STATE_PENDING) {
                $names[] = (string) $row['name'];
            }
        }
        return $names;
    }

    /**
     * Items and totals for the visit page, the PDF and the ticket task.
     *
     * @return array{items: list<array<string, mixed>>, done: int, na: int, total: int, name: string}
     */
    public static function present(int $visits_id): array
    {
        $items = [];
        $done = 0;
        $na = 0;
        $checklists_id = 0;
        foreach (self::getForVisit($visits_id) as $row) {
            $state = (int) $row['state'];
            $done += $state === self::STATE_DONE ? 1 : 0;
            $na += $state === self::STATE_NA ? 1 : 0;
            $checklists_id = $checklists_id ?: (int) $row['plugin_serviceorder_checklists_id'];
            $items[] = [
                'id'          => (int) $row['id'],
                'name'        => (string) $row['name'],
                'is_required' => (int) $row['is_required'] === 1,
                'state'       => $state,
                'state_label' => self::getStates()[$state] ?? '',
                'note'        => (string) $row['note'],
            ];
        }
        $name = '';
        $checklist = new Checklist();
        if ($checklists_id > 0 && $checklist->getFromDB($checklists_id)) {
            $name = (string) $checklist->fields['name'];
        }
        return ['items' => $items, 'done' => $done, 'na' => $na, 'total' => count($items), 'name' => $name];
    }
}
