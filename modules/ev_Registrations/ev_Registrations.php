<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_Registrations extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_Registrations';
    public $object_name = 'ev_Registrations';
    public $table_name = 'ev_registrations';
    public $importable = true;

    public $id;
    public $name;
    public $date_entered;
    public $date_modified;
    public $modified_user_id;
    public $modified_by_name;
    public $created_by;
    public $created_by_name;
    public $description;
    public $deleted;
    public $assigned_user_id;
    public $assigned_user_name;

    public $event_id;
    public $event_name;
    public $ticket_type_id;
    public $ticket_type_name;
    public $event_seat_id;
    public $event_seat_name;
    public $contact_id;
    public $contact_name;
    public $purchased_by_contact_id;
    public $purchased_by_contact_name;
    public $package_subscription_id;
    public $package_subscription_name;
    public $registration_status;
    public $timeslot_start;
    public $timeslot_display;
    public $quantity;
    public $amount_paid;
    public $checkout_fee;
    public $checkout_total;
    public $payment_method;
    public $currency_id;
    public $transaction_id;
    public $checkin_token;
    public $checked_in_at;
    public $scanned_ticket_data;
    public $badge_name;
    public $dietary_restrictions;
    public $selected_seat_ids;
    public $selected_ticket_type_map;
    public $selected_ticket_price_map;
    public $donation_amount;
    public $ticket_action_data;
    public $ticket_action_history;
    public $assigned_seats_summary;
    public $ticket_pages_html;
    public $ticket_id;
    public $ticket_barcode;
    public $ticket_seat_name;
    public $ticket_number;
    public $ticket_count;

    public function save($check_notify = false)
    {
        require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
        require_once 'modules/ev_EventTicketTypes/CRMEventTicketInventory.php';
        $db = DBManagerFactory::getInstance();
        $previousEvent = '';
        if (!empty($this->id) && empty($this->new_with_id)) {
            $id = $db->quote((string) $this->id);
            $result = $db->query("SELECT event_id FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
            if (!$result) {
                throw new RuntimeException('Unable to load the existing registration.');
            }
            $row = $db->fetchByAssoc($result);
            $previousEvent = (string) ($row['event_id'] ?? '');
        }
        $eventId = (string) ($this->event_id ?? '');
        $newExchange = empty($this->id) || !empty($this->new_with_id)
            ? CRMEventTicketInventory::exchangeSource($this) : null;
        $inventoryLocks = CRMEventTicketInventory::acquire([$previousEvent, $eventId, $newExchange['event_id'] ?? '']);
        try {
            if ($previousEvent !== '') {
                $result = $db->query("SELECT event_id, ticket_action_history, registration_status, selected_seat_ids,
                    selected_ticket_type_map, selected_ticket_price_map, quantity, amount_paid, donation_amount,
                    checkout_fee, checkout_total, package_subscription_id
                    FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
                $row = $result ? $db->fetchByAssoc($result) : null;
                if (!$row || (string) $row['event_id'] !== $previousEvent) {
                    throw new RuntimeException('The registration changed. Reload and try again.');
                }
                require_once 'modules/ev_Registrations/CRMEventStaffReturn.php';
                CRMEventStaffReturn::assertRegistrationUpdate($row, $this);
            }
            if ($newExchange) {
                CRMEventTicketInventory::validateExchangeSource($this, $newExchange);
            }
            $staffSave = ($_REQUEST['crmevent_staff_selection'] ?? '') === '1'
                || (($_REQUEST['module'] ?? '') === 'ev_Registrations'
                    && strcasecmp((string) ($_REQUEST['action'] ?? ''), 'Save') === 0);
            if ($staffSave
                && !in_array((string) ($this->registration_status ?? ''), ['Cancelled', 'Failed', 'Returned', 'Exchanged'], true)) {
                require_once 'modules/ev_Registrations/CRMEventStaffSelection.php';
                CRMEventStaffSelection::calculate($this);
            }
            CRMEventTicketInventory::validate($this);
            $lock = CRMEventTimeslots::beginSave($this);
            try {
                $saved = parent::save($check_notify);
                foreach (array_unique([$previousEvent, $eventId]) as $event) {
                    CRMEventTicketInventory::recalculate($event);
                }
                return $saved;
            } finally {
                CRMEventTimeslots::endSave($lock);
            }
        } finally {
            CRMEventTicketInventory::release($inventoryLocks);
        }
    }

    public function mark_deleted($id)
    {
        require_once 'modules/ev_EventTicketTypes/CRMEventTicketInventory.php';
        $db = DBManagerFactory::getInstance();
        $escaped = $db->quote((string) $id);
        $result = $db->query("SELECT event_id FROM ev_registrations WHERE id = '{$escaped}' AND deleted = 0");
        if (!$result || !($row = $db->fetchByAssoc($result))) {
            throw new RuntimeException('Unable to load the existing registration.');
        }
        $event = (string) $row['event_id'];
        $locks = CRMEventTicketInventory::acquire([$event]);
        try {
            $result = $db->query("SELECT event_id FROM ev_registrations WHERE id = '{$escaped}' AND deleted = 0");
            $current = $result ? $db->fetchByAssoc($result) : null;
            if (!$current || (string) $current['event_id'] !== $event) {
                throw new RuntimeException('The registration changed. Reload and try again.');
            }
            $deleted = parent::mark_deleted($id);
            CRMEventTicketInventory::recalculate($event);
            return $deleted;
        } finally {
            CRMEventTicketInventory::release($locks);
        }
    }

    public function retrieve($id = -1, $encode = true, $deleted = true)
    {
        $result = parent::retrieve($id, $encode, $deleted);

        if ($result) {
            require_once('modules/ev_Registrations/ev_RegistrationTicketRenderer.php');
            ev_RegistrationTicketRenderer::populateRegistration($this);
        }

        return $result;
    }

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
