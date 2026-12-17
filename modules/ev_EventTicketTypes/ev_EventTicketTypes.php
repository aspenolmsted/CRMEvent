<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class EventTicketTypeAlreadyAssignedException extends RuntimeException
{
}

class ev_EventTicketTypes extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_EventTicketTypes';
    public $object_name = 'ev_EventTicketTypes';
    public $table_name = 'ev_event_ticket_types';
    public $importable = false;
    public $id;
    public $name;
    public $event_id;
    public $event_name;
    public $ticket_type_id;
    public $ticket_type_name;
    public $quantity_available;
    public $quantity_sold;
    public $assigned_user_id;
    public $deleted;

    public function save($check_notify = false)
    {
        if (!empty($this->in_relationship_update) && !empty($this->id)
            && (empty($this->event_id) || empty($this->ticket_type_id))) {
            return $this->mark_deleted($this->id);
        }
        require_once 'modules/ev_EventTicketTypes/CRMEventTicketInventory.php';
        $db = DBManagerFactory::getInstance();
        $previous = null;
        if (!empty($this->id) && empty($this->new_with_id)) {
            $id = $db->quote((string) $this->id);
            $result = $db->query("SELECT event_id, ticket_type_id FROM ev_event_ticket_types WHERE id = '{$id}' AND deleted = 0");
            if (!$result) {
                throw new RuntimeException('Unable to load event ticket type.');
            }
            $previous = $db->fetchByAssoc($result) ?: null;
        }
        $eventId = (string) ($this->event_id ?? '');
        $typeId = (string) ($this->ticket_type_id ?? '');
        $quantity = filter_var($this->quantity_available ?? null, FILTER_VALIDATE_INT);
        if ($eventId === '' || $typeId === '' || $quantity === false || $quantity < 0) {
            throw new RuntimeException('Select an event and ticket type and enter a non-negative quantity.');
        }
        foreach (['FP_events' => $eventId, 'ev_TicketTypes' => $typeId] as $module => $recordId) {
            $bean = BeanFactory::getBean($module, $recordId);
            if (!$bean || empty($bean->id) || !$bean->ACLAccess('view')) {
                throw new RuntimeException('The event or ticket type is unavailable.');
            }
        }
        $typeIds = ['ticket-type:' . $typeId];
        if (!empty($previous['ticket_type_id'])) {
            $typeIds[] = 'ticket-type:' . $previous['ticket_type_id'];
        }
        $typeLocks = CRMEventTicketInventory::acquire($typeIds);
        try {
            $type = $db->quote($typeId);
            $result = $db->query("SELECT id FROM ev_ticket_types WHERE id = '{$type}' AND deleted = 0");
            if (!$result || !$db->fetchByAssoc($result)) {
                throw new RuntimeException('The ticket type is unavailable.');
            }
            $locks = CRMEventTicketInventory::acquire([$eventId, (string) ($previous['event_id'] ?? '')]);
            try {
                if ($previous) {
                    $result = $db->query("SELECT event_id, ticket_type_id FROM ev_event_ticket_types WHERE id = '{$id}' AND deleted = 0");
                    $current = $result ? $db->fetchByAssoc($result) : null;
                    if (!$current || $current['event_id'] !== $previous['event_id'] || $current['ticket_type_id'] !== $previous['ticket_type_id']) {
                        throw new RuntimeException('The event ticket type changed. Reload and try again.');
                    }
                }
                if ($previous && ($previous['event_id'] !== $eventId || $previous['ticket_type_id'] !== $typeId)) {
                    $totals = CRMEventTicketInventory::totals((string) $previous['event_id']);
                    if (!empty($totals[(string) $previous['ticket_type_id']])) {
                        throw new RuntimeException('An event ticket type with registrations cannot be reassigned.');
                    }
                }
                $event = $db->quote($eventId);
                $type = $db->quote($typeId);
                $id = $db->quote((string) ($this->id ?? ''));
                $result = $db->query("SELECT id FROM ev_event_ticket_types WHERE event_id = '{$event}'
                    AND ticket_type_id = '{$type}' AND deleted = 0 AND id <> '{$id}'");
                if (!$result) {
                    throw new RuntimeException('Unable to check event ticket types.');
                }
                if ($db->fetchByAssoc($result)) {
                    throw new EventTicketTypeAlreadyAssignedException('This ticket type is already assigned to the event.');
                }
                $this->name = (string) ($this->ticket_type_name ?? '');
                $saved = parent::save($check_notify);
                CRMEventTicketInventory::recalculate($eventId);
                return $saved;
            } finally {
                CRMEventTicketInventory::release($locks);
            }
        } finally {
            CRMEventTicketInventory::release($typeLocks);
        }
    }

    public function mark_deleted($id)
    {
        require_once 'modules/ev_EventTicketTypes/CRMEventTicketInventory.php';
        $db = DBManagerFactory::getInstance();
        $escaped = $db->quote((string) $id);
        $result = $db->query("SELECT event_id, ticket_type_id FROM ev_event_ticket_types WHERE id = '{$escaped}' AND deleted = 0");
        if (!$result || !($row = $db->fetchByAssoc($result))) {
            throw new RuntimeException('Unable to load event ticket type.');
        }
        $locks = CRMEventTicketInventory::acquire([(string) $row['event_id']]);
        try {
            $result = $db->query("SELECT event_id, ticket_type_id FROM ev_event_ticket_types WHERE id = '{$escaped}' AND deleted = 0");
            $current = $result ? $db->fetchByAssoc($result) : null;
            if (!$current || $current['event_id'] !== $row['event_id'] || $current['ticket_type_id'] !== $row['ticket_type_id']) {
                throw new RuntimeException('The event ticket type changed. Reload and try again.');
            }
            $totals = CRMEventTicketInventory::totals((string) $row['event_id']);
            if (!empty($totals[(string) $row['ticket_type_id']])) {
                throw new RuntimeException('An event ticket type with registrations cannot be deleted.');
            }
            return parent::mark_deleted($id);
        } finally {
            CRMEventTicketInventory::release($locks);
        }
    }

    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
