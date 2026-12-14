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
        public static $rows = [];
        public static $requestedFields = [];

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
                $rows = array_merge($rows, self::$rows);
                $module = $request['module_name'];
                self::$requestedFields[$module] = $request['select_fields'];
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
        public static $feeSettings = [];
        public static $ticketPrice = 20;

        public function findOrCreateContact(string $firstName, string $lastName, string $email, string $phone = ''): string
        {
            return 'contact-1';
        }
        public function getPublicPackage(string $packageId, bool $allowInactive = false): array
        {
            return [
                'name' => 'Package',
                'fee_settings' => self::$feeSettings,
                'events' => [
                    ['event_id' => 'target-event', 'required' => true, 'general_admission' => true],
                    ['event_id' => 'second-event', 'required' => false, 'general_admission' => true],
                ],
            ];
        }
        public function getEventSeatMap(string $eventId): array
        {
            return [
                'event' => ['name' => 'Event', 'date_start' => '2099-01-01'],
                'fee_settings' => self::$feeSettings,
                'seats' => [['id' => 'target-seat', 'name' => 'Seat', 'seat_status' => 'Available', 'seat_type' => 'Standard']],
                'ticket_types' => [['id' => 'type-1', 'price' => self::$ticketPrice, 'seat_type' => 'Standard']],
            ];
        }
    }

    class JoomlaClient extends \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient { use ClientFixtures; }
    class WordPressClient extends \Alliance\CrmEvent\Site\Helper\SuiteCrmClient { use ClientFixtures; }

    trait PackageMapFixtures
    {
        public function getEventSeatMap(string $eventId): array
        {
            return [
                'event' => ['name' => 'Event'],
                'seats' => [],
                'ticket_types' => [],
                'fee_settings' => ['ticket' => ['type' => 'fixed', 'value' => 0]],
                'package_fee_settings' => [
                    'ticket' => ['type' => 'fixed', 'value' => 8],
                    'transaction' => ['type' => 'fixed', 'value' => 1],
                ],
            ];
        }
    }

    class JoomlaPackageClient extends \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient { use PackageMapFixtures; }
    class WordPressPackageClient extends \Alliance\CrmEvent\Site\Helper\SuiteCrmClient { use PackageMapFixtures; }

    TestHttp::$rows = [
        'ev_Packages' => ['id' => 'package-1', 'name' => 'Package', 'exclude_fees' => '0'],
        'ev_PackageEvents' => ['id' => 'row-1', 'event_id' => 'event-1', 'required' => '1'],
    ];
    foreach ([new JoomlaPackageClient(new \Joomla\Registry\Registry()), new WordPressPackageClient(new \Alliance\CrmEvent\Compat\Params())] as $client) {
        $package = $client->getPublicPackage('package-1');
        if (!in_array('exclude_fees', TestHttp::$requestedFields['ev_Packages'], true)
            || $package['fee_settings']['ticket']['value'] !== 8) {
            throw new \RuntimeException('Package fees did not remain independent of the event single-ticket fees.');
        }
        TestHttp::$rows['ev_Packages']['exclude_fees'] = '1';
        $package = $client->getPublicPackage('package-1');
        if ($package['fee_settings'] !== []) {
            throw new \RuntimeException('The package fee exclusion was not applied.');
        }
        TestHttp::$rows['ev_Packages']['exclude_fees'] = '0';
    }
    TestHttp::$rows = [];

    function checkWrites(array $expectedModules): void
    {
        if (count(TestHttp::$writes) !== count($expectedModules)) {
            throw new \RuntimeException('Unexpected number of CRM writes');
        }
        foreach (TestHttp::$writes as $index => $write) {
            $fields = array_column($write['name_value_list'], 'value', 'name');
            if ($write['module_name'] !== $expectedModules[$index]
                || (!isset($fields['id']) && ($fields['payment_method'] ?? null) !== 'Credit Card')) {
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
        checkWrites(['ev_PackageSubscriptions', 'ev_Registrations', 'ev_PackageSubscriptions']);

        TestHttp::$writes = [];
        $client->createTicketExchange('source-1', 'source-seat', 'target-event', 'target-seat', 'type-1', 'test@example.org');
        checkWrites(['ev_Registrations']);

        $client::$feeSettings = [
            'ticket' => ['type' => 'fixed', 'value' => 2.5],
            'transaction' => ['type' => 'fixed', 'value' => 1.25],
        ];
        $client::$ticketPrice = 0;
        TestHttp::$writes = [];
        $pending = $client->createPendingRegistration($person + [
            'event_id' => 'target-event', 'general_admission' => true, 'ga_quantity' => 2,
            'ticket_type_ids_by_seat_type' => ['Standard' => 'type-1'],
        ]);
        $fields = array_column(TestHttp::$writes[0]['name_value_list'], 'value', 'name');
        if ($pending['total_amount'] !== 6.25 || !$pending['requires_charge']
            || (float) $fields['checkout_fee'] !== 6.25 || (float) $fields['checkout_total'] !== 6.25) {
            throw new \RuntimeException('Free tickets did not retain and charge the fixed fee.');
        }

        $client::$ticketPrice = 20;
        TestHttp::$writes = [];
        $pending = $client->createPendingPackageSubscription($person + [
            'package_id' => 'package-1', 'selected_seats_by_event' => [],
            'ga_quantities_by_event' => ['target-event' => 2, 'second-event' => 2],
            'ticket_types_by_event' => [
                'target-event' => ['Standard' => 'type-1'], 'second-event' => ['Standard' => 'type-1'],
            ],
        ]);
        $fields = array_column(TestHttp::$writes[3]['name_value_list'], 'value', 'name');
        if ($pending['total_amount'] !== 86.25 || (float) $fields['checkout_fee'] !== 6.25
            || (float) $fields['checkout_total'] !== 86.25) {
            throw new \RuntimeException('Package fees were not charged once per package and transaction.');
        }

        $client::$feeSettings = [
            'ticket' => ['type' => 'percent', 'value' => 10],
            'transaction' => ['type' => 'percent', 'value' => 5],
        ];
        TestHttp::$writes = [];
        $pending = $client->createPendingRegistration($person + [
            'event_id' => 'target-event', 'general_admission' => true, 'ga_quantity' => 2,
            'ticket_type_ids_by_seat_type' => ['Standard' => 'type-1'],
        ]);
        if ($pending['total_amount'] !== 46.0) {
            throw new \RuntimeException('Percentage fees did not use the ticket subtotal.');
        }

        TestHttp::$rows = [
            'ev_Registrations' => [
                'id' => 'created-1', 'registration_status' => 'Pending',
                'selected_ticket_price_map' => '{"GA-1":20}', 'checkout_total' => '46.00',
            ],
            'ev_PackageSubscriptions' => [
                'id' => 'created-1', 'package_id' => 'package-1',
                'subscription_status' => 'Pending', 'checkout_total' => '86.25',
            ],
            'ev_Packages' => ['id' => 'package-1', 'name' => 'Package'],
        ];
        if ($client->getRegistrationPaymentAmount('created-1') !== 46.0
            || $client->getPackageSubscriptionPaymentData('created-1')['total_amount'] !== 86.25) {
            throw new \RuntimeException('Payment callbacks did not use the saved purchase total.');
        }
        TestHttp::$rows = [];
        $client::$feeSettings = [];
        $client::$ticketPrice = 20;
    }

    echo "Extension payment method tests passed\n";
}
