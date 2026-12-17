<?php

/**
 * -------------------------------------------------------------------------
 * Service Order plugin for GLPI
 * -------------------------------------------------------------------------
 * @license   GPL-3.0-or-later
 * @copyright Copyright (C) 2026 NivusTec
 * -------------------------------------------------------------------------
 */

use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Serviceorder\CatalogItem;
use GlpiPlugin\Serviceorder\Checklist;
use GlpiPlugin\Serviceorder\Expense;
use GlpiPlugin\Serviceorder\Refund;
use GlpiPlugin\Serviceorder\Preventive;
use GlpiPlugin\Serviceorder\Profile;
use GlpiPlugin\Serviceorder\ServiceOrder;
use GlpiPlugin\Serviceorder\ServiceOrderItem;
use GlpiPlugin\Serviceorder\Visit;
use GlpiPlugin\Serviceorder\VisitCheck;

/**
 * Install or upgrade the plugin schema and rights.
 */
function plugin_serviceorder_install(): bool
{
    /** @var DBmysql $DB */
    global $DB;

    $migration = new Migration(PLUGIN_SERVICEORDER_VERSION);
    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();

    $orders = ServiceOrder::getTable();
    $visits = Visit::getTable();
    // Upgrade from a version before 0.6.0 (field service): the orders exist, the visits not yet.
    $upgrade_060 = $DB->tableExists($orders) && !$DB->tableExists($visits);
    if (!$DB->tableExists($orders)) {
        // Static DDL: only the table name and the server defaults are interpolated.
        $DB->doQuery(
            "CREATE TABLE `$orders` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `entities_id` int unsigned NOT NULL DEFAULT '0',
                `is_recursive` tinyint NOT NULL DEFAULT '0',
                `name` varchar(255) DEFAULT NULL,
                `service_type` varchar(10) NOT NULL DEFAULT 'bench',
                `status` tinyint NOT NULL DEFAULT '1',
                `tickets_id` int unsigned NOT NULL DEFAULT '0',
                `users_id_customer` int unsigned NOT NULL DEFAULT '0',
                `customer_name` varchar(255) DEFAULT NULL,
                `customer_phone` varchar(50) DEFAULT NULL,
                `customer_email` varchar(255) DEFAULT NULL,
                `users_id_tech` int unsigned NOT NULL DEFAULT '0',
                `groups_id_tech` int unsigned NOT NULL DEFAULT '0',
                `locations_id` int unsigned NOT NULL DEFAULT '0',
                `itemtype` varchar(100) DEFAULT NULL,
                `items_id` int unsigned NOT NULL DEFAULT '0',
                `equipment` varchar(255) DEFAULT NULL,
                `serial` varchar(255) DEFAULT NULL,
                `accessories` text,
                `entry_condition` text,
                `reported_defect` text,
                `diagnosis` text,
                `comment` text,
                `date_open` timestamp NULL DEFAULT NULL,
                `date_due` timestamp NULL DEFAULT NULL,
                `date_done` timestamp NULL DEFAULT NULL,
                `date_delivered` timestamp NULL DEFAULT NULL,
                `warranty_days` int NOT NULL DEFAULT '90',
                `warranty_until` date DEFAULT NULL,
                `discount` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `total` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `approval_status` tinyint NOT NULL DEFAULT '0',
                `approval_date` timestamp NULL DEFAULT NULL,
                `approval_name` varchar(255) DEFAULT NULL,
                `approval_comment` text,
                `approval_ip` varchar(45) DEFAULT NULL,
                `approval_signature` mediumtext,
                `public_token` varchar(64) NOT NULL DEFAULT '',
                `signature_in` mediumtext,
                `signature_in_name` varchar(255) DEFAULT NULL,
                `signature_in_date` timestamp NULL DEFAULT NULL,
                `signature_out` mediumtext,
                `signature_out_name` varchar(255) DEFAULT NULL,
                `signature_out_date` timestamp NULL DEFAULT NULL,
                `is_deleted` tinyint NOT NULL DEFAULT '0',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `public_token` (`public_token`),
                KEY `entities_id` (`entities_id`),
                KEY `status` (`status`),
                KEY `tickets_id` (`tickets_id`),
                KEY `users_id_customer` (`users_id_customer`),
                KEY `users_id_tech` (`users_id_tech`),
                KEY `groups_id_tech` (`groups_id_tech`),
                KEY `locations_id` (`locations_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `serial` (`serial`),
                KEY `warranty_until` (`warranty_until`),
                KEY `is_deleted` (`is_deleted`),
                KEY `date_mod` (`date_mod`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }

    $catalog = CatalogItem::getTable();
    if (!$DB->tableExists($catalog)) {
        $DB->doQuery(
            "CREATE TABLE `$catalog` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `entities_id` int unsigned NOT NULL DEFAULT '0',
                `is_recursive` tinyint NOT NULL DEFAULT '1',
                `name` varchar(255) DEFAULT NULL,
                `type` varchar(10) NOT NULL DEFAULT 'service',
                `price` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `unit` varchar(20) DEFAULT NULL,
                `warranty_days` int NOT NULL DEFAULT '90',
                `is_active` tinyint NOT NULL DEFAULT '1',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `type` (`type`),
                KEY `is_active` (`is_active`),
                KEY `date_mod` (`date_mod`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }

    $lines = ServiceOrderItem::getTable();
    if (!$DB->tableExists($lines)) {
        $DB->doQuery(
            "CREATE TABLE `$lines` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `plugin_serviceorder_serviceorders_id` int unsigned NOT NULL DEFAULT '0',
                `plugin_serviceorder_catalogitems_id` int unsigned NOT NULL DEFAULT '0',
                `type` varchar(10) NOT NULL DEFAULT 'service',
                `description` varchar(255) DEFAULT NULL,
                `quantity` decimal(20,4) NOT NULL DEFAULT '1.0000',
                `unit_price` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `discount` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `warranty_days` int NOT NULL DEFAULT '0',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_serviceorder_serviceorders_id` (`plugin_serviceorder_serviceorders_id`),
                KEY `plugin_serviceorder_catalogitems_id` (`plugin_serviceorder_catalogitems_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }

    $photos = \GlpiPlugin\Serviceorder\Photo::getTable();
    if (!$DB->tableExists($photos)) {
        $DB->doQuery(
            "CREATE TABLE `$photos` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `plugin_serviceorder_serviceorders_id` int unsigned NOT NULL DEFAULT '0',
                `stage` varchar(10) NOT NULL DEFAULT 'service',
                `caption` varchar(255) DEFAULT NULL,
                `is_public` tinyint NOT NULL DEFAULT '1',
                `filename` varchar(32) NOT NULL DEFAULT '',
                `width` int NOT NULL DEFAULT '0',
                `height` int NOT NULL DEFAULT '0',
                `filesize` int NOT NULL DEFAULT '0',
                `users_id` int unsigned NOT NULL DEFAULT '0',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_serviceorder_serviceorders_id` (`plugin_serviceorder_serviceorders_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }

    $codes = \GlpiPlugin\Serviceorder\AccessCode::getTable();
    if (!$DB->tableExists($codes)) {
        $DB->doQuery(
            "CREATE TABLE `$codes` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `plugin_serviceorder_serviceorders_id` int unsigned NOT NULL DEFAULT '0',
                `code_hash` char(64) NOT NULL DEFAULT '',
                `email` varchar(255) DEFAULT NULL,
                `attempts` int NOT NULL DEFAULT '0',
                `ip` varchar(45) DEFAULT NULL,
                `date_expiration` timestamp NULL DEFAULT NULL,
                `date_used` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_serviceorder_serviceorders_id` (`plugin_serviceorder_serviceorders_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }

    if (!$DB->tableExists($visits)) {
        $DB->doQuery(
            "CREATE TABLE `$visits` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `plugin_serviceorder_serviceorders_id` int unsigned NOT NULL DEFAULT '0',
                `users_id_tech` int unsigned NOT NULL DEFAULT '0',
                `status` tinyint NOT NULL DEFAULT '1',
                `date_scheduled` timestamp NULL DEFAULT NULL,
                `duration_planned` int NOT NULL DEFAULT '60',
                `date_checkin` timestamp NULL DEFAULT NULL,
                `checkin_latitude` decimal(10,7) DEFAULT NULL,
                `checkin_longitude` decimal(10,7) DEFAULT NULL,
                `checkin_accuracy` int NOT NULL DEFAULT '0',
                `date_checkout` timestamp NULL DEFAULT NULL,
                `checkout_latitude` decimal(10,7) DEFAULT NULL,
                `checkout_longitude` decimal(10,7) DEFAULT NULL,
                `checkout_accuracy` int NOT NULL DEFAULT '0',
                `travel_km` decimal(10,2) NOT NULL DEFAULT '0.00',
                `km_rate` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `tickettasks_id` int unsigned NOT NULL DEFAULT '0',
                `date_onroute` timestamp NULL DEFAULT NULL,
                `date_eta` timestamp NULL DEFAULT NULL,
                `travel_minutes` int NOT NULL DEFAULT '0',
                `expense_amount` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `expense_note` varchar(255) DEFAULT NULL,
                `work_done` text,
                `signature` mediumtext,
                `signature_name` varchar(255) DEFAULT NULL,
                `signature_date` timestamp NULL DEFAULT NULL,
                `documents_id` int unsigned NOT NULL DEFAULT '0',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_serviceorder_serviceorders_id` (`plugin_serviceorder_serviceorders_id`),
                KEY `users_id_tech` (`users_id_tech`),
                KEY `status` (`status`),
                KEY `date_scheduled` (`date_scheduled`),
                KEY `date_checkout` (`date_checkout`),
                KEY `documents_id` (`documents_id`),
                KEY `date_mod` (`date_mod`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }

    // 0.14.0: checklists by type of service and the answers of each visit.
    $checklists = Checklist::getTable();
    if (!$DB->tableExists($checklists)) {
        $DB->doQuery(
            "CREATE TABLE `$checklists` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `entities_id` int unsigned NOT NULL DEFAULT '0',
                `is_recursive` tinyint NOT NULL DEFAULT '1',
                `name` varchar(255) DEFAULT NULL,
                `items_text` text,
                `is_active` tinyint NOT NULL DEFAULT '1',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `is_active` (`is_active`),
                KEY `date_mod` (`date_mod`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }
    $checks = VisitCheck::getTable();
    if (!$DB->tableExists($checks)) {
        $DB->doQuery(
            "CREATE TABLE `$checks` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `plugin_serviceorder_visits_id` int unsigned NOT NULL DEFAULT '0',
                `plugin_serviceorder_checklists_id` int unsigned NOT NULL DEFAULT '0',
                `name` varchar(255) DEFAULT NULL,
                `is_required` tinyint NOT NULL DEFAULT '0',
                `rank` int NOT NULL DEFAULT '0',
                `state` tinyint NOT NULL DEFAULT '0',
                `note` varchar(255) NOT NULL DEFAULT '',
                `users_id` int unsigned NOT NULL DEFAULT '0',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_serviceorder_visits_id` (`plugin_serviceorder_visits_id`),
                KEY `plugin_serviceorder_checklists_id` (`plugin_serviceorder_checklists_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }
    // 0.16.0: expenses of the visits with receipts, and the refunds paid to the technicians.
    $expenses = Expense::getTable();
    $migrate_expenses = !$DB->tableExists($expenses) && $DB->tableExists($visits);
    if (!$DB->tableExists($expenses)) {
        $DB->doQuery(
            "CREATE TABLE `$expenses` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `plugin_serviceorder_visits_id` int unsigned NOT NULL DEFAULT '0',
                `type` varchar(20) NOT NULL DEFAULT 'other',
                `amount` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `note` varchar(255) NOT NULL DEFAULT '',
                `date_expense` date DEFAULT NULL,
                `receipt_name` varchar(32) NOT NULL DEFAULT '',
                `receipt_type` varchar(4) NOT NULL DEFAULT '',
                `receipt_size` int NOT NULL DEFAULT '0',
                `users_id` int unsigned NOT NULL DEFAULT '0',
                `plugin_serviceorder_refunds_id` int unsigned NOT NULL DEFAULT '0',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_serviceorder_visits_id` (`plugin_serviceorder_visits_id`),
                KEY `plugin_serviceorder_refunds_id` (`plugin_serviceorder_refunds_id`),
                KEY `users_id` (`users_id`),
                KEY `date_expense` (`date_expense`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }
    $refunds = Refund::getTable();
    if (!$DB->tableExists($refunds)) {
        $DB->doQuery(
            "CREATE TABLE `$refunds` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `entities_id` int unsigned NOT NULL DEFAULT '0',
                `users_id` int unsigned NOT NULL DEFAULT '0',
                `period` char(7) NOT NULL DEFAULT '',
                `km` decimal(10,2) NOT NULL DEFAULT '0.00',
                `km_amount` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `expense_amount` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `total` decimal(20,4) NOT NULL DEFAULT '0.0000',
                `visits_count` int NOT NULL DEFAULT '0',
                `expenses_count` int NOT NULL DEFAULT '0',
                `date_paid` timestamp NULL DEFAULT NULL,
                `users_id_paid` int unsigned NOT NULL DEFAULT '0',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `user_period` (`users_id`, `period`),
                KEY `users_id_paid` (`users_id_paid`),
                KEY `date_paid` (`date_paid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }
    $migration->addField($visits, 'plugin_serviceorder_refunds_id', 'int unsigned NOT NULL DEFAULT 0', ['after' => 'expense_note']);
    $migration->addKey($visits, 'plugin_serviceorder_refunds_id');

    // 0.15.0: preventive plans (recurring visits) and the plan that created each order.
    $preventives = Preventive::getTable();
    if (!$DB->tableExists($preventives)) {
        $DB->doQuery(
            "CREATE TABLE `$preventives` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `entities_id` int unsigned NOT NULL DEFAULT '0',
                `name` varchar(255) DEFAULT NULL,
                `is_active` tinyint NOT NULL DEFAULT '1',
                `frequency` int NOT NULL DEFAULT '1',
                `frequency_unit` varchar(10) NOT NULL DEFAULT 'month',
                `date_start` date DEFAULT NULL,
                `visit_time` varchar(5) NOT NULL DEFAULT '09:00',
                `duration_planned` int NOT NULL DEFAULT '60',
                `skip_weekend` tinyint NOT NULL DEFAULT '1',
                `days_ahead` int NOT NULL DEFAULT '7',
                `date_end` date DEFAULT NULL,
                `date_next` timestamp NULL DEFAULT NULL,
                `date_last_visit` timestamp NULL DEFAULT NULL,
                `date_last_run` timestamp NULL DEFAULT NULL,
                `generated_count` int NOT NULL DEFAULT '0',
                `users_id_tech` int unsigned NOT NULL DEFAULT '0',
                `groups_id_tech` int unsigned NOT NULL DEFAULT '0',
                `users_id_customer` int unsigned NOT NULL DEFAULT '0',
                `locations_id` int unsigned NOT NULL DEFAULT '0',
                `address` text,
                `itemtype` varchar(100) DEFAULT NULL,
                `items_id` int unsigned NOT NULL DEFAULT '0',
                `plugin_serviceorder_checklists_id` int unsigned NOT NULL DEFAULT '0',
                `description` text,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `entities_id` (`entities_id`),
                KEY `is_active` (`is_active`),
                KEY `date_next` (`date_next`),
                KEY `users_id_tech` (`users_id_tech`),
                KEY `groups_id_tech` (`groups_id_tech`),
                KEY `users_id_customer` (`users_id_customer`),
                KEY `locations_id` (`locations_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `plugin_serviceorder_checklists_id` (`plugin_serviceorder_checklists_id`),
                KEY `date_mod` (`date_mod`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC",
        );
    }
    $migration->addField($orders, 'plugin_serviceorder_preventives_id', 'int unsigned NOT NULL DEFAULT 0', ['after' => 'tickets_id']);
    $migration->addKey($orders, 'plugin_serviceorder_preventives_id');

    $migration->addField($orders, 'plugin_serviceorder_checklists_id', 'int unsigned NOT NULL DEFAULT 0', ['after' => 'diagnosis']);
    $migration->addKey($orders, 'plugin_serviceorder_checklists_id');

    // 0.9.0: value of the km saved on each visit at the check-out (cost of the km in the reports).
    $migration->addField($visits, 'km_rate', 'decimal(20,4) NOT NULL DEFAULT 0', ['after' => 'travel_km']);

    // 0.11.0: "technician on the way" (when the customer was told and the expected arrival).
    $migration->addField($visits, 'date_onroute', 'timestamp NULL DEFAULT NULL', ['after' => 'date_scheduled']);
    $migration->addField($visits, 'date_eta', 'timestamp NULL DEFAULT NULL', ['after' => 'date_onroute']);

    // 0.10.0: task created on the ticket at the check-out (kept to update it instead of creating another).
    $migration->addField($visits, 'tickettasks_id', 'int unsigned NOT NULL DEFAULT 0', ['after' => 'documents_id']);

    // 0.6.0: address of the service and next visit (kept up to date by the visits).
    $migration->addField($orders, 'address', 'text', ['after' => 'locations_id']);
    $migration->addField($orders, 'date_next_visit', 'timestamp NULL DEFAULT NULL', ['after' => 'date_due']);
    $migration->addKey($orders, 'date_next_visit');

    // 0.5.0: controle dos lembretes automáticos (ação automática serviceorderreminders).
    $migration->addField($orders, 'reminder_pickup_count', 'tinyint NOT NULL DEFAULT 0', ['after' => 'date_done']);
    $migration->addField($orders, 'date_reminder_pickup', 'timestamp NULL DEFAULT NULL', ['after' => 'reminder_pickup_count']);
    $migration->addField($orders, 'date_reminder_warranty', 'timestamp NULL DEFAULT NULL', ['after' => 'date_reminder_pickup']);
    $migration->addField($orders, 'date_reminder_overdue', 'timestamp NULL DEFAULT NULL', ['after' => 'date_reminder_warranty']);
    $migration->addKey($orders, 'status');
    $migration->addKey($orders, 'date_delivered');

    $migration->executeMigration();

    if ($upgrade_060) {
        plugin_serviceorder_upgrade_060();
    }
    if ($migrate_expenses) {
        plugin_serviceorder_upgrade_0160();
    }
    // Before 0.16.1 closing an order kept its scheduled visits: they are cancelled now.
    Visit::cancelPendingOfClosedOrders();

    CronTask::register(\GlpiPlugin\Serviceorder\Reminder::class, 'serviceorderreminders', HOUR_TIMESTAMP, [
        'mode'    => CronTask::MODE_EXTERNAL,
        'state'   => CronTask::STATE_WAITING,
        'hourmin' => 8,
        'hourmax' => 20,
        'comment' => 'Service Order plugin',
    ]);

    // 0.15.0: creates the orders of the preventive plans some days before each date.
    CronTask::register(Preventive::class, 'serviceorderpreventive', HOUR_TIMESTAMP, [
        'mode'    => CronTask::MODE_EXTERNAL,
        'state'   => CronTask::STATE_WAITING,
        'comment' => 'Service Order plugin',
    ]);

    Profile::installRights();
    \GlpiPlugin\Serviceorder\Notifications::install();
    plugin_serviceorder_install_display_preferences();

    return true;
}

/**
 * Colunas padrão das listas (OS e catálogo). Só cria quando ainda não há
 * colunas globais para o tipo, para não desfazer o que o administrador ajustou.
 */
function plugin_serviceorder_install_display_preferences(): void
{
    /** @var DBmysql $DB */
    global $DB;

    $defaults = [
        // Status, Cliente, Próxima visita, Técnico, Localização, Abertura, Prazo
        ServiceOrder::class => [3, 5, 22, 7, 20, 13, 14],
        // Tipo, Unidade
        CatalogItem::class  => [101, 103],
        // Ativo, Frequência, Próxima visita, Técnico, Localização, Checklist
        Preventive::class   => [3, 4, 5, 6, 7, 8],
    ];
    foreach ($defaults as $itemtype => $columns) {
        if (countElementsInTable('glpi_displaypreferences', ['itemtype' => $itemtype, 'users_id' => 0]) > 0) {
            continue;
        }
        foreach ($columns as $rank => $num) {
            $DB->insert('glpi_displaypreferences', [
                'itemtype'  => $itemtype,
                'num'       => $num,
                'rank'      => $rank + 1,
                'users_id'  => 0,
                'interface' => 'central',
            ]);
        }
    }
}

/**
 * Upgrade to 0.6.0 (field service only), run once: the bench stages become field stages,
 * the values stay on when the existing quotes have prices, and the columns and settings of the
 * removed bench features (warranty, pickup) leave the lists and the configuration.
 */
function plugin_serviceorder_upgrade_060(): void
{
    /** @var DBmysql $DB */
    global $DB;

    $orders = ServiceOrder::getTable();
    // Stages: "Quote" (2) -> "Open"; "Delivered" (7) -> "Completed" (6). "Ready" (6) is already "Completed".
    $DB->update($orders, ['status' => ServiceOrder::STATUS_OPEN], ['status' => 2]);
    $DB->update($orders, ['status' => ServiceOrder::STATUS_DONE], ['status' => 7]);
    // Completed orders without a completion date take the delivery date, then the last change.
    $DB->update($orders, ['date_done' => new QueryExpression('COALESCE(' . $DB->quoteName('date_delivered') . ', ' . $DB->quoteName('date_mod') . ')')], ['status' => ServiceOrder::STATUS_DONE, 'date_done' => null]);

    $priced = countElementsInTable(ServiceOrderItem::getTable(), ['unit_price' => ['>', 0]]) > 0;
    Config::setConfigurationValues(\GlpiPlugin\Serviceorder\Settings::CONTEXT, ['use_pricing' => $priced ? '1' : '0']);
    Config::deleteConfigurationValues(\GlpiPlugin\Serviceorder\Settings::CONTEXT, [
        'default_warranty_days', 'reminder_pickup_days', 'reminder_pickup_max', 'reminder_warranty_days',
    ]);

    // Columns of removed search options: type (4), delivery date (15), warranty (16); catalog warranty (104).
    $DB->delete('glpi_displaypreferences', ['itemtype' => ServiceOrder::class, 'num' => [4, 15, 16]]);
    $DB->delete('glpi_displaypreferences', ['itemtype' => CatalogItem::class, 'num' => [104]]);
    // "Next visit" (22) in the default list of the orders.
    $exists = countElementsInTable('glpi_displaypreferences', ['itemtype' => ServiceOrder::class, 'users_id' => 0, 'num' => 22]);
    if (!$exists) {
        $rank = (int) ($DB->request([
            'SELECT' => [new \Glpi\DBAL\QueryExpression('MAX(' . $DB->quoteName('rank') . ') AS ' . $DB->quoteName('r'))],
            'FROM'   => 'glpi_displaypreferences',
            'WHERE'  => ['itemtype' => ServiceOrder::class, 'users_id' => 0],
        ])->current()['r'] ?? 0);
        if ($rank > 0) {
            $DB->insert('glpi_displaypreferences', [
                'itemtype' => ServiceOrder::class, 'num' => 22, 'rank' => $rank + 1, 'users_id' => 0, 'interface' => 'central',
            ]);
        }
    }
}

/**
 * Upgrade to 0.16.0, run once: the expense typed in each visit (value and note) becomes an expense of the
 * visit, without receipt, so that it goes into the refund of the technician like the new ones.
 */
function plugin_serviceorder_upgrade_0160(): void
{
    /** @var DBmysql $DB */
    global $DB;

    foreach ($DB->request(['FROM' => Visit::getTable(), 'WHERE' => ['expense_amount' => ['>', 0]]]) as $visit) {
        $date = $visit['date_checkin'] ?: ($visit['date_scheduled'] ?: $visit['date_creation']);
        $DB->insert(Expense::getTable(), [
            'plugin_serviceorder_visits_id' => (int) $visit['id'],
            'type'          => Expense::TYPE_OTHER,
            'amount'        => $visit['expense_amount'],
            'note'          => mb_substr(trim((string) $visit['expense_note']), 0, 255),
            'date_expense'  => $date ? date('Y-m-d', strtotime((string) $date)) : null,
            'users_id'      => (int) $visit['users_id_tech'],
            'date_creation' => $visit['date_checkout'] ?: $visit['date_mod'],
            'date_mod'      => $visit['date_mod'],
        ]);
    }
}

/**
 * Remove the plugin tables, rights, documents links and logs.
 */
function plugin_serviceorder_uninstall(): bool
{
    /** @var DBmysql $DB */
    global $DB;

    \GlpiPlugin\Serviceorder\Photo::uninstall();
    Expense::uninstall();
    \GlpiPlugin\Serviceorder\Notifications::uninstall();
    $DB->doQuery('DROP TABLE IF EXISTS ' . $DB->quoteName(\GlpiPlugin\Serviceorder\AccessCode::getTable()));
    foreach ([ServiceOrder::class, ServiceOrderItem::class, CatalogItem::class, \GlpiPlugin\Serviceorder\Photo::class, Visit::class, Checklist::class, VisitCheck::class, Preventive::class, Expense::class, Refund::class] as $class) {
        $DB->doQuery('DROP TABLE IF EXISTS ' . $DB->quoteName($class::getTable()));
        foreach (['glpi_logs', 'glpi_documents_items', 'glpi_displaypreferences', 'glpi_savedsearches'] as $table) {
            $DB->delete($table, ['itemtype' => $class]);
        }
    }
    CronTask::unregister('Serviceorder');
    Profile::uninstallRights();
    \GlpiPlugin\Serviceorder\Settings::uninstall();

    return true;
}

/**
 * Dropdowns of the plugin listed in Setup > Dropdowns.
 *
 * @return array<class-string, string>
 */
function plugin_serviceorder_getDropdown(): array
{
    return [
        CatalogItem::class => CatalogItem::getTypeName(Session::getPluralNumber()),
        Checklist::class   => Checklist::getTypeName(Session::getPluralNumber()),
    ];
}
