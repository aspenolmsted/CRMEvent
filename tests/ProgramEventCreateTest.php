<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());
require_once __DIR__ . '/../modules/ev_Programs/views/view.createprogramevent.php';
require_once __DIR__ . '/../modules/ev_Programs/language/en_us.lang.php';

class ACLController
{
    public static $allowed = true;
    public static function checkAccess($module, $action, $owner) { return self::$allowed; }
    public static function displayNoAccess() {}
}
function sugar_die($message) { throw new RuntimeException('Access denied: ' . $message); }
class BeanFactory
{
    public static $program;
    public static function getBean($module, $id) { return $id === self::$program->id ? self::$program : null; }
}
class TestProgram
{
    public $id = 'program-1';
    public $name = 'Concert & Music';
    public $deleted = false;
    public $allowed = true;
    public function ACLAccess($action) { return $this->allowed; }
}
class TestTimeDate
{
    public function tzUser(DateTime $date) { return $date->setTimezone(new DateTimeZone('America/New_York')); }
    public function asDb(DateTime $date) { return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); }
    public function asUser(DateTime $date) { return $date->format('m/d/Y h:ia'); }
}
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function page($request)
{
    $_GET = $request;
    $_REQUEST = $request;
    $view = new ev_ProgramsViewCreateProgramEvent();
    $view->preDisplay();
    ob_start();
    $view->display();
    return ob_get_clean();
}
function paramsFromPage($html)
{
    check((bool) preg_match('/<script>window\\.location\\.replace\\((".*?")\\);<\\/script>/', $html, $matches), 'Event form was not opened directly.');
    check(strpos($html, '<form') === false && strpos($html, '<noscript>') !== false, 'Unexpected confirmation form or missing fallback.');
    $url = json_decode($matches[1], true);
    check(is_string($url), 'Invalid redirect URL.');
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    check($params['module'] === 'FP_events' && $params['action'] === 'EditView', 'Redirect did not target the Event form.');
    return $params;
}

BeanFactory::$program = new TestProgram();
$timedate = new TestTimeDate();
$form = page(['return_id' => 'program-1', 'crmevent_native' => '1']);
check(strpos($form, 'name="record" value="program-1"') !== false, 'Native Program was not selected.');
check(strpos($form, 'name="end_time"') !== false && strpos($form, 'Event end time') !== false, 'End time prompt is missing.');
check(strpos($form, 'If the end time is not after the start time') !== false, 'Overnight guidance missing.');
$input = ['record' => 'program-1', 'start_date' => '2026-03-09', 'start_time' => '10:00', 'end_time' => '11:30'];
$classic = paramsFromPage(page($input));
$native = paramsFromPage(page($input + ['crmevent_native' => '1']));
foreach ([$classic, $native] as $params) {
    check($params['name'] === 'Concert & Music 2026-03-09', 'Wrong Event name.');
    check($params['program_id_c'] === 'program-1' && $params['program_name_c'] === 'Concert & Music', 'Program missing.');
    check($params['return_id'] === 'program-1' && $params['return_relationship'] === 'ev_programs_fp_events', 'Relationship missing.');
}
check($classic['date_start'] === '03/09/2026 10:00am', 'Incorrect classic start time.');
check($native['date_start'] === '2026-03-09 14:00:00', 'Incorrect native UTC start time.');
check($classic['date_end'] === '03/09/2026 11:30am', 'Incorrect classic end date or time.');
check($native['date_end'] === '2026-03-09 15:30:00', 'Incorrect native end date or time.');
check($native['duration_hours'] === '1' && $native['duration_minutes'] === '30', 'Incorrect duration.');
$late = paramsFromPage(page(['record' => 'program-1', 'crmevent_native' => '1', 'start_date' => '2026-03-09', 'start_time' => '23:00', 'end_time' => '23:30']));
check($late['date_start'] === '2026-03-10 03:00:00' && $late['date_end'] === '2026-03-10 03:30:00', 'Local end date was not preserved across UTC midnight.');
$overnight = page(['record' => 'program-1', 'start_date' => '2026-03-09', 'start_time' => '23:00', 'end_time' => '01:00']);
check(paramsFromPage($overnight)['date_end'] === '03/09/2026 01:00am', 'Overnight end date was not defaulted to the start date.');
check(strpos(page(['record' => 'program-1', 'start_date' => '2026-03-09', 'start_time' => '10:00']), 'valid event start date') !== false, 'Missing end time accepted.');
check(strpos(page(['record' => 'program-1', 'start_date' => '2026-02-30', 'start_time' => '10:00']), 'valid event start date') !== false, 'Invalid date accepted.');
check(strpos(page(['record' => 'program-1', 'start_date' => "2026-03-09\0", 'start_time' => '10:00']), 'valid event start date') !== false, 'Invalid input was not reported.');
$invalid = page(['record' => 'program-1', 'start_date' => '2026-03-08', 'start_time' => '01:30', 'end_time' => '02:30']);
check(strpos($invalid, 'does not exist') !== false && strpos($invalid, 'window.location.replace') === false, 'Invalid DST time accepted.');
check(strpos($invalid, 'name="end_time" value="02:30"') !== false, 'Invalid values were not preserved for correction.');
BeanFactory::$program->name = str_repeat('a', 250);
check(strpos(page($input), 'too long') !== false, 'Oversized name accepted.');
ACLController::$allowed = false;
try {
    page($input);
    throw new RuntimeException('Event edit access was not enforced.');
} catch (RuntimeException $error) {
    check(strpos($error->getMessage(), 'Access denied') === 0, 'Unexpected access error.');
}
echo "Program Event create tests passed\n";
