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
        try {
            require_once 'modules/ev_PackageSubscriptions/CRMEventLicense.php';
            if (!CRMEventLicense::isValid()) {
                if (!empty($GLOBALS['log'])) {
                    $GLOBALS['log']->warn('CRMEvent license is not currently valid.');
                }
            }
        } catch (Throwable $e) {
            if (!empty($GLOBALS['log'])) {
                $GLOBALS['log']->error('Unable to check CRMEvent license status.');
            }
        }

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

        if (!empty($bean->event_id)) {
            // Recalculate event capacity and link the Contact subpanel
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