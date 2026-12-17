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
use NotificationTarget;
use User;
use UserEmail;

/**
 * Notifications of service orders (Setup > Notifications): events, recipients and template tags.
 * The customer of the order is a recipient by e-mail even without a GLPI account.
 */
class NotificationTargetServiceOrder extends NotificationTarget
{
    /** Recipient "Customer of the order" (e-mail typed in the order or of the customer user). */
    public const CUSTOMER = 4201;
    /** Recipient "Technician of the visit" (the visit of the event, otherwise the next visit). */
    public const VISIT_TECH = 4202;

    public const EVENT_NEW = 'new';
    public const EVENT_VISIT_SCHEDULED = 'visit_scheduled';
    public const EVENT_ON_THE_WAY = 'visit_on_the_way';
    public const EVENT_APPROVAL = 'awaiting_approval';
    public const EVENT_APPROVED = 'approved';
    public const EVENT_REJECTED = 'rejected';
    public const EVENT_COMPLETED = 'completed';
    public const EVENT_OVERDUE = 'overdue';

    /** Events of the bench service, removed in 0.6.0 (their notifications are deleted on upgrade). */
    public const REMOVED_EVENTS = ['ready', 'delivered', 'pickup_reminder', 'warranty_expiring'];

    /** Status of the order => event raised when the order enters it. */
    public const STATUS_EVENTS = [
        ServiceOrder::STATUS_APPROVAL => self::EVENT_APPROVAL,
        ServiceOrder::STATUS_DONE     => self::EVENT_COMPLETED,
    ];

    public function getEvents()
    {
        return [
            self::EVENT_NEW             => __('New service order', 'serviceorder'),
            self::EVENT_VISIT_SCHEDULED => __('Visit scheduled', 'serviceorder'),
            self::EVENT_ON_THE_WAY      => __('Technician on the way', 'serviceorder'),
            self::EVENT_APPROVAL        => __('Quote waiting for approval', 'serviceorder'),
            self::EVENT_APPROVED        => __('Quote approved by the customer', 'serviceorder'),
            self::EVENT_REJECTED        => __('Quote rejected by the customer', 'serviceorder'),
            self::EVENT_COMPLETED       => __('Service order completed', 'serviceorder'),
            self::EVENT_OVERDUE         => __('Reminder: service order overdue', 'serviceorder'),
        ];
    }

    public function addNotificationTargets($entity)
    {
        parent::addNotificationTargets($entity);
        $this->addTarget(self::CUSTOMER, __('Customer of the service order', 'serviceorder'));
        $this->addTarget(self::VISIT_TECH, __('Technician of the visit', 'serviceorder'));
        $this->addTarget(Notification::ITEM_TECH_IN_CHARGE, __('Technician in charge of the service order', 'serviceorder'));
        $this->addTarget(Notification::ITEM_TECH_GROUP_IN_CHARGE, __('Group in charge of the service order', 'serviceorder'));
    }

    /**
     * Visit of the event (options visit_id), otherwise the next visit of the order.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    private function visitOf(array $options): ?array
    {
        $visit = new Visit();
        if (!empty($options['visit_id']) && $visit->getFromDB((int) $options['visit_id'])) {
            return $visit->fields;
        }
        return Visit::getNextForOrder((int) $this->obj->getID());
    }

    public function addSpecificTargets($data, $options)
    {
        if ((int) $data['type'] !== Notification::USER_TYPE) {
            return;
        }
        if ((int) $data['items_id'] === self::CUSTOMER) {
            $email = AccessCode::emailFor($this->obj);
            if ($email !== '') {
                $this->addToRecipientsList([
                    'email'    => $email,
                    'name'     => (string) ($this->obj->fields['customer_name'] ?? ''),
                    'usertype' => self::ANONYMOUS_USER,
                ]);
            }
        }
        if ((int) $data['items_id'] === self::VISIT_TECH) {
            $visit = $this->visitOf((array) $options);
            $user = new User();
            $users_id = (int) ($visit['users_id_tech'] ?? 0);
            if ($users_id > 0 && $user->getFromDB($users_id)) {
                $email = (string) UserEmail::getDefaultForUser($users_id);
                if ($email !== '') {
                    $this->addToRecipientsList([
                        'email'    => $email,
                        'name'     => $user->getFriendlyName(),
                        'language' => $user->fields['language'] ?? '',
                        'users_id' => $users_id,
                        'usertype' => self::GLPI_USER,
                    ]);
                }
            }
        }
    }

    public function addDataForTemplate($event, $options = [])
    {
        /** @var ServiceOrder $order */
        $order = $this->obj;
        $data = $order->getPrintableData();
        $company = $data['company'];

        $quote = [];
        foreach ($data['lines'] as $line) {
            $quote[] = sprintf('%s x %s — %s', $line['qty_display'], $line['description'], $line['total_display']);
        }

