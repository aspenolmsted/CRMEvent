<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());

class SettingsTestDb
{
    public $query;
    public $rows = array();

    public function query($sql)
    {
        $this->query = $sql;
        if (stripos($sql, 'fp_events_cstm') !== false) {
            return false;
        }
        $this->rows = array(array('id' => 'timed'), array('id' => 'untimed'), array('id' => 'private'));
        return true;
    }

    public function fetchByAssoc($result)
    {
        return array_shift($this->rows);
    }
}

class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}

class BeanFactory
{
    public static $settings = array();
    public static function getBean($module, $id = null)
    {
        if ($module === 'Administration') {
            return new class {
                public $settings = array();
                public function retrieveSettings($category, $clean = false) { $this->settings = BeanFactory::$settings; return $this; }
                public function saveSetting($category, $name, $value) { BeanFactory::$settings['crmevent_' . $name] = $value; }
            };
        }
        return new class($id) {
            public $id;
            public $name;
            public $timeslot_enabled_c;
            public function __construct($id)
            {
                $this->id = $id;
                $this->name = ucfirst($id);
                $this->timeslot_enabled_c = $id !== 'untimed';
            }
            public function ACLAccess($action) { return $this->id !== 'private'; }
        };
    }
}

function is_admin($user) { return true; }

require __DIR__ . '/../modules/ev_PackageSubscriptions/views/view.timeslotsettings.php';
DBManagerFactory::$db = new SettingsTestDb();
$events = (new ReflectionMethod('ev_PackageSubscriptionsViewTimeslotsettings', 'events'))
    ->invoke(new ev_PackageSubscriptionsViewTimeslotsettings());
if ($events !== array('timed' => 'Timed')
    || strpos(DBManagerFactory::$db->query, 'NOT EXISTS') === false) {
    throw new RuntimeException('Staff settings must list only accessible timed GA events.');
}

$_SESSION['crmevent_timeslot_settings_token'] = 'test-token';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array('timeslot_settings_token' => 'test-token', 'position' => array('timed' => '1'), 'timeslot_timezone' => 'America/New_York');
BeanFactory::$settings['crmevent_timeslot_timezone'] = 'UTC';
$view = new ev_PackageSubscriptionsViewTimeslotsettings();
$view->preDisplay();
if (BeanFactory::$settings['crmevent_timeslot_timezone'] !== 'UTC') {
    throw new RuntimeException('An unconfirmed timezone change was saved.');
}
$_POST['confirm_timezone_change'] = '1';
$view = new ev_PackageSubscriptionsViewTimeslotsettings();
$view->preDisplay();
if (BeanFactory::$settings['crmevent_timeslot_timezone'] !== 'America/New_York') {
    throw new RuntimeException('A confirmed timezone change was not saved.');
}

ob_start();
$view->display();
$html = ob_get_clean();
$timezonePosition = strpos($html, 'confirm_timezone_change');
$orderPosition = strpos($html, 'Enter an order number to show an event');
$eventPosition = strpos($html, 'name="position[timed]"');
if ($timezonePosition === false || $orderPosition === false || $eventPosition === false
    || $timezonePosition >= $orderPosition || $orderPosition >= $eventPosition) {
    throw new RuntimeException('Event ordering instructions must appear after the timezone settings and before the events.');
}

echo "Staff timeslot settings tests passed\n";
