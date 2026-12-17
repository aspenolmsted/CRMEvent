<?php

namespace {
    define('_JEXEC', 1);
    class RenewalInputBag
    {
        public array $values = [];
        public function getString($name, $default = '') { return $this->values[$name] ?? $default; }
    }
    class RenewalTestApp
    {
        public object $identity;
        public object $input;
        public array $messages = [];
        public function getIdentity() { return $this->identity; }
        public function enqueueMessage($message, $type) { $this->messages[] = [$message, $type]; }
    }
}

namespace Joomla\CMS\Session {
    class Session
    {
        public static bool $valid = false;
        public static function checkToken($method = 'post') { return self::$valid; }
        public static function getFormToken() { return 'csrf_token'; }
    }
}

namespace Joomla\CMS\MVC\Controller {
    class BaseController
    {
        public $app;
        public string $redirect = '';
        public function setRedirect($url) { $this->redirect = $url; }
    }
}

namespace Joomla\CMS\Language {
    class Text { public static function _($text) { return $text; } }
}

namespace Joomla\CMS\Log {
    class Log
    {
        public const ALL = 30719;
        public const ERROR = 8;
        public static array $entries = [];
        public static array $loggers = [];
        public static function addLogger($options, $priorities, $categories) { self::$loggers[] = [$options, $priorities, $categories]; }
        public static function add($message, $priority, $category) { self::$entries[] = [$message, $priority, $category]; }
    }
}

namespace Joomla\CMS\Uri {
    class Uri { public static function base() { return 'https://site.invalid/'; } }
}

namespace Joomla\CMS\Component {
    class ComponentHelper
    {
        public static bool $enabled = false;
        public static string $returnBase = 'https://site.invalid/';
        public static function getParams($component) { return new class {
            public function get($name, $default = null) {
                if ($name === 'enable_renewals') return (int) \Joomla\CMS\Component\ComponentHelper::$enabled;
                if ($name === 'renewal_return_base_url') return \Joomla\CMS\Component\ComponentHelper::$returnBase;
                return $default;
            }
        }; }
    }
}

namespace Alliance\Component\Crmevent\Site\Helper {
    class SuiteCrmClient { public function __construct($params) {} }
    class StripeRenewalGateway { public function __construct($params) {} }
    class StripeRenewalIntentGateway
    {
        public function __construct($params) {}
        public static function publishableKey($params) { return 'pk_test_example'; }
    }
    class EmbeddedRenewalPayment
    {
        public static array $calls = [];
        public static string $next = 'confirmed';
        public function __construct($crm, $stripe, $currency) {}
        public function getDiagnosticStage() { return 'embedded_test'; }
        public function startEmbedded($email, $id, $total, $fee, $currency, $token, $returnUrl) {
            self::$calls[] = ['start', $email, $id, $total, $fee, $currency, $token, $returnUrl];
            return self::$next === 'redirect'
                ? ['status' => 'redirect', 'url' => 'https://bank.invalid/challenge']
                : ['status' => 'confirmed'];
        }
        public function completeEmbedded($email, $id, $intent, $returnUrl) {
            self::$calls[] = ['complete', $email, $id, $intent, $returnUrl];
        }
    }
    class RenewalPayment
    {
        public static array $calls = [];
        public static bool $failStart = false;
        public function getDiagnosticStage() { return 'stripe_create_session'; }
        public function __construct($crm, $stripe, $currency) {}
        public function begin($email, $id, $success, $cancel) {
            self::$calls[] = ['begin', $email, $id, $success, $cancel];
            if (self::$failStart) throw new \RuntimeException('private-secret user@example.invalid');
            return 'https://checkout.stripe.com/c/pay/test';
        }
        public function complete($email, $id, $session) { self::$calls[] = ['complete', $email, $id, $session]; }
    }
}

namespace {
    require __DIR__ . '/../joomla/com_crmevent/site/src/Controller/RenewalController.php';
    function checkRenewalController($value, $message) { if (!$value) throw new \RuntimeException($message); }
    $app = new \RenewalTestApp();
    $app->identity = (object) ['guest' => false, 'email' => 'user@example.invalid'];
    $app->input = (object) ['post' => new \RenewalInputBag(), 'get' => new \RenewalInputBag()];
    $app->input->post->values['subscription_id'] = 'sub-1';
    $app->input->get->values = ['subscription_id' => 'sub-1', 'session_id' => 'cs_test_123'];
    $controller = new \Alliance\Component\Crmevent\Site\Controller\RenewalController();
    $controller->app = $app;

