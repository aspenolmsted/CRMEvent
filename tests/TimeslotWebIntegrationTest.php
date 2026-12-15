<?php

namespace {
    define('_JEXEC', 1);
    define('ABSPATH', __DIR__);

    class TimeslotWebApi
    {
        public static $map;
        public static $writes = [];
        public static $reject = false;
        public static $rows = [];
        public static $gateway = 'none';

        public function get($url)
        {
            return (object) ['code' => 200, 'body' => json_encode(self::$map)];
        }

        public function post($url, $request)
        {
            $data = json_decode($request['rest_data'], true);
            if ($request['method'] === 'login') {
                $response = ['id' => 'session'];
            } elseif ($request['method'] === 'get_entry_list') {
                $rows = self::$rows[$data['module_name']] ?? [];
                $response = ['entry_list' => array_map(static function ($row) {
                    $fields = [];
                    foreach ($row as $name => $value) {
                        $fields[$name] = ['value' => $value];
                    }
                    return ['id' => $row['id'], 'name_value_list' => $fields];
                }, $rows)];
            } else {
                $fields = array_column($data['name_value_list'], 'value', 'name');
                self::$writes[] = [$data['module_name'], $fields];
                if ($data['module_name'] === 'ev_Registrations' && self::$reject) {
                    return (object) ['code' => 409, 'body' => json_encode(['error' => 'Time slot is full'])];
                }
                $response = ['id' => $data['module_name'] === 'Contacts' ? 'contact' : 'registration'];
            }
            return (object) ['code' => 200, 'body' => json_encode($response)];
        }
    }
}

namespace Joomla\Registry {
    class Registry
    {
        public function get($key, $default = null)
        {
            if ($key === 'suitecrm_url') return 'https://crm.invalid';
            if ($key === 'payment_gateway') return \TimeslotWebApi::$gateway;
            return $default;
        }
    }
}

namespace Joomla\CMS\Http {
    class HttpFactory
    {
        public function getHttp() { return new \TimeslotWebApi(); }
    }
}

namespace Alliance\CrmEvent\Compat {
    class Params extends \Joomla\Registry\Registry {}
    class Http extends \TimeslotWebApi {}
}

namespace {
    require_once __DIR__ . '/../joomla/com_crmevent/site/src/Helper/SuiteCrmClient.php';
    require_once __DIR__ . '/../wordpress/crmevent/includes/Site/Helper/SuiteCrmClient.php';

    function checkTimeslotWeb($condition, $message)
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $start = '2099-01-02 15:30:00';
    TimeslotWebApi::$map = [
        'event' => ['id' => 'event', 'name' => 'Timed', 'venue_id_c' => '', 'timeslot_enabled_c' => 1,
            'capacity_c' => 5, 'seats_remaining_c' => 0],
        'seats' => [],
        'ticket_types' => [['id' => 'type', 'name' => 'General', 'price' => 5, 'seat_type' => 'Standard']],
        'timeslots' => [['start' => $start, 'label' => 'Afternoon', 'remaining' => 4]],
    ];
    $clients = [
        new \Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient(new \Joomla\Registry\Registry()),
        new \Alliance\CrmEvent\Site\Helper\SuiteCrmClient(new \Alliance\CrmEvent\Compat\Params()),
    ];
    $payload = ['event_id' => 'event', 'general_admission' => true, 'ga_quantity' => 2,
        'timeslot_start' => $start, 'ticket_type_ids_by_seat_type' => ['Standard' => 'type'],
        'first_name' => 'Test', 'last_name' => 'Buyer', 'email' => 'test@example.invalid'];

