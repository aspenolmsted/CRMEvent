<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . dirname(__DIR__) . PATH_SEPARATOR . get_include_path());

class StaffTestAdmin
{
    public static $stored;
    public static $timezone;
    public $settings = array();
    public function retrieveSettings($category, $clean = false)
    {
        $this->settings = self::$stored === null ? array() : array('crmevent_staff_timeslot_events' => self::$stored);
        if (self::$timezone !== null) {
            $this->settings['crmevent_timeslot_timezone'] = self::$timezone;
        }
        return $this;
    }
    public function saveSetting($category, $name, $value) {
        if ($name === 'timeslot_timezone') {
            self::$timezone = $value;
        } else {
            self::$stored = $value;
        }
    }
}

#[AllowDynamicProperties]
class StaffTestRegistration
{
    public static $saved = array();
    public static $failSecond = false;
    public static $failCleanup = false;
    public $id;

    public function save()
    {
        if ($this->registration_status === 'Cancelled') {
            if (self::$failCleanup && $this->id === 'reg-1') {
                throw new RuntimeException('cleanup error');
            }
            self::$saved[$this->id]['status'] = 'Cancelled';
            return $this->id;
        }
        $this->id = 'reg-' . (count(self::$saved) + 1);
        self::$saved[$this->id] = array(
            'fee' => $this->checkout_fee, 'total' => $this->checkout_total,
            'slot' => $this->timeslot_start, 'quantity' => $this->quantity,
            'seats' => $this->selected_seat_ids, 'status' => $this->registration_status,
            'contact_id' => $this->contact_id, 'name' => $this->name,
        );
        if (self::$failSecond && $this->id === 'reg-2') {
            throw new RuntimeException('capacity changed');
        }
        return $this->id;
    }
}

class StaffCatalogDb
{
    public $dates = array();
    public $bookings = array();
    public $types = array();

    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (strpos($sql, 'SELECT date_start, date_end') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $match);
            return (object) array('rows' => array($this->dates[$match[1]]));
        }
        if (strpos($sql, 'SELECT timeslot_start, COALESCE') !== false) {
            preg_match("/event_id = '([^']+)'/", $sql, $match);
            return (object) array('rows' => $this->bookings[$match[1]] ?? array());
        }
        if (strpos($sql, 'SELECT tt.id FROM ev_ticket_types') !== false) {
            return (object) array('rows' => array_map(static function ($id) { return array('id' => $id); }, $this->types));
        }
        if (strpos($sql, 'SELECT id FROM ev_event_seats') !== false) {
            return (object) array('rows' => array());
        }
        throw new RuntimeException('Unexpected query: ' . $sql);
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}

class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}

class ACLController
{
    public static $allowContacts = true;
    public static function checkAccess($module, $action, $owner) {
        return $module !== 'Contacts' || self::$allowContacts;
    }
}

class BeanFactory
{
    public static $events = array();
    public static $types = array();
    public static function getBean($module, $id = null)
    {
        if ($module === 'Administration') {
            return new StaffTestAdmin();
        }
        if ($module === 'FP_events') {
            return self::$events[$id] ?? null;
        }
        if ($module === 'ev_TicketTypes') {
            return self::$types[$id] ?? null;
        }
        if ($module === 'Contacts' && $id === 'contact-1') {
            return new class {
                public $id = 'contact-1';
                public $name = 'Test';
                public function ACLAccess($action) { return true; }
            };
        }
        return null;
    }
    public static function newBean($module) { return new StaffTestRegistration(); }
}

require __DIR__ . '/../modules/ev_Registrations/views/view.timeslotregister.php';

