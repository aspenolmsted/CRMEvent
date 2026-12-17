<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Copies package subscriptions from one package into another, reusing the seats
 * held at a single "seating source" event, and releases the copies that are never renewed.
 */
class CRMEventPackageRollover
{
    private const CANCELLED = array('Cancelled', 'Failed', 'Returned', 'Exchanged');

    public static function seatKey(string $name, string $section): string
    {
        return mb_strtolower(trim($section) . '|' . trim($name), 'UTF-8');
    }

    /**
     * Maps the seats held at the seating source event onto another event's seats.
     *
     * @param string[] $sourceKeys seat keys held at the seating source event
     * @param array[] $targetSeats event seats keyed by seat key (id, seat_status, seat_type, name)
     * @return array{seats: array[], missing: string[]}
     */
    public static function mapSeats(array $sourceKeys, array $targetSeats): array
    {
        $seats = array();
        $missing = array();
        foreach ($sourceKeys as $key) {
            $seat = $targetSeats[$key] ?? null;
            if ($seat === null) {
                $missing[] = $key;
            } elseif (($seat['seat_status'] ?? '') !== 'Available') {
                $missing[] = (string) ($seat['name'] ?? $key);
            } else {
                $seats[] = $seat;
            }
        }
        return array('seats' => $seats, 'missing' => $missing);
    }

