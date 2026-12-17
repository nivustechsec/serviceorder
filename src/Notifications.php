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

use Notification;
use Notification_NotificationTemplate;
use NotificationEvent;
use NotificationTemplate;
use NotificationTemplateTranslation;

/**
 * Default notifications of the plugin (created on install, kept on update so the edits made in
 * Setup > Notifications are not lost) and the raising of the events.
 */
class Notifications
{
    /**
     * Event => [recipients, subject/text/html in English (default) and pt_BR].
     *
     * @return array<string, array<string, mixed>>
     */
    private static function defaults(): array
    {
        $customer = [NotificationTargetServiceOrder::CUSTOMER];
        $team = [Notification::ITEM_TECH_IN_CHARGE, Notification::ITEM_TECH_GROUP_IN_CHARGE];
        $foot_en = "\n\n##serviceorder.company## · ##serviceorder.companyphone##";
        $foot_pt = $foot_en;
        $link_en = "\n\nFollow your order: ##serviceorder.customerurl##";
        $link_pt = "\n\nAcompanhe sua OS: ##serviceorder.customerurl##";

        return [
            NotificationTargetServiceOrder::EVENT_NEW => [
                'targets' => $customer,
                'en' => ['##serviceorder.number## opened',
                    "Hello ##serviceorder.customer##,\n\nWe received your request. Service order: ##serviceorder.number##.\nRequest: ##serviceorder.defect####IFserviceorder.datedue##\nExpected for: ##serviceorder.datedue####ENDIFserviceorder.datedue##\n\nWe will let you know the date of the visit." . $link_en . $foot_en],
                'pt_BR' => ['##serviceorder.number## aberta',
                    "Olá, ##serviceorder.customer##!\n\nRecebemos sua solicitação. Ordem de serviço: ##serviceorder.number##.\nSolicitação: ##serviceorder.defect####IFserviceorder.datedue##\nPrazo: ##serviceorder.datedue####ENDIFserviceorder.datedue##\n\nAvisaremos a data da visita." . $link_pt . $foot_pt],
            ],
            NotificationTargetServiceOrder::EVENT_VISIT_SCHEDULED => [
                'targets' => [NotificationTargetServiceOrder::CUSTOMER, NotificationTargetServiceOrder::VISIT_TECH],
                'en' => ['Visit of ##serviceorder.number## on ##serviceorder.visitdate##',
                    "Hello ##serviceorder.customer##,\n\nThe visit of the service order ##serviceorder.number## is scheduled for ##serviceorder.visitdate## (about ##serviceorder.visitduration##).\nTechnician: ##serviceorder.visittech####IFserviceorder.address##\nAddress: ##serviceorder.address####ENDIFserviceorder.address##\nRequest: ##serviceorder.defect##\n\nIf the date does not suit you, answer this e-mail or call us." . $link_en . $foot_en],
                'pt_BR' => ['Visita da ##serviceorder.number## em ##serviceorder.visitdate##',
                    "Olá, ##serviceorder.customer##!\n\nA visita da ordem de serviço ##serviceorder.number## está agendada para ##serviceorder.visitdate## (cerca de ##serviceorder.visitduration##).\nTécnico: ##serviceorder.visittech####IFserviceorder.address##\nEndereço: ##serviceorder.address####ENDIFserviceorder.address##\nSolicitação: ##serviceorder.defect##\n\nSe a data não for boa, responda este e-mail ou ligue para nós." . $link_pt . $foot_pt],
            ],
            NotificationTargetServiceOrder::EVENT_ON_THE_WAY => [
                'targets' => $customer,
                'en' => ['Technician on the way — ##serviceorder.number##',
                    "Hello ##serviceorder.customer##,\n\n##serviceorder.visittech## is on the way for the service order ##serviceorder.number##. Expected arrival around ##serviceorder.eta##.##IFserviceorder.address##\nAddress: ##serviceorder.address####ENDIFserviceorder.address##\n\nPlease make sure someone can receive the technician." . $link_en . $foot_en],
                'pt_BR' => ['Técnico a caminho — ##serviceorder.number##',
                    "Olá, ##serviceorder.customer##!\n\n##serviceorder.visittech## está a caminho para o atendimento da ordem de serviço ##serviceorder.number##. Chegada prevista por volta das ##serviceorder.eta##.##IFserviceorder.address##\nEndereço: ##serviceorder.address####ENDIFserviceorder.address##\n\nPor favor, deixe alguém para receber o técnico." . $link_pt . $foot_pt],
            ],
            NotificationTargetServiceOrder::EVENT_APPROVAL => [
                'targets' => $customer,
                'en' => ['Quote of ##serviceorder.number## waiting for your approval',
                    "Hello ##serviceorder.customer##,\n\nThe quote of your service order ##serviceorder.number## is ready.\n\n##serviceorder.quote##\nTotal: ##serviceorder.total##\n\nOpen the link below to approve or reject it." . $link_en . $foot_en],
                'pt_BR' => ['Orçamento da ##serviceorder.number## aguardando sua aprovação',
                    "Olá, ##serviceorder.customer##!\n\nO orçamento da sua ordem de serviço ##serviceorder.number## está pronto.\n\n##serviceorder.quote##\nTotal: ##serviceorder.total##\n\nAbra o link abaixo para aprovar ou recusar." . $link_pt . $foot_pt],
            ],
            NotificationTargetServiceOrder::EVENT_APPROVED => [
                'targets' => $team,
                'en' => ['Quote of ##serviceorder.number## approved by the customer',
                    "The customer ##serviceorder.approvalname## approved the quote of ##serviceorder.number## (##serviceorder.total##).##IFserviceorder.approvalcomment##\nComment: ##serviceorder.approvalcomment####ENDIFserviceorder.approvalcomment##\n\n##serviceorder.url##"],
                'pt_BR' => ['Orçamento da ##serviceorder.number## aprovado pelo cliente',
                    "O cliente ##serviceorder.approvalname## aprovou o orçamento da ##serviceorder.number## (##serviceorder.total##).##IFserviceorder.approvalcomment##\nComentário: ##serviceorder.approvalcomment####ENDIFserviceorder.approvalcomment##\n\n##serviceorder.url##"],
            ],
            NotificationTargetServiceOrder::EVENT_REJECTED => [
                'targets' => $team,
                'en' => ['Quote of ##serviceorder.number## rejected by the customer',
                    "The customer ##serviceorder.approvalname## rejected the quote of ##serviceorder.number## (##serviceorder.total##).##IFserviceorder.approvalcomment##\nComment: ##serviceorder.approvalcomment####ENDIFserviceorder.approvalcomment##\n\n##serviceorder.url##"],
                'pt_BR' => ['Orçamento da ##serviceorder.number## recusado pelo cliente',
                    "O cliente ##serviceorder.approvalname## recusou o orçamento da ##serviceorder.number## (##serviceorder.total##).##IFserviceorder.approvalcomment##\nComentário: ##serviceorder.approvalcomment####ENDIFserviceorder.approvalcomment##\n\n##serviceorder.url##"],
            ],
            NotificationTargetServiceOrder::EVENT_COMPLETED => [
                'targets' => $customer,
                'en' => ['##serviceorder.number## completed',
                    "Hello ##serviceorder.customer##,\n\nThe service order ##serviceorder.number## was completed on ##serviceorder.datedone##.##IFserviceorder.diagnosis##\n\nWhat was done:\n##serviceorder.diagnosis####ENDIFserviceorder.diagnosis####IFserviceorder.workdone##\n\nLast visit:\n##serviceorder.workdone####ENDIFserviceorder.workdone##\n\nThank you!" . $link_en . $foot_en],
                'pt_BR' => ['##serviceorder.number## concluída',
                    "Olá, ##serviceorder.customer##!\n\nA ordem de serviço ##serviceorder.number## foi concluída em ##serviceorder.datedone##.##IFserviceorder.diagnosis##\n\nO que foi feito:\n##serviceorder.diagnosis####ENDIFserviceorder.diagnosis####IFserviceorder.workdone##\n\nÚltima visita:\n##serviceorder.workdone####ENDIFserviceorder.workdone##\n\nObrigado!" . $link_pt . $foot_pt],
            ],
            NotificationTargetServiceOrder::EVENT_OVERDUE => [
                'targets' => $team,
                'en' => ['##serviceorder.number## is overdue',
                    "The service order ##serviceorder.number## (##serviceorder.customer##) was expected for ##serviceorder.datedue## and is ##serviceorder.daysoverdue## day(s) late.\nStatus: ##serviceorder.status####IFserviceorder.visitdate##\nNext visit: ##serviceorder.visitdate## (##serviceorder.visittech##)##ENDIFserviceorder.visitdate##\n\n##serviceorder.url##"],
                'pt_BR' => ['##serviceorder.number## atrasada',
                    "A ordem de serviço ##serviceorder.number## (##serviceorder.customer##) tinha prazo para ##serviceorder.datedue## e está ##serviceorder.daysoverdue## dia(s) atrasada.\nStatus: ##serviceorder.status####IFserviceorder.visitdate##\nPróxima visita: ##serviceorder.visitdate## (##serviceorder.visittech##)##ENDIFserviceorder.visitdate##\n\n##serviceorder.url##"],
            ],
        ];
    }

