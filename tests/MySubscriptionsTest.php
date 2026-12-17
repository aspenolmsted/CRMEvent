<?php

namespace {
    define('_JEXEC', 1);

    class SubscriptionApi
    {
        public static array $calls = [];
        public static array $contacts = [];
        public static array $subscriptions = [];
        public static bool $fail = false;
        public static bool $malformed = false;
        public static array $renewalCalls = [];
        public static array $renewalUrls = [];
        public static array $restUrls = [];

        public function post($url, $request)
        {
            if (is_string($request)) {
                self::$renewalUrls[] = $url;
                self::$renewalCalls[] = json_decode($request, true);
                return (object) ['code' => 200, 'body' => '{"subtotal":20,"fee":1,"total":21,"quantity":1}'];
            }
            self::$restUrls[] = $url;
            $data = json_decode($request['rest_data'], true);
            self::$calls[] = [$request['method'], $data];
            if (self::$fail) {
                return (object) ['code' => 503, 'body' => '{}'];
            }
            if ($request['method'] === 'login') {
                return (object) ['code' => 200, 'body' => '{"id":"session"}'];
            }
            if (self::$malformed) {
                return (object) ['code' => 200, 'body' => '{}'];
            }
            if ($request['method'] !== 'get_entry_list') {
                throw new \RuntimeException('The read-only view attempted a write.');
            }
            $rows = $data['module_name'] === 'Contacts' ? self::$contacts : self::$subscriptions;
            $entries = array_map(static function ($row) {
                $fields = [];
                foreach ($row as $name => $value) {
                    $fields[$name] = ['value' => $value];
                }
                return ['id' => $row['id'], 'name_value_list' => $fields];
            }, $rows);
            return (object) ['code' => 200, 'body' => json_encode(['entry_list' => $entries])];
        }
    }

    class SubscriptionApp
    {
        public object $identity;
        public array $headers = [];
        public function getIdentity() { return $this->identity; }
        public function setHeader($name, $value, $replace) { $this->headers[$name] = $value; }
    }
}

namespace Joomla\Registry {
    class Registry
    {
        public static bool $renewals = false;
        public static string $crmUrl = 'https://crm.invalid';
        public static bool $suite8 = false;
        public function get($key, $default = null)
        {
            if ($key === 'suitecrm_url') return self::$crmUrl;
            if ($key === 'suitecrm8_legacy') return (int) self::$suite8;
            if ($key === 'enable_renewals') return self::$renewals ? 1 : 0;
            if ($key === 'payment_gateway' && self::$renewals) return 'stripe';
            return $default;
        }
    }
}

namespace Joomla\CMS\HTML {
    class HTMLHelper
    {
        public static function _($name) { return '<input type="hidden" name="token" value="1">'; }
    }
}

namespace Joomla\CMS\Component {
    class ComponentHelper
    {
        public static function getParams($component) { return new \Joomla\Registry\Registry(); }
    }
}

namespace Joomla\CMS\Http {
    class HttpFactory
    {
        public function getHttp() { return new \SubscriptionApi(); }
    }
}

namespace Joomla\CMS {
    class Factory
    {
        public static $app;
        public static function getApplication() { return self::$app; }
    }
}

namespace Joomla\CMS\MVC\View {
    class HtmlView
    {
        public function display($tpl = null): void
        {
            include __DIR__ . '/../joomla/com_crmevent/site/tmpl/subscriptions/default.php';
        }
    }
}

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($key)
        {
            static $strings;
            if ($strings === null) {
                $strings = parse_ini_file(__DIR__ . '/../joomla/com_crmevent/site/language/en-GB/en-GB.com_crmevent.ini');
            }
            return $strings[$key] ?? $key;
        }
    }
}

namespace Joomla\CMS\Router {
    class Route
    {
        public static function _($url, $xhtml = true) { return $url; }
    }
}

namespace Joomla\CMS\Uri {
    class Uri
    {
        public static function getInstance() { return new self(); }
        public function toString() { return 'https://example.invalid/index.php?view=subscriptions'; }
    }
}

namespace {
    require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/SuiteCrmClient.php';
    require __DIR__ . '/../joomla/com_crmevent/site/src/View/Subscriptions/HtmlView.php';

    function checkSubscriptions($condition, $message)
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    function renderSubscriptions($guest, $email)
    {
        $app = new \SubscriptionApp();
        $app->identity = (object) ['guest' => $guest, 'email' => $email];
        \Joomla\CMS\Factory::$app = $app;
        $view = new \Alliance\Component\Crmevent\Site\View\Subscriptions\HtmlView();
        ob_start();
        $view->display();
        return [ob_get_clean(), $app];
    }

