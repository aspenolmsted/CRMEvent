<?php

namespace Joomla\Registry {
    class Registry
    {
        private array $values;

        public function __construct(array $values = array())
        {
            $this->values = $values;
        }

        public function get(string $key, $default = null)
        {
            return $this->values[$key] ?? $default;
        }
    }
}

namespace Joomla\CMS\Http {
    class HttpFactory
    {
        public static $client;

        public function getHttp()
        {
            return self::$client;
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/SuiteCrmClient.php';

    class JoomlaCheckoutHttpResponse
    {
        public int $code = 200;
        public string $body = '{"id":"registration-1"}';
    }

    class JoomlaCheckoutHttpFake
    {
        public array $requests = array();

        public function post(string $url, $data, array $headers = array()): JoomlaCheckoutHttpResponse
        {
            $this->requests[] = array('url' => $url, 'data' => $data, 'headers' => $headers);
            return new JoomlaCheckoutHttpResponse();
        }
    }

    class JoomlaTicketTypeCheckoutClient extends \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient
    {
        private array $map;
        public int $contactCalls = 0;

        public function __construct(array $map)
        {
            parent::__construct(new \Joomla\Registry\Registry(array(
                'suitecrm_url' => 'https://suite.example.invalid',
                'payment_gateway' => 'none',
                'default_registration_status' => 'Confirmed',
            )));
            $this->map = $map;
        }

        public function getEventSeatMap(string $eventId): array
        {
            return $this->map;
        }

        public function findOrCreateContact(string $firstName, string $lastName, string $email, string $phone = ''): string
        {
            $this->contactCalls++;
            return 'contact-1';
        }
    }

    function checkoutAssert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    function newCheckoutClient(array $map, JoomlaCheckoutHttpFake $http): JoomlaTicketTypeCheckoutClient
    {
        \Joomla\CMS\Http\HttpFactory::$client = $http;
        $client = new JoomlaTicketTypeCheckoutClient($map);
        $property = (new \ReflectionClass(\Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient::class))
            ->getProperty('sessionId');
        $property->setAccessible(true);
        $property->setValue($client, 'mock-session');
        return $client;
    }

    function createCheckoutMap(bool $generalAdmission = false): array
    {
        return array(
            'event' => array(
                'id' => 'event-1',
                'name' => 'Checkout event',
                'venue_id_c' => $generalAdmission ? '' : 'venue-1',
                'capacity_c' => 100,
                'seats_remaining_c' => 100,
            ),
            'seats' => $generalAdmission ? array() : array(
                array('id' => 'seat-standard', 'name' => 'A-1', 'seat_type' => 'Standard', 'seat_status' => 'Available'),
                array('id' => 'seat-balcony', 'name' => 'B-1', 'seat_type' => 'Balcony', 'seat_status' => 'Available'),
            ),
            'ticket_types' => array(
                array(
                    'id' => 'type-standard',
                    'name' => 'Standard',
                    'seat_type' => 'Standard',
                    'price' => 20,
                    'seat_type_prices' => array('Standard' => 20, 'Balcony' => 30),
                ),
                array(
                    'id' => 'type-balcony',
                    'name' => 'Balcony',
                    'seat_type' => 'Balcony',
                    'price' => 40,
                    'seat_type_prices' => array('Balcony' => 40),
                ),
                array(
                    'id' => 'type-ga-discount',
                    'name' => 'Discount',
                    'seat_type' => 'Standard',
                    'price' => 7,
                    'seat_type_prices' => array('Standard' => 7),
                ),
            ),
            'fee_settings' => array(
                'ticket' => array('type' => 'fixed', 'value' => 1),
                'transaction' => array('type' => 'fixed', 'value' => 0.5),
            ),
        );
    }

    function checkoutPayload(array $typeMap, array $seatIds, int $gaQuantity = 0): array
    {
        return array(
            'event_id' => 'event-1',
            'ticket_type_ids_by_seat' => $typeMap,
            'seat_ids' => $seatIds,
            'ga_quantity' => $gaQuantity,
            'first_name' => 'Test',
            'last_name' => 'Buyer',
            'email' => 'buyer@example.invalid',
        );
    }

    function readRegistrationFields(JoomlaCheckoutHttpFake $http): array
    {
        $request = $http->requests[0]['data'] ?? array();
        $rest = json_decode((string) ($request['rest_data'] ?? ''), true);
        checkoutAssert(is_array($rest), 'The checkout did not send a valid SuiteCRM request.');
        $fields = array();
        foreach (($rest['name_value_list'] ?? array()) as $field) {
            $fields[$field['name']] = $field['value'];
        }
        return $fields;
    }

    $class = new \ReflectionClass(\Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient::class);
    $client = $class->newInstanceWithoutConstructor();
    $priceForSeatType = $class->getMethod('getTicketTypeSeatPrice');
    $priceForSeatType->setAccessible(true);
    $assertPrice = static function (array $ticketType, string $seatType, ?float $expected) use ($priceForSeatType, $client): void {
        $actual = $priceForSeatType->invoke($client, $ticketType, $seatType);
        if ($actual !== $expected) {
            throw new \RuntimeException(
                'Unexpected price for ' . $seatType . ': expected '
                . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    };

    $assertPrice(array(
        'seat_type' => 'Standard',
        'price' => '10.00',
        'seat_type_prices' => array('Standard' => '12.50', 'Balcony' => '25'),
    ), 'Standard', 12.5);
    $assertPrice(array(
        'seat_type' => 'Standard',
        'price' => '10.00',
        'seat_type_prices' => '{"Standard":12.5,"Balcony":25}',
    ), 'Balcony', 25.0);
    $assertPrice(array(
        'seat_type' => 'Standard',
        'price' => '10.00',
        'seat_type_prices' => array('Standard' => 12.5),
    ), 'Balcony', null);
    $assertPrice(array(
        'seat_type' => 'Box',
        'price' => '7.25',
        'seat_type_prices' => array(),
    ), 'Box', null);
    $assertPrice(array('price' => '5'), 'Standard', 5.0);
    $assertPrice(array('seat_type' => 'Box', 'price' => '7.25'), 'Standard', null);
    $assertPrice(array('seat_type' => 'Box', 'price' => '-1'), 'Box', null);
    $assertPrice(array('seat_type' => 'Box', 'price' => '7.25', 'seat_type_prices' => ''), 'Box', 7.25);
    $assertPrice(array('seat_type' => 'Box', 'price' => '7.25', 'seat_type_prices' => '{}'), 'Box', null);

    foreach (array(
        array('seat_type' => 'Box', 'price' => '7.25', 'seat_type_prices' => '{broken'),
        array('seat_type' => 'Box', 'price' => '7.25', 'seat_type_prices' => '[]'),
        array('seat_type' => 'Box', 'price' => '7.25', 'seat_type_prices' => array('7.25')),
        array('seat_type' => 'Box', 'price' => '7.25', 'seat_type_prices' => array('Box' => -1)),
    ) as $invalidTicketType) {
        try {
            $priceForSeatType->invoke($client, $invalidTicketType, 'Box');
            throw new \RuntimeException('Invalid seat type price data should be rejected.');
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'Invalid seat type price data should be rejected.') {
                throw $exception;
            }
        }
    }

    $seatedHttp = new JoomlaCheckoutHttpFake();
    $seatedClient = newCheckoutClient(createCheckoutMap(), $seatedHttp);
    $seated = $seatedClient->createPendingRegistration(checkoutPayload(
        array('seat-standard' => 'type-standard', 'seat-balcony' => 'type-balcony'),
        array('seat-standard', 'seat-balcony')
    ));
    $seatedFields = readRegistrationFields($seatedHttp);
    checkoutAssert($seated['total_amount'] === 62.5, 'Mixed seat types did not calculate the exact total and fees.');
    checkoutAssert((int) $seatedFields['quantity'] === 2, 'The seated registration quantity was incorrect.');
    checkoutAssert($seatedFields['ticket_type_id'] === '', 'Mixed ticket types should not set a single registration ticket type.');
    checkoutAssert(json_decode($seatedFields['selected_ticket_type_map'], true) === array(
        'seat-standard' => 'type-standard',
        'seat-balcony' => 'type-balcony',
    ), 'The seated registration did not persist the seat-to-ticket-type map.');
    checkoutAssert(json_decode($seatedFields['selected_ticket_price_map'], true) === array(
        'seat-standard' => 20,
        'seat-balcony' => 40,
    ), 'The seated registration did not persist authoritative per-seat prices.');
    checkoutAssert((float) $seatedFields['checkout_total'] === 62.5, 'The seated checkout total was not persisted.');

    $gaHttp = new JoomlaCheckoutHttpFake();
    $gaMap = createCheckoutMap(true);
    $gaMap['ticket_types'][0]['price'] = 12;
    $gaMap['ticket_types'][0]['seat_type_prices']['Standard'] = 12;
    $gaClient = newCheckoutClient($gaMap, $gaHttp);
    $ga = $gaClient->createPendingRegistration(checkoutPayload(
        array('GA-1' => 'type-standard', 'GA-2' => 'type-ga-discount', 'GA-3' => 'type-standard'),
        array(),
        3
    ));
    $gaFields = readRegistrationFields($gaHttp);
    checkoutAssert($ga['total_amount'] === 34.5, 'Mixed general admission ticket types did not calculate the exact total and fees.');
    checkoutAssert((int) $gaFields['quantity'] === 3, 'The general admission quantity was incorrect.');
    checkoutAssert(json_decode($gaFields['selected_seat_ids'], true) === array(), 'General admission must not persist assigned seat IDs.');
    checkoutAssert(json_decode($gaFields['selected_ticket_type_map'], true) === array(
        'GA-1' => 'type-standard',
        'GA-2' => 'type-ga-discount',
        'GA-3' => 'type-standard',
    ), 'The general admission registration did not persist ticket types by GA seat ID.');
    checkoutAssert(json_decode($gaFields['selected_ticket_price_map'], true) === array(
        'GA-1' => 12,
        'GA-2' => 7,
        'GA-3' => 12,
    ), 'The general admission registration did not persist exact per-ticket prices.');

    foreach (array(
        checkoutPayload(array('seat-standard' => 'type-balcony'), array('seat-standard')),
        checkoutPayload(array(), array('seat-standard')),
    ) as $invalidPayload) {
        $invalidHttp = new JoomlaCheckoutHttpFake();
        $invalidClient = newCheckoutClient(createCheckoutMap(), $invalidHttp);
        try {
            $invalidClient->createPendingRegistration($invalidPayload);
            throw new \RuntimeException('An incompatible or missing ticket type should be rejected.');
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'An incompatible or missing ticket type should be rejected.') {
                throw $exception;
            }
        }
        checkoutAssert($invalidClient->contactCalls === 0, 'Invalid seat assignments must be rejected before contact creation.');
        checkoutAssert(count($invalidHttp->requests) === 0, 'Invalid seat assignments must be rejected before SuiteCRM writes.');
    }

    echo "Joomla ticket type checkout tests passed\n";
}
