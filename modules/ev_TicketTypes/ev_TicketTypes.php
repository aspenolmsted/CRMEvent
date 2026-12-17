<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class TicketTypeInUseException extends RuntimeException
{
}

class ev_TicketTypes extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_TicketTypes';
    public $object_name = 'ev_TicketTypes';
    public $table_name = 'ev_ticket_types';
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
    public $price;
    public $seat_type;
    public $seat_type_prices;
    public $fair_market_value;
    public $currency_id;
    public $quantity_available;
    public $quantity_sold;
    public $sales_start_date;
    public $sales_end_date;
    public $status;

    public function save($check_notify = false)
    {
        require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
        CRMEventTicketTypePricing::prices($this);
        return parent::save($check_notify);
    }

    public function mark_deleted($id)
    {
        require_once 'modules/ev_EventTicketTypes/CRMEventTicketInventory.php';
        $id = (string) $id;
        if ($id === '' || !preg_match('/^[a-zA-Z0-9-]+$/D', $id)) {
            throw new RuntimeException('Invalid ticket type.');
        }
        $db = DBManagerFactory::getInstance();
        $type = $db->quote($id);
        $loadEvents = static function () use ($db, $type): array {
            $result = $db->query("SELECT event_id FROM ev_event_ticket_types WHERE ticket_type_id = '{$type}' AND deleted = 0");
            if (!$result) {
                throw new RuntimeException('Unable to load ticket type assignments.');
            }
            $events = [];
            while ($row = $db->fetchByAssoc($result)) {
                $events[] = (string) $row['event_id'];
            }
            sort($events, SORT_STRING);
            return $events;
        };
        $typeLocks = CRMEventTicketInventory::acquire(['ticket-type:' . $id]);
        try {
            $events = $loadEvents();
            $locks = CRMEventTicketInventory::acquire($events);
            try {
                if ($events !== $loadEvents()) {
                    throw new RuntimeException('Ticket type assignments changed. Reload and try again.');
                }
                $result = $db->query("SELECT ticket_type_id, selected_ticket_type_map FROM ev_registrations
                    WHERE ticket_type_id = '{$type}' OR selected_ticket_type_map LIKE '%{$type}%'");
                if (!$result) {
                    throw new RuntimeException('Unable to check ticket type registrations.');
                }
                while ($row = $db->fetchByAssoc($result)) {
                    if ((string) ($row['ticket_type_id'] ?? '') === $id) {
                        throw new TicketTypeInUseException('This ticket type has registrations and cannot be deleted. Set it to Inactive instead.');
                    }
                    $raw = html_entity_decode((string) ($row['selected_ticket_type_map'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $map = json_decode($raw, true);
                    if (!is_array($map)) {
                        throw new RuntimeException('Unable to verify an existing registration ticket selection.');
                    }
                    if (in_array($id, $map, true)) {
                        throw new TicketTypeInUseException('This ticket type has registrations and cannot be deleted. Set it to Inactive instead.');
                    }
                }
                return parent::mark_deleted($id);
            } finally {
                CRMEventTicketInventory::release($locks);
            }
        } finally {
            CRMEventTicketInventory::release($typeLocks);
        }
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