    \SubscriptionApi::$contacts = [['id' => 'contact-1'], ['id' => 'contact-2']];
    \SubscriptionApi::$subscriptions = [
        ['id' => 's1', 'contact_id' => 'contact-1', 'name' => '<script>alert(1)</script>', 'subscription_status' => 'Pending', 'quantity' => 2],
        ['id' => 's2', 'contact_id' => 'contact-2', 'name' => 'Confirmed package', 'subscription_status' => 'Confirmed', 'quantity' => 1],
        ['id' => 's3', 'contact_id' => 'other', 'name' => 'Other customer secret', 'subscription_status' => 'Pending', 'quantity' => 1],
    ];
    [$html, $app] = renderSubscriptions(false, 'test@example.invalid');
    checkSubscriptions(strpos($html, '&lt;script&gt;') !== false && strpos($html, '<script>') === false, 'Names must be escaped.');
    checkSubscriptions(strpos($html, 'Confirmed package') !== false && strpos($html, 'Other customer secret') === false, 'Only matched contacts may be displayed.');
    checkSubscriptions(strpos($html, 'Pending') !== false && strpos($html, 'Confirmed') !== false, 'All subscription statuses must be displayed.');
    checkSubscriptions(strpos($html, 'Online subscription renewal payments are unavailable') !== false, 'Renewal must be explicitly unavailable.');
    checkSubscriptions(stripos($html, '<form') === false && stripos($html, '<button') === false, 'No payment controls may be rendered.');
    checkSubscriptions(strpos($app->headers['Cache-Control'], 'no-store') !== false, 'Private subscription output must not be cached.');
    $queries = array_values(array_filter(\SubscriptionApi::$calls, static function ($call) { return $call[0] === 'get_entry_list'; }));
    checkSubscriptions(strpos($queries[0][1]['query'], "TEST@EXAMPLE.INVALID") !== false, 'Contact lookup must use the Joomla email.');
    checkSubscriptions(strpos($queries[1][1]['query'], "'contact-1','contact-2'") !== false, 'Subscription query must be contact scoped.');

    \SubscriptionApi::$calls = [];
    [$html] = renderSubscriptions(true, 'test@example.invalid');
    checkSubscriptions(strpos($html, 'com_users') !== false && empty(\SubscriptionApi::$calls), 'Guests must be prompted to log in without a CRM lookup.');

    \SubscriptionApi::$calls = [];
    [$html] = renderSubscriptions(false, 'not-an-email');
    checkSubscriptions(strpos($html, 'does not have a valid email') !== false && empty(\SubscriptionApi::$calls), 'Invalid email must fail without a lookup.');
    checkSubscriptions(strpos($html, 'No SuiteCRM subscriptions') === false, 'Invalid email must not look like an empty result.');

    \SubscriptionApi::$contacts = [];
    \SubscriptionApi::$calls = [];
    [$html] = renderSubscriptions(false, 'test@example.invalid');
    checkSubscriptions(strpos($html, 'No SuiteCRM subscriptions') !== false && count(\SubscriptionApi::$calls) === 2, 'No contacts must not trigger a subscription query.');

    \SubscriptionApi::$contacts = [['id' => 'contact-1']];
    \SubscriptionApi::$subscriptions = [['id' => 's1', 'name' => 'Missing contact']];
    [$html] = renderSubscriptions(false, 'test@example.invalid');
    checkSubscriptions(strpos($html, 'Unable to load your subscriptions') !== false
        && strpos($html, 'No SuiteCRM subscriptions') === false, 'Missing ownership fields must be reported as errors.');

    \SubscriptionApi::$fail = true;
    [$html] = renderSubscriptions(false, 'test@example.invalid');
    checkSubscriptions(strpos($html, 'Unable to load your subscriptions') !== false, 'CRM failure must be visible.');
    checkSubscriptions(strpos($html, 'No SuiteCRM subscriptions') === false, 'CRM failure must not look like an empty result.');

    \SubscriptionApi::$fail = false;
    \SubscriptionApi::$malformed = true;
    [$html] = renderSubscriptions(false, 'test@example.invalid');
    checkSubscriptions(strpos($html, 'Unable to load your subscriptions') !== false
        && strpos($html, 'No SuiteCRM subscriptions') === false, 'Malformed CRM results must be reported as errors.');

    \SubscriptionApi::$malformed = false;
    \SubscriptionApi::$contacts = [['id' => 'contact-1']];
    \SubscriptionApi::$subscriptions = [
        ['id' => 's1', 'contact_id' => 'contact-1', 'name' => 'Eligible', 'subscription_status' => 'Pending', 'quantity' => 1, 'rolled_over_from_id' => 'old-1', 'amount_paid' => '0'],
        ['id' => 's2', 'contact_id' => 'contact-1', 'name' => 'Not rolled over', 'subscription_status' => 'Pending', 'quantity' => 1, 'rolled_over_from_id' => '', 'amount_paid' => '0'],
        ['id' => 's3', 'contact_id' => 'other', 'name' => 'Other customer', 'subscription_status' => 'Pending', 'quantity' => 1, 'rolled_over_from_id' => 'old-2', 'amount_paid' => '0'],
    ];
    \Joomla\Registry\Registry::$renewals = true;
    [$html] = renderSubscriptions(false, 'test@example.invalid');
    checkSubscriptions(substr_count($html, 'view=renewal&amp;subscription_id=') === 1
        && strpos($html, 'view=renewal&amp;subscription_id=s1') !== false,
        'Only eligible owned rollovers may link to the renewal form.');
    checkSubscriptions(strpos($html, 'do not try again') !== false, 'Interrupted renewals must advise against retry.');

