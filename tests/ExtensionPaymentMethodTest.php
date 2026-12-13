<?php

namespace Joomla\Registry {
    class Registry
    {
        public function get($key, $default = null)
        {
            return ['suitecrm_url' => 'https://example.test', 'payment_gateway' => 'stripe'][$key] ?? $default;
        }
    }
}

namespace Alliance\CrmEvent\Compat {
    class Params extends \Joomla\Registry\Registry {}
    class Http extends \TestHttp {}
}

namespace Joomla\CMS\Http {
    class HttpFactory
    {
        public function getHttp() { return new \TestHttp(); }
    }
}

namespace {
    define('_JEXEC', 1);
    define('ABSPATH', __DIR__);

    class TestHttp
    {
        public static $writes = [];

        public function post($url, $data)
        {
            $request = json_decode($data['rest_data'], true);
            if ($data['method'] === 'login') {
                $response = ['id' => 'session-1'];
            } elseif ($data['method'] === 'set_entry') {
                self::$writes[] = $request;
                $response = ['id' => 'created-1'];
            } elseif ($data['method'] === 'get_entry_list') {
                $rows = [
                    'Contacts' => ['id' => 'contact-1'],
                    'FP_events' => ['id' => 'source-event', 'date_start' => '2099-01-01'],
                    'ev_Registrations' => [
                        'id' => 'source-1', 'event_id' => 'source-event', 'contact_id' => 'contact-1',
                        'registration_status' => 'Confirmed', 'selected_seat_ids' => '["source-seat"]',
                        'selected_ticket_price_map' => '{"source-seat":10}',
                    ],
                ];
                $module = $request['module_name'];
                if (!isset($rows[$module])) {
                    throw new \RuntimeException('Unexpected module: ' . $module);
                }
                $row = $rows[$module];
                $fields = [];
                foreach ($row as $name => $value) {
                    $fields[$name] = ['name' => $name, 'value' => $value];
                }
                $response = ['entry_list' => [['id' => $row['id'], 'name_value_list' => $fields]]];
            } else {
                throw new \RuntimeException('Unexpected API method: ' . $data['method']);
            }
            return (object) ['code' => 200, 'body' => json_encode($response)];
        }
    }

    require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/SuiteCrmClient.php';
    require __DIR__ . '/../wordpress/crmevent/includes/Site/Helper/SuiteCrmClient.php';

    trait ClientFixtures
    {
        public function findOrCreateContact(string $firstName, string $lastName, string $email, string $phone = ''): string
        {
            return 'contact-1';
        }
        public function getPublicPackage(string $packageId, bool $allowInactive = false): array
        {
            return [
                'name' => 'Package',
                'events' => [['event_id' => 'target-event', 'required' => true, 'general_admission' => true]],
            ];
        }
        public function getEventSeatMap(string $eventId): array
        {
            return [
                'event' => ['name' => 'Event', 'date_start' => '2099-01-01'],
                'seats' => [['id' => 'target-seat', 'name' => 'Seat', 'seat_status' => 'Available', 'seat_type' => 'Standard']],
                'ticket_types' => [['id' => 'type-1', 'price' => 20, 'seat_type' => 'Standard']],
            ];
        }
    }

    class JoomlaClient extends \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient { use ClientFixtures; }
    class WordPressClient extends \Alliance\CrmEvent\Site\Helper\SuiteCrmClient { use ClientFixtures; }

    function checkWrites(array $expectedModules): void
    {
        if (count(TestHttp::$writes) !== count($expectedModules)) {
            throw new \RuntimeException('Unexpected number of CRM writes');
        }
        foreach (TestHttp::$writes as $index => $write) {
            $fields = array_column($write['name_value_list'], 'value', 'name');
            if ($write['module_name'] !== $expectedModules[$index] || ($fields['payment_method'] ?? null) !== 'Credit Card') {
                throw new \RuntimeException('CRM creation did not explicitly set Credit Card');
            }
        }
    }

    $clients = [
        new JoomlaClient(new \Joomla\Registry\Registry()),
        new WordPressClient(new \Alliance\CrmEvent\Compat\Params()),
    ];
    foreach ($clients as $client) {
        $person = ['first_name' => 'Test', 'last_name' => 'User', 'email' => 'test@example.org'];
        TestHttp::$writes = [];
        $client->createPendingRegistration($person + [
            'event_id' => 'target-event', 'general_admission' => true, 'ga_quantity' => 1,
            'ticket_type_ids_by_seat_type' => ['Standard' => 'type-1'],
        ]);
        checkWrites(['ev_Registrations']);

        TestHttp::$writes = [];
        $client->createPendingPackageSubscription($person + [
            'package_id' => 'package-1', 'selected_seats_by_event' => [],
            'ga_quantities_by_event' => ['target-event' => 1],
            'ticket_types_by_event' => ['target-event' => ['Standard' => 'type-1']],
        ]);
        checkWrites(['ev_PackageSubscriptions', 'ev_Registrations']);

        TestHttp::$writes = [];
        $client->createTicketExchange('source-1', 'source-seat', 'target-event', 'target-seat', 'type-1', 'test@example.org');
        checkWrites(['ev_Registrations']);
    }

    echo "Extension payment method tests passed\n";
}
