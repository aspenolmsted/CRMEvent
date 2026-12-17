<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventStaffTimeslots.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';

class ev_RegistrationsViewTimeslotregister extends SugarView
{
    private $error = '';
    private $completed = array();

    public function preDisplay()
    {
        foreach (array('ev_Registrations' => 'edit', 'FP_events' => 'view', 'ev_TicketTypes' => 'view') as $module => $action) {
            if (!ACLController::checkAccess($module, $action, true)) {
                ACLController::displayNoAccess();
                sugar_die('');
            }
        }
        parent::preDisplay();
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            try {
                $token = $_POST['timeslot_register_token'] ?? '';
                if (!is_string($token) || empty($_SESSION['crmevent_timeslot_register_token'])
                    || !hash_equals($_SESSION['crmevent_timeslot_register_token'], $token)) {
                    throw new RuntimeException('The form has expired. Reload and try again.');
                }
                unset($_SESSION['crmevent_timeslot_register_token']);
                $this->completed = $this->checkout($this->catalog($this->selectedDate()));
            } catch (Throwable $e) {
                $this->error = $e->getMessage();
            }
        }
    }

    private function selectedDate(): DateTimeImmutable
    {
        $local = CRMEventTimeslots::timezone();
        $isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        $date = $isPost ? ($_POST['timeslot_date'] ?? null) : ($_GET['timeslot_date'] ?? null);
        if ($date === null && !$isPost) {
            return new DateTimeImmutable('today', $local);
        }
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new RuntimeException('Choose a valid date.');
        }
        $selected = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $local);
        if (!$selected || $selected->format('Y-m-d') !== $date) {
            throw new RuntimeException('Choose a valid date.');
        }
        return $selected;
    }

    private function catalog(DateTimeImmutable $day, ?DateTimeImmutable $now = null): array
    {
        $db = DBManagerFactory::getInstance();
        $events = array();
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        foreach (CRMEventStaffTimeslots::configuredEvents() as $id) {
            $event = BeanFactory::getBean('FP_events', $id);
            if (!$event || empty($event->id) || !$event->ACLAccess('view') || !CRMEventTimeslots::isEnabled($event)) {
                continue;
            }
            $eid = $db->quote($id);
            $seats = $db->query("SELECT id FROM ev_event_seats WHERE event_id = '{$eid}' AND deleted = 0 LIMIT 1");
            if (!$seats) {
                throw new RuntimeException('Unable to verify event seating.');
            }
            if ($db->fetchByAssoc($seats)) {
                continue;
            }
            try {
                $availableSlots = CRMEventTimeslots::slots($event, $now, $day);
            } catch (RuntimeException $e) {
                throw new RuntimeException('Event "' . (string) $event->name . '": ' . $e->getMessage(), 0, $e);
            }
            if (!$availableSlots) {
                continue;
            }
            $result = $db->query("SELECT tt.id FROM ev_ticket_types tt
                INNER JOIN ev_event_ticket_types ett ON ett.ticket_type_id = tt.id AND ett.deleted = 0
                WHERE ett.event_id = '{$eid}' AND tt.status = 'Active' AND tt.available_single = 1
                AND tt.deleted = 0 ORDER BY tt.price, tt.name");
            if (!$result) {
                throw new RuntimeException('Unable to load ticket types.');
            }
            $types = array();
            require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
            while ($row = $db->fetchByAssoc($result)) {
                $type = BeanFactory::getBean('ev_TicketTypes', (string) $row['id']);
                if ($type && !empty($type->id) && $type->ACLAccess('view')) {
                    $prices = CRMEventTicketTypePricing::prices($type);
                    if (array_key_exists('Standard', $prices)) {
                        $types[(string) $type->id] = array('name' => (string) $type->name, 'price' => round($prices['Standard'], 2));
                    }
                }
            }
            $slots = array();
            foreach ($availableSlots as $slot) {
                $slots[(string) $slot['start']] = $slot;
            }
            if (!$slots) {
                continue;
            }
            $events[$id] = array(
                'name' => (string) $event->name, 'exclude_fees' => !empty($event->exclude_fees_c),
                'slots' => $slots, 'types' => $types,
            );
        }
        return $events;
    }

    private function checkout(array $events): array
    {
        global $app_list_strings;
        $contactId = $_POST['contact_id'] ?? '';
        if (!is_string($contactId) || ($contactId !== '' && !preg_match('/^[a-zA-Z0-9-]+$/', $contactId))) {
            throw new RuntimeException('Invalid contact selection.');
        }
        $contact = null;
        if ($contactId !== '') {
            if (!ACLController::checkAccess('Contacts', 'view', true)) {
                throw new RuntimeException('Contact not found.');
            }
            $contact = BeanFactory::getBean('Contacts', $contactId);
            if (!$contact || empty($contact->id) || !$contact->ACLAccess('view')) {
                throw new RuntimeException('Contact not found.');
            }
        }
        $method = $_POST['payment_method'] ?? '';
        if (!is_string($method) || !isset($app_list_strings['ev_payment_method_list'][$method])) {
            throw new RuntimeException('Select a payment method.');
        }
        $reference = $_POST['transaction_id'] ?? '';
        if (!is_string($reference) || strlen($reference) > 128) {
            throw new RuntimeException('Invalid payment reference.');
        }
        $quantities = $_POST['qty'] ?? array();
        if (!is_array($quantities)) {
            throw new RuntimeException('Invalid ticket selection.');
        }
        $lines = array();
        $eligibleSubtotal = 0.0;
        $eligibleQuantity = 0;
        $totalQuantity = 0;
        foreach ($quantities as $eventId => $slots) {
            if (!isset($events[$eventId]) || !is_array($slots)) {
                throw new RuntimeException('Invalid event selection.');
            }
            $selectedStart = null;
            foreach ($slots as $start => $types) {
                if (!isset($events[$eventId]['slots'][$start]) || !is_array($types)) {
                    throw new RuntimeException('Invalid timeslot selection.');
                }
                foreach ($types as $typeId => $value) {
                    if (!isset($events[$eventId]['types'][$typeId]) || !is_string($value)
                        || !ctype_digit($value) || strlen($value) > 4) {
                        throw new RuntimeException('Invalid ticket quantity.');
                    }
                    $quantity = (int) $value;
                    if ($quantity === 0) {
                        continue;
                    }
                    if ($selectedStart !== null && $selectedStart !== $start) {
                        throw new RuntimeException('Choose only one timeslot per event.');
                    }
                    $selectedStart = $start;
                    $totalQuantity += $quantity;
                    if ($totalQuantity > 1000) {
                        throw new RuntimeException('A checkout cannot contain more than 1000 tickets.');
                    }
                    $type = $events[$eventId]['types'][$typeId];
                    $subtotal = round($type['price'] * $quantity, 2);
                    $excluded = $events[$eventId]['exclude_fees'];
                    if (!$excluded) {
                        $eligibleSubtotal += $subtotal;
                        $eligibleQuantity += $quantity;
                    }
                    $lines[] = compact('eventId', 'start', 'typeId', 'quantity', 'type', 'subtotal', 'excluded');
                }
            }
        }
        if (!$lines) {
            throw new RuntimeException('Select at least one ticket.');
        }
        $fee = CRMEventFees::amount(CRMEventFees::forPurchase(CRMEventFees::settings(), 'single'), $eligibleSubtotal, $eligibleQuantity);
        $registrations = array();
        $ids = array();
        $feeAssigned = false;
        try {
            foreach ($lines as $line) {
                $registration = BeanFactory::newBean('ev_Registrations');
                if (!$registration) {
                    throw new RuntimeException('Unable to create registration.');
                }
                $registrations[] = $registration;
                $lineFee = !$line['excluded'] && !$feeAssigned ? $fee : 0.0;
                if (!$line['excluded']) {
                    $feeAssigned = true;
                }
                $registration->name = $events[$line['eventId']]['name'] . ($contact ? ' - ' . $contact->name : '');
                $registration->event_id = $line['eventId'];
                $registration->contact_id = $contactId;
                $registration->ticket_type_id = $line['typeId'];
                $registration->timeslot_start = $line['start'];
                $registration->quantity = $line['quantity'];
                $registration->selected_seat_ids = '[]';
                $typeMap = $priceMap = array();
                for ($i = 1; $i <= $line['quantity']; $i++) {
                    $typeMap['GA-' . $i] = $line['typeId'];
                    $priceMap['GA-' . $i] = $line['type']['price'];
                }
                $registration->selected_ticket_type_map = json_encode($typeMap);
                $registration->selected_ticket_price_map = json_encode($priceMap);
                $registration->assigned_seats_summary = 'General Admission x ' . $line['quantity'];
                $registration->registration_status = 'Confirmed';
                $registration->payment_method = $method;
                $registration->transaction_id = $reference;
                $registration->payment_gateway = 'Staff';
                $registration->checkout_fee = $lineFee;
                $registration->checkout_total = round($line['subtotal'] + $lineFee, 2);
                $registration->amount_paid = $registration->checkout_total;
                if (!$registration->save() || empty($registration->id)) {
                    throw new RuntimeException('Unable to save registration.');
                }
                $ids[] = (string) $registration->id;
            }
        } catch (Throwable $e) {
            $failures = array();
            foreach ($registrations as $registration) {
                if (empty($registration->id)) {
                    continue;
                }
                try {
                    $registration->registration_status = 'Cancelled';
                    if (!$registration->save()) {
                        throw new RuntimeException('Save failed.');
                    }
                } catch (Throwable $cleanup) {
                    $failures[] = (string) $registration->id;
                }
            }
            throw new RuntimeException($e->getMessage() . ($failures
                ? ' Cancellation failed for registrations: ' . implode(', ', $failures) . '. Check these records immediately.'
                : ' Created registrations were cancelled.'));
        }
        return $ids;
    }

    public function display()
    {
        global $app_list_strings;
        echo '<div style="padding:15px"><h2>Register by Timeslot</h2>';
        if ($this->error !== '') {
            echo '<div role="alert">' . $this->h($this->error) . '</div>';
        }
        if ($this->completed) {
            echo '<div role="status">Registrations created: ';
            foreach ($this->completed as $id) {
                echo '<a href="index.php?module=ev_Registrations&amp;action=DetailView&amp;record=' . $this->h($id) . '">' . $this->h($id) . '</a> ';
            }
            echo '</div></div>';
            return;
        }
        try {
            $day = $this->selectedDate();
        } catch (RuntimeException $e) {
            if ($this->error !== $e->getMessage()) {
                echo '<div role="alert">' . $this->h($e->getMessage()) . '</div>';
            }
            echo '<p><a href="index.php?module=ev_Registrations&amp;action=TimeslotRegister">Return to today</a></p></div>';
            return;
        }
        echo '<form method="get" id="timeslot-date-form" action="index.php">';
        echo '<input type="hidden" name="module" value="ev_Registrations"><input type="hidden" name="action" value="TimeslotRegister">';
        echo '<p><label>Date <input type="date" name="timeslot_date" required value="' . $this->h($day->format('Y-m-d')) . '"></label> ';
        echo '<button type="submit" class="button">Show date</button></p></form>';
        try {
            $events = $this->catalog($day);
            $fees = CRMEventFees::forPurchase(CRMEventFees::settings(), 'single');
        } catch (Throwable $e) {
            echo '<div role="alert">' . $this->h($e->getMessage()) . '</div></div>';
            return;
        }
        if (empty($_SESSION['crmevent_timeslot_register_token'])) {
            $_SESSION['crmevent_timeslot_register_token'] = bin2hex(random_bytes(32));
        }
        echo '<form method="post" id="timeslot-register" action="index.php?module=ev_Registrations&amp;action=TimeslotRegister">';
        echo '<input type="hidden" name="timeslot_register_token" value="' . $this->h($_SESSION['crmevent_timeslot_register_token']) . '">';
        echo '<input type="hidden" name="timeslot_date" value="' . $this->h($day->format('Y-m-d')) . '">';
        if (ACLController::checkAccess('Contacts', 'view', true)) {
            echo '<p><label>Contact (optional) <input id="contact_name" name="contact_name" readonly value="' . $this->h($_POST['contact_name'] ?? '') . '"></label>';
            echo '<input id="contact_id" name="contact_id" type="hidden" value="' . $this->h($_POST['contact_id'] ?? '') . '"> ';
            echo '<button type="button" class="button" onclick="openTimeslotContact()">Select Contact</button> ';
            echo '<button type="button" class="button" id="clear-timeslot-contact">Clear Contact</button></p>';
        }
        $this->renderEventColumns($events);
        echo '<p><label>Payment method <select name="payment_method">';
        foreach ($app_list_strings['ev_payment_method_list'] as $value => $label) {
            echo '<option value="' . $this->h($value) . '"' . (($_POST['payment_method'] ?? '') === $value ? ' selected' : '') . '>' . $this->h($label) . '</option>';
        }
        echo '</select></label> <label>Manual payment reference <input name="transaction_id" maxlength="128" value="' . $this->h($_POST['transaction_id'] ?? '') . '"></label></p>';
        echo '<p id="timeslot-total" role="status"></p><button class="button primary" style="min-height:44px" type="submit">Record payment and register</button></form></div>';
        $this->renderScript($fees);
    }

    private function renderEventColumns(array $events): void
    {
        $columnNumber = 0;
        echo '<style>
            #timeslot-register .slot-open[aria-expanded="true"], #timeslot-register .slot-open[data-selected="1"] { background:#075985; color:#fff; border-color:#075985; }
            #timeslot-register .slot-type-open { background:#ede9fe; color:#4c1d95; border-color:#6b21a8; }
            #timeslot-register .slot-type-open[aria-expanded="true"], #timeslot-register .slot-type[data-selected="1"] .slot-type-open { background:#6b21a8; color:#fff; border-color:#6b21a8; }
            #timeslot-register .slot-quantity { background:#ccfbf1; color:#134e4a; border:2px solid #0f766e; padding:6px; }
        </style>';
        echo '<noscript><p role="alert">JavaScript is required to select timeslots and ticket types.</p></noscript>';
        if (!$events) {
            echo '<p>No available timeslots for configured events on this date.</p>';
        }
        echo '<div style="display:flex;gap:12px;overflow-x:auto;align-items:flex-start">';
        foreach ($events as $eventId => $event) {
            $columnNumber++;
            $slotNumber = 0;
            echo '<section class="timeslot-event" aria-labelledby="slot-event-' . $columnNumber
                . '" style="min-width:260px;max-width:380px;border:1px solid #ccc;padding:12px"><h3 id="slot-event-'
                . $columnNumber . '">' . $this->h($event['name']) . '</h3><p>Choose a timeslot:</p>';
            foreach ($event['slots'] as $start => $slot) {
                $slotNumber++;
                $panelId = 'slot-panel-' . $columnNumber . '-' . $slotNumber;
                $remaining = max(0, (int) $slot['remaining']);
                $postedTypes = $_POST['qty'][$eventId][$start] ?? array();
                $postedTypes = is_array($postedTypes) ? $postedTypes : array();
                $hasSelection = false;
                foreach ($event['types'] as $typeId => $type) {
                    $value = $postedTypes[$typeId] ?? '0';
                    $hasSelection = $hasSelection || (is_scalar($value) && is_numeric($value) && (float) $value > 0);
                }
                echo '<div style="margin-bottom:8px"><button type="button" class="button slot-open" aria-controls="'
                    . $panelId . '" aria-expanded="false" style="min-width:100%;min-height:48px;white-space:normal"'
                    . ($remaining === 0 ? ' disabled' : '') . '>' . $this->h($slot['label']) . ' ('
                    . $remaining . ' remaining) <span class="slot-count"></span></button>';
                if ($remaining === 0 && $hasSelection) {
                    echo '<p role="alert">This timeslot is full. Remove these tickets or choose another timeslot.</p>';
                    echo '<button type="button" class="button slot-open" aria-controls="' . $panelId
                        . '" aria-expanded="false" style="min-height:44px">Review selected tickets for '
                        . $this->h($slot['label']) . '</button>';
                }
                echo '<div id="' . $panelId . '" class="slot-panel" hidden data-has-selection="'
                    . ($hasSelection ? '1' : '0') . '"><p>Choose a ticket type for ' . $this->h($slot['label']) . ':</p>';
                $typeNumber = 0;
                foreach ($event['types'] as $typeId => $type) {
                    $typeNumber++;
                    $quantityId = $panelId . '-type-' . $typeNumber;
                    $name = 'qty[' . $eventId . '][' . $start . '][' . $typeId . ']';
                    $value = $postedTypes[$typeId] ?? '0';
                    $value = is_scalar($value) ? (string) $value : '0';
                    $quantityLabel = $type['name'] . ', ' . $slot['label'] . ', ' . $event['name'];
                    $limit = $remaining === 0 ? max(0, min(1000, (int) $value)) : 1000;
                    echo '<div class="slot-type"><button type="button" class="button slot-type-open" aria-controls="'
                        . $quantityId . '" aria-expanded="false" style="min-width:100%;min-height:48px;white-space:normal">'
                        . $this->h($type['name']) . ' ($' . number_format($type['price'], 2) . ')'
                        . ' <span class="slot-type-count"></span></button>';
                    echo '<div id="' . $quantityId . '" class="slot-quantity" hidden>';
                    echo '<button type="button" class="button slot-adjust" data-step="-1" aria-label="'
                        . $this->h('Remove one ' . $quantityLabel) . '" style="min-width:44px;min-height:44px">−</button> ';
                    echo '<input type="number" min="0" max="' . $limit . '" step="1" style="width:70px;min-height:44px" aria-label="'
                        . $this->h('Quantity for ' . $quantityLabel) . '" name="' . $this->h($name)
                        . '" data-name="' . $this->h($name) . '" value="' . $this->h($value) . '" data-price="'
                        . $type['price'] . '" data-excluded="' . ($event['exclude_fees'] ? '1' : '0') . '"> ';
                    echo '<button type="button" class="button slot-adjust" data-step="1" aria-label="'
                        . $this->h('Add one ' . $quantityLabel) . '" style="min-width:44px;min-height:44px"'
                        . ($remaining === 0 ? ' disabled' : '') . '>+</button></div></div>';
                }
                echo '</div></div>';
            }
            echo '</section>';
        }
        echo '</div>';
        $unavailable = array();
        $posted = $_POST['qty'] ?? array();
        foreach (is_array($posted) ? $posted : array() as $eventId => $slots) {
            if (!is_string($eventId) || !preg_match('/^[a-zA-Z0-9-]+$/', $eventId) || !is_array($slots)) {
                continue;
            }
            foreach ($slots as $start => $types) {
                if (!is_string($start) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $start) || !is_array($types)) {
                    continue;
                }
                foreach ($types as $typeId => $quantity) {
                    if (!is_string($typeId) || !preg_match('/^[a-zA-Z0-9-]+$/', $typeId)
                        || !is_string($quantity) || !ctype_digit($quantity) || (int) $quantity < 1 || (int) $quantity > 1000
                        || (isset($events[$eventId]['slots'][$start]) && isset($events[$eventId]['types'][$typeId]))) {
                        continue;
                    }
                    $unavailable[] = array($eventId, $start, $typeId, $quantity);
                }
            }
        }
        if ($unavailable) {
            echo '<div role="alert"><h3>Unavailable selections</h3><p>These selections are no longer available. Remove them before checkout.</p>';
            foreach ($unavailable as $line) {
                list($eventId, $start, $typeId, $quantity) = $line;
                $description = $quantity . ' × ' . $typeId . ', ' . $start . ' UTC, ' . $eventId;
                echo '<p class="unavailable-selection">' . $this->h($description)
                    . ' <input type="hidden" name="' . $this->h('qty[' . $eventId . '][' . $start . '][' . $typeId . ']')
                    . '" value="' . $this->h($quantity) . '"><button type="button" class="button remove-unavailable"'
                    . ' style="min-height:44px" aria-label="' . $this->h('Remove ' . $description) . '">Remove</button></p>';
            }
            echo '</div>';
        }
    }

    private function renderScript(array $fees): void
    {
        echo '<script>var timeslotFees=' . json_encode($fees, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
        echo <<<'HTML'
<script>
function openTimeslotContact() {
    open_popup('Contacts', 600, 400, '', true, false, {
        call_back_function: 'set_return', form_name: 'timeslot-register',
        field_to_name_array: {id: 'contact_id', name: 'contact_name'}
    }, 'single', true);
}
(function () {
    var form = document.getElementById('timeslot-register');
    function openType(button) {
        var panel = button.closest('.slot-panel');
        panel.querySelectorAll('.slot-type-open').forEach(function (other) {
            other.setAttribute('aria-expanded', other === button ? 'true' : 'false');
            document.getElementById(other.getAttribute('aria-controls')).hidden = other !== button;
        });
    }
    function openSlot(button, restoring) {
        var column = button.closest('.timeslot-event');
        var id = button.getAttribute('aria-controls');
        if (!restoring) {
            var otherInputs = Array.prototype.filter.call(column.querySelectorAll('.slot-panel input[data-price]'), function (input) {
                return input.closest('.slot-panel').id !== id && Number(input.value) > 0;
            });
            if (otherInputs.length && !confirm('Choosing another timeslot will remove tickets selected for this event. Continue?')) return;
            otherInputs.forEach(function (input) { input.value = '0'; });
        }
        column.querySelectorAll('.slot-open').forEach(function (other) {
            other.setAttribute('aria-expanded', other === button ? 'true' : 'false');
        });
        column.querySelectorAll('.slot-panel').forEach(function (panel) {
            panel.hidden = panel.id !== id;
        });
        var panel = document.getElementById(id);
        var selected = Array.prototype.find.call(panel.querySelectorAll('input[data-price]'), function (input) {
            return Number(input.value) > 0;
        });
        if (selected) openType(selected.closest('.slot-type').querySelector('.slot-type-open'));
        if (!restoring) update();
    }
    function update() {
        var subtotal = 0, eligible = 0, count = 0;
        form.querySelectorAll('input[data-price]').forEach(function (input) {
            var n = Math.max(0, Number(input.value) || 0), amount = n * Number(input.dataset.price);
            if (n > 0) input.name = input.dataset.name;
            else input.removeAttribute('name');
            input.closest('.slot-type').querySelector('.slot-type-count').textContent = n ? '(' + n + ' selected)' : '';
            input.closest('.slot-type').dataset.selected = n > 0 ? '1' : '0';
            subtotal += amount;
            if (input.dataset.excluded !== '1') { eligible += amount; count += n; }
        });
        form.querySelectorAll('.slot-panel').forEach(function (panel) {
            var n = 0;
            panel.querySelectorAll('input[data-price]').forEach(function (input) {
                n += Math.max(0, Number(input.value) || 0);
            });
            var button = panel.parentNode.querySelector('.slot-open .slot-count');
            if (button) button.textContent = n ? '(' + n + ' selected)' : '';
            panel.parentNode.querySelectorAll('.slot-open').forEach(function (slotButton) {
                slotButton.dataset.selected = n > 0 ? '1' : '0';
            });
        });
        var ticket = timeslotFees.ticket, transaction = timeslotFees.transaction;
        var fee = count ? Math.round((ticket.type === 'percent' ? eligible * ticket.value / 100 : count * ticket.value) * 100) / 100
            + Math.round((transaction.type === 'percent' ? eligible * transaction.value / 100 : transaction.value) * 100) / 100 : 0;
        document.getElementById('timeslot-total').textContent = 'Suggested total: ' + (subtotal + fee).toFixed(2) + ' (fees: ' + fee.toFixed(2) + '). Record payment manually.'
            + (form.querySelector('.unavailable-selection') ? ' Total excludes unavailable selections; remove them before checkout.' : '');
    }
    form.addEventListener('click', function (e) {
        var button = e.target.closest('button');
        if (!button || button.disabled) return;
        if (button.classList.contains('remove-unavailable')) {
            var group = button.closest('[role=alert]');
            button.closest('.unavailable-selection').remove();
            if (group && !group.querySelector('.unavailable-selection')) group.remove();
            update();
        } else if (button.classList.contains('slot-open')) {
            openSlot(button);
        } else if (button.classList.contains('slot-type-open')) {
            openType(button);
        } else if (button.classList.contains('slot-adjust')) {
            var input = button.parentNode.querySelector('input[type=number]');
            input.value = Math.max(0, Math.min(Number(input.max), (Number(input.value) || 0) + Number(button.dataset.step)));
            update();
        } else if (button.id === 'clear-timeslot-contact') {
            document.getElementById('contact_id').value = '';
            document.getElementById('contact_name').value = '';
        }
    });
    form.addEventListener('input', update);
    form.addEventListener('submit', function (e) {
        update();
        if (form.querySelector('.unavailable-selection')) {
            e.preventDefault();
            alert('Remove unavailable selections before checkout.');
            return;
        }
        var multipleSlots = Array.prototype.some.call(form.querySelectorAll('.timeslot-event'), function (column) {
            return Array.prototype.filter.call(column.querySelectorAll('.slot-panel'), function (panel) {
                return Array.prototype.some.call(panel.querySelectorAll('input[data-price]'), function (input) {
                    return Number(input.value) > 0;
                });
            }).length > 1;
        });
        if (multipleSlots) {
            e.preventDefault();
            alert('Choose only one timeslot per event.');
            return;
        }
        if (form.querySelectorAll('input[data-price][name]').length > 500) {
            e.preventDefault();
            alert('Select no more than 500 ticket lines per checkout.');
        }
    });
    form.querySelectorAll('.timeslot-event').forEach(function (column) {
        var panel = column.querySelector('.slot-panel[data-has-selection="1"]');
        if (!panel) return;
        var button = Array.prototype.find.call(column.querySelectorAll('.slot-open'), function (candidate) {
            return !candidate.disabled && candidate.getAttribute('aria-controls') === panel.id;
        });
        if (button) openSlot(button, true);
    });
    var dateForm = document.getElementById('timeslot-date-form');
    if (dateForm) {
        dateForm.addEventListener('submit', function (e) {
            var contact = document.getElementById('contact_id');
            var reference = form.querySelector('input[name="transaction_id"]');
            var selected = form.querySelector('input[data-price][name], .unavailable-selection')
                || (contact && contact.value) || (reference && reference.value);
            if (selected && !confirm('Changing the date will discard the current checkout. Continue?')) e.preventDefault();
        });
    }
    update();
})();
</script>
HTML;
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
