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

use CommonDBChild;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;

// GLPI 12 types these inherited properties and GLPI 11 forbids the types: declare them in the form the
// running GLPI expects (see Compat).
if (Compat::typedProperties()) {
    /** @internal Properties of ServiceOrderItem for GLPI 12. */
    abstract class ServiceOrderItemBase extends CommonDBChild
    {
        public static string $itemtype = ServiceOrder::class;
        public static string $items_id = 'plugin_serviceorder_serviceorders_id';
        public static string $rightname = 'plugin_serviceorder';
        public bool $dohistory = true;
    }
} else {
    /** @internal Properties of ServiceOrderItem for GLPI 11. */
    abstract class ServiceOrderItemBase extends CommonDBChild
    {
        public static $itemtype = ServiceOrder::class;
        public static $items_id = 'plugin_serviceorder_serviceorders_id';
        public static $rightname = 'plugin_serviceorder';
        public $dohistory = true;
    }
}

/**
 * Part or service used in a service order, from the catalog or typed on the spot. With the values on
 * (Settings::pricing()) the lines have prices and make the quote. The lines of a completed or cancelled
 * order cannot change.
 */
class ServiceOrderItem extends ServiceOrderItemBase
{
    public static function getTypeName($nb = 0)
    {
        return Settings::pricing()
            ? _n('Quote line', 'Quote', $nb, 'serviceorder')
            : _n('Part or service used', 'Parts and services', $nb, 'serviceorder');
    }

    public static function getIcon()
    {
        return 'ti ti-receipt';
    }

    /**
     * Amount of a line: quantity x unit price - discount (never below zero).
     *
     * @param array<string, mixed> $line
     */
    public static function lineTotal(array $line): float
    {
        return max(0, round((float) $line['quantity'] * (float) $line['unit_price'] - (float) $line['discount'], 4));
    }

    private function getParentOrder(): ?ServiceOrder
    {
        $order = new ServiceOrder();
        $id = (int) ($this->fields[static::$items_id] ?? $this->input[static::$items_id] ?? 0);
        return $id > 0 && $order->getFromDB($id) ? $order : null;
    }

    public function canCreateItem(): bool
    {
        $order = $this->getParentOrder();
        return $order !== null && !$order->isClosed() && $order->canUpdateItem();
    }

    public function canUpdateItem(): bool
    {
        return $this->canCreateItem();
    }

    public function canDeleteItem(): bool
    {
        return $this->canCreateItem();
    }

    public function canPurgeItem(): bool
    {
        return $this->canCreateItem();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = $this->cleanInput($input);
        // A catalog line takes description, type and price from the catalog unless typed.
        $catalog = new CatalogItem();
        if ((int) ($input['plugin_serviceorder_catalogitems_id'] ?? 0) > 0 && $catalog->getFromDB((int) $input['plugin_serviceorder_catalogitems_id'])) {
            if (trim((string) ($input['description'] ?? '')) === '') {
                $input['description'] = $catalog->fields['name'];
            }
            $input['type'] = $catalog->fields['type'];
            if (!isset($input['unit_price']) || $input['unit_price'] === '' || (float) $input['unit_price'] <= 0) {
                $input['unit_price'] = (float) $catalog->fields['price'];
            }
        }
        if (!Settings::pricing()) {
            // Without values the line only records what was used.
            $input['unit_price'] = 0;
            $input['discount'] = 0;
        }
        if (trim((string) ($input['description'] ?? '')) === '') {
            Session::addMessageAfterRedirect(__('Choose an item of the catalog or type a description.', 'serviceorder'), false, ERROR);
            return false;
        }
        return parent::prepareInputForAdd($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        unset($input[static::$items_id]);
        return parent::prepareInputForUpdate($this->cleanInput($input));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function cleanInput(array $input): array
    {
        if (!Settings::pricing()) {
            unset($input['unit_price'], $input['discount']);
        }
        unset($input['warranty_days']);
        if (array_key_exists('type', $input)) {
            $input['type'] = CatalogItem::normalizeType($input['type']);
        }
        if (array_key_exists('quantity', $input)) {
            $input['quantity'] = max(0.01, Money::parse($input['quantity']));
        }
        foreach (['unit_price', 'discount'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== '') {
                $input[$field] = max(0, Money::parse($input[$field]));
            }
        }
        if (array_key_exists('description', $input)) {
            $input['description'] = mb_substr(trim((string) $input['description']), 0, 255);
        }
        return $input;
    }

    public function post_addItem()
    {
        ServiceOrder::recalculateTotal((int) $this->fields[static::$items_id]);
        parent::post_addItem();
    }

    public function post_updateItem($history = true)
    {
        ServiceOrder::recalculateTotal((int) $this->fields[static::$items_id]);
        parent::post_updateItem($history);
    }

    public function post_purgeItem()
    {
        ServiceOrder::recalculateTotal((int) $this->fields[static::$items_id]);
        parent::post_purgeItem();
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof ServiceOrder && !$item->isNewItem() && ServiceOrder::canView()) {
            $count = $_SESSION['glpishow_count_on_tabs'] ? countElementsInTable(self::getTable(), [static::$items_id => $item->getID()]) : 0;
            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, $item::getType(), self::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof ServiceOrder) {
            return false;
        }
        $check = new self();
        $check->fields[static::$items_id] = $item->getID();
        $canedit = $check->canCreateItem();

        $catalog = [];
        foreach (CatalogItem::getActiveForEntity((int) $item->fields['entities_id']) as $id => $row) {
            $catalog[$id] = [
                'label' => sprintf('%s — %s', CatalogItem::getTypes()[$row['type']] ?? $row['type'], $row['name']),
                'price' => Money::input((float) $row['price']),
                'type'  => $row['type'],
            ];
        }
        $lines = $item->getLines();
        $sum = 0.0;
        foreach ($lines as $line) {
            $sum += self::lineTotal($line);
        }
        TemplateRenderer::getInstance()->display('@serviceorder/items.html.twig', [
            'order'       => $item,
            'lines'       => $lines,
            'catalog'     => $catalog,
            'types'       => CatalogItem::getTypes(),
            'canedit'     => $canedit,
            'closed'      => $item->isClosed(),
            'pricing'     => Settings::pricing(),
            'subtotal'    => Money::format($sum),
            'discount'    => Money::format((float) $item->fields['discount']),
            'total'       => Money::format((float) $item->fields['total']),
            'form_url'    => self::getFormURL(),
            'can_catalog' => CatalogItem::canCreate(),
            'catalog_url' => CatalogItem::getFormURL(),
        ]);
        return true;
    }
}
