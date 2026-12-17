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
use DBConnection;
use Html;
use Profile as CoreProfile;
use ProfileRight;
use Session;

/**
 * "Service orders" tab in Administration > Profiles and installation of the plugin rights.
 *
 * Rights: "plugin_serviceorder" (orders) and "plugin_serviceorder_catalog" (catalog of services and parts),
 * both with the standard bits READ, CREATE, UPDATE, DELETE and PURGE.
 */
class Profile extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return ServiceOrder::getTypeName(Session::getPluralNumber());
    }

    public static function getIcon()
    {
        return ServiceOrder::getIcon();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getAllRights(): array
    {
        return [
            [
                'itemtype' => ServiceOrder::class,
                'label'    => ServiceOrder::getTypeName(Session::getPluralNumber()),
                'field'    => ServiceOrder::$rightname,
            ],
            [
                'itemtype' => CatalogItem::class,
                'label'    => CatalogItem::getTypeName(Session::getPluralNumber()),
                'field'    => CatalogItem::$rightname,
            ],
            [
                'itemtype' => Refund::class,
                'label'    => __('Refund of the technicians', 'serviceorder'),
                'field'    => Refund::$rightname,
                'rights'   => [READ => __('See all technicians', 'serviceorder'), UPDATE => __('Mark as paid', 'serviceorder')],
            ],
        ];
    }

    /**
     * Default rights given on installation, from the core rights of each profile:
     * everything for profiles that can update the configuration; read, create and update orders
     * (and read the catalog) for profiles that can update tickets. Existing values are kept.
     */
    public static function installRights(): void
    {
        /** @var \DBmysql $DB */
        global $DB;

        $names = array_column(self::getAllRights(), 'field');
        // Only the rights not created yet: reinstalling (plugin:install --force, update) must keep the profiles as they are.
        $existing = array_column(iterator_to_array($DB->request([
            'SELECT'   => 'name',
            'DISTINCT' => true,
            'FROM'     => ProfileRight::getTable(),
            'WHERE'    => ['name' => $names],
        ])), 'name');
        $missing = array_values(array_diff($names, $existing));
        if ($missing !== []) {
            ProfileRight::addProfileRights($missing);
        }

        $full = READ | CREATE | UPDATE | DELETE | PURGE;
        foreach ($DB->request(['FROM' => CoreProfile::getTable()]) as $profile) {
            $core = ProfileRight::getProfileRights((int) $profile['id'], ['config', 'ticket']);
            $order = 0;
            $catalog = 0;
            $refund = 0;
            if (((int) ($core['config'] ?? 0) & UPDATE) === UPDATE) {
                $order = $full;
                $catalog = $full;
                $refund = READ | UPDATE;
            } elseif (((int) ($core['ticket'] ?? 0) & UPDATE) === UPDATE) {
                $order = READ | CREATE | UPDATE;
                $catalog = READ;
            }
            foreach ([ServiceOrder::$rightname => $order, CatalogItem::$rightname => $catalog, Refund::$rightname => $refund] as $name => $value) {
                $current = $DB->request([
                    'SELECT' => 'rights',
                    'FROM'   => ProfileRight::getTable(),
                    'WHERE'  => ['profiles_id' => $profile['id'], 'name' => $name],
                ])->current();
                if ($value > 0 && (int) ($current['rights'] ?? 0) === 0) {
                    $DB->update(
                        ProfileRight::getTable(),
                        ['rights' => $value],
                        ['profiles_id' => $profile['id'], 'name' => $name],
                    );
                }
            }
        }

        // Rights of the current session, so the menu shows up right after the installation.
        if (isset($_SESSION['glpiactiveprofile']['id'])) {
            foreach (ProfileRight::getProfileRights((int) $_SESSION['glpiactiveprofile']['id'], $names) as $name => $value) {
                $_SESSION['glpiactiveprofile'][$name] = $value;
            }
        }
    }

    public static function uninstallRights(): void
    {
        ProfileRight::deleteProfileRights(array_column(self::getAllRights(), 'field'));
        foreach (array_column(self::getAllRights(), 'field') as $name) {
            unset($_SESSION['glpiactiveprofile'][$name]);
        }
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            $item instanceof CoreProfile
            && !$item->isNewItem()
            && ($item->fields['interface'] ?? '') === 'central'
            && Session::haveRight('profile', READ)
        ) {
            return self::createTabEntry(self::getTypeName(), 0, $item::getType(), self::getIcon());
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CoreProfile) {
            return false;
        }
        $canedit = Session::haveRightsOr('profile', [UPDATE, CREATE, PURGE]);
        echo '<div class="spaced">';
        if ($canedit) {
            echo '<form method="post" action="' . htmlescape($item->getFormURL()) . '">';
        }
        $item->displayRightsChoiceMatrix(self::getAllRights(), [
            'canedit' => $canedit,
            'title'   => self::getTypeName(),
        ]);
        if ($canedit) {
            echo '<div class="text-center mt-3">';
            echo Html::hidden('id', ['value' => $item->getID()]);
            echo Html::submit(_sx('button', 'Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo '</div>';
            Html::closeForm();
        }
        echo '</div>';
        return true;
    }
}