    checkRenewalController(!$controller->start() && !$controller->complete(), 'Missing CSRF must reject both operations');
    checkRenewalController(empty(\Alliance\Component\Crmevent\Site\Helper\RenewalPayment::$calls), 'Invalid CSRF reached payment logic');
    \Joomla\CMS\Session\Session::$valid = true;
    checkRenewalController(!$controller->start(), 'Disabled renewal must not start');
    \Joomla\CMS\Component\ComponentHelper::$enabled = true;
    $app->identity->guest = true;
    checkRenewalController(!$controller->start() && !$controller->complete(), 'Guests must not start or complete renewal');
    checkRenewalController(empty(\Alliance\Component\Crmevent\Site\Helper\RenewalPayment::$calls), 'Guest reached payment logic');
    $app->identity->guest = false;
    \Joomla\CMS\Component\ComponentHelper::$returnBase = 'https://site.invalid/?next=evil';
    checkRenewalController(!$controller->start(), 'Invalid canonical return URL must be rejected');
    checkRenewalController(empty(\Alliance\Component\Crmevent\Site\Helper\RenewalPayment::$calls), 'Invalid return URL reached payment logic');
    \Joomla\CMS\Component\ComponentHelper::$returnBase = 'https://site.invalid/';
    checkRenewalController($controller->start(), 'Valid start failed');
    $call = \Alliance\Component\Crmevent\Site\Helper\RenewalPayment::$calls[0];
    checkRenewalController(strpos($call[3], 'csrf_token=1') !== false
        && strpos($call[3], 'session_id={CHECKOUT_SESSION_ID}') !== false, 'Return URL must bind the session and CSRF token');
    checkRenewalController($controller->complete(), 'Valid callback failed');
    checkRenewalController(\Alliance\Component\Crmevent\Site\Helper\RenewalPayment::$calls[1]
        === ['complete', 'user@example.invalid', 'sub-1', 'cs_test_123'], 'Callback must use the authenticated email');

    \Alliance\Component\Crmevent\Site\Helper\RenewalPayment::$failStart = true;
    checkRenewalController(!$controller->start(), 'Failed checkout must return to subscriptions');
    $entries = \Joomla\CMS\Log\Log::$entries;
    $last = end($entries);
    checkRenewalController(strpos($last[0], 'stripe_create_session') !== false
        && strpos($last[0], 'private-secret') === false
        && strpos($last[0], 'user@example.invalid') === false
        && $last[2] === 'com_crmevent.renewal', 'Failure logs must identify the stage without exposing exception contents');
    $logger = end(\Joomla\CMS\Log\Log::$loggers);
    checkRenewalController($logger[0]['text_file'] === 'com_crmevent.renewal.php', 'Renewal logger must use a dedicated file');
    checkRenewalController(end($app->messages)[0] === 'COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT',
        'Patron must continue seeing the safe reconciliation warning');

    $app->input->post->values += ['expected_total' => '21.50', 'expected_fee' => '1.50', 'expected_currency' => 'USD', 'payment_method_token' => 'pm_123'];
    \Joomla\CMS\Session\Session::$valid = false;
    checkRenewalController(!$controller->embeddedStart(), 'Embedded start requires CSRF');
    checkRenewalController(empty(\Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment::$calls), 'Invalid token must not start a payment');
    \Joomla\CMS\Session\Session::$valid = true;
    \Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment::$next = 'redirect';
    checkRenewalController($controller->embeddedStart() && $controller->redirect === 'https://bank.invalid/challenge', '3DS must redirect');
    $call = \Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment::$calls[0];
    checkRenewalController($call[3] === '21.50' && $call[4] === '1.50' && $call[5] === 'USD'
        && $call[6] === 'pm_123' && strpos($call[7], 'csrf_token=1') !== false,
        'Embedded start must pass the reviewed amount, token and protected return URL');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $app->input->get->values['payment_intent'] = 'pi_123';
    \Joomla\CMS\Component\ComponentHelper::$enabled = false;
    checkRenewalController($controller->embeddedComplete(), '3DS callback failed');
    $call = \Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment::$calls[1];
    checkRenewalController($call[0] === 'complete' && $call[1] === 'user@example.invalid' && $call[3] === 'pi_123',
        '3DS callback must use the authenticated user and intent reference even if new renewals are disabled');
    \Joomla\CMS\Session\Session::$valid = false;
    checkRenewalController(!$controller->embeddedComplete()
        && count(\Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment::$calls) === 2,
        'Invalid callback token must not reach payment logic');
    echo "Joomla renewal controller tests passed\n";
}
