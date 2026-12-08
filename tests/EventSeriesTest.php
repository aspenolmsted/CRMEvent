<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());
require_once __DIR__ . '/../modules/ev_Programs/views/view.createeventseries.php';
require_once __DIR__ . '/../modules/ev_Programs/language/en_us.lang.php';

class ACLController
{
    public static $eventEdit = true;

    public static function checkAccess($module, $action, $owner)
    {
        return $module !== 'FP_events' || self::$eventEdit;
    }

    public static function displayNoAccess()
    {
    }
}

function sugar_die($message)
{
    throw new RuntimeException('Access denied: ' . $message);
}

class TestProgram
{
    public $id = 'program-1';
    public $name = 'Concert';
    public $deleted = false;
    public $allowed = true;

    public function ACLAccess($action)
    {
        return $this->allowed;
    }
}

class TestEvent
{
    public function save()
    {
        if (BeanFactory::$failAfter !== null && count(BeanFactory::$saved) >= BeanFactory::$failAfter) {
            throw new RuntimeException('Simulated save failure');
        }
        BeanFactory::$saved[] = clone $this;
        return 'event-' . count(BeanFactory::$saved);
    }
}

class BeanFactory
{
    public static $program;
    public static $saved = [];
    public static $failAfter;

    public static function getBean($module, $id)
    {
        return $id === self::$program->id ? self::$program : null;
    }

    public static function newBean($module)
    {
        return new TestEvent();
    }
}

class TestTimeDate
{
    public function tzUser(DateTime $date)
    {
        return $date->setTimezone(new DateTimeZone('America/New_York'));
    }

    public function asDb(DateTime $date)
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

class TestLog
{
    public $messages = [];

    public function error($message)
    {
        $this->messages[] = $message;
    }
}

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalid($date1, $date2, $time1, $time2, $expected)
{
    try {
        EventSeries::build($date1, $date2, $time1, $time2, new DateTimeZone('America/New_York'));
    } catch (InvalidArgumentException $e) {
        check($e->getMessage() === $expected, 'Wrong validation error');
        return;
    }
    throw new RuntimeException('Expected validation failure: ' . $expected);
}

expectInvalid('2026-02-30', '2026-03-02', '10:00', '11:00', 'LBL_SERIES_INVALID_DATE');
expectInvalid('2026-03-02', '2026-03-01', '10:00', '11:00', 'LBL_SERIES_INVALID_DATE');
expectInvalid('2026-03-01', '2026-03-01', '23:00', '01:00', 'LBL_SERIES_INVALID_TIME');
expectInvalid('2026-03-07', '2026-03-09', '02:30', '04:00', 'LBL_SERIES_INVALID_LOCAL_TIME');
check(count(EventSeries::build('2028-02-29', '2028-02-29', '10:00', '11:00', new DateTimeZone('UTC'))) === 1, 'Single-day series failed');

BeanFactory::$program = new TestProgram();
$timedate = new TestTimeDate();
$current_user = (object) ['id' => 'user-1'];
$log = new TestLog();
$_SESSION = [];
$_REQUEST = ['record' => 'program-1'];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$view = new ev_ProgramsViewCreateEventSeries();
$view->preDisplay();
ob_start();
$view->display();
$form = ob_get_clean();
check(strpos($form, 'Create Event Series') !== false, 'Series form missing');
$token = $_SESSION['ev_event_series_token'];

$_REQUEST = ['return_id' => 'program-1'];
$nativeView = new ev_ProgramsViewCreateEventSeries();
$nativeView->preDisplay();
ob_start();
$nativeView->display();
$nativeForm = ob_get_clean();
check(strpos($nativeForm, 'name="record" value="program-1"') !== false, 'SuiteCRM 8 parent record was not passed to the form');
$token = $_SESSION['ev_event_series_token'];
$_REQUEST = ['record' => 'program-1'];

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'series_token' => $token,
    'start_date' => '2026-03-07',
    'end_date' => '2026-03-09',
    'start_time' => '10:00',
    'end_time' => '11:30',
];
$view = new ev_ProgramsViewCreateEventSeries();
$view->preDisplay();
ob_start();
$view->display();
$result = ob_get_clean();
check(count(BeanFactory::$saved) === 3, 'Expected one event per day');
check(strpos($result, 'Events created: 3.') !== false, 'Missing success message');
check(BeanFactory::$saved[0]->name === 'Concert 2026-03-07', 'Incorrect event name');
check(BeanFactory::$saved[2]->name === 'Concert 2026-03-09', 'Missing inclusive end date');
check(BeanFactory::$saved[0]->date_start === '2026-03-07 15:00:00', 'Incorrect pre-DST time');
check(BeanFactory::$saved[1]->date_start === '2026-03-08 14:00:00', 'Incorrect post-DST time');
check(BeanFactory::$saved[1]->date_end === '2026-03-08 15:30:00', 'Incorrect end time');
check(BeanFactory::$saved[1]->duration_hours === 1 && BeanFactory::$saved[1]->duration_minutes === 30, 'Incorrect duration');
check(BeanFactory::$saved[1]->program_id_c === 'program-1' && BeanFactory::$saved[1]->assigned_user_id === 'user-1', 'Incorrect event ownership or program');

$view = new ev_ProgramsViewCreateEventSeries();
$view->preDisplay();
ob_start();
$view->display();
$replay = ob_get_clean();
check(count(BeanFactory::$saved) === 3 && strpos($replay, 'expired') !== false, 'Replay was not rejected');

$_SESSION['ev_event_series_token'] = 'validation-token';
$_POST['series_token'] = 'validation-token';
$_POST['start_time'] = '02:30';
$_POST['end_time'] = '04:00';
$view = new ev_ProgramsViewCreateEventSeries();
$view->preDisplay();
ob_start();
$view->display();
$invalid = ob_get_clean();
check(count(BeanFactory::$saved) === 3 && strpos($invalid, 'does not exist') !== false, 'Invalid series saved events');

BeanFactory::$saved = [];
BeanFactory::$failAfter = 1;
$_SESSION['ev_event_series_token'] = 'failure-token';
$_POST['series_token'] = 'failure-token';
$_POST['start_time'] = '10:00';
$_POST['end_time'] = '11:00';
$view = new ev_ProgramsViewCreateEventSeries();
$view->preDisplay();
ob_start();
$view->display();
$failed = ob_get_clean();
check(count(BeanFactory::$saved) === 1 && strpos($failed, '1 confirmed saves') !== false, 'Partial failure not reported');
check(count($log->messages) === 1 && strpos($failed, 'type="submit"') === false, 'Partial failure was not logged or could be resubmitted');

ACLController::$eventEdit = false;
try {
    (new ev_ProgramsViewCreateEventSeries())->preDisplay();
    throw new RuntimeException('Event edit access was not enforced');
} catch (RuntimeException $e) {
    check(strpos($e->getMessage(), 'Access denied') === 0, 'Unexpected access error');
}

echo "Event series tests passed\n";
