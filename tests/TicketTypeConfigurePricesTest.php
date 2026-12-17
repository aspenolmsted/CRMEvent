<?php
define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . dirname(__DIR__) . PATH_SEPARATOR . get_include_path());
require __DIR__ . '/../modules/ev_TicketTypes/views/view.configureprices.php';
require __DIR__ . '/../modules/ev_TicketTypes/language/en_us.lang.php';
require __DIR__ . '/../modules/ev_TicketTypes/metadata/subpaneldefs.php';
require __DIR__ . '/../modules/ev_TicketTypes/metadata/editviewdefs.php';
require __DIR__ . '/../modules/ev_TicketTypes/metadata/detailviewdefs.php';

class ACLController
{
    public static $allowed = true;
    public static function checkAccess($module, $action, $owner) { return self::$allowed; }
    public static function displayNoAccess() {}
}
function sugar_die($message) { throw new RuntimeException('Access denied: ' . $message); }
class PricingPageBean
{
    public $id = 'type-1';
    public $name = '<Member>';
    public $seat_type = 'Standard';
    public $price = '15.000000';
    public $currency_id = 'currency-1';
    public $seat_type_prices = '';
    public $allowed = true;
    public $saves = 0;
    public function ACLAccess($action) { return $this->allowed; }
    public function save() { ++$this->saves; return $this->id; }
}
class BeanFactory
{
    public static $bean;
    public static function getBean($module, $id) { return $id === 'type-1' ? self::$bean : null; }
}
function pageCheck($condition, $message) { if (!$condition) throw new RuntimeException($message); }
pageCheck(!in_array(
    ['widget_class' => 'SubPanelTopConfigureTicketPrices'],
    $layout_defs['ev_TicketTypes']['subpanel_setup']['ev_event_ticket_types']['top_buttons'],
    true
), 'Pricing action should not appear in the events subpanel.');
$buttons = $viewdefs['ev_TicketTypes']['DetailView']['templateMeta']['form']['buttons'];
pageCheck(strpos($buttons[3]['customCode'], 'action=ConfigurePrices') !== false
    && strpos($buttons[3]['customCode'], 'LBL_CONFIGURE_PRICES') !== false
    && strpos($buttons[3]['customCode'], "document.forms['DetailView'].record.value") !== false,
    'Classic pricing action is not available above the ticket details.');
pageCheck(in_array(
    ['file' => 'modules/ev_TicketTypes/js/seat-type-prices.js'],
    $viewdefs['ev_TicketTypes']['EditView']['templateMeta']['includes'],
    true
), 'Classic ticket editor script is not included.');
function pricingPage($method, $post = [])
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_POST = $post;
    $_REQUEST = ['record' => 'type-1'] + $post;
    $view = new ev_TicketTypesViewConfigurePrices();
    $view->preDisplay();
    pageCheck($view->options === ['show_header' => true, 'show_footer' => true], 'Pricing options altered SugarView display options.');
    ob_start();
    $view->display();
    return ob_get_clean();
}
function pageToken($html)
{
    pageCheck((bool) preg_match('/name="pricing_token" value="([^"]+)"/', $html, $match), 'Missing CSRF token.');
    return $match[1];
}
function optionId($value) { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }
$app_list_strings['ev_seat_type_dom'] = ['Standard' => 'Standard', 'VIP' => 'VIP', 'Accessible.Seat' => 'Accessible & safe'];
BeanFactory::$bean = $bean = new PricingPageBean();
$_SESSION = [];
$html = pricingPage('GET');
pageCheck(strpos($html, '&lt;Member&gt;') !== false && strpos($html, 'Accessible &amp; safe') !== false, 'Page failed to escape text.');
pageCheck(strpos($html, 'name="seat_types[]" value="' . optionId('Standard') . '" checked') !== false, 'Legacy price was not shown.');
$standard = optionId('Standard');
$vip = optionId('VIP');
$special = optionId('Accessible.Seat');
$post = ['pricing_token' => 'invalid', 'pricing_mode' => 'custom', 'seat_types' => [$vip], 'amounts' => [$vip => '30']];
$html = pricingPage('POST', $post);
pageCheck($bean->saves === 0 && strpos($html, 'expired') !== false, 'Invalid CSRF token saved prices.');
$post['pricing_token'] = pageToken($html);
$post['seat_types'] = [$standard, $vip, $special];
$post['amounts'] = [$standard => '15', $vip => '30.5', $special => '0'];
$html = pricingPage('POST', $post);
pageCheck($bean->saves === 1 && strpos($html, 'pricing saved') !== false, 'Valid pricing was not saved.');
pageCheck(CRMEventTicketTypePricing::prices($bean) === ['Standard' => 15.0, 'VIP' => 30.5, 'Accessible.Seat' => 0.0], 'Multiple prices were not saved.');
pageCheck($bean->currency_id === 'currency-1' && $bean->price === '15.000000', 'Save altered legacy currency or price.');
$post['pricing_token'] = pageToken($html);
$post['amounts'][$vip] = '-1';
$html = pricingPage('POST', $post);
pageCheck($bean->saves === 1 && strpos($html, 'non-negative') !== false, 'Invalid price was saved.');
pageCheck(strpos($html, 'value="-1"') !== false && strpos($html, 'value="' . $vip . '" checked') !== false, 'Invalid entries were not preserved for correction.');
$post['pricing_token'] = pageToken($html);
$post['amounts'][$vip] = '2';
$bean->price = '16.000000';
$html = pricingPage('POST', $post);
pageCheck($bean->saves === 1 && strpos($html, 'changed') !== false, 'Concurrent update was overwritten.');
$html = pricingPage('POST', ['pricing_token' => pageToken($html), 'pricing_mode' => 'legacy']);
pageCheck($bean->saves === 2 && $bean->seat_type_prices === '', 'Legacy mode did not clear the map.');
$bean->seat_type_prices = '{"Old Seat":7}';
$html = pricingPage('GET');
pageCheck(strpos($html, 'Old Seat') !== false && strpos($html, optionId('Old Seat')) !== false, 'Retired seat type was lost.');
$html = pricingPage('POST', ['pricing_token' => pageToken($html), 'pricing_mode' => 'custom', 'seat_types' => ['unknown'], 'amounts' => ['unknown' => '1']]);
pageCheck($bean->saves === 2 && strpos($html, 'valid seat types') !== false, 'Unknown seat type was accepted.');
$bean->allowed = false;
try {
    pricingPage('GET');
    throw new RuntimeException('Denied user opened pricing page.');
} catch (RuntimeException $e) {
    pageCheck(strpos($e->getMessage(), 'Access denied') === 0, 'Unexpected permission failure.');
}
echo "Ticket type configuration page tests passed.\n";