    private static function html(string $text): string
    {
        // Simple HTML version of the text (the tags are replaced by GLPI and escaped in HTML templates).
        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5">'
            . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), false) . '</div>';
    }

    /**
     * Creates the missing notifications (an existing one for the same event is kept as it is) and removes
     * those of the events of the bench service that no longer exist.
     */
    public static function install(): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        self::removeEvents(NotificationTargetServiceOrder::REMOVED_EVENTS);
        $names = (new NotificationTargetServiceOrder())->getEvents();

        foreach (self::defaults() as $event => $def) {
            $exists = countElementsInTable(Notification::getTable(), ['itemtype' => ServiceOrder::class, 'event' => $event]);
            if ($exists > 0) {
                continue;
            }
            $label = 'Service Order — ' . $names[$event];

            $template = new NotificationTemplate();
            $templates_id = $template->add(['name' => $label, 'itemtype' => ServiceOrder::class, 'comment' => 'Service Order plugin']);
            if (!$templates_id) {
                continue;
            }
            foreach (['' => $def['en'], 'pt_BR' => $def['pt_BR']] as $language => [$subject, $text]) {
                (new NotificationTemplateTranslation())->add([
                    'notificationtemplates_id' => $templates_id,
                    'language'                 => $language,
                    'subject'                  => $subject,
                    'content_text'             => $text,
                    'content_html'             => self::html($text),
                ]);
            }

            $notification = new Notification();
            $notifications_id = $notification->add([
                'name'         => $label,
                'entities_id'  => 0,
                'is_recursive' => 1,
                'is_active'    => 1,
                'itemtype'     => ServiceOrder::class,
                'event'        => $event,
                'comment'      => 'Service Order plugin',
            ]);
            if (!$notifications_id) {
                continue;
            }
            (new Notification_NotificationTemplate())->add([
                'notifications_id'         => $notifications_id,
                'mode'                     => Notification_NotificationTemplate::MODE_MAIL,
                'notificationtemplates_id' => $templates_id,
            ]);
            foreach ($def['targets'] as $items_id) {
                $DB->insert('glpi_notificationtargets', [
                    'notifications_id' => $notifications_id,
                    'type'             => Notification::USER_TYPE,
                    'items_id'         => $items_id,
                ]);
            }
        }
    }

    /**
     * Deletes the notifications of some events and their templates (when no other notification uses them).
     *
     * @param list<string> $events
     */
    private static function removeEvents(array $events): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => Notification::getTable(), 'WHERE' => ['itemtype' => ServiceOrder::class, 'event' => $events]]) as $row) {
            $templates = array_column(iterator_to_array($DB->request([
                'SELECT' => 'notificationtemplates_id',
                'FROM'   => Notification_NotificationTemplate::getTable(),
                'WHERE'  => ['notifications_id' => $row['id']],
            ])), 'notificationtemplates_id');
            $DB->delete('glpi_notificationtargets', ['notifications_id' => $row['id']]);
            $DB->delete(Notification_NotificationTemplate::getTable(), ['notifications_id' => $row['id']]);
            $DB->delete(Notification::getTable(), ['id' => $row['id']]);
            foreach ($templates as $templates_id) {
                if (!countElementsInTable(Notification_NotificationTemplate::getTable(), ['notificationtemplates_id' => $templates_id])) {
                    $DB->delete(NotificationTemplateTranslation::getTable(), ['notificationtemplates_id' => $templates_id]);
                    $DB->delete(NotificationTemplate::getTable(), ['id' => $templates_id]);
                }
            }
        }
    }

    public static function uninstall(): void
    {
        /** @var \DBmysql $DB */
        global $DB;
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => Notification::getTable(), 'WHERE' => ['itemtype' => ServiceOrder::class]]) as $row) {
            $DB->delete('glpi_notificationtargets', ['notifications_id' => $row['id']]);
            $DB->delete(Notification_NotificationTemplate::getTable(), ['notifications_id' => $row['id']]);
            $DB->delete(Notification::getTable(), ['id' => $row['id']]);
        }
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => NotificationTemplate::getTable(), 'WHERE' => ['itemtype' => ServiceOrder::class]]) as $row) {
            $DB->delete(NotificationTemplateTranslation::getTable(), ['notificationtemplates_id' => $row['id']]);
            $DB->delete(NotificationTemplate::getTable(), ['id' => $row['id']]);
        }
        $DB->delete('glpi_queuednotifications', ['itemtype' => ServiceOrder::class]);
    }

    /**
     * Raises an event of the order (sent by the queue of GLPI when notifications are enabled).
     *
     * @param array<string, mixed> $options e.g. visit_id for the visit events
     */
    public static function raise(string $event, ServiceOrder $order, array $options = []): void
    {
        // Fresh copy: the values of the database (also those changed straight by SQL, like the customer answer).
        $fresh = new ServiceOrder();
        if ($order->isNewItem() || !$fresh->getFromDB($order->getID())) {
            return;
        }
        NotificationEvent::raiseEvent($event, $fresh, $options);
    }
}