    private static function cleanId($value): string
    {
        return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $value);
    }

    private static function packageBean(string $id, string $access)
    {
        $bean = BeanFactory::getBean('ev_Packages', $id);
        if (!$bean || empty($bean->id) || !$bean->ACLAccess($access)) {
            throw new RuntimeException('Package not found.');
        }
        return $bean;
    }

    /** Events of every other package, for choosing the seating source. */
    public static function sourceChoices(string $targetPackageId): array
    {
        $db = DBManagerFactory::getInstance();
        $tid = $db->quote($targetPackageId);
        $res = $db->query("
            SELECT p.id AS package_id, p.name AS package_name, e.id AS event_id, e.name AS event_name, e.date_start
            FROM ev_packages p
            JOIN ev_package_events pe ON pe.package_id = p.id AND pe.deleted = 0
            JOIN fp_events e ON e.id = pe.event_id AND e.deleted = 0
            WHERE p.deleted = 0 AND p.id <> '{$tid}'
            ORDER BY p.name ASC, e.date_start ASC
        ");
        $choices = array();
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $choices[] = $row;
        }
        return $choices;
    }

    private static function packageEvents(string $packageId): array
    {
        $db = DBManagerFactory::getInstance();
        $pid = $db->quote($packageId);
        $res = $db->query("SELECT event_id, required FROM ev_package_events WHERE package_id = '{$pid}' AND deleted = 0");
        $events = array();
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $events[(string) $row['event_id']] = !empty($row['required']);
        }
        return $events;
    }

    private static function eventSeats(string $eventId): array
    {
        $db = DBManagerFactory::getInstance();
        $eid = $db->quote($eventId);
        $res = $db->query("
            SELECT es.id, es.name, es.section_name, es.seat_status,
                   COALESCE(NULLIF(vs.seat_type, ''), 'Standard') AS seat_type
            FROM ev_event_seats es
            LEFT JOIN ev_venue_seats vs ON es.venue_seat_id = vs.id AND vs.deleted = 0
            WHERE es.event_id = '{$eid}' AND es.deleted = 0
        ");
        $seats = array();
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $seats[self::seatKey((string) $row['name'], (string) $row['section_name'])] = $row;
        }
        return $seats;
    }

    /** Cheapest active package ticket type per seat type for an event. */
    private static function ticketTypes(string $eventId): array
    {
        require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
        $db = DBManagerFactory::getInstance();
        $eid = $db->quote($eventId);
        $res = $db->query("
            SELECT tt.id, tt.price, tt.seat_type, tt.seat_type_prices FROM ev_ticket_types tt
            INNER JOIN ev_event_ticket_types ett ON ett.ticket_type_id = tt.id AND ett.deleted = 0
            WHERE ett.event_id = '{$eid}' AND tt.status = 'Active' AND tt.deleted = 0 AND tt.available_package = 1
            ORDER BY tt.price ASC
        ");
        $types = array();
        while ($res && ($row = $db->fetchByAssoc($res))) {
            foreach (CRMEventTicketTypePricing::prices($row) as $seatType => $price) {
                if (!isset($types[$seatType]) || $price < $types[$seatType]['price']) {
                    $types[$seatType] = array('id' => (string) $row['id'], 'price' => round($price, 2));
                }
            }
        }
        return $types;
    }

    private static function sourceSeatKeys(array $registration): array
    {
        $db = DBManagerFactory::getInstance();
        $ids = json_decode(html_entity_decode((string) $registration['selected_seat_ids'], ENT_QUOTES, 'UTF-8'), true);
        $keys = array();
        foreach (is_array($ids) ? $ids : array() as $id) {
            $sid = $db->quote(self::cleanId($id));
            $res = $db->query("SELECT name, section_name FROM ev_event_seats WHERE id = '{$sid}' AND deleted = 0");
            if ($res && ($seat = $db->fetchByAssoc($res))) {
                $keys[] = self::seatKey((string) $seat['name'], (string) $seat['section_name']);
            }
        }
        return $keys;
    }

    private static function sourcePrograms(string $subscriptionId): array
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote($subscriptionId);
        $result = $db->query("
            SELECT DISTINCT event_id FROM ev_registrations
            WHERE package_subscription_id = '{$id}' AND deleted = 0
              AND registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged')
        ");
        if (!$result) {
            throw new RuntimeException('Unable to load source subscription events.');
        }
        $programs = array();
        while ($row = $db->fetchByAssoc($result)) {
            $event = BeanFactory::getBean('FP_events', (string) $row['event_id']);
            if (!$event || empty($event->id) || !empty($event->deleted) || !$event->ACLAccess('view')) {
                throw new RuntimeException('A source subscription event is unavailable.');
            }
            $programId = trim((string) ($event->program_id_c ?? ''));
            if ($programId !== '') {
                $programs[$programId] = true;
            }
        }
        return $programs;
    }

    /**
     * Rolls every confirmed subscription of the source package into the target package.
     *
     * @return array{created: int, skipped: string[], failed: string[]}
     */
    public static function rollover(string $targetPackageId, string $sourcePackageId, string $seatEventId): array
    {
        $targetPackageId = self::cleanId($targetPackageId);
        $sourcePackageId = self::cleanId($sourcePackageId);
        $seatEventId = self::cleanId($seatEventId);
        if ($targetPackageId === '' || $targetPackageId === $sourcePackageId) {
            throw new RuntimeException('Choose a different package to roll over from.');
        }
        $target = self::packageBean($targetPackageId, 'edit');
        self::packageBean($sourcePackageId, 'view');
        $sourceEvents = self::packageEvents($sourcePackageId);
        if (!isset($sourceEvents[$seatEventId])) {
            throw new RuntimeException('The seating source event must belong to the package being rolled over.');
        }
        $targetEvents = self::packageEvents($targetPackageId);
        if (empty($targetEvents)) {
            throw new RuntimeException('This package has no events.');
        }
        foreach ($targetEvents as $eventId => $required) {
            $event = BeanFactory::getBean('FP_events', $eventId);
            if (!$event || empty($event->id) || !$event->ACLAccess('view')) {
                unset($targetEvents[$eventId]);
            }
        }

        $db = DBManagerFactory::getInstance();
        $sid = $db->quote($sourcePackageId);
        $tid = $db->quote($targetPackageId);
        $eid = $db->quote($seatEventId);
        $report = array('created' => 0, 'skipped' => array(), 'failed' => array());
        $subs = $db->query("
            SELECT s.id, s.name, s.contact_id, s.assigned_user_id, s.payment_method
            FROM ev_package_subscriptions s
            WHERE s.package_id = '{$sid}' AND s.deleted = 0 AND s.subscription_status = 'Confirmed'
              AND NOT EXISTS (
                SELECT 1 FROM ev_package_subscriptions t
                WHERE t.package_id = '{$tid}' AND t.deleted = 0 AND t.subscription_status <> 'Cancelled'
                  AND t.rolled_over_from_id = s.id
              )
            ORDER BY s.name ASC
        ");
        $rows = array();
        while ($subs && ($row = $db->fetchByAssoc($subs))) {
            $rows[] = $row;
        }

        foreach ($rows as $row) {
            $label = (string) $row['name'];
            try {
                $source = BeanFactory::getBean('ev_PackageSubscriptions', (string) $row['id']);
                if (!$source || empty($source->id) || !$source->ACLAccess('view')) {
                    throw new RuntimeException('not accessible');
                }
                $regId = $db->quote((string) $row['id']);
                $regRes = $db->query("
                    SELECT quantity, selected_seat_ids FROM ev_registrations
                    WHERE package_subscription_id = '{$regId}' AND event_id = '{$eid}' AND deleted = 0
                      AND registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged')
                    LIMIT 1
                ");
                $seatReg = $regRes ? $db->fetchByAssoc($regRes) : null;
                if (!$seatReg) {
                    $report['skipped'][] = $label . ': no active registration for the seating source event.';
                    continue;
                }
                $created = self::rollSubscription($source, $row, $seatReg, $target, $targetEvents);
                if ($created === '') {
                    $report['skipped'][] = $label . ': no seats to carry over.';
                } else {
                    $report['created']++;
                }
            } catch (Throwable $e) {
                $report['failed'][] = $label . ': ' . $e->getMessage();
            }
        }
        return $report;
    }

    private static function rollSubscription($source, array $row, array $seatReg, $target, array $targetEvents): string
    {
        $db = DBManagerFactory::getInstance();
        $sourceKeys = self::sourceSeatKeys($seatReg);
        $count = count($sourceKeys) ?: (int) $seatReg['quantity'];
        if ($count < 1) {
            return '';
        }

        // Optional events are carried over only when the subscriber attended that program before.
        $programs = self::sourcePrograms((string) $source->id);

        $plans = array();
        foreach ($targetEvents as $eventId => $required) {
            $event = BeanFactory::getBean('FP_events', $eventId);
            $programId = (string) ($event->program_id_c ?? '');
            if (!$required && ($programId === '' || !isset($programs[$programId]))) {
                continue;
            }
            $seats = self::eventSeats($eventId);
            $types = self::ticketTypes($eventId);
            $lines = array();
            $total = 0.0;
            if (empty($seats) || trim((string) ($event->venue_id_c ?? '')) === '') {
                require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
                if (CRMEventTimeslots::isEnabled($event)) {
                    throw new RuntimeException($event->name . ' uses timeslots and cannot be rolled over automatically.');
                }
                $capacity = (int) ($event->capacity_c ?? 0);
                if ($capacity > 0 && $count > (int) ($event->seats_remaining_c ?? 0)) {
                    throw new RuntimeException('Not enough general admission tickets remain for ' . $event->name . '.');
                }
                if (!isset($types['Standard'])) {
                    throw new RuntimeException('No package ticket type for ' . $event->name . '.');
                }
                for ($i = 1; $i <= $count; $i++) {
                    $lines['GA-' . $i] = array('type' => $types['Standard']['id'], 'price' => $types['Standard']['price'], 'label' => 'GA');
                    $total += $types['Standard']['price'];
                }
                $general = true;
            } else {
                $mapped = self::mapSeats($sourceKeys, $seats);
                if ($mapped['missing']) {
                    throw new RuntimeException('Seats unavailable for ' . $event->name . ': ' . implode(', ', $mapped['missing']));
                }
                foreach ($mapped['seats'] as $seat) {
                    $type = $types[$seat['seat_type']] ?? null;
                    if (!$type) {
                        throw new RuntimeException('No package ticket type for ' . $seat['seat_type'] . ' seats at ' . $event->name . '.');
                    }
                    $lines[(string) $seat['id']] = array('type' => $type['id'], 'price' => $type['price'], 'label' => (string) $seat['name']);
                    $total += $type['price'];
                }
                $general = false;
            }
            $plans[$eventId] = array('event' => $event, 'lines' => $lines, 'total' => round($total, 2), 'general' => $general);
        }
        if (empty($plans)) {
            throw new RuntimeException('the package has no events to roll into');
        }

        $contactRes = $db->query("SELECT first_name, last_name FROM contacts WHERE id = '" . $db->quote((string) $row['contact_id']) . "' AND deleted = 0");
        $contact = $contactRes ? $db->fetchByAssoc($contactRes) : null;
        $contactName = trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''));
        $subtotal = round(array_sum(array_column($plans, 'total')), 2);

        $subscription = BeanFactory::newBean('ev_PackageSubscriptions');
        $subscription->name = $target->name . ' - ' . $contactName;
        $subscription->package_id = $target->id;
        $subscription->contact_id = $row['contact_id'];
        $subscription->assigned_user_id = $row['assigned_user_id'];
        $subscription->subscription_status = 'Pending';
        $subscription->quantity = $count;
        $subscription->checkout_fee = 0;
        $subscription->checkout_total = $subtotal;
        $subscription->amount_paid = 0;
        $subscription->payment_method = $row['payment_method'] ?: 'Credit Card';
        $subscription->payment_gateway = 'Rollover';
        $subscription->selected_event_ids = json_encode(array_keys($plans));
        $subscription->rolled_over_from_id = $source->id;
        $saved = array();
        try {
            if (!$subscription->save()) {
                throw new RuntimeException('Unable to save the package subscription.');
            }
            foreach ($plans as $eventId => $plan) {
                $labels = array();
                $typeMap = array();
                $priceMap = array();
                $usedTypes = array();
                foreach ($plan['lines'] as $seatId => $line) {
                    $labels[] = $line['label'];
                    $typeMap[$seatId] = $line['type'];
                    $priceMap[$seatId] = $line['price'];
                    $usedTypes[$line['type']] = true;
                }
                $summary = $plan['general'] ? 'General Admission x ' . $count : implode(', ', $labels);
                $registration = BeanFactory::newBean('ev_Registrations');
                $registration->name = $plan['event']->name . ' - ' . $contactName . ' (' . $summary . ')';
                $registration->event_id = $eventId;
                $registration->contact_id = $row['contact_id'];
                $registration->assigned_user_id = $row['assigned_user_id'];
                $registration->package_subscription_id = $subscription->id;
                $registration->ticket_type_id = count($usedTypes) === 1 ? (string) key($usedTypes) : '';
                $registration->quantity = $count;
                $registration->amount_paid = 0;
                $registration->payment_method = $subscription->payment_method;
                $registration->registration_status = 'Pending';
                $registration->badge_name = $contactName;
                $registration->selected_seat_ids = json_encode($plan['general'] ? array() : array_keys($plan['lines']));
                $registration->selected_ticket_type_map = json_encode($typeMap);
                $registration->selected_ticket_price_map = json_encode($priceMap);
                $registration->assigned_seats_summary = $summary;
                $registration->payment_gateway = 'Rollover';
                if (!$registration->save()) {
                    throw new RuntimeException('Unable to save an event registration.');
                }
                $saved[] = $registration;
            }
        } catch (Throwable $e) {
            foreach ($saved as $registration) {
                $registration->registration_status = 'Cancelled';
                $registration->selected_seat_ids = '[]';
                $registration->save();
            }
            if (!empty($subscription->id)) {
                $subscription->subscription_status = 'Cancelled';
                $subscription->save();
            }
            throw $e;
        }
        return (string) $subscription->id;
    }

    /**
     * Cancels rolled-over subscriptions of a package that are still unpaid and frees their seats.
     *
     * @return array{released: int, failed: string[]}
     */
    public static function releaseUnrenewed(string $packageId): array
    {
        $packageId = self::cleanId($packageId);
        self::packageBean($packageId, 'edit');
        $db = DBManagerFactory::getInstance();
        $pid = $db->quote($packageId);
        $res = $db->query("
            SELECT id, name FROM ev_package_subscriptions
            WHERE package_id = '{$pid}' AND deleted = 0 AND subscription_status = 'Pending'
              AND rolled_over_from_id IS NOT NULL AND rolled_over_from_id <> ''
        ");
        $rows = array();
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $rows[] = $row;
        }

        $report = array('released' => 0, 'failed' => array());
        foreach ($rows as $row) {
            try {
                $subscription = BeanFactory::getBean('ev_PackageSubscriptions', (string) $row['id']);
                if (!$subscription || empty($subscription->id) || !$subscription->ACLAccess('edit')) {
                    throw new RuntimeException('not accessible');
                }
                $sid = $db->quote((string) $row['id']);
                $claim = $db->query("
                    UPDATE ev_package_subscriptions SET subscription_status = 'RenewalReleasing'
                    WHERE id = '{$sid}' AND deleted = 0 AND subscription_status = 'Pending'
                      AND rolled_over_from_id IS NOT NULL AND rolled_over_from_id <> ''
                ", true);
                if ($db->getAffectedRowCount($claim) !== 1) {
                    throw new RuntimeException('renewal is no longer available for release');
                }
                $regRes = $db->query("
                    SELECT id FROM ev_registrations
                    WHERE package_subscription_id = '{$sid}' AND deleted = 0
                      AND registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged')
                ");
                $registrations = array();
                while ($regRes && ($reg = $db->fetchByAssoc($regRes))) {
                    $registration = BeanFactory::getBean('ev_Registrations', (string) $reg['id']);
                    if (!$registration || empty($registration->id) || !$registration->ACLAccess('edit')) {
                        throw new RuntimeException('a registration is not accessible');
                    }
                    $registrations[] = $registration;
                }
                foreach ($registrations as $registration) {
                    $registration->registration_status = 'Cancelled';
                    $registration->selected_seat_ids = '[]';
                    if (!$registration->save()) {
                        throw new RuntimeException('unable to cancel a registration');
                    }
                }
                $subscription->subscription_status = 'Cancelled';
                if (!$subscription->save()) {
                    throw new RuntimeException('unable to cancel the subscription');
                }
                $report['released']++;
            } catch (Throwable $e) {
                $report['failed'][] = (string) $row['name'] . ': ' . $e->getMessage();
            }
        }
        return $report;
    }
}
