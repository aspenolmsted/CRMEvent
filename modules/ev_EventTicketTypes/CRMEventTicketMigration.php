<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventTicketMigration
{
    public static function install(): void
    {
        require_once 'modules/ev_EventTicketTypes/ev_EventTicketTypes.php';
        $db = DBManagerFactory::getInstance();
        if (!$db->tableExists('ev_ticket_types')) {
            require_once 'modules/ev_TicketTypes/ev_TicketTypes.php';
            $db->createTable(new ev_TicketTypes());
        }
        if (!$db->tableExists('ev_event_ticket_types')) {
            $db->createTable(new ev_EventTicketTypes());
        }
        if (!$db->tableExists('ev_event_ticket_types')) {
            throw new RuntimeException('Unable to create the event ticket inventory table.');
        }
        $result = $db->query("SELECT id, event_id, name, quantity_available, quantity_sold
            FROM ev_ticket_types WHERE event_id IS NOT NULL AND event_id <> ''");
        if (!$result) {
            throw new RuntimeException('Unable to migrate existing ticket types.');
        }
        while ($row = $db->fetchByAssoc($result)) {
            $event = $db->quote((string) $row['event_id']);
            $type = $db->quote((string) $row['id']);
            $existing = $db->query("SELECT id FROM ev_event_ticket_types
                WHERE event_id = '{$event}' AND ticket_type_id = '{$type}'");
            if (!$existing) {
                throw new RuntimeException('Unable to check existing ticket assignments.');
            }
            if ($db->fetchByAssoc($existing)) {
                continue;
            }
            $id = $db->quote(create_guid());
            $name = $db->quote((string) $row['name']);
            $available = (int) $row['quantity_available'];
            $sold = (int) $row['quantity_sold'];
            if ($available < 0 || $sold < 0) {
                throw new RuntimeException('An existing ticket type has an invalid negative quantity.');
            }
            if (!$db->query("INSERT INTO ev_event_ticket_types
                (id, name, event_id, ticket_type_id, quantity_available, quantity_sold, deleted, date_entered, date_modified)
                VALUES ('{$id}', '{$name}', '{$event}', '{$type}', {$available}, {$sold}, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())")) {
                throw new RuntimeException('Unable to migrate an existing ticket assignment.');
            }
        }
    }
}
