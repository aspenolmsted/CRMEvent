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
        $lock = CRMEventTimeslots::beginSave($this);
        try {
            return parent::save($check_notify);
        } finally {
            CRMEventTimeslots::endSave($lock);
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
