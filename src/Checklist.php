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

use CommonDropdown;
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of Checklist for GLPI 12. */
    abstract class ChecklistBase extends CommonDropdown
    {
        public static string $rightname = 'plugin_serviceorder_catalog';
        public bool $dohistory = true;
    }
} else {
    /** @internal Properties of Checklist for GLPI 11. */
    abstract class ChecklistBase extends CommonDropdown
    {
        public static $rightname = 'plugin_serviceorder_catalog';
        public $dohistory = true;
    }
}

/**
 * Checklist of a type of service ("Workstation install", "Printer maintenance"...): items the technician
 * ticks during the visit. Items are typed one per line; a line starting with * is required.
 */
class Checklist extends ChecklistBase
{
    // Same right as the catalog: whoever keeps the catalog of services keeps the checklists.

    /** Most items of one checklist. */
    public const MAX_ITEMS = 60;

    public static function getTypeName($nb = 0)
    {
        return _n('Checklist', 'Checklists', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    public function post_getEmpty()
    {
        $this->fields['is_active'] = 1;
    }

    public function getAdditionalFields()
    {
        return [
            [
                'name'  => 'items_text',
                'label' => __('Items', 'serviceorder'),
                'type'  => 'textarea',
                'list'  => false,
                'form_params' => ['rows' => 12, 'full_width' => true],
            ],
            [
                'name'  => 'is_active',
                'label' => __('Active'),
                'type'  => 'bool',
                'list'  => true,
            ],
        ];
    }

    public function showForm($ID, array $options = [])
    {
        echo '<div class="alert alert-info">'
            . htmlescape(__('One item per line. Start the line with * for a required item: the check-out of the visit waits for it to be done or marked as not applicable.', 'serviceorder'))
            . '</div>';
        return parent::showForm($ID, $options);
    }

    public function rawSearchOptions()
    {
        $tab = parent::rawSearchOptions();
        $tab[] = [
            'id'       => 105,
            'table'    => self::getTable(),
            'field'    => 'is_active',
            'name'     => __('Active'),
            'datatype' => 'bool',
        ];
        return $tab;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        return $this->cleanInput(parent::prepareInputForAdd($input));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        return $this->cleanInput(parent::prepareInputForUpdate($input));
    }

    /**
     * @param array<string, mixed>|false $input
     * @return array<string, mixed>|false
     */
    private function cleanInput(array|false $input): array|false
    {
        if ($input === false || !array_key_exists('items_text', $input)) {
            return $input;
        }
        // Normalised text: one item per line, no blank lines, at most MAX_ITEMS.
        $lines = array_map(
            static fn(array $i): string => ($i['is_required'] ? '* ' : '') . $i['name'],
            self::parseItems((string) $input['items_text'])
        );
        $input['items_text'] = implode("\n", $lines);
        return $input;
    }

    /**
     * Items of the checklist text.
     *
     * @return list<array{name: string, is_required: bool}>
     */
    public static function parseItems(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            $required = str_starts_with($line, '*');
            $name = mb_substr(trim(ltrim($line, '*')), 0, 255);
            if ($name === '') {
                continue;
            }
            $items[] = ['name' => $name, 'is_required' => $required];
            if (count($items) >= self::MAX_ITEMS) {
                break;
            }
        }
        return $items;
    }

    /**
     * Active checklists visible in the entity, for the order and the visit.
     *
     * @return array<int, string>
     */
    public static function getActiveForEntity(int $entities_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $list = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['is_active' => 1] + getEntitiesRestrictCriteria(self::getTable(), '', $entities_id, true),
                'ORDER' => ['name'],
            ]) as $row
        ) {
            $list[(int) $row['id']] = (string) $row['name'];
        }
        return $list;
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(static::$rightname, READ);
    }
}
