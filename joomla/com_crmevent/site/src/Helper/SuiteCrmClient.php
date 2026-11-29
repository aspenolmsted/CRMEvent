<?php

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
            throw new \RuntimeException('SuiteCRM API error: ' . ($decoded['description'] ?? $decoded['name']));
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
        $session = $this->login();
        $cleanEmail = trim($email);

        $searchRes = $this->call('search_by_module', array(
            'session'             => $session,
            'search_string'       => $cleanEmail,
            'modules'             => array('Contacts'),
            'offset'              => 0,
            'max_results'         => 5,
            'assigned_user_id'    => '',
            'select_fields'       => array('id', 'first_name', 'last_name', 'email1'),
            'unified_search_only' => false,
            'favorites'           => false,
        ));

        $entryList = isset($searchRes['entry_list']) ? $searchRes['entry_list'] : array();
        foreach ($entryList as $modBlock) {
            $records = isset($modBlock['records']) ? $modBlock['records'] : array();
            foreach ($records as $rec) {
                $id = isset($rec['id']['value']) ? $rec['id']['value'] : '';
                $recEmail = isset($rec['email1']['value']) ? $rec['email1']['value'] : '';
                if ($id !== '' && strcasecmp($recEmail, $cleanEmail) === 0) {
                    return (string) $id;
                }
            }
        }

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
        $usedTicketTypeIds = array();
        $totalAmount = 0.0;
        foreach ($seatIds as $rawSeatId) {
            $sid = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $rawSeatId);
            if (in_array($sid, $cleanSeatIds, true)) {
                throw new \RuntimeException('A seat was selected more than once.');
            }
            if (!isset($seatsById[$sid])) {
                throw new \RuntimeException('One or more selected seats do not exist for this event.');
            }
            if (($seatsById[$sid]['seat_status'] ?? '') !== 'Available') {
                throw new \RuntimeException('Seat ' . $seatsById[$sid]['name'] . ' is no longer available.');
            }
            $seatType = trim((string) ($seatsById[$sid]['seat_type'] ?? '')) ?: 'Standard';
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
                throw new \RuntimeException('The selected ticket type does not match the seat type for seat ' . $sid . '.');
            }

            $cleanSeatIds[] = $sid;
            $selectedLabels[] = $seatsById[$sid]['name'];
            $selectedTicketTypeMap[$sid] = $ticketTypeId;
            $usedTicketTypeIds[$ticketTypeId] = true;
            $totalAmount += (float) ($ticketType['price'] ?? 0);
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