<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationsHooks
{
    public function beforeSaveRegistration(&$bean, $event, $arguments)
    {
        if (empty($bean->confirmation_code)) {
            $bean->confirmation_code = strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 8));
        }
        if (empty($bean->checkin_token)) {
            $bean->checkin_token = bin2hex(random_bytes(16));
        }
        if (empty($bean->registration_status)) {
            $bean->registration_status = 'Confirmed';
        }
    }

    public function afterSaveRegistration(&$bean, $event, $arguments)
    {
        $db = DBManagerFactory::getInstance();
        $status = (string) ($bean->registration_status ?? 'Confirmed');
        $isCancelled = in_array($status, array('Cancelled', 'Failed'), true);
        $isConfirmed = in_array($status, array('Confirmed', 'Paid', 'Checked In'), true);

        // 1. Update EventSeat statuses based on registration_status
        $rawSeatIds = html_entity_decode((string) ($bean->selected_seat_ids ?? '[]'), ENT_QUOTES, 'UTF-8');
        $seatIds = json_decode($rawSeatIds, true);
        if (!is_array($seatIds)) {
            $seatIds = array();
        }

        $regId = $db->quote((string) $bean->id);
        $eventId = $db->quote((string) ($bean->event_id ?? ''));

        // Release any seats previously tied to this registration that are no longer selected or if cancelled
        $db->query("
            UPDATE ev_event_seats
            SET seat_status = 'Available',
                registration_id = ''
            WHERE registration_id = '{$regId}'
              AND deleted = 0
        ");

        if (!$isCancelled && !empty($seatIds)) {
            $targetSeatStatus = $isConfirmed ? 'Sold' : 'Reserved';
            $escapedStatus = $db->quote($targetSeatStatus);

            foreach ($seatIds as $rawSid) {
                $cleanSid = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $rawSid);
                if ($cleanSid !== '') {
                    $escapedSid = $db->quote($cleanSid);
                    $db->query("
                        UPDATE ev_event_seats
                        SET seat_status = '{$escapedStatus}',
                            registration_id = '{$regId}'
                        WHERE id = '{$escapedSid}'
                          AND deleted = 0
                    ");
                }
            }
        }

        // 2. Recalculate TicketType quantity_sold (exclude Cancelled/Failed)
        if (!empty($bean->ticket_type_id)) {
            $ttId = $db->quote((string) $bean->ticket_type_id);
            $soldRes = $db->query("
                SELECT COALESCE(SUM(quantity), 0) AS total_sold
                FROM ev_registrations
                WHERE ticket_type_id = '{$ttId}'
                  AND registration_status NOT IN ('Cancelled', 'Failed')
                  AND deleted = 0
            ");
            $soldRow = $soldRes ? $db->fetchByAssoc($soldRes) : array('total_sold' => 0);
            $totalSold = (int) $soldRow['total_sold'];

            $db->query("
                UPDATE ev_ticket_types
                SET quantity_sold = {$totalSold}
                WHERE id = '{$ttId}'
                  AND deleted = 0
            ");
        }

        // 3. Recalculate FP_events seats_remaining_c and link Contact subpanel
        if (!empty($bean->event_id)) {
            $this->recalculateEventRemaining($db, (string) $bean->event_id);

            if ($isConfirmed && !empty($bean->contact_id)) {
                $eventBean = BeanFactory::getBean('FP_events', (string) $bean->event_id);
                if ($eventBean && $eventBean->load_relationship('fp_events_contacts')) {
                    $eventBean->fp_events_contacts->add((string) $bean->contact_id);
                }
            }
        }
    }

    public function afterDeleteRegistration(&$bean, $event, $arguments)
    {
        $db = DBManagerFactory::getInstance();
        $regId = $db->quote((string) $bean->id);

        $db->query("
            UPDATE ev_event_seats
            SET seat_status = 'Available',
                registration_id = ''
            WHERE registration_id = '{$regId}'
              AND deleted = 0
        ");

        if (!empty($bean->ticket_type_id)) {
            $ttId = $db->quote((string) $bean->ticket_type_id);
            $soldRes = $db->query("
                SELECT COALESCE(SUM(quantity), 0) AS total_sold
                FROM ev_registrations
                WHERE ticket_type_id = '{$ttId}'
                  AND registration_status NOT IN ('Cancelled', 'Failed')
                  AND deleted = 0
            ");
            $soldRow = $soldRes ? $db->fetchByAssoc($soldRes) : array('total_sold' => 0);
            $totalSold = (int) $soldRow['total_sold'];

            $db->query("
                UPDATE ev_ticket_types
                SET quantity_sold = {$totalSold}
                WHERE id = '{$ttId}'
                  AND deleted = 0
            ");
        }

        if (!empty($bean->event_id)) {
            $this->recalculateEventRemaining($db, (string) $bean->event_id);
        }
    }

    private function recalculateEventRemaining($db, string $rawEventId): void
    {
        $eventId = $db->quote($rawEventId);
        if (!$db->tableExists('fp_events_cstm')) {
            return;
        }

        $capRes = $db->query("
            SELECT COALESCE(capacity_c, 0) AS cap
            FROM fp_events_cstm
            WHERE id_c = '{$eventId}'
            LIMIT 1
        ");
        $capRow = $capRes ? $db->fetchByAssoc($capRes) : null;
        if (!$capRow) {
            return;
        }

        $capacity = (int) $capRow['cap'];
        $bookedRes = $db->query("
            SELECT COALESCE(SUM(quantity), 0) AS booked
            FROM ev_registrations
            WHERE event_id = '{$eventId}'
              AND registration_status NOT IN ('Cancelled', 'Failed')
              AND deleted = 0
        ");
        $bookedRow = $bookedRes ? $db->fetchByAssoc($bookedRes) : array('booked' => 0);
        $remaining = max(0, $capacity - (int) $bookedRow['booked']);

        $db->query("
            UPDATE fp_events_cstm
            SET seats_remaining_c = {$remaining}
            WHERE id_c = '{$eventId}'
        ");
    }
}