$previousTimezone = date_default_timezone_get();
date_default_timezone_set('UTC');
StaffTestAdmin::$timezone = 'America/New_York';
$today = new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
$toDb = static function ($date) {
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
};
DBManagerFactory::$db = new StaffCatalogDb();
foreach (array('past', 'today', 'future', 'spanning', 'finished', 'full') as $id) {
    BeanFactory::$events[$id] = new class($id) {
        public $id;
        public $name;
        public $timeslot_enabled_c = 1;
        public $timeslot_start_c = '09:00';
        public $timeslot_end_c = '13:00';
        public $timeslot_interval_c = 15;
        public $timeslot_capacity_c = 10;
        public function __construct($id) { $this->id = $id; $this->name = ucfirst($id); }
        public function ACLAccess($action) { return true; }
    };
}
DBManagerFactory::$db->dates = array(
    'past' => array('date_start' => $toDb($today->modify('-2 days')), 'date_end' => $toDb($today->modify('-1 day'))),
    'today' => array('date_start' => $toDb($today), 'date_end' => $toDb($today)),
    'future' => array('date_start' => $toDb($today->modify('+1 day')), 'date_end' => $toDb($today->modify('+2 days'))),
    'spanning' => array('date_start' => $toDb($today->modify('-1 day')), 'date_end' => $toDb($today->modify('+1 day'))),
    'finished' => array('date_start' => $toDb($today), 'date_end' => $toDb($today)),
    'full' => array('date_start' => $toDb($today), 'date_end' => $toDb($today)),
);
BeanFactory::$events['past']->timeslot_start_c = '';
BeanFactory::$events['finished']->timeslot_end_c = '10:00';
BeanFactory::$events['full']->timeslot_start_c = '12:00';
BeanFactory::$events['full']->timeslot_end_c = '12:15';
$now = $today->setTime(12, 0);
$fullSlot = $toDb($today->setTime(12, 0));
DBManagerFactory::$db->bookings = array(
    'today' => array(array('timeslot_start' => $fullSlot, 'booked' => 10)),
    'full' => array(array('timeslot_start' => $fullSlot, 'booked' => 10)),
);
StaffTestAdmin::$stored = '["past","today","future","spanning","finished","full"]';
$catalog = new ReflectionMethod('ev_RegistrationsViewTimeslotregister', 'catalog');
$catalogEvents = $catalog->invoke(new ev_RegistrationsViewTimeslotregister(), $today, $now);
if (array_keys($catalogEvents) !== array('today', 'spanning')) {
    throw new RuntimeException('The staff catalog must omit finished and full events.');
}
DBManagerFactory::$db->types = array('mapped', 'empty');
foreach (array('mapped' => '{"Standard":12,"Premium":30}', 'empty' => '{}') as $id => $prices) {
    BeanFactory::$types[$id] = new class($id, $prices) {
        public $id;
        public $name;
        public $price = 99;
        public $seat_type_prices;
        public function __construct($id, $prices) { $this->id = $this->name = $id; $this->seat_type_prices = $prices; }
        public function ACLAccess($action) { return true; }
    };
}
$pricedCatalog = $catalog->invoke(new ev_RegistrationsViewTimeslotregister(), $today, $now);
if (($pricedCatalog['today']['types']['mapped']['price'] ?? null) !== 12.0
    || isset($pricedCatalog['today']['types']['empty'])) {
    throw new RuntimeException('Timeslot catalog did not use the Standard seat price or reject an empty map.');
}
DBManagerFactory::$db->types = array();
if (isset($catalogEvents['today']['slots'][$fullSlot])
    || isset($catalogEvents['today']['slots'][$toDb($today->setTime(11, 45))])
    || !isset($catalogEvents['today']['slots'][$toDb($today->setTime(12, 15))])
    || isset($catalogEvents['spanning']['slots'][$toDb($today->modify('+1 day')->setTime(9, 0))])) {
    throw new RuntimeException('The catalog did not filter ended, full, or other-day slots.');
}
$tomorrow = $today->modify('+1 day');
$futureEvents = $catalog->invoke(new ev_RegistrationsViewTimeslotregister(), $tomorrow, $now);
if (array_keys($futureEvents) !== array('future', 'spanning')
    || !isset($futureEvents['future']['slots'][$toDb($tomorrow->setTime(9, 0))])
    || isset($futureEvents['spanning']['slots'][$toDb($today->setTime(12, 15))])) {
    throw new RuntimeException('The selected date did not include future events and only that day\'s slots.');
}
$_POST = array('qty' => array('full' => array($fullSlot => array('type-1' => '2'))));
ob_start();
(new ReflectionMethod('ev_RegistrationsViewTimeslotregister', 'renderEventColumns'))
    ->invoke(new ev_RegistrationsViewTimeslotregister(), $catalogEvents);
