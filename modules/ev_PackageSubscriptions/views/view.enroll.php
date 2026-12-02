<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/SugarView.php');

class ev_PackageSubscriptionsViewEnroll extends SugarView
{
    private $error = '';

    public function preDisplay()
    {
        if (!ACLController::checkAccess('ev_PackageSubscriptions', 'edit', true)) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        parent::preDisplay();

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['do'] ?? '') === 'enroll') {
            try {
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
        $db = DBManagerFactory::getInstance();
        $pid = $db->quote($packageId);
        $pkgRes = $db->query("SELECT id, name, minimum_programs FROM ev_packages WHERE id = '{$pid}' AND deleted = 0");
        $package = $pkgRes ? $db->fetchByAssoc($pkgRes) : null;
        if (!$package) {
            throw new RuntimeException('Package not found.');
        }

        $events = array();
        $res = $db->query("SELECT event_id, required FROM ev_package_events WHERE package_id = '{$pid}' AND deleted = 0");
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $eventId = (string) $row['event_id'];
            $eventBean = BeanFactory::getBean('FP_events', $eventId);
            if (!$eventBean || empty($eventBean->id)) {
                continue;
            }
            $eid = $db->quote($eventId);

            $seats = array();
            $seatRes = $db->query("
                SELECT es.id, es.name, es.section_name, es.seat_status,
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
                $type['seat_type'] = trim((string) $type['seat_type']) ?: 'Standard';
                $types[(string) $type['id']] = $type;
            }

            $events[$eventId] = array(
                'id' => $eventId,
                'name' => (string) $eventBean->name,
                'date_start' => (string) $eventBean->date_start,
                'program_id' => (string) ($eventBean->program_id_c ?? ''),
                'program_name' => (string) ($eventBean->program_name_c ?? ''),
                'required' => !empty($row['required']),
                'general_admission' => trim((string) ($eventBean->venue_id_c ?? '')) === '' || empty($seats),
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
            return (string) $row['bean_id'];
        }

        $contact = BeanFactory::newBean('Contacts');
        $contact->first_name = $first;
        $contact->last_name = $last;
        $contact->email1 = $email;
        $contact->phone_work = $phone;
        $contact->save();

        return (string) $contact->id;
    }

    private function processEnrollment(): string
    {
        $package = $this->loadPackage($this->cleanId($_POST['package_id'] ?? ''));
        $first = trim((string) ($_POST['first_name'] ?? ''));
        $last = trim((string) ($_POST['last_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $status = ($_POST['status'] ?? '') === 'Pending' ? 'Pending' : 'Confirmed';
        $transactionId = trim((string) ($_POST['transaction_id'] ?? ''));
        if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid name and email address for the subscriber.');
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
            if ($event['general_admission']) {
                $qty = max(0, (int) ($_POST['ga'][$eventId] ?? 0));
                $count = $qty;
                $typeId = $this->cleanId($typeChoices['Standard'] ?? '');
                if ($qty > 0) {
                    if (!isset($event['types'][$typeId]) || $event['types'][$typeId]['seat_type'] !== 'Standard') {
                        throw new RuntimeException('Choose a package ticket type for ' . $event['name'] . '.');
                    }
                    if ($event['capacity'] > 0 && $qty > $event['remaining']) {
                        throw new RuntimeException('Not enough general admission tickets remain for ' . $event['name'] . '.');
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
                    if ($seat['seat_status'] !== 'Available') {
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
            $plans[$eventId] = array('event' => $event, 'lines' => $lines, 'total' => round($total, 2));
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

        $contactId = $this->findOrCreateContact($first, $last, $email, $phone);

        $subscription = BeanFactory::newBean('ev_PackageSubscriptions');
        $subscription->name = $package['name'] . ' - ' . $first . ' ' . $last;
        $subscription->package_id = $package['id'];
        $subscription->contact_id = $contactId;
        $subscription->subscription_status = $status;
        $subscription->quantity = $seatCount;
        $subscription->amount_paid = 0;
        $subscription->transaction_id = $transactionId;
        $subscription->payment_gateway = 'Staff';
        $subscription->selected_event_ids = json_encode(array_keys($plans));
        $subscription->save();

        $registrations = array();
        $grandTotal = 0.0;
        try {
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

                $registration = BeanFactory::newBean('ev_Registrations');
                $registration->name = $event['name'] . ' - ' . $first . ' ' . $last . ' (' . $summary . ')';
                $registration->event_id = $eventId;
                $registration->contact_id = $contactId;
                $registration->package_subscription_id = $subscription->id;
                $registration->ticket_type_id = count($usedTypes) === 1 ? (string) key($usedTypes) : '';
                $registration->quantity = $seatCount;
                $registration->amount_paid = $status === 'Confirmed' ? $plan['total'] : 0;
                $registration->registration_status = $status;
                $registration->badge_name = $first . ' ' . $last;
                $registration->selected_seat_ids = json_encode($isGa ? array() : array_keys($plan['lines']));
                $registration->selected_ticket_type_map = json_encode($typeMap);
                $registration->selected_ticket_price_map = json_encode($priceMap);
                $registration->assigned_seats_summary = $summary;
                $registration->payment_gateway = 'Staff';
                $registration->save();
                $registrations[] = $registration;
                $grandTotal += $plan['total'];
            }
        } catch (Throwable $e) {
            foreach ($registrations as $registration) {
                $registration->registration_status = 'Cancelled';
                $registration->save();
            }
            $subscription->subscription_status = 'Cancelled';
            $subscription->save();
            throw $e;
        }

        if ($status === 'Confirmed') {
            $subscription->amount_paid = round($grandTotal, 2);
            $subscription->save();
        }

        return (string) $subscription->id;
    }

    public function display()
    {
        $db = DBManagerFactory::getInstance();
        $packageId = $this->cleanId($_REQUEST['package_id'] ?? '');
        $packages = array();
        $res = $db->query("SELECT id, name FROM ev_packages WHERE status = 'Active' AND deleted = 0 ORDER BY name ASC");
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $packages[] = $row;
        }

        echo '<div style="padding:15px;max-width:1000px;">';
        echo '<h2>Enroll Subscriber in a Package</h2>';
        if ($this->error !== '') {
            echo '<div style="background:#fee2e2;border:1px solid #fca5a5;padding:10px;margin-bottom:12px;">' . $this->h($this->error) . '</div>';
        }

        echo '<form method="get" action="index.php" style="margin-bottom:12px;">';
        echo '<input type="hidden" name="module" value="ev_PackageSubscriptions"><input type="hidden" name="action" value="Enroll">';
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
        $val = function (string $key, string $default = '') use ($post): string {
            return $this->h($post[$key] ?? $default);
        };

        echo '<form method="post" action="index.php?module=ev_PackageSubscriptions&action=Enroll&package_id=' . $this->h($packageId) . '" id="enrollForm">';
        echo '<input type="hidden" name="do" value="enroll"><input type="hidden" name="package_id" value="' . $this->h($packageId) . '">';
        echo '<h3>Subscriber</h3><table cellpadding="4">';
        echo '<tr><td>First name *</td><td><input name="first_name" value="' . $val('first_name') . '" required></td>';
        echo '<td>Last name *</td><td><input name="last_name" value="' . $val('last_name') . '" required></td></tr>';
        echo '<tr><td>Email *</td><td><input type="email" name="email" value="' . $val('email') . '" required></td>';
        echo '<td>Phone</td><td><input name="phone" value="' . $val('phone') . '"></td></tr></table>';
        echo '<p style="color:#64748b;font-size:12px;">An existing Contact with this email is reused; otherwise a new Contact is created.</p>';

        echo '<h3>Events</h3><p style="color:#64748b;font-size:12px;">Choose the same number of seats (or tickets) for every included event.';
        if ((int) ($package['minimum_programs'] ?? 0) > 0) {
            echo ' Select at least ' . (int) $package['minimum_programs']
                . ' distinct programs and only one event from each program.';
        }
        echo '</p>';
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
            } else {
                $chosen = array_map('strval', (array) ($post['seats'][$eventId] ?? array()));
                echo '<div style="max-height:220px;overflow:auto;border:1px solid #e2e8f0;padding:6px;">';
                $currentSection = null;
                foreach ($event['seats'] as $seat) {
                    if ($seat['seat_status'] !== 'Available') {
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
        echo '<p>Transaction / reference: <input name="transaction_id" value="' . $val('transaction_id') . '"></p>';
        echo '<p><input type="submit" class="button primary" value="Enroll Subscriber"> <a href="index.php?module=ev_PackageSubscriptions&action=index">Cancel</a></p>';
        echo '</form></div>';
        echo <<<'HTML'
<script>
(function () {
    function refresh() {
        document.querySelectorAll('.seatcount').forEach(function (el) {
            el.textContent = document.querySelectorAll('.seatbox[data-event="' + el.dataset.event + '"]:checked').length;
        });
    }
    document.querySelectorAll('.seatbox').forEach(function (box) { box.addEventListener('change', refresh); });
    refresh();
})();
</script>
HTML;
    }
}
