<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/SugarView.php');
require_once 'modules/ev_PackageSubscriptions/CRMEventStaffTimeslots.php';

class ev_PackageSubscriptionsViewEnroll extends SugarView
{
    private $error = '';

    public function preDisplay()
    {
        foreach (array('ev_PackageSubscriptions' => 'edit', 'ev_Registrations' => 'edit',
            'FP_events' => 'view', 'ev_Packages' => 'view', 'ev_TicketTypes' => 'view', 'Contacts' => 'view') as $module => $action) {
            if (!ACLController::checkAccess($module, $action, true)) {
                ACLController::displayNoAccess();
                sugar_die('');
            }
        }
        parent::preDisplay();

        try {
            require_once 'modules/ev_PackageSubscriptions/CRMEventLicense.php';
            if (!CRMEventLicense::isValid()) {
                global $current_user;
                if (function_exists('is_admin') && is_admin($current_user)
                    && class_exists('SugarApplication') && method_exists('SugarApplication', 'appendErrorMessage')) {
                    SugarApplication::appendErrorMessage('CRMEvent license is not currently active. Features remain enabled.');
                }
                if (!empty($GLOBALS['log'])) {
                    $GLOBALS['log']->warn('CRMEvent license is not currently valid.');
                }
            }
        } catch (Throwable $e) {
            if (!empty($GLOBALS['log'])) {
                $GLOBALS['log']->error('Unable to check CRMEvent license status.');
            }
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['do'] ?? '') === 'enroll') {
            try {
                $token = $_POST['enroll_token'] ?? '';
                if (!is_string($token) || empty($_SESSION['crmevent_enroll_token'])
                    || !hash_equals($_SESSION['crmevent_enroll_token'], $token)) {
                    throw new RuntimeException('The form has expired. Reload the page and try again.');
                }
                unset($_SESSION['crmevent_enroll_token']);
                $subscriptionId = $this->processEnrollment();
                SugarApplication::redirect('index.php?module=ev_PackageSubscriptions&action=DetailView&record=' . urlencode($subscriptionId));
            } catch (Throwable $e) {
                $this->error = $e->getMessage();
            }
        }
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private function cleanId($value): string
    {
        return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $value);
    }

    private function loadPackage(string $packageId, bool $newSale = true): array
    {
        require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
        require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
        $db = DBManagerFactory::getInstance();
        $pid = $db->quote($packageId);
        $pkgRes = $db->query("SELECT id, name, minimum_programs, exclude_fees, prorate_after_start FROM ev_packages WHERE id = '{$pid}' AND deleted = 0");
        $package = $pkgRes ? $db->fetchByAssoc($pkgRes) : null;
        if (!$package) {
            throw new RuntimeException('Package not found.');
        }
        $packageBean = BeanFactory::getBean('ev_Packages', $packageId);
        if (!$packageBean || empty($packageBean->id) || !$packageBean->ACLAccess('view')) {
            throw new RuntimeException('Package not found.');
        }

        $events = array();
        $prorated = false;
        $res = $db->query("SELECT event_id, required FROM ev_package_events WHERE package_id = '{$pid}' AND deleted = 0");
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $eventId = (string) $row['event_id'];
            $eventBean = BeanFactory::getBean('FP_events', $eventId);
            if (!$eventBean || empty($eventBean->id) || !$eventBean->ACLAccess('view')) {
                continue;
            }
            if ($newSale && !empty($package['prorate_after_start'])) {
                $start = (string) ($eventBean->fetched_row['date_start'] ?? '');
                $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $start, new DateTimeZone('UTC'));
                if (!$date || $date->format('Y-m-d H:i:s') !== $start) {
                    throw new RuntimeException('An event in this package has an invalid start date.');
                }
                if ($date->getTimestamp() <= time()) {
                    $prorated = true;
                    continue;
                }
            }
            $eid = $db->quote($eventId);

            $seats = array();
            $seatRes = $db->query("
                SELECT es.id, es.name, es.section_name, es.seat_status, es.registration_id,
                       COALESCE(NULLIF(vs.seat_type, ''), 'Standard') AS seat_type
                FROM ev_event_seats es
                LEFT JOIN ev_venue_seats vs ON es.venue_seat_id = vs.id AND vs.deleted = 0
                WHERE es.event_id = '{$eid}' AND es.deleted = 0
            ");
            while ($seatRes && ($seat = $db->fetchByAssoc($seatRes))) {
                $seats[(string) $seat['id']] = $seat;
            }
            uasort($seats, static function (array $a, array $b): int {
                return strnatcmp((string) $a['name'], (string) $b['name']);
            });

            $types = array();
            $typeRes = $db->query("
                SELECT tt.id, tt.name, tt.price, tt.seat_type
                FROM ev_ticket_types tt
                INNER JOIN ev_event_ticket_types ett ON ett.ticket_type_id = tt.id AND ett.deleted = 0
                WHERE ett.event_id = '{$eid}' AND tt.status = 'Active' AND tt.deleted = 0 AND tt.available_package = 1
                ORDER BY tt.price ASC
            ");
            while ($typeRes && ($type = $db->fetchByAssoc($typeRes))) {
                $typeBean = BeanFactory::getBean('ev_TicketTypes', (string) $type['id']);
                if (!$typeBean || empty($typeBean->id) || !$typeBean->ACLAccess('view')) {
                    continue;
                }
                $type['seat_type'] = trim((string) $type['seat_type']) ?: 'Standard';
                $type['seat_type_prices'] = CRMEventTicketTypePricing::prices(array(
                    'seat_type' => $type['seat_type'],
                    'price' => $type['price'],
                    'seat_type_prices' => $typeBean->seat_type_prices ?? '',
                ));
                $types[(string) $type['id']] = $type;
            }

            $isGa = trim((string) ($eventBean->venue_id_c ?? '')) === '' || empty($seats);
            $timed = empty($seats) && CRMEventTimeslots::isEnabled($eventBean);
            $events[$eventId] = array(
                'id' => $eventId,
                'name' => (string) $eventBean->name,
                'date_start' => (string) $eventBean->date_start,
                'program_id' => (string) ($eventBean->program_id_c ?? ''),
                'program_name' => (string) ($eventBean->program_name_c ?? ''),
                'required' => !empty($row['required']),
                'general_admission' => $isGa,
                'timed' => $timed,
                'timeslots' => $timed ? CRMEventTimeslots::slots($eventBean) : array(),
                'capacity' => (int) ($eventBean->capacity_c ?? 0),
                'remaining' => (int) ($eventBean->seats_remaining_c ?? 0),
                'seats' => $seats,
                'types' => $types,
            );
        }
        if (empty($events)) {
            throw new RuntimeException($prorated ? 'This package has no upcoming events.' : 'This package has no events.');
        }

        $minimumPrograms = max(0, (int) ($package['minimum_programs'] ?? 0));
        $programRule = $minimumPrograms > 0;
        if ($newSale && !empty($package['prorate_after_start'])) {
            $programs = array();
            foreach ($events as $event) {
                if ($event['program_id'] !== '') {
                    $programs[$event['program_id']] = true;
                }
            }
            $minimumPrograms = min($minimumPrograms, count($programs));
        }
        return array(
            'id' => (string) $package['id'],
            'name' => (string) $package['name'],
            'minimum_programs' => $minimumPrograms,
            'program_rule' => $programRule,
            'prorated' => $prorated,
            'exclude_fees' => !empty($package['exclude_fees']),
            'events' => $events,
        );
    }

    private function resolveContact(): array
    {
        $contactId = $this->cleanId($_POST['contact_id'] ?? '');
        if ($contactId === '') {
            throw new RuntimeException('Select a Contact for the subscriber.');
        }
        $contact = BeanFactory::getBean('Contacts', $contactId);
        if (!$contact || empty($contact->id) || !$contact->ACLAccess('view')) {
            throw new RuntimeException('The selected Contact could not be found.');
        }
        return array(
            'id' => (string) $contact->id,
            'first' => (string) ($contact->first_name ?? ''),
            'last' => (string) ($contact->last_name ?? ''),
            'email' => (string) ($contact->email1 ?? ''),
        );
    }

    private function processEnrollment(): string
    {
        require_once 'modules/ev_PackageSubscriptions/CRMEventReturnLock.php';
        $id = $this->cleanId($_POST['record'] ?? '');
        $lock = CRMEventReturnLock::acquire($id);
        try {
            return $this->processEnrollmentLocked();
        } finally {
            CRMEventReturnLock::release($lock);
        }
    }

    private function processEnrollmentLocked(): string
    {
        global $app_list_strings;

        $subscriptionId = $this->cleanId($_POST['record'] ?? '');
        $subscription = $subscriptionId !== '' ? BeanFactory::getBean('ev_PackageSubscriptions', $subscriptionId) : null;
        if ($subscriptionId !== '' && (!$subscription || empty($subscription->id) || !$subscription->ACLAccess('edit'))) {
            throw new RuntimeException('The Package Subscription could not be found.');
        }
        $isEdit = $subscription !== null;
        if ($isEdit && trim((string) ($subscription->return_history ?? '')) !== ''
            && trim((string) $subscription->return_history) !== '[]') {
            throw new RuntimeException('A subscription with returns cannot be changed through enrollment. Reconcile any further changes manually.');
        }
        $package = $this->loadPackage($this->cleanId($_POST['package_id'] ?? ''), !$isEdit);
        foreach (array('inc', 'seats', 'ga', 'ga_qty', 'seat_tt') as $field) {
            foreach ((array) ($_POST[$field] ?? array()) as $eventId => $value) {
                if (!empty($value) && !isset($package['events'][$eventId])) {
                    throw new RuntimeException('A selected event is no longer available. Reload the package and try again.');
                }
            }
        }
        $originalSubscription = $isEdit ? clone $subscription : null;
        $status = ($_POST['status'] ?? '') === 'Pending' ? 'Pending' : 'Confirmed';
        $transactionId = trim((string) ($_POST['transaction_id'] ?? ''));
        $paymentMethod = (string) ($_POST['payment_method'] ?? '');
        if (!isset($app_list_strings['ev_payment_method_list'][$paymentMethod])) {
            throw new RuntimeException('Choose a valid payment method.');
        }
        $existingRegistrations = array();
        $existingRegistrationQuantities = array();
        $existingTimeslots = array();
        $existingRegistrationStatuses = array();
        $existingRegistrationBeans = array();
        if ($isEdit) {
            $db = DBManagerFactory::getInstance();
            $sid = $db->quote($subscription->id);
            $res = $db->query("
                SELECT id, event_id, quantity, timeslot_start, registration_status
                FROM ev_registrations
                WHERE package_subscription_id = '{$sid}' AND deleted = 0
            ");
            while ($res && ($row = $db->fetchByAssoc($res))) {
                $existing = BeanFactory::getBean('ev_Registrations', (string) $row['id']);
                if (!$existing || empty($existing->id) || !$existing->ACLAccess('edit')) {
                    throw new RuntimeException('An event registration is not accessible.');
                }
                $existingRegistrations[(string) $row['event_id']] = (string) $row['id'];
                $existingRegistrationBeans[(string) $row['event_id']] = $existing;
                $existingRegistrationQuantities[(string) $row['event_id']] = (int) ($row['quantity'] ?? 0);
                $existingTimeslots[(string) $row['event_id']] = (string) ($row['timeslot_start'] ?? '');
                $existingRegistrationStatuses[(string) $row['event_id']] = (string) ($row['registration_status'] ?? '');
            }
        }

        $plans = array();
        $seatCount = null;
        foreach ($package['events'] as $eventId => $event) {
            $included = $event['required'] || !empty($_POST['inc'][$eventId]);
            if (!$included) {
                continue;
            }
            $typeChoices = is_array($_POST['tt'][$eventId] ?? null) ? $_POST['tt'][$eventId] : array();
            $lines = array();
            $total = 0.0;
            $timeslot = '';
            $preserveTimeslot = false;
            if ($event['general_admission']) {
                $gaQuantities = $_POST['ga_qty'][$eventId] ?? null;
                if ($gaQuantities !== null && !is_array($gaQuantities)) {
                    throw new RuntimeException('Invalid general admission ticket quantities.');
                }
                if ($gaQuantities === null) {
                    $gaQuantities = array($this->cleanId($typeChoices['Standard'] ?? '') => $_POST['ga'][$eventId] ?? 0);
                }
                $qty = 0;
                $quantities = array();
                foreach ($gaQuantities as $typeId => $rawQuantity) {
                    $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
                    if ($quantity === false || $quantity < 0 || $quantity > 10000) {
                        throw new RuntimeException('Enter a valid general admission ticket quantity.');
                    }
                    if ($quantity > 0) {
                        $typeId = $this->cleanId($typeId);
                        if (!isset($event['types'][$typeId]['seat_type_prices']['Standard'])) {
                            throw new RuntimeException('Choose a package ticket type for ' . $event['name'] . '.');
                        }
                        $quantities[$typeId] = ($quantities[$typeId] ?? 0) + $quantity;
                        $qty += $quantity;
                    }
                }
                if ($qty > 10000) {
                    throw new RuntimeException('Enter no more than 10000 general admission tickets.');
                }
                $previous = $existingRegistrationBeans[$eventId] ?? null;
                $previousMap = $previous ? json_decode(html_entity_decode((string) ($previous->selected_ticket_type_map ?? '{}'), ENT_QUOTES, 'UTF-8'), true) : array();
                if (!is_array($previousMap)) {
                    throw new RuntimeException('Invalid existing general admission ticket selections.');
                }
                if (!$previousMap && $previous && !empty($previous->ticket_type_id)) {
                    for ($i = 1; $i <= (int) ($existingRegistrationQuantities[$eventId] ?? 0); $i++) {
                        $previousMap['GA-' . $i] = (string) $previous->ticket_type_id;
                    }
                }
                $nextGaId = 0;
                foreach ($previousMap as $gaId => $typeId) {
                    if (!preg_match('/^GA-([1-9][0-9]*)$/', (string) $gaId, $match)) {
                        throw new RuntimeException('Invalid existing general admission ticket identifier.');
                    }
                    $nextGaId = max($nextGaId, (int) $match[1]);
                    if (($quantities[$typeId] ?? 0) > 0) {
                        $price = round((float) $event['types'][$typeId]['seat_type_prices']['Standard'], 2);
                        $lines[$gaId] = array('type' => $typeId, 'price' => $price, 'label' => 'GA');
                        $total += $price;
                        $quantities[$typeId]--;
                    }
                }
                foreach ($quantities as $typeId => $quantity) {
                    $price = round((float) $event['types'][$typeId]['seat_type_prices']['Standard'], 2);
                    for ($i = 0; $i < $quantity; $i++) {
                        $lines['GA-' . (++$nextGaId)] = array('type' => $typeId, 'price' => $price, 'label' => 'GA');
                        $total += $price;
                    }
                }
                $count = $qty;
                if ($qty > 0) {
                    $available = $event['remaining'] + (int) ($existingRegistrationQuantities[$eventId] ?? 0);
                    if (!$event['timed'] && $event['capacity'] > 0 && $qty > $available) {
                        throw new RuntimeException('Not enough general admission tickets remain for ' . $event['name'] . '.');
                    }
                    if ($event['timed']) {
                        $selectedSlot = (string) ($_POST['timeslot'][$eventId] ?? '');
                        $previousSlot = $existingTimeslots[$eventId] ?? '';
                        $legacyUnchanged = isset($existingRegistrations[$eventId])
                            && $selectedSlot === '' && $previousSlot === ''
                            && !in_array($existingRegistrationStatuses[$eventId], array('Cancelled', 'Failed', 'Returned', 'Exchanged'), true)
                            && $qty <= $existingRegistrationQuantities[$eventId];
                        $preserveTimeslot = $legacyUnchanged;
                        if (!$legacyUnchanged) {
                            $timeslot = CRMEventStaffTimeslots::selection($event['timeslots'], $selectedSlot, $previousSlot);
                        }
                    }
                }
            } else {
                $seatIds = array_values(array_unique(array_map(array($this, 'cleanId'), (array) ($_POST['seats'][$eventId] ?? array()))));
                $seatChoices = $_POST['seat_tt'][$eventId] ?? array();
                if (is_string($seatChoices)) {
                    // SuiteCRM entity-encodes request values, including quotes in this JSON.
                    $seatChoices = json_decode(html_entity_decode($seatChoices, ENT_QUOTES, 'UTF-8'), true);
                }
                if (!is_array($seatChoices)) {
                    throw new RuntimeException('Invalid package seat ticket selections.');
                }
                $count = count($seatIds);
                foreach ($seatIds as $seatId) {
                    if (!isset($event['seats'][$seatId])) {
                        throw new RuntimeException('A selected seat does not exist for ' . $event['name'] . '.');
                    }
                    $seat = $event['seats'][$seatId];
                    $ownedBySubscription = isset($existingRegistrations[$eventId])
                        && (string) ($seat['registration_id'] ?? '') === $existingRegistrations[$eventId];
                    if ($seat['seat_status'] !== 'Available' && !$ownedBySubscription) {
                        throw new RuntimeException('Seat ' . $seat['name'] . ' is no longer available for ' . $event['name'] . '.');
                    }
                    $typeId = $this->cleanId($seatChoices[$seatId] ?? ($typeChoices[$seat['seat_type']] ?? ''));
                    if (!isset($event['types'][$typeId]['seat_type_prices'][$seat['seat_type']])) {
                        throw new RuntimeException('Choose a package ticket type for ' . $seat['seat_type'] . ' seats at ' . $event['name'] . '.');
                    }
                    $price = round((float) $event['types'][$typeId]['seat_type_prices'][$seat['seat_type']], 2);
                    $lines[$seatId] = array('type' => $typeId, 'price' => $price, 'label' => (string) $seat['name']);
                    $total += $price;
                }
            }

            if ($count === 0) {
                if ($event['required']) {
                    throw new RuntimeException('Select seats for the required event ' . $event['name'] . '.');
                }
                continue;
            }
            if ($seatCount !== null && $count !== $seatCount) {
                throw new RuntimeException('Every selected event must have the same number of seats/tickets.');
            }
            $seatCount = $count;
            $plans[$eventId] = array('event' => $event, 'lines' => $lines, 'total' => round($total, 2),
                'timeslot' => $timeslot, 'preserve_timeslot' => $preserveTimeslot);
        }
        if (empty($plans)) {
            throw new RuntimeException('Select seats for at least one event.');
        }

        $minimumPrograms = (int) ($package['minimum_programs'] ?? 0);
        if ($package['program_rule']) {
            $selectedPrograms = array();
            foreach ($plans as $plan) {
                $event = $plan['event'];
                $programId = trim((string) ($event['program_id'] ?? ''));
                if ($programId === '') {
                    throw new RuntimeException('Every selected event must belong to a program.');
                }
                if (isset($selectedPrograms[$programId])) {
                    throw new RuntimeException(
                        'Choose only one event from each program. '
                        . ($event['program_name'] !== '' ? $event['program_name'] : 'A selected program')
                        . ' is included more than once.'
                    );
                }
                $selectedPrograms[$programId] = true;
            }
            if (count($selectedPrograms) < $minimumPrograms) {
                throw new RuntimeException(
                    'Choose events from at least ' . $minimumPrograms . ' distinct programs.'
                );
            }
        }

        $contact = $this->resolveContact();
        $first = $contact['first'];
        $last = $contact['last'];
        $contactId = $contact['id'];
        require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';
        $subtotal = array_sum(array_column($plans, 'total'));
        $fee = $isEdit
            ? (float) ($subscription->checkout_fee ?? 0)
            : CRMEventFees::amount(CRMEventFees::forPurchase(CRMEventFees::settings(), 'package', !empty($package['exclude_fees'])), $subtotal, $seatCount);
        $grandTotal = round($subtotal + $fee, 2);
        $subscription = $subscription ?: BeanFactory::newBean('ev_PackageSubscriptions');
        $subscription->name = $package['name'] . ' - ' . $first . ' ' . $last;
        $subscription->package_id = $package['id'];
        $subscription->contact_id = $contactId;
        $subscription->subscription_status = $status;
        $subscription->quantity = $seatCount;
        $subscription->checkout_fee = $fee;
        $subscription->checkout_total = $grandTotal;
        $subscription->amount_paid = $status === 'Confirmed' ? round($grandTotal, 2) : 0;
        $subscription->payment_method = $paymentMethod;
        $subscription->transaction_id = $transactionId;
        $subscription->payment_gateway = 'Staff';
        $subscription->selected_event_ids = json_encode(array_keys($plans));
        $registrations = array();
        $originalRegistrations = array();
        $savedEventIds = array();
        try {
            if (!$subscription->save()) {
                throw new RuntimeException('Unable to save the package subscription.');
            }
            foreach ($plans as $eventId => $plan) {
                $event = $plan['event'];
                $isGa = $event['general_admission'];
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
                $summary = $isGa ? 'General Admission x ' . $seatCount : implode(', ', $labels);

                $registration = isset($existingRegistrations[$eventId])
                    ? BeanFactory::getBean('ev_Registrations', $existingRegistrations[$eventId])
                    : BeanFactory::newBean('ev_Registrations');
                if (!$registration || (isset($existingRegistrations[$eventId]) && !$registration->ACLAccess('edit'))) {
                    throw new RuntimeException('An event registration is not accessible.');
                }
                if (isset($existingRegistrations[$eventId])) {
                    $originalRegistrations[(string) $registration->id] = clone $registration;
                }
                $registration->name = $event['name'] . ' - ' . $first . ' ' . $last . ' (' . $summary . ')';
                $registration->event_id = $eventId;
                if ($event['timed'] && !$plan['preserve_timeslot']) {
                    $registration->timeslot_start = $plan['timeslot'];
                }
                $registration->contact_id = $contactId;
                $registration->package_subscription_id = $subscription->id;
                $registration->ticket_type_id = count($usedTypes) === 1 ? (string) key($usedTypes) : '';
                $registration->quantity = $seatCount;
                $registration->amount_paid = $status === 'Confirmed' ? $plan['total'] : 0;
                $registration->payment_method = $paymentMethod;
                $registration->registration_status = $status;
                $registration->badge_name = $first . ' ' . $last;
                $registration->selected_seat_ids = json_encode($isGa ? array() : array_keys($plan['lines']));
                $registration->selected_ticket_type_map = json_encode($typeMap);
                $registration->selected_ticket_price_map = json_encode($priceMap);
                $registration->assigned_seats_summary = $summary;
                $registration->payment_gateway = 'Staff';
                $registrations[] = $registration;
                if (!$registration->save()) {
                    throw new RuntimeException('Unable to save an event registration.');
                }
                $savedEventIds[$eventId] = true;
            }
            foreach ($existingRegistrations as $eventId => $registrationId) {
                if (isset($savedEventIds[$eventId])) {
                    continue;
                }
                $registration = BeanFactory::getBean('ev_Registrations', $registrationId);
                if ($registration && !empty($registration->id)) {
                    if (!$registration->ACLAccess('edit')) {
                        throw new RuntimeException('An event registration is not accessible.');
                    }
                    $originalRegistrations[(string) $registration->id] = clone $registration;
                    $registration->registration_status = 'Cancelled';
                    $registration->selected_seat_ids = '[]';
                    if (!$registration->save()) {
                        throw new RuntimeException('Unable to cancel an event registration.');
                    }
                }
            }
        } catch (Throwable $e) {
            $cleanupFailures = array();
            foreach ($registrations as $registration) {
                if (empty($registration->id) || isset($originalRegistrations[(string) $registration->id])) {
                    continue;
                }
                try {
                    $registration->registration_status = 'Cancelled';
                    if (!$registration->save()) {
                        throw new RuntimeException('Cancellation failed.');
                    }
                } catch (Throwable $cleanup) {
                    $cleanupFailures[] = (string) $registration->id;
                }
            }
            foreach ($originalRegistrations as $id => $original) {
                try {
                    if (!$original->save()) {
                        throw new RuntimeException('Restoration failed.');
                    }
                } catch (Throwable $cleanup) {
                    $cleanupFailures[] = $id;
                }
            }
            try {
                if ($originalSubscription) {
                    if (!$originalSubscription->save()) {
                        throw new RuntimeException('Restoration failed.');
                    }
                } elseif (!empty($subscription->id)) {
                    $subscription->subscription_status = 'Cancelled';
                    if (!$subscription->save()) {
                        throw new RuntimeException('Cancellation failed.');
                    }
                }
            } catch (Throwable $cleanup) {
                $cleanupFailures[] = 'subscription ' . (string) $subscription->id;
            }
            if ($cleanupFailures) {
                throw new RuntimeException($e->getMessage() . ' Cleanup failed for: '
                    . implode(', ', $cleanupFailures) . '. Check these records immediately.', 0, $e);
            }
            throw $e;
        }

        return (string) $subscription->id;
    }

    public function display()
    {
        global $app_list_strings;

        $db = DBManagerFactory::getInstance();
        $subscriptionId = $this->cleanId($_REQUEST['record'] ?? '');
        $subscription = $subscriptionId !== '' ? BeanFactory::getBean('ev_PackageSubscriptions', $subscriptionId) : null;
        if ($subscriptionId !== '' && (!$subscription || empty($subscription->id) || !$subscription->ACLAccess('edit'))) {
            $subscription = null;
            $subscriptionId = '';
        }
        $packageId = $this->cleanId($_REQUEST['package_id'] ?? ($subscription->package_id ?? ''));
        $packages = array();
        $res = $db->query("SELECT id, name FROM ev_packages WHERE status = 'Active' AND deleted = 0 ORDER BY name ASC");
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $candidate = BeanFactory::getBean('ev_Packages', (string) $row['id']);
            if ($candidate && !empty($candidate->id) && $candidate->ACLAccess('view')) {
                $packages[] = $row;
            }
        }

        echo '<div style="padding:15px;max-width:1000px;">';
        echo '<h2>' . ($subscriptionId !== '' ? 'Edit Package Subscription' : 'Enroll Subscriber in a Package') . '</h2>';
        if ($this->error !== '') {
            echo '<div style="background:#fee2e2;border:1px solid #fca5a5;padding:10px;margin-bottom:12px;">' . $this->h($this->error) . '</div>';
        }

        echo '<form method="get" action="index.php" style="margin-bottom:12px;">';
        echo '<input type="hidden" name="module" value="ev_PackageSubscriptions"><input type="hidden" name="action" value="Enroll">';
        if ($subscriptionId !== '') {
            echo '<input type="hidden" name="record" value="' . $this->h($subscriptionId) . '">';
        }
        echo '<label><strong>Package</strong> <select name="package_id" onchange="this.form.submit()"><option value="">-- Select a package --</option>';
        foreach ($packages as $pkg) {
            echo '<option value="' . $this->h($pkg['id']) . '"' . ($pkg['id'] === $packageId ? ' selected' : '') . '>' . $this->h($pkg['name']) . '</option>';
        }
        echo '</select></label></form>';

        if ($packageId === '') {
            echo '</div>';
            return;
        }

        try {
            $package = $this->loadPackage($packageId, $subscriptionId === '');
        } catch (Throwable $e) {
            echo '<div>' . $this->h($e->getMessage()) . '</div></div>';
            return;
        }

        $post = $_POST;
        if (empty($post) && $subscription) {
            $contact = BeanFactory::getBean('Contacts', (string) $subscription->contact_id);
            if ($contact && !$contact->ACLAccess('view')) {
                $contact = null;
            }
            $post = array(
                'record' => (string) $subscription->id,
                'contact_id' => (string) $subscription->contact_id,
                'contact_name' => $contact && !empty($contact->id)
                    ? trim((string) $contact->first_name . ' ' . (string) $contact->last_name)
                    : '',
                'status' => (string) $subscription->subscription_status,
                'payment_method' => (string) $subscription->payment_method,
                'transaction_id' => (string) $subscription->transaction_id,
                'inc' => array(),
                'ga' => array(),
                'ga_qty' => array(),
                'seats' => array(),
                'seat_tt' => array(),
                'tt' => array(),
            );
            $sid = $db->quote((string) $subscription->id);
            $regRes = $db->query("
                SELECT event_id, quantity, registration_status, ticket_type_id, timeslot_start, selected_seat_ids, selected_ticket_type_map
                FROM ev_registrations
                WHERE package_subscription_id = '{$sid}' AND deleted = 0
                  AND registration_status NOT IN ('Cancelled', 'Failed', 'Returned', 'Exchanged')
            ");
            while ($regRes && ($registration = $db->fetchByAssoc($regRes))) {
                $eventId = (string) $registration['event_id'];
                $post['inc'][$eventId] = '1';
                $seatIds = json_decode(html_entity_decode((string) $registration['selected_seat_ids'], ENT_QUOTES, 'UTF-8'), true);
                $post['seats'][$eventId] = is_array($seatIds) ? $seatIds : array();
                $post['ga'][$eventId] = (int) ($registration['quantity'] ?? 0);
                $post['timeslot'][$eventId] = (string) ($registration['timeslot_start'] ?? '');
                $typeMap = json_decode(html_entity_decode((string) $registration['selected_ticket_type_map'], ENT_QUOTES, 'UTF-8'), true);
                if (($package['events'][$eventId]['general_admission'] ?? false) && !empty($registration['ticket_type_id'])) {
                    $post['tt'][$eventId]['Standard'] = (string) $registration['ticket_type_id'];
                }
                if (is_array($typeMap)) {
                    foreach ($typeMap as $seatId => $typeId) {
                        if (($package['events'][$eventId]['general_admission'] ?? false)) {
                            $post['ga_qty'][$eventId][$typeId] = ($post['ga_qty'][$eventId][$typeId] ?? 0) + 1;
                        } else {
                            $post['seat_tt'][$eventId][$seatId] = $typeId;
                        }
                    }
                    if (!($package['events'][$eventId]['general_admission'] ?? false)
                        && !empty($registration['ticket_type_id'])) {
                        foreach ($post['seats'][$eventId] as $seatId) {
                            if (empty($post['seat_tt'][$eventId][$seatId])) {
                                $post['seat_tt'][$eventId][$seatId] = (string) $registration['ticket_type_id'];
                            }
                        }
                    }
                }
                if (($package['events'][$eventId]['general_admission'] ?? false)
                    && empty($post['ga_qty'][$eventId]) && !empty($registration['ticket_type_id'])) {
                    $post['ga_qty'][$eventId][(string) $registration['ticket_type_id']] = (int) $registration['quantity'];
                }
            }
        }
        $val = function (string $key, string $default = '') use ($post): string {
            return $this->h($post[$key] ?? $default);
        };

        if (empty($_SESSION['crmevent_enroll_token'])) {
            $_SESSION['crmevent_enroll_token'] = bin2hex(random_bytes(32));
        }
        echo '<form method="post" action="index.php?module=ev_PackageSubscriptions&amp;action=Enroll&amp;package_id=' . $this->h($packageId) . '" id="enrollForm" name="enrollForm">';
        echo '<input type="hidden" name="enroll_token" value="' . $this->h($_SESSION['crmevent_enroll_token']) . '">';
        echo '<input type="hidden" name="do" value="enroll"><input type="hidden" name="package_id" value="' . $this->h($packageId) . '">';
        if ($subscriptionId !== '') {
            echo '<input type="hidden" name="record" value="' . $this->h($subscriptionId) . '">';
        }
        echo '<h3>Subscriber</h3><table cellpadding="4">';
        echo '<tr><td>Contact *</td><td><input type="text" name="contact_name" id="contact_name" value="' . $val('contact_name') . '" readonly style="width:280px;" placeholder="Select a Contact"><input type="hidden" name="contact_id" id="contact_id" value="' . $val('contact_id') . '">';
        echo ' <button type="button" class="button" onclick="openSubscriberContactPopup()">Select Contact</button> <button type="button" class="button" onclick="clearSubscriberContact()">Clear</button></td></tr>';
        echo '</table>';

        echo '<h3>Events</h3><p style="color:#64748b;font-size:12px;">Choose the same number of seats (or tickets) for every included event.';
        if ((int) ($package['minimum_programs'] ?? 0) > 0) {
            echo ' Select at least ' . (int) $package['minimum_programs']
                . ' distinct programs and only one event from each program.';
        }
        echo '</p>';
        if ($package['prorated']) {
            echo '<p><strong>Prorated:</strong> Events that have started are excluded; the total uses the remaining event prices.</p>';
        }
        $ownedRegistrationIds = array();
        if ($subscriptionId !== '') {
            $sid = $db->quote($subscriptionId);
            $ownedRes = $db->query("
                SELECT id
                FROM ev_registrations
                WHERE package_subscription_id = '{$sid}' AND deleted = 0
            ");
            while ($ownedRes && ($owned = $db->fetchByAssoc($ownedRes))) {
                $ownedRegistrationIds[(string) $owned['id']] = true;
            }
        }
        foreach ($package['events'] as $eventId => $event) {
            $included = $event['required'] || !empty($post['inc'][$eventId]);
            echo '<fieldset style="border:1px solid #cbd5e1;padding:10px;margin-bottom:12px;"><legend><strong>' . $this->h($event['name']) . '</strong> ';
            echo '<span style="color:#64748b;">' . $this->h($event['date_start']) . '</span> ';
            if (($event['program_name'] ?? '') !== '') {
                echo '<span style="color:#475569;"> [Program: ' . $this->h($event['program_name']) . ']</span> ';
            }
            if ($event['required']) {
                echo '<em>(required)</em>';
            } else {
                echo '<label><input type="checkbox" name="inc[' . $this->h($eventId) . ']" value="1"' . ($included ? ' checked' : '') . '> include (optional)</label>';
            }
            echo '</legend>';

            if ($event['general_admission']) {
                echo '<div>General admission tickets:</div>';
                $hasGaType = false;
                foreach ($event['types'] as $type) {
                    if (!isset($type['seat_type_prices']['Standard'])) {
                        continue;
                    }
                    $hasGaType = true;
                    $quantity = $post['ga_qty'][$eventId][$type['id']] ?? (
                        (($post['tt'][$eventId]['Standard'] ?? '') === $type['id']) ? ($post['ga'][$eventId] ?? 0) : 0
                    );
                    echo '<label style="display:block;">' . $this->h($type['name']) . ' ($'
                        . number_format((float) $type['seat_type_prices']['Standard'], 2)
                        . ') <input type="number" min="0" step="1" style="width:80px" class="package-ga-quantity" data-event="'
                        . $this->h($eventId) . '" data-type="' . $this->h($type['id']) . '" name="ga_qty['
                        . $this->h($eventId) . '][' . $this->h($type['id']) . ']" value="' . $this->h($quantity) . '"></label>';
                }
                if (!$hasGaType) {
                    echo '<p>No package ticket type is configured for general admission.</p>';
                }
                if ($event['timed']) {
                    $selectedSlot = (string) ($post['timeslot'][$eventId] ?? '');
                    $foundSlot = false;
                    echo '<label>Timeslot <select name="timeslot[' . $this->h($eventId) . ']"><option value="">-- Select a timeslot --</option>';
                    foreach ($event['timeslots'] as $slot) {
                        $start = (string) ($slot['start'] ?? '');
                        $selected = $start === $selectedSlot;
                        $foundSlot = $foundSlot || $selected;
                        $remaining = max(0, (int) ($slot['remaining'] ?? 0));
                        echo '<option value="' . $this->h($start) . '"' . ($selected ? ' selected' : '')
                            . (!$selected && !$remaining ? ' disabled' : '') . '>'
                            . $this->h($slot['label'] ?? $start) . ' (' . $remaining . ' remaining)</option>';
                    }
                    if ($selectedSlot !== '' && !$foundSlot) {
                        echo '<option value="' . $this->h($selectedSlot) . '" selected>'
                            . $this->h($selectedSlot) . ' UTC (previous selection)</option>';
                    }
                    echo '</select></label>';
                }
            } else {
                $chosen = array_map('strval', (array) ($post['seats'][$eventId] ?? array()));
                $seatChoices = $post['seat_tt'][$eventId] ?? array();
                if (is_string($seatChoices)) {
                    $seatChoices = json_decode(html_entity_decode($seatChoices, ENT_QUOTES, 'UTF-8'), true);
                }
                if (!is_array($seatChoices)) {
                    $seatChoices = array();
                }
                foreach ($chosen as $seatId) {
                    $seatType = $event['seats'][$seatId]['seat_type'] ?? '';
                    if (!isset($seatChoices[$seatId]) && isset($post['tt'][$eventId][$seatType])) {
                        $seatChoices[$seatId] = $post['tt'][$eventId][$seatType];
                    }
                }
                echo '<input type="hidden" name="seat_tt[' . $this->h($eventId) . ']" value="'
                    . $this->h(json_encode((object) $seatChoices)) . '">';
                echo '<label>Ticket type for the next seats: <select class="package-ticket-type" data-event="' . $this->h($eventId) . '">';
                echo '<option value="">-- Select a ticket type --</option>';
                foreach ($event['types'] as $type) {
                    $prices = array();
                    foreach ($type['seat_type_prices'] as $seatType => $price) {
                        $prices[] = $seatType . ': $' . number_format((float) $price, 2);
                    }
                    echo '<option value="' . $this->h($type['id']) . '">' . $this->h($type['name'] . ' (' . implode(', ', $prices) . ')') . '</option>';
                }
                echo '</select></label> <span class="package-seat-status" data-event="' . $this->h($eventId) . '" role="status"></span>';
                echo '<p><button type="button" class="button" onclick="openPackageSeatMap(\'' . $this->h($eventId) . '\',\'' . $this->h($event['name']) . '\')">Select Seats from Map</button> ';
                echo '<button type="button" class="button" onclick="if (typeof window.copyPackageSeats === \'function\') { window.copyPackageSeats(\'' . $this->h($eventId) . '\', this); } else { this.nextElementSibling.textContent = \'Seat copy is unavailable. Reload the page or contact an administrator.\'; }">Copy selected seats to other events</button> ';
                echo '<span role="status"></span></p>';
                $quoteSeats[$eventId] = array();
                $sections = array();
                foreach ($event['seats'] as $seat) {
                    $ownedSeat = !empty($ownedRegistrationIds[(string) ($seat['registration_id'] ?? '')]);
                    $isChosen = in_array((string) $seat['id'], $chosen, true);
                    if ($seat['seat_status'] !== 'Available' && !$ownedSeat && !$isChosen) {
                        continue;
                    }
                    $quoteSeats[$eventId][(string) $seat['id']] = $seat;
                    $sections[(string) $seat['section_name']] = true;
                }
                echo '<div class="package-seat-add" data-event="' . $this->h($eventId) . '" style="margin-bottom:6px;">';
                echo '<label>Section <select class="package-seat-section"><option value="">-- Choose a section --</option>';
                foreach (array_keys($sections) as $sectionName) {
                    echo '<option value="' . $this->h($sectionName) . '">' . $this->h($sectionName !== '' ? $sectionName : 'Seats') . '</option>';
                }
                echo '</select></label> <label>Find seat <input type="search" class="package-seat-search" placeholder="Seat name"></label>';
                echo '<div class="package-seat-results" style="max-height:160px;overflow:auto;border:1px solid #e2e8f0;padding:6px;margin-top:4px;display:none;"></div></div>';
                echo '<div class="package-seat-selected" data-event="' . $this->h($eventId) . '" style="border:1px solid #e2e8f0;padding:6px;min-height:24px;">';
                foreach ($quoteSeats[$eventId] as $seat) {
                    if (!in_array((string) $seat['id'], $chosen, true)) {
                        continue;
                    }
                    echo '<label style="display:inline-block;width:120px;"><input type="checkbox" class="seatbox" data-event="' . $this->h($eventId) . '" name="seats[' . $this->h($eventId) . '][]" value="' . $this->h($seat['id']) . '" checked> ' . $this->h($seat['name'])
                        . '<span class="package-ticket-label"></span></label>';
                }
                echo '</div><div style="margin-top:4px;">Selected: <span class="seatcount" data-event="' . $this->h($eventId) . '">0</span></div>';
            }
            echo '</fieldset>';
        }

        $status = $post['status'] ?? 'Confirmed';
        echo '<h3>Status</h3><p><label><input type="radio" name="status" value="Confirmed"' . ($status !== 'Pending' ? ' checked' : '') . '> Confirmed (payment received / comp &mdash; seats are sold, amount recorded as paid)</label><br>';
        echo '<label><input type="radio" name="status" value="Pending"' . ($status === 'Pending' ? ' checked' : '') . '> Pending (seats held until you confirm payment)</label></p>';
        echo '<p><label>Payment Method: <select name="payment_method" required>';
        $paymentMethod = $post['payment_method'] ?? 'Credit Card';
        foreach ($app_list_strings['ev_payment_method_list'] as $value => $label) {
            echo '<option value="' . $this->h($value) . '"' . ($paymentMethod === $value ? ' selected' : '') . '>' . $this->h($label) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p>Transaction / reference: <input name="transaction_id" value="' . $val('transaction_id') . '"></p>';
        echo '<p id="crmevent-package-quote" role="status"></p>';
        echo '<p><input type="submit" class="button primary" value="' . ($subscriptionId !== '' ? 'Save Package Subscription' : 'Enroll Subscriber') . '"> <a href="index.php?module=ev_PackageSubscriptions&action=index">Cancel</a></p>';
        echo '</form></div>';
        require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';
        $quoteEvents = array();
        foreach ($package['events'] as $eventId => $event) {
            $quoteEvents[$eventId] = array(
                'name' => $event['name'],
                'required' => $event['required'],
                'general_admission' => $event['general_admission'],
                'types' => $event['types'],
                'seats' => $quoteSeats[$eventId] ?? array(),
            );
        }
        echo '<script>var crmeventQuoteData = ' . json_encode(array(
            'events' => $quoteEvents,
            'fees' => CRMEventFees::forPurchase(CRMEventFees::settings(), 'package', !empty($package['exclude_fees'])),
            'existingFee' => $subscription ? (float) ($subscription->checkout_fee ?? 0) : null,
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
        $seatCopyScript = file_get_contents('modules/ev_PackageSubscriptions/js/package-seat-copy.js');
        if ($seatCopyScript === false) {
            throw new RuntimeException('Unable to load the package seat copy script.');
        }
        echo '<script>' . $seatCopyScript . '</script>';
        echo <<<'HTML'
<script>
(function () {
    window.openSubscriberContactPopup = function () {
        open_popup(
            'Contacts',
            800,
            600,
            '',
            true,
            false,
            {
                call_back_function: 'set_return',
                form_name: 'enrollForm',
                field_to_name_array: {
                    id: 'contact_id',
                    name: 'contact_name'
                }
            },
            'single',
            true
        );
    };
    window.clearSubscriberContact = function () {
        document.getElementById('contact_id').value = '';
        document.getElementById('contact_name').value = '';
    };
    document.forms.enrollForm.addEventListener('submit', function (event) {
        if (!document.getElementById('contact_id').value) {
            event.preventDefault();
            alert('Select a Contact for the subscriber.');
        }
    });
    window.openPackageSeatMap = function (eventId) {
        var recordField = document.forms['enrollForm'].record;
        var subscriptionId = recordField ? recordField.value : '';
        window.open(
            'index.php?module=ev_EventSeats&action=seatpicker&event_id=' + encodeURIComponent(eventId)
                + '&return_mode=package&subscription_id=' + encodeURIComponent(subscriptionId),
            'PackageSeatPicker_' + eventId,
            'width=960,height=680,scrollbars=yes'
        );
    };
    function seatTypeField(eventId) {
        return document.forms.enrollForm.elements['seat_tt[' + eventId + ']'];
    }
    window.getPackageSeatTicket = function (eventId, seatId) {
        var field = seatTypeField(eventId);
        if (!field) throw new Error('Package seat assignments are unavailable.');
        return JSON.parse(field.value)[seatId] || '';
    };
    window.setPackageSeatTicket = function (eventId, seatId, typeId) {
        var field = seatTypeField(eventId);
        if (!field) throw new Error('Package seat assignments are unavailable.');
        var choices = JSON.parse(field.value);
        if (typeId) choices[seatId] = typeId;
        else delete choices[seatId];
        field.value = JSON.stringify(choices);
    };
    window.getPackageActiveTicket = function (eventId) {
        var select = document.querySelector('.package-ticket-type[data-event="' + eventId + '"]');
        var event = crmeventQuoteData.events[eventId];
        return select && event ? event.types[select.value] || null : null;
    };
    window.getPackageTicketTypes = function (eventId) {
        var event = crmeventQuoteData.events[eventId];
        return event ? event.types : {};
    };
    function assignSeat(box, requestedTypeId) {
        var eventId = box.dataset.event;
        var event = crmeventQuoteData.events[eventId];
        var seat = event && event.seats[box.value];
        var type = requestedTypeId ? event.types[requestedTypeId] : window.getPackageActiveTicket(eventId);
        var status = document.querySelector('.package-seat-status[data-event="' + eventId + '"]');
        if (!type || !seat || !Object.prototype.hasOwnProperty.call(type.seat_type_prices, seat.seat_type)) {
            box.checked = false;
            window.setPackageSeatTicket(eventId, box.value, '');
            status.textContent = 'Choose a ticket type valid for this seat before selecting it.';
            return false;
        }
        window.setPackageSeatTicket(eventId, box.value, type.id);
        status.textContent = '';
        return true;
    }
    window.ensurePackageSeatBox = function (eventId, seatId) {
        var event = crmeventQuoteData.events[eventId];
        var seat = event && event.seats[seatId];
        var container = document.querySelector('.package-seat-selected[data-event="' + eventId + '"]');
        if (!seat || !container) return null;
        var existing = Array.prototype.find.call(container.querySelectorAll('.seatbox'), function (box) { return box.value === String(seatId); });
        if (existing) return existing;
        var label = document.createElement('label');
        label.style.cssText = 'display:inline-block;width:120px;';
        var box = document.createElement('input');
        box.type = 'checkbox';
        box.className = 'seatbox';
        box.dataset.event = eventId;
        box.name = 'seats[' + eventId + '][]';
        box.value = String(seatId);
        label.appendChild(box);
        label.appendChild(document.createTextNode(' ' + seat.name));
        var tag = document.createElement('span');
        tag.className = 'package-ticket-label';
        label.appendChild(tag);
        container.appendChild(label);
        return box;
    };
    function renderSeatResults(panel) {
        var eventId = panel.dataset.event;
        var event = crmeventQuoteData.events[eventId];
        var section = panel.querySelector('.package-seat-section').value;
        var term = panel.querySelector('.package-seat-search').value.trim().toLowerCase();
        var results = panel.querySelector('.package-seat-results');
        results.textContent = '';
        if (!section && !term) { results.style.display = 'none'; return; }
        results.style.display = '';
        var shown = 0;
        var limit = 300;
        var more = false;
        Object.keys(event.seats).forEach(function (id) {
            var seat = event.seats[id];
            if ((section && String(seat.section_name || '') !== section)
                || (term && String(seat.name).toLowerCase().indexOf(term) === -1)) return;
            var existing = Array.prototype.find.call(document.querySelectorAll('.seatbox[data-event="' + eventId + '"]'), function (box) { return box.value === id; });
            if (existing && existing.checked) return;
            if (shown >= limit) { more = true; return; }
            shown++;
            var label = document.createElement('label');
            label.style.cssText = 'display:inline-block;width:150px;';
            var pick = document.createElement('input');
            pick.type = 'checkbox';
            pick.className = 'package-seat-pick';
            pick.value = id;
            label.appendChild(pick);
            label.appendChild(document.createTextNode(' ' + (seat.section_name ? seat.section_name + ' ' : '') + seat.name));
            results.appendChild(label);
        });
        if (!shown) results.textContent = 'No available seats match.';
        else if (more) results.appendChild(document.createTextNode(' Showing the first ' + limit + '. Narrow the search to see more.'));
    }
    document.querySelectorAll('.package-seat-add').forEach(function (panel) {
        panel.querySelector('.package-seat-section').addEventListener('change', function () { renderSeatResults(panel); });
        panel.querySelector('.package-seat-search').addEventListener('input', function () { renderSeatResults(panel); });
        panel.addEventListener('change', function (e) {
            var pick = e.target;
            if (!pick.classList || !pick.classList.contains('package-seat-pick')) return;
            e.stopPropagation();
            var box = window.ensurePackageSeatBox(panel.dataset.event, pick.value);
            if (!box) return;
            box.checked = true;
            if (!assignSeat(box)) {
                pick.checked = false;
                if (box.parentNode) box.parentNode.removeChild(box);
                return;
            }
            pick.parentNode.parentNode.removeChild(pick.parentNode);
            refresh();
        });
    });
    window.setPackageEventSeats = function (eventId, seats) {
        var selected = {};
        seats.forEach(function (seat) {
            selected[seat.id] = seat.ticketTypeId || '';
            window.ensurePackageSeatBox(eventId, seat.id);
        });
        document.querySelectorAll('.seatbox[data-event="' + eventId + '"]').forEach(function (box) {
            var wasChecked = box.checked;
            var oldType = wasChecked ? window.getPackageSeatTicket(eventId, box.value) : '';
            box.checked = Object.prototype.hasOwnProperty.call(selected, box.value);
            if (box.checked && (!wasChecked || (selected[box.value] && selected[box.value] !== oldType))) {
                if (!assignSeat(box, selected[box.value]) && wasChecked) {
                    box.checked = true;
                    window.setPackageSeatTicket(eventId, box.value, oldType);
                }
            }
            if (!box.checked) window.setPackageSeatTicket(eventId, box.value, '');
        });
        refresh();
    };
    document.forms.enrollForm.addEventListener('change', function (e) {
        var box = e.target;
        if (!box.classList || !box.classList.contains('seatbox')) return;
        if (box.checked) assignSeat(box);
        else window.setPackageSeatTicket(box.dataset.event, box.value, '');
    });
    function refresh() {
        document.querySelectorAll('.seatcount').forEach(function (el) {
            el.textContent = document.querySelectorAll('.seatbox[data-event="' + el.dataset.event + '"]:checked').length;
        });
        document.querySelectorAll('.seatbox').forEach(function (box) {
            var event = crmeventQuoteData.events[box.dataset.event];
            var type = event && event.types[window.getPackageSeatTicket(box.dataset.event, box.value)];
            box.parentNode.querySelector('.package-ticket-label').textContent = box.checked && type ? ' (' + type.name + ')' : '';
        });
        var form = document.forms.enrollForm;
        var total = 0;
        var quantity = null;
        var valid = true;
        Object.keys(crmeventQuoteData.events).forEach(function (eventId) {
            var event = crmeventQuoteData.events[eventId];
            var include = form.elements['inc[' + eventId + ']'];
            if (!event.required && (!include || !include.checked)) return;
            var selected = [];
            if (event.general_admission) {
                document.querySelectorAll('.package-ga-quantity[data-event="' + eventId + '"]').forEach(function (input) {
                    var count = Math.max(0, parseInt(input.value, 10) || 0);
                    for (var i = 0; i < count; i++) selected.push({seatType: 'Standard', typeId: input.dataset.type});
                });
            } else {
                document.querySelectorAll('.seatbox').forEach(function (box) {
                    if (box.dataset.event === eventId && box.checked && event.seats[box.value]) {
                        selected.push({seatType: event.seats[box.value].seat_type, typeId: window.getPackageSeatTicket(eventId, box.value)});
                    }
                });
            }
            if (!selected.length) { if (event.required) valid = false; return; }
            if (quantity !== null && quantity !== selected.length) valid = false;
            quantity = selected.length;
            selected.forEach(function (item) {
                var type = event.types[item.typeId];
                if (!type || !Object.prototype.hasOwnProperty.call(type.seat_type_prices, item.seatType)) { valid = false; return; }
                total += Math.round(Number(type.seat_type_prices[item.seatType]) * 100 + 1e-8) / 100;
            });
        });
        var output = document.getElementById('crmevent-package-quote');
        if (!valid || quantity === null) {
            output.textContent = 'Select valid tickets for each required event to see the total.';
            return;
        }
        var settings = crmeventQuoteData.fees;
        var fee = crmeventQuoteData.existingFee;
        if (fee === null) {
            fee = (Math.round((settings.ticket.type === 'percent' ? total * settings.ticket.value / 100 : quantity * settings.ticket.value) * 100 + 1e-8)
                + Math.round((settings.transaction.type === 'percent' ? total * settings.transaction.value / 100 : settings.transaction.value) * 100 + 1e-8)) / 100;
        }
        output.textContent = 'Total: ' + (total + fee).toFixed(2) + ' (fees: ' + fee.toFixed(2) + ').';
    }
    document.forms.enrollForm.addEventListener('change', refresh);
    document.forms.enrollForm.addEventListener('input', refresh);
    refresh();
})();
</script>
HTML;
    }
}
