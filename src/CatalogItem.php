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
use Dropdown;
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of CatalogItem for GLPI 12. */
    abstract class CatalogItemBase extends CommonDropdown
    {
        public static string $rightname = 'plugin_serviceorder_catalog';
        public bool $dohistory = true;
    }
} else {
    /** @internal Properties of CatalogItem for GLPI 11. */
    abstract class CatalogItemBase extends CommonDropdown
    {
        public static $rightname = 'plugin_serviceorder_catalog';
        public $dohistory = true;
    }
}

/**
 * Catalog of services and parts used in a service order (unit and, with the values on, price).
 */
class CatalogItem extends CatalogItemBase
{
    public const TYPE_SERVICE = 'service';
    public const TYPE_PART    = 'part';

    public static function getTypeName($nb = 0)
    {
        return _n('Service or part', 'Catalog of services and parts', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-tools';
    }

    /**
     * @return array<string, string>
     */
    public static function getTypes(): array
    {
        return [
            self::TYPE_SERVICE => __('Service', 'serviceorder'),
            self::TYPE_PART    => __('Part', 'serviceorder'),
        ];
    }

    public static function normalizeType(mixed $type): string
    {
        return in_array($type, [self::TYPE_SERVICE, self::TYPE_PART], true) ? $type : self::TYPE_SERVICE;
    }

    public function post_getEmpty()
    {
        $this->fields['is_active'] = 1;
        $this->fields['type']      = self::TYPE_SERVICE;
    }

    public function getAdditionalFields()
    {
        $fields = [
            [
                'name'  => 'type',
                'label' => _n('Type', 'Types', 1),
                'type'  => 'specific_type',
                'list'  => false,
            ],
        ];
        if (Settings::pricing()) {
            $fields[] = [
                'name'  => 'price',
                'label' => __('Unit price', 'serviceorder'),
                'type'  => 'specific_price',
                'list'  => true,
            ];
        }
        $fields[] = [
            'name'  => 'unit',
            'label' => __('Unit', 'serviceorder'),
            'type'  => 'text',
            'list'  => true,
        ];
        $fields[] = [
            'name'  => 'is_active',
            'label' => __('Active'),
            'type'  => 'bool',
            'list'  => true,
        ];
        return $fields;
    }

    public function displaySpecificTypeField($ID, $field = [], array $options = [])
    {
        switch ($field['name'] ?? '') {
            case 'type':
                Dropdown::showFromArray('type', self::getTypes(), ['value' => $this->fields['type'] ?? self::TYPE_SERVICE]);
                break;
            case 'price':
                echo '<input type="number" class="form-control" name="price" min="0" step="0.01" value="'
                    . htmlescape(Money::input((float) ($this->fields['price'] ?? 0))) . '">';
                break;
        }
    }

    public function rawSearchOptions()
    {
        $tab = parent::rawSearchOptions();
        $tab[] = [
            'id'         => 101,
            'table'      => self::getTable(),
            'field'      => 'type',
            'name'       => _n('Type', 'Types', 1),
            'datatype'   => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id'       => 102,
            'table'    => self::getTable(),
            'field'    => 'price',
            'name'     => __('Unit price', 'serviceorder'),
            'datatype' => 'decimal',
        ];
        $tab[] = [
            'id'       => 103,
            'table'    => self::getTable(),
            'field'    => 'unit',
            'name'     => __('Unit', 'serviceorder'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id'       => 105,
            'table'    => self::getTable(),
            'field'    => 'is_active',
            'name'     => __('Active'),
            'datatype' => 'bool',
        ];
        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'type') {
            $value = is_array($values) ? (string) ($values[$field] ?? '') : (string) $values;
            return htmlescape(self::getTypes()[$value] ?? $value);
        }
        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'type') {
            $value = is_array($values) ? (string) ($values[$field] ?? '') : (string) $values;
            return Dropdown::showFromArray($name, self::getTypes(), ['value' => $value, 'display' => false]);
        }
        return parent::getSpecificValueToSelect($field, $name, $values, $options);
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
        if ($input === false) {
            return false;
        }
        if (array_key_exists('type', $input)) {
            $input['type'] = self::normalizeType($input['type']);
        }
        if (array_key_exists('price', $input)) {
            $input['price'] = max(0, Money::parse($input['price']));
        }
        return $input;
    }

    /**
     * Active catalog entries visible in the entity, for the line form of an order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveForEntity(int $entities_id): array
    {
        /** @var \DBmysql $DB */
        global $DB;

        $rows = [];
        $iterator = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['is_active' => 1] + getEntitiesRestrictCriteria(self::getTable(), '', $entities_id, true),
            'ORDER' => ['type', 'name'],
        ]);
        foreach ($iterator as $row) {
            $rows[(int) $row['id']] = $row;
        }
        return $rows;
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(static::$rightname, READ);
    }
}