        $this->data['##serviceorder.action##'] = $this->getEvents()[$event] ?? '';
        $this->data['##serviceorder.number##'] = $data['number'];
        $this->data['##serviceorder.status##'] = $data['status_label'];
        $this->data['##serviceorder.customer##'] = $data['customer_name'];
        $this->data['##serviceorder.equipment##'] = $data['equipment'];
        $this->data['##serviceorder.serial##'] = $data['serial'];
        $this->data['##serviceorder.defect##'] = $data['reported_defect'];
        $this->data['##serviceorder.diagnosis##'] = $data['diagnosis'];
        $this->data['##serviceorder.technician##'] = $data['technician'];
        $this->data['##serviceorder.dateopen##'] = $data['date_open'];
        $this->data['##serviceorder.datedue##'] = $data['date_due'];
        $this->data['##serviceorder.datedone##'] = $data['date_done'];
        $this->data['##serviceorder.daysoverdue##'] = empty($order->fields['date_due'])
            ? '' : (string) max(0, (int) floor((time() - strtotime((string) $order->fields['date_due'])) / DAY_TIMESTAMP));
        $this->data['##serviceorder.address##'] = str_replace("\n", ', ', $data['address']);
        $this->data['##serviceorder.mapurl##'] = $data['map_url'];
        $visit = $this->visitOf((array) $options);
        $this->data['##serviceorder.visitdate##'] = $visit !== null ? \Html::convDateTime($visit['date_scheduled']) : '';
        $this->data['##serviceorder.visittech##'] = $visit !== null && $visit['users_id_tech'] ? getUserName((int) $visit['users_id_tech']) : '';
        $this->data['##serviceorder.visitduration##'] = $visit !== null ? Visit::formatMinutes((int) $visit['duration_planned']) : '';
        $this->data['##serviceorder.eta##'] = $visit !== null && !empty($visit['date_eta']) ? date('H:i', strtotime((string) $visit['date_eta'])) : '';
        $this->data['##serviceorder.workdone##'] = $visit !== null ? (string) $visit['work_done'] : '';
        $this->data['##serviceorder.visitsdone##'] = (string) $data['visit_totals']['done'];
        $this->data['##serviceorder.timeonsite##'] = $data['visit_totals']['on_site'];
        $this->data['##serviceorder.quote##'] = implode("\n", $quote);
        $this->data['##serviceorder.total##'] = $data['total'];
        $this->data['##serviceorder.approvalname##'] = $data['approval_name'];
        $this->data['##serviceorder.approvalcomment##'] = $data['approval_comment'];
        // Customer page (with the access code when enabled); the GLPI form for the team.
        $this->data['##serviceorder.customerurl##'] = $data['public_url'];
        $this->data['##serviceorder.url##'] = rtrim($this->getUrlBase(), '/')
            . '/plugins/serviceorder/front/serviceorder.form.php?id=' . $order->getID();
        $this->data['##serviceorder.company##'] = $company['name'];
        $this->data['##serviceorder.companyphone##'] = $company['phone'];
        $this->data['##serviceorder.companywhatsapp##'] = $company['whatsapp'];
        $this->data['##serviceorder.companyemail##'] = $company['email'];
        $this->data['##serviceorder.companyaddress##'] = $company['address'];

        $this->getTags();
        foreach ($this->tag_descriptions[\NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    public function getTags()
    {
        $tags = [
            'serviceorder.action'          => __('Event', 'serviceorder'),
            'serviceorder.number'          => __('Number', 'serviceorder'),
            'serviceorder.status'          => __('Status'),
            'serviceorder.customer'        => __('Customer', 'serviceorder'),
            'serviceorder.equipment'       => __('Equipment', 'serviceorder'),
            'serviceorder.serial'          => __('Serial number'),
            'serviceorder.defect'          => __('Reported defect', 'serviceorder'),
            'serviceorder.diagnosis'       => __('Technical report', 'serviceorder'),
            'serviceorder.technician'      => __('Technician'),
            'serviceorder.dateopen'        => __('Opening date'),
            'serviceorder.datedue'         => __('Expected for', 'serviceorder'),
            'serviceorder.datedone'        => __('Completion date', 'serviceorder'),
            'serviceorder.daysoverdue'     => __('Days overdue', 'serviceorder'),
            'serviceorder.address'         => __('Service address', 'serviceorder'),
            'serviceorder.mapurl'          => __('Map link of the address', 'serviceorder'),
            'serviceorder.visitdate'       => __('Date of the visit', 'serviceorder'),
            'serviceorder.visittech'       => __('Technician of the visit', 'serviceorder'),
            'serviceorder.visitduration'   => __('Planned duration of the visit', 'serviceorder'),
            'serviceorder.eta'             => __('Expected arrival (technician on the way)', 'serviceorder'),
            'serviceorder.workdone'        => __('Work done in the visit', 'serviceorder'),
            'serviceorder.visitsdone'      => __('Visits done', 'serviceorder'),
            'serviceorder.timeonsite'      => __('Time on site (all visits)', 'serviceorder'),
            'serviceorder.quote'           => __('Quote', 'serviceorder'),
            'serviceorder.total'           => __('Total', 'serviceorder'),
            'serviceorder.approvalname'    => __('Approved/rejected by', 'serviceorder'),
            'serviceorder.approvalcomment' => __('Comment of the customer', 'serviceorder'),
            'serviceorder.customerurl'     => __('Customer page link', 'serviceorder'),
            'serviceorder.url'             => __('Link to the order in GLPI', 'serviceorder'),
            'serviceorder.company'         => __('Company name', 'serviceorder'),
            'serviceorder.companyphone'    => __('Company phone', 'serviceorder'),
            'serviceorder.companywhatsapp' => __('Company WhatsApp', 'serviceorder'),
            'serviceorder.companyemail'    => __('Company e-mail', 'serviceorder'),
            'serviceorder.companyaddress'  => __('Company address', 'serviceorder'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
