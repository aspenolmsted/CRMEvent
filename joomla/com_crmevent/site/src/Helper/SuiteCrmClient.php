<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\Registry\Registry;

class SuiteCrmClient
{
    private Registry $params;
    private ?string $sessionId = null;

    public function __construct(?Registry $params = null)
    {
        $this->params = $params ?: ComponentHelper::getParams('com_crmevent');
    }

    public function getParams(): Registry
    {
        return $this->params;
    }

    private function getBaseUrl(): string
    {
        $rawUrl = trim((string) $this->params->get('suitecrm_url', ''));
        $baseUrl = preg_replace('#/(index\.php|service/v4_1/rest\.php)$#i', '', rtrim($rawUrl, '/'));
        if ($baseUrl === '') {
            throw new \RuntimeException('SuiteCRM URL is not configured in CRMEvent component options.');
        }
        return $baseUrl;
    }

    private function call(string $method, array $restData): array
    {
        $endpoint = $this->getBaseUrl() . '/service/v4_1/rest.php';
        $http = (new HttpFactory())->getHttp();
        $response = $http->post($endpoint, array(
            'method'        => $method,
            'input_type'    => 'JSON',
            'response_type' => 'JSON',
            'rest_data'     => json_encode($restData),
        ));

        if ($response->code !== 200) {
            throw new \RuntimeException('SuiteCRM API HTTP error ' . $response->code);
        }

        $decoded = json_decode((string) $response->body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON response from SuiteCRM.');
        }

        if (isset($decoded['name'], $decoded['number']) && !isset($decoded['id']) && !isset($decoded['entry_list'])) {
            $module = trim((string) ($restData['module_name'] ?? ''));
            if ($module === '' && isset($restData['modules']) && is_array($restData['modules'])) {
                $module = implode(', ', array_map('strval', $restData['modules']));
            }
            $context = $module !== ''
                ? ' while calling ' . $method . ' for ' . $module
                : ' while calling ' . $method;
            throw new \RuntimeException(
                'SuiteCRM API error' . $context . ': ' . ($decoded['description'] ?? $decoded['name'])
            );
        }

        return $decoded;
    }

    private function login(): string
    {
        if ($this->sessionId !== null) {
            return $this->sessionId;
        }

        $res = $this->call('login', array(
            'user_auth' => array(
                'user_name' => (string) $this->params->get('suitecrm_user', ''),
                'password'  => md5((string) $this->params->get('suitecrm_password', '')),
            ),
            'application_name' => 'Joomla_CRMEvent',
        ));

        if (empty($res['id'])) {
            throw new \RuntimeException('Failed to authenticate with SuiteCRM.');
        }

        $this->sessionId = (string) $res['id'];
        return $this->sessionId;
    }

    private function flattenEntryList(array $apiResponse): array
    {
        $rows = array();
        $entries = isset($apiResponse['entry_list']) ? $apiResponse['entry_list'] : array();
        foreach ($entries as $entry) {
            $item = array('id' => isset($entry['id']) ? $entry['id'] : '');
            $nvList = isset($entry['name_value_list']) ? $entry['name_value_list'] : array();
            foreach ($nvList as $field => $meta) {
                $item[$field] = isset($meta['value']) ? $meta['value'] : '';
            }
            $rows[] = $item;
        }
        return $rows;
    }

    private function decodeJsonArray(string $json): array
    {
        $decoded = json_decode(html_entity_decode($json, ENT_QUOTES, 'UTF-8'), true);
        return is_array($decoded) ? $decoded : array();
    }

    private function getEntryList(string $module, string $query, array $fields): array
    {
        $session = $this->login();
        $rows = array();
        $offset = 0;

        do {
            $res = $this->call('get_entry_list', array(
                'session'                   => $session,
                'module_name'               => $module,
                'query'                     => $query,
                'order_by'                  => '',
                'offset'                    => $offset,
                'select_fields'             => $fields,
                'link_name_to_fields_array' => array(),
                'max_results'               => 200,
                'deleted'                   => 0,
            ));

            $page = $this->flattenEntryList($res);
            $rows = array_merge($rows, $page);
            $nextOffset = isset($res['next_offset']) ? (int) $res['next_offset'] : $offset + count($page);

            if (count($page) < 200 || $nextOffset <= $offset) {
                break;
            }

            $offset = $nextOffset;
        } while (true);

        return $rows;
    }

    private function idsQuery(array $ids, string $table): string
    {
        $safeIds = array_values(array_filter(array_map(
            static function ($id): string {
                return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $id);
            },
            $ids
        )));

        if (empty($safeIds)) {
            return '';
        }