    $client = new \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient(new \Joomla\Registry\Registry());
    \SubscriptionApi::$calls = [];
    \SubscriptionApi::$renewalCalls = [];
    $client->renewalOperation('test@example.invalid', 's1', 'quote', ['contact_id' => 'other']);
    $client->renewalOperation('test@example.invalid', 's1', 'claim', ['expected_total' => '21.00', 'currency' => 'USD', 'contact_id' => 'other']);
    $client->renewalOperation('test@example.invalid', 's1', 'status', ['contact_id' => 'other']);
    $client->renewalOperation('test@example.invalid', 's1', 'complete', ['attempt_id' => 'attempt-1', 'transaction_id' => 'pi_123', 'contact_id' => 'other']);
    $lookups = array_filter(\SubscriptionApi::$calls, static function ($call) {
        return $call[0] === 'get_entry_list' && $call[1]['module_name'] === 'Contacts';
    });
    checkSubscriptions(count($lookups) === 4, 'Ownership must be rechecked for each operation.');
    checkSubscriptions(count(\SubscriptionApi::$renewalCalls) === 4
        && \SubscriptionApi::$renewalCalls[0]['contact_id'] === 'contact-1'
        && \SubscriptionApi::$renewalCalls[1]['contact_id'] === 'contact-1'
        && \SubscriptionApi::$renewalCalls[2]['contact_id'] === 'contact-1'
        && \SubscriptionApi::$renewalCalls[3]['contact_id'] === 'contact-1'
        && \SubscriptionApi::$renewalCalls[1]['expected_total'] === '21.00'
        && \SubscriptionApi::$renewalCalls[1]['currency'] === 'USD', 'CRM operations must use the owned server-resolved contact and configured currency.');
    foreach (['s2', 's3'] as $id) {
        try {
            $client->renewalOperation('test@example.invalid', $id, 'claim', ['expected_total' => '21.00']);
            throw new \LogicException('An ineligible or unowned subscription was accepted.');
        } catch (\RuntimeException $expected) {
        }
    }
    checkSubscriptions(count(\SubscriptionApi::$renewalCalls) === 4, 'Ineligible claims must never reach the renewal endpoint.');

    foreach ([
        ['https://crm.invalid/suitecrm', false, 'https://crm.invalid/suitecrm'],
        ['https://crm.invalid/suite8', true, 'https://crm.invalid/suite8/legacy'],
        ['https://crm.invalid/suite8/legacy/', true, 'https://crm.invalid/suite8/legacy'],
        ['https://crm.invalid/suite8/legacy/service/v4_1/rest.php', true, 'https://crm.invalid/suite8/legacy'],
        ['https://crm.invalid/suite8/legacy/index.php', false, 'https://crm.invalid/suite8/legacy'],
    ] as [$configured, $suite8, $base]) {
        \Joomla\Registry\Registry::$crmUrl = $configured;
        \Joomla\Registry\Registry::$suite8 = $suite8;
        \SubscriptionApi::$restUrls = [];
        \SubscriptionApi::$renewalUrls = [];
        \SubscriptionApi::$renewalCalls = [];
        $client = new \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient(new \Joomla\Registry\Registry());
        $client->renewalOperation('test@example.invalid', 's1', 'quote');
        checkSubscriptions(\SubscriptionApi::$renewalUrls === [$base . '/index.php?entryPoint=crmeventRenewal']
            && count(\SubscriptionApi::$restUrls) >= 3
            && count(array_unique(\SubscriptionApi::$restUrls)) === 1
            && \SubscriptionApi::$restUrls[0] === $base . '/service/v4_1/rest.php',
            'Legacy API and renewal URL must share the correct SuiteCRM 7/8 base.');
        checkSubscriptions(\SubscriptionApi::$renewalCalls[0]['contact_id'] === 'contact-1',
            'Pending rolled-over ownership must be resolved from the contact email.');
    }

    \Joomla\Registry\Registry::$crmUrl = 'http://crm.invalid';
    \SubscriptionApi::$calls = [];
    try {
        $client->renewalOperation('test@example.invalid', 's1', 'quote');
        throw new \LogicException('Unencrypted CRM renewal was accepted.');
    } catch (\RuntimeException $expected) {
    }
    checkSubscriptions(empty(\SubscriptionApi::$calls), 'Unencrypted CRM renewal must not send credentials.');

    echo "My subscriptions tests passed\n";
}