    foreach ($clients as $client) {
        TimeslotWebApi::$writes = [];
        $result = $client->createPendingRegistration($payload);
        $write = end(TimeslotWebApi::$writes)[1];
        checkTimeslotWeb($write['timeslot_start'] === $start && $result['timeslot_start'] === $start,
            'The exact UTC slot must be stored and returned.');
        checkTimeslotWeb($write['quantity'] === 2 && $write['selected_seat_ids'] === '[]',
            'GA registration must use quantity and no assigned seats.');
        checkTimeslotWeb($result['total_amount'] === 10.0, 'Timed GA must ignore event-wide availability.');

        TimeslotWebApi::$map['event']['timeslot_enabled_c'] = 0;
        try {
            $client->createPendingRegistration($payload);
            throw new \RuntimeException('Untimed event capacity was ignored.');
        } catch (\RuntimeException $error) {
            checkTimeslotWeb(strpos($error->getMessage(), 'Not enough general admission') !== false, $error->getMessage());
        }
        TimeslotWebApi::$map['event']['timeslot_enabled_c'] = 1;

        try {
            $client->createPendingRegistration(array_merge($payload, ['timeslot_start' => '2099-01-02 15:30:01']));
            throw new \RuntimeException('Unadvertised slot was accepted.');
        } catch (\RuntimeException $error) {
            checkTimeslotWeb(strpos($error->getMessage(), 'Select an available time slot') !== false, $error->getMessage());
        }
        $pastStart = '2000-01-02 15:30:00';
        $advertisedSlots = TimeslotWebApi::$map['timeslots'];
        TimeslotWebApi::$map['timeslots'] = [['start' => $pastStart, 'label' => 'Past', 'remaining' => 4]];
        try {
            $client->createPendingRegistration(array_merge($payload, ['timeslot_start' => $pastStart]));
            throw new \RuntimeException('Past slot was accepted.');
        } catch (\RuntimeException $error) {
            checkTimeslotWeb(strpos($error->getMessage(), 'already started') !== false, $error->getMessage());
        }
        TimeslotWebApi::$map['timeslots'] = $advertisedSlots;

        TimeslotWebApi::$reject = true;
        try {
            $client->createPendingRegistration($payload);
            throw new \RuntimeException('Server capacity error was ignored.');
        } catch (\RuntimeException $error) {
            checkTimeslotWeb(strpos($error->getMessage(), 'Time slot is full') !== false, $error->getMessage());
        }
        TimeslotWebApi::$reject = false;

        $reflection = new \ReflectionClass($client);
        $seatIds = $reflection->getMethod('getRegistrationSeatIds');
        $remove = $reflection->getMethod('removeTicketFromRegistration');
        $registration = ['id' => 'registration', 'quantity' => 2, 'selected_seat_ids' => '[]',
            'selected_ticket_type_map' => '{"GA-1":"type","GA-2":"type"}',
            'selected_ticket_price_map' => '{"GA-1":5,"GA-2":5}', 'ticket_type_id' => 'type',
            'amount_paid' => 10, 'registration_status' => 'Confirmed'];
        $ids = $seatIds->invoke($client, $registration);
        $remove->invoke($client, $registration, ['seat_id' => 'GA-1', 'seat_ids' => $ids,
            'ticket_type_map' => ['GA-1' => 'type', 'GA-2' => 'type'], 'price' => 5], ['type' => 'return'], true);
        $write = end(TimeslotWebApi::$writes)[1];
        checkTimeslotWeb($write['quantity'] === 1 && $write['selected_seat_ids'] === '[]'
            && json_decode($write['selected_ticket_type_map'], true) === ['GA-2' => 'type'],
            'Returning one GA ticket must retain the other ticket identity and reduce capacity quantity.');

        TimeslotWebApi::$rows = [
            'ev_Packages' => [['id' => 'package', 'name' => 'Package', 'minimum_programs' => 0]],
            'ev_PackageEvents' => [
                ['id' => 'pe1', 'event_id' => 'event', 'required' => 1],
                ['id' => 'pe2', 'event_id' => 'event2', 'required' => 1],
            ],
        ];
        TimeslotWebApi::$gateway = 'stripe';
        TimeslotWebApi::$writes = [];
        $package = $client->createPendingPackageSubscription([
            'package_id' => 'package', 'selected_seats_by_event' => [], 'ticket_types_by_event' => [
                'event' => ['Standard' => 'type'], 'event2' => ['Standard' => 'type']],
            'ga_quantities_by_event' => ['event' => 2, 'event2' => 2],
            'timeslots_by_event' => ['event' => $start, 'event2' => $start],
            'first_name' => 'Test', 'last_name' => 'Buyer', 'email' => 'test@example.invalid',
        ]);
        $packageWrites = array_values(array_filter(TimeslotWebApi::$writes, static function ($write) {
            return $write[0] === 'ev_Registrations';
        }));
        checkTimeslotWeb(count($packageWrites) === 2 && count($package['registrations']) === 2
            && $packageWrites[0][1]['timeslot_start'] === $start
            && $packageWrites[1][1]['timeslot_start'] === $start,
            'Every package registration must carry its event slot.');
        try {
            $client->createPendingPackageSubscription([
                'package_id' => 'package', 'selected_seats_by_event' => [], 'ticket_types_by_event' => [
                    'event' => ['Standard' => 'type'], 'event2' => ['Standard' => 'type']],
                'ga_quantities_by_event' => ['event' => 2, 'event2' => 2],
                'timeslots_by_event' => ['event' => $start],
                'first_name' => 'Test', 'last_name' => 'Buyer', 'email' => 'test@example.invalid',
            ]);
            throw new \RuntimeException('Package without one slot per event was accepted.');
        } catch (\RuntimeException $error) {
            checkTimeslotWeb(strpos($error->getMessage(), 'Select an available time slot') !== false, $error->getMessage());
        }

        TimeslotWebApi::$gateway = 'none';
        TimeslotWebApi::$rows = [
            'ev_Registrations' => [[
                'id' => 'source', 'event_id' => 'event', 'contact_id' => 'contact',
                'timeslot_start' => '2099-01-02 14:30:00', 'quantity' => 1,
                'registration_status' => 'Confirmed', 'selected_seat_ids' => '[]',
                'selected_ticket_type_map' => '{"GA-1":"type"}',
                'selected_ticket_price_map' => '{"GA-1":5}', 'ticket_type_id' => 'type',
            ]],
            'Contacts' => [['id' => 'contact']],
            'FP_events' => [['id' => 'event', 'name' => 'Timed', 'date_start' => '2000-01-01 00:00:00']],
            'ev_TicketTypes' => [['id' => 'type', 'available_single' => 1, 'available_package' => 1]],
        ];
        TimeslotWebApi::$writes = [];
        $client->createTicketExchange('source', 'GA-1', 'event', 'GA-1', 'type', 'test@example.invalid', $start);
        $write = end(TimeslotWebApi::$writes)[1];
        checkTimeslotWeb($write['timeslot_start'] === $start && $write['selected_seat_ids'] === '[]'
            && $write['quantity'] === 1, 'GA exchange must reserve the replacement slot without assigning a seat.');
        try {
            $client->createTicketExchange('source', 'GA-1', 'event', 'GA-1', 'type', 'test@example.invalid', '2099-01-02 14:30:00');
            throw new \RuntimeException('Exchange to the same slot was accepted.');
        } catch (\RuntimeException $error) {
            checkTimeslotWeb(strpos($error->getMessage(), 'Select an available time slot') !== false
                || strpos($error->getMessage(), 'different event or time slot') !== false, $error->getMessage());
        }
        TimeslotWebApi::$rows = [];
    }
    echo "Timeslot web integration tests passed.\n";
}