        return $table . ".id IN ('" . implode("','", $safeIds) . "')";
    }

    private function getContactsByEmail(string $email): array
    {
        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array();
        }

        $queryEmail = strtoupper(str_replace("'", "''", $email));
        $rows = $this->getEntryList(
            'Contacts',
            "contacts.id IN (
                SELECT eabr.bean_id
                FROM email_addr_bean_rel eabr
                INNER JOIN email_addresses ea ON ea.id = eabr.email_address_id
                WHERE eabr.bean_module = 'Contacts'
                    AND eabr.deleted = 0
                    AND ea.deleted = 0
                    AND ea.email_address_caps = '{$queryEmail}'
            )",
            array('id', 'first_name', 'last_name')
        );
        $contacts = array();
        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '') {
                $contacts[$id] = array(
                    'id' => $id,
                    'email1' => $email,
                    'first_name' => (string) ($row['first_name'] ?? ''),
                    'last_name' => (string) ($row['last_name'] ?? ''),
                );
            }
        }

        return array_values($contacts);
    }

    private function getRegistration(string $registrationId): ?array
    {
        $id = preg_replace('/[^a-zA-Z0-9\-]/', '', $registrationId);
        if ($id === '') {
            return null;
        }

        $rows = $this->getEntryList('ev_Registrations', "ev_registrations.id = '{$id}'", array(
            'id', 'name', 'event_id', 'contact_id', 'purchased_by_contact_id', 'ticket_type_id', 'registration_status',
            'quantity', 'amount_paid', 'donation_amount', 'transaction_id', 'checkin_token',
            'checked_in_at', 'selected_seat_ids', 'selected_ticket_type_map',
            'selected_ticket_price_map', 'assigned_seats_summary', 'ticket_action_data',
            'ticket_action_history', 'payment_gateway',
        ));

        return $rows[0] ?? null;
    }

    public function getMyRegistrationLookup(string $email): array
    {
        $contacts = $this->getContactsByEmail($email);
        if (empty($contacts)) {
            return array(
                'contact_count' => 0,
                'registrations' => array(),
            );
        }

        $contactIds = array_values(array_unique(array_filter(array_map(
            static function ($id): string {
                return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $id);
            },
            array_column($contacts, 'id')
        ))));
        if (empty($contactIds)) {
            return array(
                'contact_count' => count($contacts),
                'registrations' => array(),
            );
        }
        $registrationFields = array(
            'id', 'name', 'event_id', 'contact_id', 'purchased_by_contact_id', 'ticket_type_id', 'registration_status',
            'quantity', 'amount_paid', 'donation_amount', 'transaction_id', 'checkin_token',
            'checked_in_at', 'selected_seat_ids', 'selected_ticket_type_map',
            'selected_ticket_price_map', 'assigned_seats_summary', 'ticket_action_history',
        );
        $contactIdList = "'" . implode("','", $contactIds) . "'";
        $registrationRows = $this->getEntryList(
            'ev_Registrations',
            "(ev_registrations.contact_id IN ({$contactIdList}) OR ev_registrations.purchased_by_contact_id IN ({$contactIdList}))",
            $registrationFields
        );
        $registrationsById = array();
        foreach ($registrationRows as $registration) {
            if (!empty($registration['id'])) {
                $registrationsById[(string) $registration['id']] = $registration;
            }
        }
        $registrations = array_values($registrationsById);

        $eventIds = array_unique(array_filter(array_column($registrations, 'event_id')));
        $eventRows = empty($eventIds) ? array() : $this->getEntryList(
            'FP_events',
            $this->idsQuery($eventIds, 'fp_events'),
            array('id', 'name', 'date_start', 'date_end')
        );
        $eventsById = array();
        foreach ($eventRows as $event) {
            $eventsById[(string) $event['id']] = $event;
        }

        $seatIds = array();
        $ticketTypeIds = array();
        foreach ($registrations as $registration) {
            $ids = $this->decodeJsonArray((string) ($registration['selected_seat_ids'] ?? '[]'));
            $seatIds = array_merge($seatIds, $ids);
            $typeMap = $this->decodeJsonArray((string) ($registration['selected_ticket_type_map'] ?? '{}'));
            $ticketTypeIds = array_merge($ticketTypeIds, array_values($typeMap));
            if (!empty($registration['ticket_type_id'])) {
                $ticketTypeIds[] = $registration['ticket_type_id'];
            }
        }

        $seatRows = empty($seatIds) ? array() : $this->getEntryList(
            'ev_EventSeats',
            $this->idsQuery($seatIds, 'ev_event_seats'),
            array('id', 'name', 'section_name')
        );
        $seatsById = array();
        foreach ($seatRows as $seat) {
            $seatsById[(string) $seat['id']] = $seat;
        }

        $ticketTypeIds = array_values(array_unique(array_filter($ticketTypeIds)));
        $ticketTypeRows = empty($ticketTypeIds) ? array() : $this->getEntryList(
            'ev_TicketTypes',
            $this->idsQuery($ticketTypeIds, 'ev_ticket_types'),
            array('id', 'name', 'price', 'seat_type')
        );
        $ticketTypesById = array();
        foreach ($ticketTypeRows as $ticketType) {
            $ticketTypesById[(string) $ticketType['id']] = $ticketType;
        }

        foreach ($registrations as &$registration) {
            $registration['event'] = $eventsById[(string) ($registration['event_id'] ?? '')] ?? array();
            $seatList = $this->decodeJsonArray((string) ($registration['selected_seat_ids'] ?? '[]'));
            $typeMap = $this->decodeJsonArray((string) ($registration['selected_ticket_type_map'] ?? '{}'));
            $priceMap = $this->decodeJsonArray((string) ($registration['selected_ticket_price_map'] ?? '{}'));
            $registration['tickets'] = array();
            $mappedTypeIds = is_array($typeMap)
                ? array_values(array_unique(array_filter(array_map('strval', array_values($typeMap)))))
                : array();
            $seatCount = is_array($seatList) ? count($seatList) : 0;
            if (empty($mappedTypeIds) && !empty($registration['ticket_type_id'])) {
                $mappedTypeIds[] = (string) $registration['ticket_type_id'];
            }
            $hasPriceSnapshot = is_array($priceMap) && !empty($priceMap);
            $hasUniformLegacyPrice = !$hasPriceSnapshot && $seatCount > 0 && (
                (!empty($registration['ticket_type_id']) && count($mappedTypeIds) <= 1)
                || (is_array($typeMap) && count($typeMap) === $seatCount && count($mappedTypeIds) === 1)
            );
            $legacyUnitPrice = $hasUniformLegacyPrice
                ? round((float) ($registration['amount_paid'] ?? 0) / $seatCount, 2)
                : null;

            if (is_array($seatList)) {
                foreach ($seatList as $seatId) {
                    $seatId = (string) $seatId;
                    $seat = $seatsById[$seatId] ?? array('id' => $seatId, 'name' => $seatId);
                    $ticketTypeId = (string) ($typeMap[$seatId] ?? '');
                    if ($ticketTypeId === '' && !empty($registration['ticket_type_id'])) {
                        $ticketTypeId = (string) $registration['ticket_type_id'];
                    }
                    $ticketType = $ticketTypesById[$ticketTypeId] ?? array();
                    $hasSnapshot = is_array($priceMap) && array_key_exists($seatId, $priceMap);
                    $priceAvailable = $hasSnapshot || (!$hasPriceSnapshot && $legacyUnitPrice !== null);
                    $price = $hasSnapshot
                        ? (float) $priceMap[$seatId]
                        : (float) ($legacyUnitPrice ?? 0);

                    $registration['tickets'][] = array(
                        'seat_id' => $seatId,
                        'seat_name' => (string) ($seat['name'] ?? $seatId),
                        'ticket_type_id' => $ticketTypeId,
                        'ticket_type_name' => (string) ($ticketType['name'] ?? ''),
                        'price' => $price,
                        'price_available' => $priceAvailable,
                    );
                }
            }
        }
        unset($registration);

        return array(
            'contact_count' => count($contacts),
            'registrations' => $registrations,
        );
    }

    private function getOwnedRegistration(string $registrationId, string $email): array
    {
        $registration = $this->getRegistration($registrationId);
        if (!$registration) {
            throw new \RuntimeException('Registration not found.');
        }

        $contacts = $this->getContactsByEmail($email);
        $contactIds = array_column($contacts, 'id');
        if (!in_array((string) ($registration['contact_id'] ?? ''), $contactIds, true)
            && !in_array((string) ($registration['purchased_by_contact_id'] ?? ''), $contactIds, true)) {
            throw new \RuntimeException('This registration does not belong to your Joomla account.');
        }

        return $registration;
    }

    private function getRegistrationSeatPrice(array $registration, string $seatId, array $seatIds, array $ticketTypeMap): float
    {
        $priceMap = $this->decodeJsonArray((string) ($registration['selected_ticket_price_map'] ?? '{}'));
        if (array_key_exists($seatId, $priceMap)) {
            return round((float) $priceMap[$seatId], 2);
        }
        if (!empty($priceMap)) {
            throw new \RuntimeException('Per-seat purchase prices are incomplete. Please contact the event organizer.');
        }

        if (count($seatIds) === 1) {
            return round((float) ($registration['amount_paid'] ?? 0), 2);
        }

        $typeIds = array_values(array_unique(array_filter(array_map('strval', array_values($ticketTypeMap)))));
        if (empty($typeIds) && !empty($registration['ticket_type_id'])) {
            $typeIds[] = (string) $registration['ticket_type_id'];
        }
        if (count($typeIds) === 1 && count($seatIds) > 0) {
            return round((float) ($registration['amount_paid'] ?? 0) / count($seatIds), 2);
        }

        throw new \RuntimeException(
            'This older mixed-tier registration has no saved per-seat prices. Please contact the event organizer to complete this ticket action.'
        );
    }

    private function appendActionHistory(array $registration, array $action): string
    {
        $history = $this->decodeJsonArray((string) ($registration['ticket_action_history'] ?? '[]'));
        $history[] = $action;

        return json_encode($history, JSON_UNESCAPED_SLASHES);
    }

    private function hasCompletedExchangeSource(array $registration, string $replacementId): bool
    {
        $history = $this->decodeJsonArray((string) ($registration['ticket_action_history'] ?? '[]'));

        foreach ($history as $action) {
            if (is_array($action) && (string) ($action['replacement_registration_id'] ?? '') === $replacementId) {
                return true;
            }
        }

        return false;
    }

    public function getPublicEvents(): array
    {
        $session = $this->login();
        $res = $this->call('get_entry_list', array(
            'session'                   => $session,
            'module_name'               => 'FP_events',
            'query'                     => '',
            'order_by'                  => 'date_start ASC',
            'offset'                    => 0,
            'select_fields'             => array(
                'id', 'name', 'date_start', 'date_end', 'description',
                'venue_id_c', 'capacity_c', 'seats_remaining_c', 'is_public_c',
            ),
            'link_name_to_fields_array' => array(),
            'max_results'               => 200,
            'deleted'                   => 0,
        ));

        $events = array();
        foreach ($this->flattenEntryList($res) as $row) {
            $isPublic = isset($row['is_public_c']) ? (string) $row['is_public_c'] : '';
            if ($isPublic === '' || $isPublic === '1') {
                $events[] = $row;
            }
        }
        return $events;
    }

    public function getEventSeatMap(string $eventId): array
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9\-]/', '', $eventId);
        if ($cleanId === '') {
            throw new \RuntimeException('Invalid event ID.');
        }

        $url = $this->getBaseUrl() . '/index.php?entryPoint=crmevent_publicmap&event_id=' . urlencode($cleanId);
        $http = (new HttpFactory())->getHttp();
        $response = $http->get($url);

        $decoded = json_decode((string) $response->body, true);
        if ($response->code !== 200 || !is_array($decoded)) {
            $errMsg = is_array($decoded) && !empty($decoded['error'])
                ? $decoded['error']
                : ('Failed to load seat map (HTTP ' . $response->code . ').');
            throw new \RuntimeException($errMsg);
        }

        return $decoded;
    }

    public function getEventSeatMapData(string $eventId): array
    {
        return $this->getEventSeatMap($eventId);
    }

    public function findOrCreateContact(string $firstName, string $lastName, string $email, string $phone = ''): string
    {
        $cleanEmail = trim($email);
        $contacts = $this->getContactsByEmail($cleanEmail);
        if (!empty($contacts)) {
            return (string) $contacts[0]['id'];
        }

        $session = $this->login();
        $createRes = $this->call('set_entry', array(
            'session'         => $session,
            'module_name'     => 'Contacts',
            'name_value_list' => array(
                array('name' => 'first_name', 'value' => trim($firstName)),
                array('name' => 'last_name', 'value' => trim($lastName)),
                array('name' => 'email1', 'value' => $cleanEmail),
                array('name' => 'phone_work', 'value' => trim($phone)),
            ),
        ));

        if (empty($createRes['id'])) {
            throw new \RuntimeException('Unable to create Contact in SuiteCRM.');
        }

        return (string) $createRes['id'];
    }

    /**
     * Validates seats and creates a Pending (or Confirmed if free/offline) ev_Registrations record.
     */
    public function createPendingRegistration(array $payload): array
    {
        $eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($payload['event_id'] ?? ''));
        $seatIds = isset($payload['seat_ids']) && is_array($payload['seat_ids']) ? $payload['seat_ids'] : array();
        $ticketTypeIdsBySeatType = isset($payload['ticket_type_ids_by_seat_type'])
            && is_array($payload['ticket_type_ids_by_seat_type'])
            ? $payload['ticket_type_ids_by_seat_type']
            : array();

        if ($eventId === '' || empty($seatIds)) {
            throw new \RuntimeException('Please select at least one seat.');
        }

        $mapData = $this->getEventSeatMap($eventId);
        $seatsById = array();
        foreach (($mapData['seats'] ?? array()) as $s) {
            if (!empty($s['id'])) {
                $seatsById[$s['id']] = $s;
            }
        }

        $ticketTypesById = array();
        foreach (($mapData['ticket_types'] ?? array()) as $tt) {
            if (!empty($tt['id'])) {
                $ticketTypesById[(string) $tt['id']] = $tt;
            }
        }

        $selectedLabels = array();
        $cleanSeatIds = array();
        $selectedTicketTypeMap = array();
        $selectedTicketPriceMap = array();
        $usedTicketTypeIds = array();
        $totalAmount = 0.0;
        foreach ($seatIds as $rawSeatId) {
            $seatId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $rawSeatId);
            if (in_array($seatId, $cleanSeatIds, true)) {
                throw new \RuntimeException('A seat was selected more than once.');
            }
            if (!isset($seatsById[$seatId])) {
                throw new \RuntimeException('One or more selected seats do not exist for this event.');
            }
            if (($seatsById[$seatId]['seat_status'] ?? '') !== 'Available') {
                throw new \RuntimeException('Seat ' . $seatsById[$seatId]['name'] . ' is no longer available.');
            }
            $seatType = trim((string) ($seatsById[$seatId]['seat_type'] ?? '')) ?: 'Standard';
            $ticketTypeId = preg_replace(
                '/[^a-zA-Z0-9\-]/',
                '',
                (string) ($ticketTypeIdsBySeatType[$seatType] ?? '')
            );
            if ($ticketTypeId === '' || !isset($ticketTypesById[$ticketTypeId])) {
                throw new \RuntimeException('No active ticket type is selected for ' . $seatType . ' seats.');
            }

            $ticketType = $ticketTypesById[$ticketTypeId];
            $ticketSeatType = trim((string) ($ticketType['seat_type'] ?? '')) ?: 'Standard';
            if ($seatType !== $ticketSeatType) {
                throw new \RuntimeException('The selected ticket type does not match the seat type for seat ' . $seatId . '.');
            }

            $cleanSeatIds[] = $seatId;
            $selectedLabels[] = $seatsById[$seatId]['name'];
            $selectedTicketTypeMap[$seatId] = $ticketTypeId;
            $selectedTicketPriceMap[$seatId] = round((float) ($ticketType['price'] ?? 0), 2);
            $usedTicketTypeIds[$ticketTypeId] = true;
            $totalAmount += $selectedTicketPriceMap[$seatId];
        }

        $quantity = count($cleanSeatIds);
        $totalAmount = round($totalAmount, 2);
        $registrationTicketTypeId = count($usedTicketTypeIds) === 1
            ? (string) key($usedTicketTypeIds)
            : '';

        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName  = trim((string) ($payload['last_name'] ?? ''));
        $email     = trim((string) ($payload['email'] ?? ''));
        $phone     = trim((string) ($payload['phone'] ?? ''));
        $badgeName = trim((string) ($payload['badge_name'] ?? ($firstName . ' ' . $lastName)));

        $contactId = $this->findOrCreateContact($firstName, $lastName, $email, $phone);
        $session = $this->login();

        $gatewayDriver = (string) $this->params->get('payment_gateway', 'none');
        $requiresCharge = ($gatewayDriver !== 'none' && $totalAmount > 0);
        $initialStatus = $requiresCharge
            ? 'Pending'
            : (string) $this->params->get('default_registration_status', 'Confirmed');

        $eventName = $mapData['event']['name'] ?? 'Event';
        $regName = $eventName . ' - ' . $firstName . ' ' . $lastName . ' (' . implode(', ', $selectedLabels) . ')';

        $res = $this->call('set_entry', array(
            'session'         => $session,
            'module_name'     => 'ev_Registrations',
            'name_value_list' => array(
                array('name' => 'name', 'value' => $regName),
                array('name' => 'event_id', 'value' => $eventId),
                array('name' => 'contact_id', 'value' => $contactId),
                array('name' => 'ticket_type_id', 'value' => $registrationTicketTypeId),
                array('name' => 'quantity', 'value' => $quantity),
                array('name' => 'amount_paid', 'value' => $requiresCharge ? 0 : $totalAmount),
                array('name' => 'registration_status', 'value' => $initialStatus),
                array('name' => 'badge_name', 'value' => $badgeName),
                array('name' => 'selected_seat_ids', 'value' => json_encode($cleanSeatIds)),
                array('name' => 'selected_ticket_type_map', 'value' => json_encode($selectedTicketTypeMap)),
                array('name' => 'selected_ticket_price_map', 'value' => json_encode($selectedTicketPriceMap)),
                array('name' => 'assigned_seats_summary', 'value' => implode(', ', $selectedLabels)),
                array('name' => 'payment_gateway', 'value' => $gatewayDriver),
            ),
        ));

        if (empty($res['id'])) {
            throw new \RuntimeException('Failed to create registration in SuiteCRM.');
        }

        return array(
            'registration_id' => (string) $res['id'],
            'event_id'        => $eventId,
            'event_name'      => $eventName,
            'seats'           => $selectedLabels,
            'quantity'        => $quantity,
            'total_amount'    => $totalAmount,
            'requires_charge' => $requiresCharge,
            'status'          => $initialStatus,
        );
    }

    private function getEvent(string $eventId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9\-]/', '', $eventId);
        $rows = $id === '' ? array() : $this->getEntryList(
            'FP_events',
            "fp_events.id = '{$id}'",
            array('id', 'name', 'date_start', 'date_end')
        );

        if (empty($rows)) {
            throw new \RuntimeException('The event for this ticket could not be found.');
        }

        return $rows[0];
    }

    private function ensureFutureEventIsUpcoming(array $event): void
    {
        $start = trim((string) ($event['date_start'] ?? ''));
        $startTime = $start === '' ? false : strtotime($start);
        if ($startTime === false || $startTime <= time()) {
            throw new \RuntimeException('Ticket returns and exchanges are available only before the event starts.');
        }
    }

    private function getRegistrationSeatIds(array $registration): array
    {
        $seatIds = $this->decodeJsonArray((string) ($registration['selected_seat_ids'] ?? '[]'));
        return array_values(array_map('strval', $seatIds));
    }

    private function validateActionableTicket(array $registration, string $seatId): array
    {
        $seatId = preg_replace('/[^a-zA-Z0-9\-]/', '', $seatId);
        $seatIds = $this->getRegistrationSeatIds($registration);
        $status = (string) ($registration['registration_status'] ?? '');
        if (!in_array($status, array('Confirmed', 'Paid'), true) || !empty($registration['checked_in_at'])) {
            throw new \RuntimeException('Only confirmed, unchecked-in tickets can be returned or exchanged.');
        }
        if ($seatId === '' || !in_array($seatId, $seatIds, true)) {
            throw new \RuntimeException('The selected ticket is no longer part of this registration.');
        }

        $typeMap = $this->decodeJsonArray((string) ($registration['selected_ticket_type_map'] ?? '{}'));

        $price = $this->getRegistrationSeatPrice($registration, $seatId, $seatIds, $typeMap);
        if (!is_finite($price) || $price < 0) {
            throw new \RuntimeException('The saved ticket price is invalid. Please contact the event organizer.');
        }

        return array(
            'seat_id' => $seatId,
            'seat_ids' => $seatIds,
            'ticket_type_map' => $typeMap,
            'price' => $price,
        );
    }

    public function getExchangeSourceTicket(string $registrationId, string $seatId, string $email): array
    {
        $registration = $this->getOwnedRegistration($registrationId, $email);
        $ticket = $this->validateActionableTicket($registration, $seatId);
        $event = $this->getEvent((string) ($registration['event_id'] ?? ''));
        $this->ensureFutureEventIsUpcoming($event);

        $seatRows = $this->getEntryList(
            'ev_EventSeats',
            "ev_event_seats.id = '" . $ticket['seat_id'] . "'",
            array('id', 'name', 'section_name')
        );

        return array(
            'registration_id' => (string) $registration['id'],
            'event_name' => (string) ($event['name'] ?? ''),
            'event_date' => (string) ($event['date_start'] ?? ''),
            'seat_id' => $ticket['seat_id'],
            'seat_name' => (string) ($seatRows[0]['name'] ?? $ticket['seat_id']),
            'price' => $ticket['price'],
        );
    }

    public function returnTicket(string $registrationId, string $seatId, string $email): void
    {
        $registration = $this->getOwnedRegistration($registrationId, $email);
        $ticket = $this->validateActionableTicket($registration, $seatId);
        $event = $this->getEvent((string) ($registration['event_id'] ?? ''));
        $this->ensureFutureEventIsUpcoming($event);

        $this->removeTicketFromRegistration(
            $registration,
            $ticket,
            array(
                'type' => 'return',
                'date' => gmdate('c'),
                'donation_amount' => $ticket['price'],
            ),
            true
        );
        $this->recordTicketDonation(
            (float) $ticket['price'],
            $registration,
            'CRMEvent ticket return',
            'RETURN-' . $registrationId . '-' . $seatId,
            (string) ($event['name'] ?? 'Event') . ' / Seat ' . $this->getSeatName($seatId)
        );
    }

    private function recordTicketDonation(
        float $amount,
        array $registration,
        string $name,
        string $transactionKey,
        string $description
    ): void {
        if (strtolower((string) $this->params->get('ticket_donation_mode', 'registration_only')) !== 'crmfund') {
            return;
        }
        if ($amount <= 0) {
            return;
        }

        $fundId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $this->params->get('ticket_donation_fund_id', ''));
        if ($fundId === '') {
            throw new \RuntimeException('CRMFund is enabled for ticket donations, but no CRMFund Fund ID is configured.');
        }

        $cleanKey = substr(preg_replace('/[^a-zA-Z0-9\-]/', '-', 'CRMEVENT-' . $transactionKey), 0, 128);
        $existing = $this->getEntryList(
            'fr_Donations',
            "fr_donations.transaction_id = '" . str_replace("'", "''", $cleanKey) . "'",
            array('id')
        );
        if (!empty($existing)) {
            return;
        }

        $contactId = (string) (($registration['contact_id'] ?? '') ?: ($registration['purchased_by_contact_id'] ?? ''));
        if ($contactId === '') {
            throw new \RuntimeException('The ticket registration has no SuiteCRM donor Contact.');
        }

        $res = $this->call('set_entry', array(
            'session' => $this->login(),
            'module_name' => 'fr_Donations',
            'name_value_list' => array(
                array('name' => 'name', 'value' => $name),
                array('name' => 'amount', 'value' => round($amount, 2)),
                array('name' => 'tax_deductible_amount', 'value' => round($amount, 2)),
                array('name' => 'date_received', 'value' => gmdate('Y-m-d')),
                array('name' => 'status', 'value' => 'Completed'),
                array('name' => 'gift_type', 'value' => 'In-Kind'),
                array('name' => 'payment_method', 'value' => 'In-Kind'),
                array('name' => 'transaction_id', 'value' => $cleanKey),
                array('name' => 'contact_id', 'value' => $contactId),
                array('name' => 'fund_id', 'value' => $fundId),
                array('name' => 'description', 'value' => $description),
            ),
        ));
        if (empty($res['id'])) {
            throw new \RuntimeException('SuiteCRM did not create the CRMFund donation record.');
        }
    }

    private function removeTicketFromRegistration(
        array $registration,
        array $ticket,
        array $history,
        bool $donatePaidAmount
    ): void {
        $seatId = (string) $ticket['seat_id'];
        $remainingSeatIds = array_values(array_filter(
            $ticket['seat_ids'],
            static function (string $id) use ($seatId): bool {
                return $id !== $seatId;
            }
        ));

        $typeMap = $ticket['ticket_type_map'];
        unset($typeMap[$seatId]);
        $priceMap = $this->decodeJsonArray((string) ($registration['selected_ticket_price_map'] ?? '{}'));
        unset($priceMap[$seatId]);

        $remainingTypeIds = array_values(array_unique(array_filter(array_map('strval', array_values($typeMap)))));
        if (empty($remainingTypeIds) && !empty($registration['ticket_type_id']) && !empty($remainingSeatIds)) {
            $remainingTypeIds[] = (string) $registration['ticket_type_id'];
        }
        $newTicketTypeId = count($remainingTypeIds) === 1 ? $remainingTypeIds[0] : '';
        $seatRows = empty($remainingSeatIds) ? array() : $this->getEntryList(
            'ev_EventSeats',
            $this->idsQuery($remainingSeatIds, 'ev_event_seats'),
            array('id', 'name')
        );
        $seatNames = array();
        foreach ($seatRows as $seat) {
            $seatNames[] = (string) ($seat['name'] ?? '');
        }
        $history['seat_id'] = $seatId;
        $history['seat_name'] = $this->getSeatName($seatId);

        $newAmountPaid = max(
            0,
            round((float) ($registration['amount_paid'] ?? 0) - (float) $ticket['price'], 2)
        );
        $newDonationAmount = (float) ($registration['donation_amount'] ?? 0);
        if ($donatePaidAmount) {
            $newDonationAmount += (float) $ticket['price'];
        }

        $status = count($remainingSeatIds) === 0
            ? ($donatePaidAmount ? 'Returned' : 'Exchanged')
            : (string) ($registration['registration_status'] ?? 'Confirmed');
        $historyJson = $this->appendActionHistory($registration, $history);

        $this->call('set_entry', array(
            'session' => $this->login(),
            'module_name' => 'ev_Registrations',
            'name_value_list' => array(
                array('name' => 'id', 'value' => (string) $registration['id']),
                array('name' => 'selected_seat_ids', 'value' => json_encode($remainingSeatIds)),
                array('name' => 'selected_ticket_type_map', 'value' => json_encode($typeMap)),
                array('name' => 'selected_ticket_price_map', 'value' => json_encode($priceMap)),
                array('name' => 'assigned_seats_summary', 'value' => implode(', ', $seatNames)),
                array('name' => 'quantity', 'value' => count($remainingSeatIds)),
                array('name' => 'ticket_type_id', 'value' => $newTicketTypeId),
                array('name' => 'amount_paid', 'value' => $newAmountPaid),
                array('name' => 'donation_amount', 'value' => round($newDonationAmount, 2)),
                array('name' => 'registration_status', 'value' => $status),
                array('name' => 'ticket_action_history', 'value' => $historyJson),
            ),
        ));
    }

    private function getSeatName(string $seatId): string
    {
        $rows = $this->getEntryList(
            'ev_EventSeats',
            "ev_event_seats.id = '" . preg_replace('/[^a-zA-Z0-9\-]/', '', $seatId) . "'",
            array('id', 'name')
        );

        return (string) ($rows[0]['name'] ?? $seatId);
    }

    public function createTicketExchange(
        string $registrationId,
        string $seatId,
        string $targetEventId,
        string $targetSeatId,
        string $targetTicketTypeId,
        string $email
    ): array {
        $source = $this->getOwnedRegistration($registrationId, $email);
        $sourceTicket = $this->validateActionableTicket($source, $seatId);
        $sourceEvent = $this->getEvent((string) ($source['event_id'] ?? ''));
        $this->ensureFutureEventIsUpcoming($sourceEvent);

        $targetEventId = preg_replace('/[^a-zA-Z0-9\-]/', '', $targetEventId);
        $targetSeatId = preg_replace('/[^a-zA-Z0-9\-]/', '', $targetSeatId);
        $targetTicketTypeId = preg_replace('/[^a-zA-Z0-9\-]/', '', $targetTicketTypeId);
        if ($targetEventId === '' || $targetSeatId === '' || $targetTicketTypeId === '') {
            throw new \RuntimeException('Select a future event, an available seat, and its ticket type.');
        }
        if ($targetEventId === (string) ($source['event_id'] ?? '')) {
            throw new \RuntimeException('Choose a different event for the exchange.');
        }

        $mapData = $this->getEventSeatMap($targetEventId);
        $this->ensureFutureEventIsUpcoming($mapData['event'] ?? array());
        $targetSeats = array();
        foreach (($mapData['seats'] ?? array()) as $targetSeat) {
            $targetSeats[(string) ($targetSeat['id'] ?? '')] = $targetSeat;
        }
        $targetTypes = array();
        foreach (($mapData['ticket_types'] ?? array()) as $targetType) {
            $targetTypes[(string) ($targetType['id'] ?? '')] = $targetType;
        }

        $seat = $targetSeats[$targetSeatId] ?? null;
        $ticketType = $targetTypes[$targetTicketTypeId] ?? null;
        if (!$seat || ($seat['seat_status'] ?? '') !== 'Available') {
            throw new \RuntimeException('The selected replacement seat is no longer available.');
        }
        if (!$ticketType || (trim((string) ($ticketType['seat_type'] ?? '')) ?: 'Standard')
            !== (trim((string) ($seat['seat_type'] ?? '')) ?: 'Standard')) {
            throw new \RuntimeException('The selected ticket type does not match the replacement seat type.');
        }

        $oldPrice = (float) $sourceTicket['price'];
        $newPrice = round((float) ($ticketType['price'] ?? 0), 2);
        if (!is_finite($newPrice) || $newPrice < 0) {
            throw new \RuntimeException('The replacement ticket price is invalid.');
        }
        $chargeAmount = max(0, round($newPrice - $oldPrice, 2));
        $donationAmount = max(0, round($oldPrice - $newPrice, 2));
        $amountAccounted = max($oldPrice, $newPrice);
        $gatewayDriver = (string) $this->params->get('payment_gateway', 'none');
        if ($chargeAmount > 0 && $gatewayDriver === 'none') {
            throw new \RuntimeException('A payment gateway must be configured to collect an exchange price difference.');
        }

        $contactId = (string) (($source['contact_id'] ?? '') ?: ($source['purchased_by_contact_id'] ?? ''));
        $eventName = (string) (($mapData['event']['name'] ?? '') ?: 'Event');
        $actionData = array(
            'type' => 'exchange',
            'source_registration_id' => (string) $source['id'],
            'source_seat_id' => (string) $sourceTicket['seat_id'],
            'source_price' => $oldPrice,
            'target_event_id' => $targetEventId,
            'target_seat_id' => $targetSeatId,
            'target_ticket_type_id' => $targetTicketTypeId,
            'target_price' => $newPrice,
            'charge_amount' => $chargeAmount,
            'donation_amount' => $donationAmount,
            'amount_accounted' => $amountAccounted,
        );

        $registration = $this->call('set_entry', array(
            'session' => $this->login(),
            'module_name' => 'ev_Registrations',
            'name_value_list' => array(
                array('name' => 'name', 'value' => $eventName . ' - Ticket exchange'),
                array('name' => 'event_id', 'value' => $targetEventId),
                array('name' => 'contact_id', 'value' => $contactId),
                array('name' => 'purchased_by_contact_id', 'value' => (string) ($source['purchased_by_contact_id'] ?? '')),
                array('name' => 'ticket_type_id', 'value' => $targetTicketTypeId),
                array('name' => 'quantity', 'value' => 1),
                array('name' => 'amount_paid', 'value' => $chargeAmount > 0 ? 0 : $amountAccounted),
                array('name' => 'donation_amount', 'value' => 0),
                array('name' => 'registration_status', 'value' => $chargeAmount > 0 ? 'Pending' : 'Confirmed'),
                array('name' => 'selected_seat_ids', 'value' => json_encode(array($targetSeatId))),
                array('name' => 'selected_ticket_type_map', 'value' => json_encode(array($targetSeatId => $targetTicketTypeId))),
                array('name' => 'selected_ticket_price_map', 'value' => json_encode(array($targetSeatId => $newPrice))),
                array('name' => 'assigned_seats_summary', 'value' => (string) ($seat['name'] ?? '')),
                array('name' => 'payment_gateway', 'value' => $gatewayDriver),
                array('name' => 'ticket_action_data', 'value' => json_encode($actionData, JSON_UNESCAPED_SLASHES)),
                array('name' => 'ticket_action_history', 'value' => json_encode(array(array(
                    'type' => 'exchange-created',
                    'date' => gmdate('c'),
                    'source_registration_id' => (string) $source['id'],
                    'source_seat_id' => (string) $sourceTicket['seat_id'],
                    'donation_amount' => $donationAmount,
                )), JSON_UNESCAPED_SLASHES)),
            ),
        ));

        if (empty($registration['id'])) {
            throw new \RuntimeException('Could not create the replacement registration in SuiteCRM.');
        }

        return array(
            'registration_id' => (string) $registration['id'],
            'event_id' => $targetEventId,
            'event_name' => $eventName,
            'charge_amount' => $chargeAmount,
            'amount_accounted' => $amountAccounted,
            'currency' => (string) $this->params->get('currency', 'USD'),
            'payment_gateway' => $gatewayDriver,
            'action_data' => $actionData,
        );
    }

    public function finalizeTicketExchange(
        string $registrationId,
        string $email,
        string $transactionRef = '',
        bool $paymentConfirmed = false
    ): void
    {
        $replacement = $this->getOwnedRegistration($registrationId, $email);
        $actionData = $this->decodeJsonArray((string) ($replacement['ticket_action_data'] ?? '{}'));
        if (($actionData['type'] ?? '') !== 'exchange') {
            throw new \RuntimeException('This registration is not a pending ticket exchange.');
        }

        $replacementStatus = (string) ($replacement['registration_status'] ?? '');
        if (!in_array($replacementStatus, array('Pending', 'Confirmed', 'Paid'), true)) {
            throw new \RuntimeException('This ticket exchange is no longer active.');
        }
        if ($replacementStatus === 'Pending' && !$paymentConfirmed) {
            throw new \RuntimeException('Exchange payment must be confirmed before transferring the original ticket.');
        }

        if (empty($actionData['completed'])) {
            $source = $this->getOwnedRegistration((string) ($actionData['source_registration_id'] ?? ''), $email);
            $sourceSeatId = (string) ($actionData['source_seat_id'] ?? '');
            $sourceTicketAlreadyMoved = !in_array($sourceSeatId, $this->getRegistrationSeatIds($source), true)
                && $this->hasCompletedExchangeSource($source, $registrationId);
            $ticket = null;
            if (!$sourceTicketAlreadyMoved) {
                $ticket = $this->validateActionableTicket($source, $sourceSeatId);
                $this->ensureFutureEventIsUpcoming($this->getEvent((string) ($source['event_id'] ?? '')));
                if (round((float) $ticket['price'], 2) !== round((float) ($actionData['source_price'] ?? -1), 2)) {
                    throw new \RuntimeException('The source ticket price changed during checkout. Please contact the event organizer.');
                }
            }
            $this->ensureFutureEventIsUpcoming($this->getEvent((string) ($replacement['event_id'] ?? '')));

            if ($replacementStatus === 'Pending') {
                $this->finalizeRegistrationPayment(
                    $registrationId,
                    (float) ($actionData['amount_accounted'] ?? 0),
                    $transactionRef
                );
            }

            if (!$sourceTicketAlreadyMoved) {
                $this->removeTicketFromRegistration(
                    $source,
                    $ticket,
                    array(
                        'type' => 'exchange',
                        'date' => gmdate('c'),
                        'replacement_registration_id' => $registrationId,
                        'donation_amount' => (float) ($actionData['donation_amount'] ?? 0),
                    ),
                    false
                );
            }
            $this->recordTicketDonation(
                (float) ($actionData['donation_amount'] ?? 0),
                $source,
                'CRMEvent ticket exchange donation',
                'EXCHANGE-' . $registrationId . '-' . $sourceSeatId,
                'Exchange replacement registration ' . $registrationId
                    . ' / Source seat ' . $this->getSeatName($sourceSeatId)
            );
            $actionData['completed'] = true;
            $actionData['completed_at'] = gmdate('c');

            $this->call('set_entry', array(
                'session' => $this->login(),
                'module_name' => 'ev_Registrations',
                'name_value_list' => array(
                    array('name' => 'id', 'value' => $registrationId),
                    array('name' => 'donation_amount', 'value' => (float) ($actionData['donation_amount'] ?? 0)),
                    array('name' => 'ticket_action_data', 'value' => json_encode($actionData, JSON_UNESCAPED_SLASHES)),
                ),
            ));
        }
    }

    public function getPendingExchange(string $registrationId, string $email): array
    {
        $registration = $this->getOwnedRegistration($registrationId, $email);
        $actionData = $this->decodeJsonArray((string) ($registration['ticket_action_data'] ?? '{}'));
        if (($actionData['type'] ?? '') !== 'exchange') {
            throw new \RuntimeException('This registration is not a ticket exchange.');
        }
        if (!in_array((string) ($registration['registration_status'] ?? ''), array('Pending', 'Confirmed', 'Paid'), true)) {
            throw new \RuntimeException('This ticket exchange is no longer active.');
        }

        return array(
            'status' => (string) ($registration['registration_status'] ?? ''),
            'event_id' => (string) ($registration['event_id'] ?? ''),
            'charge_amount' => (float) ($actionData['charge_amount'] ?? 0),
            'amount_accounted' => (float) ($actionData['amount_accounted'] ?? 0),
            'action_data' => $actionData,
        );
    }

    public function finalizeRegistrationPayment(string $registrationId, float $amountPaid, string $transactionRef = '', string $status = ''): void
    {
        $session = $this->login();
        $finalStatus = $status !== ''
            ? $status
            : (string) $this->params->get('default_registration_status', 'Confirmed');

        $fields = array(
            array('name' => 'id', 'value' => $registrationId),
            array('name' => 'registration_status', 'value' => $finalStatus),
            array('name' => 'amount_paid', 'value' => round($amountPaid, 2)),
        );

        if ($transactionRef !== '') {
            $fields[] = array('name' => 'transaction_id', 'value' => $transactionRef);
            $fields[] = array('name' => 'description', 'value' => 'Payment Transaction Ref: ' . $transactionRef);
        }

        $this->call('set_entry', array(
            'session'         => $session,
            'module_name'     => 'ev_Registrations',
            'name_value_list' => $fields,
        ));
    }

    public function cancelFailedRegistration(string $registrationId, string $reason): void
    {
        $session = $this->login();
        $this->call('set_entry', array(
            'session'         => $session,
            'module_name'     => 'ev_Registrations',
            'name_value_list' => array(
                array('name' => 'id', 'value' => $registrationId),
                array('name' => 'registration_status', 'value' => 'Cancelled'),
                array('name' => 'selected_seat_ids', 'value' => '[]'),
                array('name' => 'description', 'value' => 'Payment failed/cancelled: ' . $reason),
            ),
        ));
    }
}