<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationsHooks
{
    public function afterRetrieveRegistration(&$bean, $event, $arguments)
    {
        require_once('modules/ev_Registrations/ev_RegistrationTicketRenderer.php');
        ev_RegistrationTicketRenderer::populateRegistration($bean);
    }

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
        $isCancelled = in_array($status, array('Cancelled', 'Failed', 'Returned', 'Exchanged'), true);
        $isConfirmed = in_array($status, array('Confirmed', 'Paid', 'Checked In', 'Checked_In'), true);

        // 1. Update EventSeat statuses based on registration_status
        $rawSeatIds = html_entity_decode((string) ($bean->selected_seat_ids ?? '[]'), ENT_QUOTES, 'UTF-8');
        $seatIds = json_decode($rawSeatIds, true);
        if (!is_array($seatIds)) {
            $seatIds = array();
        }
        $rawTicketTypeMap = html_entity_decode((string) ($bean->selected_ticket_type_map ?? '{}'), ENT_QUOTES, 'UTF-8');
        $ticketTypeMap = json_decode($rawTicketTypeMap, true);
        if (!is_array($ticketTypeMap)) {
            $ticketTypeMap = array();
        }

        $regId = $db->quote((string) $bean->id);
        $eventId = $db->quote((string) ($bean->event_id ?? ''));

        // Release any seats previously tied to this registration that are no longer selected or if cancelled
        $db->query("
            UPDATE ev_event_seats
            SET seat_status = 'Available',
                registration_id = '',
                ticket_type_id = ''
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
                    $ticketTypeId = preg_replace(
                        '/[^a-zA-Z0-9\-]/',
                        '',
                        (string) ($ticketTypeMap[$cleanSid] ?? ($bean->ticket_type_id ?? ''))
                    );
                    $escapedTicketTypeId = $db->quote($ticketTypeId);
                    $db->query("
                        UPDATE ev_event_seats
                        SET seat_status = '{$escapedStatus}',
                            registration_id = '{$regId}',
                            ticket_type_id = '{$escapedTicketTypeId}'
                        WHERE id = '{$escapedSid}'
                          AND deleted = 0
                    ");
                }
            }
        }

        // 2. Recalculate ticket quantities from the ticket type assigned to each event seat
        if (!empty($bean->event_id)) {
            $this->recalculateTicketTypeQuantities($db, (string) $bean->event_id);

            // 3. Recalculate event capacity and link the Contact subpanel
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
                registration_id = '',
                ticket_type_id = ''
            WHERE registration_id = '{$regId}'
              AND deleted = 0
        ");

        if (!empty($bean->event_id)) {
            $this->recalculateTicketTypeQuantities($db, (string) $bean->event_id);
            $this->recalculateEventRemaining($db, (string) $bean->event_id);
        }
    }

    private function recalculateTicketTypeQuantities($db, string $rawEventId): void
    {
        $eventId = $db->quote($rawEventId);
        $soldRes = $db->query("
            SELECT
                tt.id,
                COUNT(
                    CASE
                        WHEN es.registration_id <> ''
                         AND r.id IS NOT NULL
                         AND r.registration_status NOT IN ('Cancelled', 'Failed', 'Returned', 'Exchanged')
                         AND COALESCE(NULLIF(es.ticket_type_id, ''), r.ticket_type_id) = tt.id
                        THEN es.id
                    END
                )
                + COALESCE((
                    SELECT SUM(r2.quantity)
                    FROM ev_registrations r2
                    WHERE r2.event_id = tt.event_id
                      AND r2.ticket_type_id = tt.id
                      AND r2.registration_status NOT IN ('Cancelled', 'Failed', 'Returned', 'Exchanged')
                      AND r2.deleted = 0
                      AND (
                          r2.selected_seat_ids IS NULL
                          OR TRIM(r2.selected_seat_ids) = ''
                          OR TRIM(r2.selected_seat_ids) = '[]'
                      )
                ), 0) AS total_sold
            FROM ev_ticket_types tt
            LEFT JOIN ev_event_seats es
                ON es.event_id = tt.event_id
               AND es.deleted = 0
            LEFT JOIN ev_registrations r
                ON r.id = es.registration_id
               AND r.deleted = 0
            WHERE tt.event_id = '{$eventId}'
              AND tt.deleted = 0
            GROUP BY tt.id
        ");

        while ($soldRes && ($soldRow = $db->fetchByAssoc($soldRes))) {
            $ticketTypeId = $db->quote((string) $soldRow['id']);
            $totalSold = (int) $soldRow['total_sold'];
            $db->query("
                UPDATE ev_ticket_types
                SET quantity_sold = {$totalSold}
                WHERE id = '{$ticketTypeId}'
                  AND deleted = 0
            ");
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
              AND registration_status NOT IN ('Cancelled', 'Failed', 'Returned', 'Exchanged')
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