$restored = ob_get_clean();
if (strpos($restored, 'Unavailable selections') === false
    || strpos($restored, 'qty[full][' . $fullSlot . '][type-1]') === false
    || strpos($restored, 'value="2"') === false) {
    throw new RuntimeException('A selection that became unavailable must be preserved for removal.');
}
$_POST = array();
BeanFactory::$events['today']->timeslot_capacity_c = 0;
try {
    $catalog->invoke(new ev_RegistrationsViewTimeslotregister(), $today, $now);
    throw new RuntimeException('Invalid current event configuration was accepted.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Event "Today"') === false
        || strpos($e->getMessage(), 'capacity per timeslot') === false) {
        throw $e;
    }
}
StaffTestAdmin::$stored = null;
$selectedDate = new ReflectionMethod('ev_RegistrationsViewTimeslotregister', 'selectedDate');
$_SERVER['REQUEST_METHOD'] = 'GET';
unset($_GET['timeslot_date']);
if ($selectedDate->invoke(new ev_RegistrationsViewTimeslotregister())->format('Y-m-d') !== $today->format('Y-m-d')) {
    throw new RuntimeException('The date selector did not default to today in the server timezone.');
}
$_GET['timeslot_date'] = $tomorrow->format('Y-m-d');
if ($selectedDate->invoke(new ev_RegistrationsViewTimeslotregister())->format('Y-m-d') !== $tomorrow->format('Y-m-d')) {
    throw new RuntimeException('The requested date was not retained.');
}
$_GET['timeslot_date'] = '2026-02-30';
try {
    $selectedDate->invoke(new ev_RegistrationsViewTimeslotregister());
    throw new RuntimeException('Invalid calendar date was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Choose a valid date.') {
        throw $e;
    }
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['timeslot_date'] = $tomorrow->format('Y-m-d');
if ($selectedDate->invoke(new ev_RegistrationsViewTimeslotregister())->format('Y-m-d') !== $tomorrow->format('Y-m-d')) {
    throw new RuntimeException('Checkout did not retain the selected date.');
}
unset($_POST['timeslot_date']);
try {
    $selectedDate->invoke(new ev_RegistrationsViewTimeslotregister());
    throw new RuntimeException('Checkout without a date was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Choose a valid date.') {
        throw $e;
    }
}
unset($_GET['timeslot_date'], $_SERVER['REQUEST_METHOD']);
StaffTestAdmin::$timezone = null;
date_default_timezone_set($previousTimezone);

$sugar_config['crmevent_fees'] = array(
    'ticket' => array('type' => 'fixed', 'value' => 2),
    'transaction' => array('type' => 'fixed', 'value' => 3),
);
$app_list_strings['ev_payment_method_list'] = array('Cash' => 'Cash');
$events = array(
    'event-1' => array('name' => 'One', 'exclude_fees' => false,
        'slots' => array('2026-12-01 10:00:00' => array('remaining' => 4)),
        'types' => array('type-1' => array('name' => 'Adult', 'price' => 10))),
    'event-2' => array('name' => 'Two', 'exclude_fees' => true,
        'slots' => array('2026-12-01 11:00:00' => array('remaining' => 4)),
        'types' => array('type-2' => array('name' => 'Child', 'price' => 5))),
);
$uxEvents = array(
    'event-1' => array('name' => 'One', 'exclude_fees' => false,
        'slots' => array(
            '2026-12-01 10:00:00' => array('label' => '10 AM', 'remaining' => 4),
            '2026-12-01 11:00:00' => array('label' => '11 AM', 'remaining' => 3),
            '2026-12-01 12:00:00' => array('label' => 'Noon', 'remaining' => 0)),
        'types' => array('type-1' => array('name' => 'Adult', 'price' => 10),
            'type-2' => array('name' => 'Child', 'price' => 5))),
    'event-2' => array('name' => 'Two', 'exclude_fees' => true,
        'slots' => array('2026-12-01 10:00:00' => array('label' => '10 AM', 'remaining' => 2)),
        'types' => array('type-1' => array('name' => 'Adult', 'price' => 7))),
);
$renderColumns = new ReflectionMethod('ev_RegistrationsViewTimeslotregister', 'renderEventColumns');
$renderScript = new ReflectionMethod('ev_RegistrationsViewTimeslotregister', 'renderScript');
$uxView = new ev_RegistrationsViewTimeslotregister();
$_POST = isset($_GET['restore']) || PHP_SAPI !== 'cli-server'
    ? array('qty' => array('event-1' => array('2026-12-01 12:00:00' => array('type-1' => '2'))))
    : array();
if (isset($_GET['orphan'])) {
    $_POST['qty']['event-1']['2026-12-01 09:00:00']['type-1'] = '2';
}
if (PHP_SAPI === 'cli-server' && isset($_GET['staff_ux_fixture'])) {
    echo '<!doctype html><html><body><form id="timeslot-date-form"><input name="timeslot_date" type="date"></form><form id="timeslot-register">';
    $renderColumns->invoke($uxView, $uxEvents);
    echo '<p id="timeslot-total"></p><button type="submit">Submit</button></form>';
    $renderScript->invoke($uxView, $sugar_config['crmevent_fees']);
    if (isset($_GET['selftest'])) {
        echo <<<'HTML'
<output id="interaction-test"></output>
<script>
(function () {
    var output = document.getElementById('interaction-test');
    function check(condition, message) { if (!condition) throw new Error(message); }
    function slot(id) {
        return document.querySelector('.slot-open:not([disabled])[aria-controls="' + id + '"]');
    }
    function add(id, type, count) {
        var panel = document.getElementById(id);
        var group = panel.querySelectorAll('.slot-type')[type];
        group.querySelector('.slot-type-open').click();
        check(!group.querySelector('.slot-quantity').hidden, 'Ticket controls did not open');
        for (var i = 0; i < count; i++) group.querySelector('[data-step="1"]').click();
    }
    try {
        var form = document.getElementById('timeslot-register');
        if (new URLSearchParams(location.search).has('orphan')) {
            var orphanName = 'qty[event-1][2026-12-01 09:00:00][type-1]';
            check(new FormData(form).get(orphanName) === '2', 'Unavailable selection was lost');
            window.alert = function () {};
            check(!form.dispatchEvent(new Event('submit', {bubbles: true, cancelable: true})), 'Unavailable selection allowed checkout');
            form.querySelector('.remove-unavailable').click();
            check(!new FormData(form).has(orphanName), 'Unavailable selection was not removed');
        } else if (new URLSearchParams(location.search).has('restore')) {
            var full = document.getElementById('slot-panel-1-3');
            check(!full.hidden, 'Restored full slot was not opened');
            check(document.querySelector('.slot-open[disabled][aria-controls="slot-panel-1-3"]'), 'Full slot is not disabled');
            check(full.querySelector('input').value === '2', 'Restored quantity was lost');
            check(full.querySelector('[data-step="1"]').disabled, 'Full slot permits increment');
            full.querySelector('[data-step="-1"]').click();
            full.querySelector('[data-step="-1"]').click();
            check(!new FormData(form).has('qty[event-1][2026-12-01 12:00:00][type-1]'), 'Removed tickets were submitted');
        } else {
            var first = slot('slot-panel-1-1');
            check(document.getElementById('slot-panel-1-1').hidden, 'Slot opened before selection');
            first.click();
            check(first.getAttribute('aria-expanded') === 'true', 'Slot did not open accessibly');
            var firstType = document.getElementById('slot-panel-1-1').querySelector('.slot-type-open');
            check(getComputedStyle(firstType).backgroundColor !== getComputedStyle(first).backgroundColor,
                'Ticket types are not visually distinct before selection');
            firstType.click();
            var quantityPanel = document.getElementById(firstType.getAttribute('aria-controls'));
            check(!quantityPanel.hidden && quantityPanel.querySelector('input').value === '0',
                'Quantity controls did not open at zero');
            check(getComputedStyle(quantityPanel).backgroundColor !== getComputedStyle(firstType).backgroundColor
                && getComputedStyle(quantityPanel).backgroundColor !== 'rgba(0, 0, 0, 0)',
                'Quantity controls are not visually distinct before selection');
            add('slot-panel-1-1', 0, 2);
            add('slot-panel-1-1', 1, 1);
            window.confirm = function () { return false; };
            check(!document.getElementById('timeslot-date-form').dispatchEvent(new Event('submit', {bubbles: true, cancelable: true})),
                'Changing the date discarded a checkout without confirmation');
            slot('slot-panel-1-2').click();
            check(document.getElementById('slot-panel-1-2').hidden, 'Cancelling a slot change did not preserve the selection');
            check(new FormData(form).get('qty[event-1][2026-12-01 10:00:00][type-1]') === '2', 'Cancelled slot change lost tickets');
            window.confirm = function () { return true; };
            slot('slot-panel-1-2').click();
            add('slot-panel-1-2', 0, 1);
            slot('slot-panel-2-1').click();
            add('slot-panel-2-1', 0, 1);
            var selectedSlot = slot('slot-panel-1-2');
            var selectedType = document.getElementById('slot-panel-1-2').querySelector('.slot-type-open');
            var selectedQuantity = document.getElementById('slot-panel-1-2').querySelector('.slot-quantity');
            check(getComputedStyle(selectedSlot).backgroundColor !== getComputedStyle(selectedType).backgroundColor,
                'Selected timeslot and ticket type colors are not distinct');
            check(getComputedStyle(selectedQuantity).backgroundColor !== getComputedStyle(selectedSlot).backgroundColor,
                'Selected ticket quantity has no distinct background');
            var data = new FormData(form);
            check(!data.has('qty[event-1][2026-12-01 10:00:00][type-1]'), 'Previous slot selection was not cleared');
            check(!data.has('qty[event-1][2026-12-01 10:00:00][type-2]'), 'Previous slot ticket types were not cleared');
            check(data.get('qty[event-1][2026-12-01 11:00:00][type-1]') === '1', 'Second slot selection lost');
            check(data.get('qty[event-2][2026-12-01 10:00:00][type-1]') === '1', 'Second event selection lost');
            check(document.getElementById('timeslot-total').textContent.includes('22.00 (fees: 5.00)'), 'Checkout total changed');
        }
        output.textContent = 'PASS';
    } catch (error) {
        output.textContent = 'FAIL: ' + error.message;
    }
})();
</script>
HTML;
    }
    echo '</body></html>';
    return;
}
ob_start();
$renderColumns->invoke($uxView, $uxEvents);
$columns = ob_get_clean();
if (strpos($columns, 'Noon (0 remaining)') === false
    || !preg_match('/<button[^>]*class="button slot-open"[^>]*disabled[^>]*>Noon/', $columns)
    || strpos($columns, 'Review selected tickets for Noon') === false
    || strpos($columns, 'aria-label="Quantity for Adult, Noon, One"') === false
    || strpos($columns, 'name="qty[event-1][2026-12-01 12:00:00][type-1]"') === false
    || strpos($columns, 'value="2"') === false) {
    throw new RuntimeException('Slot buttons or restored unavailable selections were not rendered correctly.');
}
$_POST = array('contact_id' => 'contact-1', 'payment_method' => 'Cash', 'transaction_id' => 'manual',
    'qty' => array('event-1' => array('2026-12-01 10:00:00' => array('type-1' => '2')),
        'event-2' => array('2026-12-01 11:00:00' => array('type-2' => '1'))));
$method = new ReflectionMethod('ev_RegistrationsViewTimeslotregister', 'checkout');
$view = new ev_RegistrationsViewTimeslotregister();
$ids = $method->invoke($view, $events);
if (count($ids) !== 2 || StaffTestRegistration::$saved['reg-1']['fee'] !== 7.0
    || StaffTestRegistration::$saved['reg-2']['fee'] !== 0.0
    || StaffTestRegistration::$saved['reg-1']['total'] !== 27.0
    || StaffTestRegistration::$saved['reg-2']['total'] !== 5.0
    || StaffTestRegistration::$saved['reg-1']['slot'] !== '2026-12-01 10:00:00'
    || StaffTestRegistration::$saved['reg-1']['seats'] !== '[]') {
    throw new RuntimeException('Multi-event checkout or fee allocation failed.');
}

StaffTestRegistration::$saved = array();
$events['event-1']['slots']['2026-12-01 10:30:00'] = array('remaining' => 4);
$_POST['qty']['event-1']['2026-12-01 10:30:00'] = array('type-1' => '1');
try {
    $method->invoke($view, $events);
    throw new RuntimeException('Multiple timeslots in one event were accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Choose only one timeslot per event.') {
        throw $e;
    }
}
unset($_POST['qty']['event-1']['2026-12-01 10:30:00']);
$events['event-1']['types']['type-3'] = array('name' => 'Second type', 'price' => 10);
$_POST['qty']['event-1']['2026-12-01 10:00:00']['type-3'] = '1';
$_POST['contact_id'] = '';
ACLController::$allowContacts = false;
$sugar_config['crmevent_fees'] = array(
    'ticket' => array('type' => 'percent', 'value' => 10),
    'transaction' => array('type' => 'percent', 'value' => 5),
);
$ids = $method->invoke($view, $events);
if (count($ids) !== 3 || StaffTestRegistration::$saved['reg-1']['fee'] !== 4.5
    || StaffTestRegistration::$saved['reg-2']['fee'] !== 0.0
    || StaffTestRegistration::$saved['reg-3']['fee'] !== 0.0
    || StaffTestRegistration::$saved['reg-1']['contact_id'] !== ''
    || StaffTestRegistration::$saved['reg-1']['name'] !== 'One'
    || array_sum(array_column(StaffTestRegistration::$saved, 'total')) !== 39.5) {
    throw new RuntimeException('Optional contact, multiple ticket types, or percentage fees failed.');
}
unset($_POST['qty']['event-1']['2026-12-01 10:00:00']['type-3']);
$_POST['contact_id'] = 'contact-1';
try {
    $method->invoke($view, $events);
    throw new RuntimeException('An inaccessible contact was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Contact not found.') {
        throw $e;
    }
}
ACLController::$allowContacts = true;
$sugar_config['crmevent_fees'] = array(
    'ticket' => array('type' => 'fixed', 'value' => 2),
    'transaction' => array('type' => 'fixed', 'value' => 3),
);
StaffTestRegistration::$saved = array();
StaffTestRegistration::$failSecond = true;
try {
    $method->invoke($view, $events);
    throw new RuntimeException('Expected capacity failure.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'capacity changed') === false
        || StaffTestRegistration::$saved['reg-1']['status'] !== 'Cancelled'
        || StaffTestRegistration::$saved['reg-2']['status'] !== 'Cancelled') {
        throw $e;
    }
}
StaffTestRegistration::$saved = array();
StaffTestRegistration::$failCleanup = true;
try {
    $method->invoke($view, $events);
    throw new RuntimeException('Expected cleanup failure.');
} catch (RuntimeException $e) {
    if (strpos($e->getMessage(), 'Cancellation failed for registrations: reg-1') === false) {
        throw $e;
    }
}
$_POST['qty']['event-1']['2026-12-01 10:00:00']['type-1'] = '-1';
try {
    $method->invoke($view, $events);
    throw new RuntimeException('Invalid quantity accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid ticket quantity.') {
        throw $e;
    }
}

$slots = array(array('start' => '2026-12-01 10:00:00', 'remaining' => 0));
if (CRMEventStaffTimeslots::selection($slots, '2026-12-01 10:00:00', '2026-12-01 10:00:00') !== '2026-12-01 10:00:00'
    || CRMEventStaffTimeslots::selection(array(), 'old', 'old') !== 'old') {
    throw new RuntimeException('Existing slot selection was not preserved.');
}
try {
    CRMEventStaffTimeslots::selection($slots, '2026-12-01 10:00:00');
    throw new RuntimeException('Full slot accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'The selected timeslot is no longer available.') {
        throw $e;
    }
}
CRMEventStaffTimeslots::saveEvents(array('event-2', 'event-1'));
if (CRMEventStaffTimeslots::configuredEvents() !== array('event-2', 'event-1')) {
    throw new RuntimeException('Configured event order was not preserved.');
}
CRMEventStaffTimeslots::saveTimezone('America/New_York');
if (CRMEventTimeslots::timezone()->getName() !== 'America/New_York') {
    throw new RuntimeException('The shared timeslot timezone was not saved.');
}
try {
    CRMEventStaffTimeslots::saveTimezone('invalid/timezone');
    throw new RuntimeException('An invalid timezone was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Choose a valid timeslot timezone.') {
        throw $e;
    }
}
try {
    CRMEventStaffTimeslots::saveEvents(array('event-1', 'invalid event'));
    throw new RuntimeException('Invalid event ID accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid event selection.') {
        throw $e;
    }
}
StaffTestAdmin::$stored = '["event-1","bad id"]';
try {
    CRMEventStaffTimeslots::configuredEvents();
    throw new RuntimeException('Invalid saved event IDs were ignored.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid timeslot screen settings.') {
        throw $e;
    }
}
require __DIR__ . '/../manifest.php';
$copies = array_column($installdefs['copy'], 'to');
$languageSources = array_column($installdefs['language'], 'from');
if (!in_array('custom/Extension/modules/Administration/Ext/Administration/crmevent_timeslots.php', $copies, true)
    || !in_array('<basepath>/custom/Extension/modules/Administration/Ext/Language/en_us.crmevent_fees.php', $languageSources, true)) {
    throw new RuntimeException('The staff timeslot settings are missing from the installer.');
}
echo "Staff timeslot checkout tests passed\n";
