<?php

namespace {
    define('_JEXEC', 1);
    class RenewalFormInput { public function getString($name, $default = '') { return 'sub-1'; } }
    class RenewalFormApp {
        public $input;
        public $identity;
        public $headers = [];
        public function __construct() { $this->input = new RenewalFormInput(); $this->identity = (object) ['guest' => false, 'email' => 'user@example.invalid']; }
        public function getIdentity() { return $this->identity; }
        public function setHeader($name, $value, $replace) { $this->headers[$name] = $value; }
    }
}
namespace Joomla\CMS {
    class Factory { public static $app; public static function getApplication() { return self::$app; } }
}
namespace Joomla\CMS\Component {
    class ComponentHelper { public static function getParams($component) { return new class {
        public function get($name, $default = null) { return $name === 'enable_renewals' ? 1 : $default; }
    }; } }
}
namespace Joomla\CMS\MVC\View {
    class HtmlView { public function display($tpl = null): void { include __DIR__ . '/../joomla/com_crmevent/site/tmpl/renewal/default.php'; } }
}
namespace Joomla\CMS\Language {
    class Text { public static function _($key) { return $key; } }
}
namespace Joomla\CMS\Router {
    class Route { public static function _($url, $xhtml = true) { return $url; } }
}
namespace Joomla\CMS\HTML {
    class HTMLHelper { public static function _($key) { return '<input name="csrf" type="hidden" value="1">'; } }
}
namespace Alliance\Component\Crmevent\Site\Helper {
    class SuiteCrmClient { public function __construct($params) {} }
    class StripeRenewalIntentGateway {
        public function __construct($params) {}
        public static function publishableKey($params) { return 'pk_test_example'; }
    }
    class EmbeddedRenewalPayment {
        public function __construct($crm, $stripe, $currency) {}
        public function displayQuote($email, $id) { return ['total' => '21.50', 'fee' => '1.50', 'currency' => 'USD']; }
    }
}
namespace {
    require __DIR__ . '/../joomla/com_crmevent/site/src/View/Renewal/HtmlView.php';
    $app = new \RenewalFormApp();
    \Joomla\CMS\Factory::$app = $app;
    $view = new \Alliance\Component\Crmevent\Site\View\Renewal\HtmlView();
    ob_start(); $view->display(); $html = ob_get_clean();
    if (strpos($html, 'crmevent-renewal-card') === false || strpos($html, 'stripe.createPaymentMethod') === false
        || strpos($html, 'name="csrf"') === false || strpos($html, 'value="21.50"') === false
        || strpos($html, 'renewal.embeddedStart') === false || strpos($app->headers['Cache-Control'], 'no-store') === false) {
        throw new \RuntimeException('Embedded renewal form is missing protected card submission or its reviewed total.');
    }
    $app->identity->guest = true;
    ob_start(); $view->display(); $html = ob_get_clean();
    if (strpos($html, 'crmevent-renewal-card') !== false) {
        throw new \RuntimeException('Guest must not receive a renewal payment form.');
    }
    echo "Joomla renewal form tests passed\n";
}
