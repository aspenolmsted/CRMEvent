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

    private function loadPackage(string $packageId): array
    {
        require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
        $db = DBManagerFactory::getInstance();
        $pid = $db->quote($packageId);
        $pkgRes = $db->query("SELECT id, name, minimum_programs, exclude_fees FROM ev_packages WHERE id = '{$pid}' AND deleted = 0");
        $package = $pkgRes ? $db->fetchByAssoc($pkgRes) : null;
        if (!$package) {
            throw new RuntimeException('Package not found.');
        }
        $packageBean = BeanFactory::getBean('ev_Packages', $packageId);
        if (!$packageBean || empty($packageBean->id) || !$packageBean->ACLAccess('view')) {
            throw new RuntimeException('Package not found.');
        }

        $events = array();
        $res = $db->query("SELECT event_id, required FROM ev_package_events WHERE package_id = '{$pid}' AND deleted = 0");
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $eventId = (string) $row['event_id'];
            $eventBean = BeanFactory::getBean('FP_events', $eventId);
            if (!$eventBean || empty($eventBean->id) || !$eventBean->ACLAccess('view')) {
                continue;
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
                SELECT id, name, price, seat_type
                FROM ev_ticket_types
                WHERE event_id = '{$eid}' AND status = 'Active' AND deleted = 0 AND available_package = 1
                ORDER BY price ASC
            ");
            while ($typeRes && ($type = $db->fetchByAssoc($typeRes))) {
                $typeBean = BeanFactory::getBean('ev_TicketTypes', (string) $type['id']);
                if (!$typeBean || empty($typeBean->id) || !$typeBean->ACLAccess('view')) {
                    continue;
                }
                $type['seat_type'] = trim((string) $type['seat_type']) ?: 'Standard';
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
            throw new RuntimeException('This package has no events.');
        }

        return array(
            'id' => (string) $package['id'],
            'name' => (string) $package['name'],
            'minimum_programs' => max(0, (int) ($package['minimum_programs'] ?? 0)),
            'exclude_fees' => !empty($package['exclude_fees']),
            'events' => $events,
        );
    }

    private function findOrCreateContact(string $first, string $last, string $email, string $phone): string
    {
        $db = DBManagerFactory::getInstance();
        $res = $db->query("
            SELECT eabr.bean_id
            FROM email_addr_bean_rel eabr
            INNER JOIN email_addresses ea ON ea.id = eabr.email_address_id AND ea.deleted = 0
            WHERE eabr.bean_module = 'Contacts' AND eabr.deleted = 0
              AND ea.email_address_caps = " . $db->quoted(strtoupper($email)) . "
            LIMIT 1
        ");
        $row = $res ? $db->fetchByAssoc($res) : null;
        if ($row && !empty($row['bean_id'])) {
            $contact = BeanFactory::getBean('Contacts', (string) $row['bean_id']);
            if (!$contact || empty($contact->id) || !$contact->ACLAccess('view')) {
                throw new RuntimeException('The matching Contact is not accessible.');
            }
            return (string) $contact->id;
        }

        if (!ACLController::checkAccess('Contacts', 'edit', true)) {
            throw new RuntimeException('You cannot create a Contact.');
        }
        $contact = BeanFactory::newBean('Contacts');
        $contact->first_name = $first;
        $contact->last_name = $last;
        $contact->email1 = $email;
        $contact->phone_work = $phone;
        $contact->save();

        return (string) $contact->id;
    }

    private function resolveContact(): array
    {
        $contactId = $this->cleanId($_POST['contact_id'] ?? '');
        if ($contactId !== '') {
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

        $first = trim((string) ($_POST['first_name'] ?? ''));
        $last = trim((string) ($_POST['last_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Select a Contact or enter a valid name and email address for the subscriber.');
        }

        return array(
            'id' => $this->findOrCreateContact($first, $last, $email, $phone),
            'first' => $first,
            'last' => $last,
            'email' => $email,
        );
    }

    private function processEnrollment(): string
    {
        global $app_list_strings;

        $package = $this->loadPackage($this->cleanId($_POST['package_id'] ?? ''));
        $subscriptionId = $this->cleanId($_POST['record'] ?? '');
        $subscription = $subscriptionId !== '' ? BeanFactory::getBean('ev_PackageSubscriptions', $subscriptionId) : null;
        if ($subscriptionId !== '' && (!$subscription || empty($subscription->id) || !$subscription->ACLAccess('edit'))) {
            throw new RuntimeException('The Package Subscription could not be found.');
        }
        $isEdit = $subscription !== null;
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
                $qty = max(0, (int) ($_POST['ga'][$eventId] ?? 0));
                $count = $qty;
                $typeId = $this->cleanId($typeChoices['Standard'] ?? '');
                if ($qty > 0) {
                    if (!isset($event['types'][$typeId]) || $event['types'][$typeId]['seat_type'] !== 'Standard') {
                        throw new RuntimeException('Choose a package ticket type for ' . $event['name'] . '.');
                    }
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
                    $price = round((float) $event['types'][$typeId]['price'], 2);
                    for ($i = 1; $i <= $qty; $i++) {
                        $lines['GA-' . $i] = array('type' => $typeId, 'price' => $price, 'label' => 'GA');
                        $total += $price;
                    }
                }
            } else {
                $seatIds = array_values(array_unique(array_map(array($this, 'cleanId'), (array) ($_POST['seats'][$eventId] ?? array()))));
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
                    $typeId = $this->cleanId($typeChoices[$seat['seat_type']] ?? '');
                    if (!isset($event['types'][$typeId]) || $event['types'][$typeId]['seat_type'] !== $seat['seat_type']) {
                        throw new RuntimeException('Choose a package ticket type for ' . $seat['seat_type'] . ' seats at ' . $event['name'] . '.');
                    }
                    $price = round((float) $event['types'][$typeId]['price'], 2);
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
        if ($minimumPrograms > 0) {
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
            $package = $this->loadPackage($packageId);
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
                'first_name' => $contact ? (string) ($contact->first_name ?? '') : '',
                'last_name' => $contact ? (string) ($contact->last_name ?? '') : '',
                'email' => $contact ? (string) ($contact->email1 ?? '') : '',
                'phone' => $contact ? (string) ($contact->phone_work ?? '') : '',
                'status' => (string) $subscription->subscription_status,
                'payment_method' => (string) $subscription->payment_method,
                'transaction_id' => (string) $subscription->transaction_id,
                'inc' => array(),
                'ga' => array(),
                'seats' => array(),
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
                    foreach ($package['events'][$eventId]['seats'] ?? array() as $seat) {
                        $seatId = (string) ($seat['id'] ?? '');
                        $seatType = (string) ($seat['seat_type'] ?? 'Standard');
                        if ($seatId !== '' && !empty($typeMap[$seatId])) {
                            $post['tt'][$eventId][$seatType] = $typeMap[$seatId];
                        }
                    }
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
        echo '<tr><td>Existing Contact</td><td colspan="3"><input type="text" name="contact_name" id="contact_name" value="' . $val('contact_name') . '" readonly style="width:280px;" placeholder="Select a Contact"><input type="hidden" name="contact_id" id="contact_id" value="' . $val('contact_id') . '">';
        echo ' <button type="button" class="button" onclick="openSubscriberContactPopup()">Select Contact</button> <button type="button" class="button" onclick="clearSubscriberContact()">Clear</button></td></tr>';
        echo '<tr><td>First name *</td><td><input name="first_name" value="' . $val('first_name') . '"></td>';
        echo '<td>Last name *</td><td><input name="last_name" value="' . $val('last_name') . '"></td></tr>';
        echo '<tr><td>Email *</td><td><input type="email" name="email" value="' . $val('email') . '"></td>';
        echo '<td>Phone</td><td><input name="phone" value="' . $val('phone') . '"></td></tr></table>';
        echo '<p style="color:#64748b;font-size:12px;">Select an existing Contact, or enter a name and email to create one. An existing Contact with the entered email is reused.</p>';

        echo '<h3>Events</h3><p style="color:#64748b;font-size:12px;">Choose the same number of seats (or tickets) for every included event.';
        if ((int) ($package['minimum_programs'] ?? 0) > 0) {
            echo ' Select at least ' . (int) $package['minimum_programs']
                . ' distinct programs and only one event from each program.';
        }
        echo '</p>';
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

            $seatTypes = $event['general_admission'] ? array('Standard') : array_values(array_unique(array_column($event['seats'], 'seat_type')));
            sort($seatTypes);
            foreach ($seatTypes as $seatType) {
                echo '<div style="margin-bottom:6px;">Ticket type for ' . $this->h($seatType) . ' seats: <select name="tt[' . $this->h($eventId) . '][' . $this->h($seatType) . ']">';
                $any = false;
                foreach ($event['types'] as $type) {
                    if ($type['seat_type'] !== $seatType) {
                        continue;
                    }
                    $any = true;
                    $selected = (($post['tt'][$eventId][$seatType] ?? '') === $type['id']) ? ' selected' : '';
                    echo '<option value="' . $this->h($type['id']) . '"' . $selected . '>' . $this->h($type['name']) . ' ($' . number_format((float) $type['price'], 2) . ')</option>';
                }
                if (!$any) {
                    echo '<option value="">(no package ticket type configured)</option>';
                }
                echo '</select></div>';
            }

            if ($event['general_admission']) {
                echo '<div>General Admission quantity: <input type="number" min="0" style="width:80px" name="ga[' . $this->h($eventId) . ']" value="' . $this->h($post['ga'][$eventId] ?? '0') . '"> ';
                echo '<span style="color:#64748b;">(no seating chart)</span></div>';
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
                echo '<p><button type="button" class="button" onclick="openPackageSeatMap(\'' . $this->h($eventId) . '\',\'' . $this->h($event['name']) . '\')">Select Seats from Map</button></p>';
                echo '<div style="max-height:220px;overflow:auto;border:1px solid #e2e8f0;padding:6px;">';
                $currentSection = null;
                foreach ($event['seats'] as $seat) {
                    $ownedSeat = !empty($ownedRegistrationIds[(string) ($seat['registration_id'] ?? '')]);
                    if ($seat['seat_status'] !== 'Available' && !$ownedSeat) {
                        continue;
                    }
                    $section = (string) $seat['section_name'];
                    if ($section !== $currentSection) {
                        echo '<div style="font-weight:bold;margin-top:6px;">' . $this->h($section ?: 'Seats') . '</div>';
                        $currentSection = $section;
                    }
                    echo '<label style="display:inline-block;width:120px;"><input type="checkbox" class="seatbox" data-event="' . $this->h($eventId) . '" name="seats[' . $this->h($eventId) . '][]" value="' . $this->h($seat['id']) . '"'
                        . (in_array((string) $seat['id'], $chosen, true) ? ' checked' : '') . '> ' . $this->h($seat['name']) . '</label>';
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
                'required' => $event['required'],
                'general_admission' => $event['general_admission'],
                'types' => $event['types'],
                'seats' => $event['seats'],
            );
        }
        echo '<script>var crmeventQuoteData = ' . json_encode(array(
            'events' => $quoteEvents,
            'fees' => CRMEventFees::forPurchase(CRMEventFees::settings(), 'package', !empty($package['exclude_fees'])),
            'existingFee' => $subscription ? (float) ($subscription->checkout_fee ?? 0) : null,
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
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
    window.setPackageEventSeats = function (eventId, seats) {
        var selected = {};
        seats.forEach(function (seat) { selected[seat.id] = true; });
        document.querySelectorAll('.seatbox[data-event="' + eventId + '"]').forEach(function (box) {
            box.checked = !!selected[box.value];
        });
        refresh();
    };
    function refresh() {
        document.querySelectorAll('.seatcount').forEach(function (el) {
            el.textContent = document.querySelectorAll('.seatbox[data-event="' + el.dataset.event + '"]:checked').length;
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
                var ga = form.elements['ga[' + eventId + ']'];
                var count = Math.max(0, parseInt(ga && ga.value, 10) || 0);
                for (var i = 0; i < count; i++) selected.push('Standard');
            } else {
                document.querySelectorAll('.seatbox').forEach(function (box) {
                    if (box.dataset.event === eventId && box.checked && event.seats[box.value]) {
                        selected.push(event.seats[box.value].seat_type);
                    }
                });
            }
            if (!selected.length) { if (event.required) valid = false; return; }
            if (quantity !== null && quantity !== selected.length) valid = false;
            quantity = selected.length;
            selected.forEach(function (seatType) {
                var choice = form.elements['tt[' + eventId + '][' + seatType + ']'];
                var type = choice && event.types[choice.value];
                if (!type) { valid = false; return; }
                total += Math.round(Number(type.price) * 100 + 1e-8) / 100;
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
