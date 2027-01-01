<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\Helper;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\Http;
use Alliance\CrmEvent\Compat\Params;

class SuiteCrmClient
{
    private const SESSION_CACHE_TTL = 3600;
    private const PUBLIC_CACHE_TTL = 120;
    private const READ_METHODS = array('get_entry_list', 'get_entry', 'get_entries', 'search_by_module');

    private Params $params;
    private ?string $sessionId = null;
    private bool $sessionFromCache = false;

    public function __construct(?Params $params = null)
    {
        $this->params = $params ?: ComponentHelper::getParams('com_crmevent');
    }

    public function getParams(): Params
    {
        return $this->params;
    }

    private function checkoutFee(array $settings, float $subtotal, int $quantity): float
    {
        if ($quantity < 1) {
            return 0.0;
        }
        $fees = array();
        foreach (array('ticket', 'transaction') as $basis) {
            $fee = $settings[$basis] ?? array('type' => 'fixed', 'value' => 0);
            if (!is_array($fee) || !in_array($fee['type'] ?? null, array('fixed', 'percent'), true)
                || !isset($fee['value']) || !is_numeric($fee['value'])
                || !is_finite((float) $fee['value']) || (float) $fee['value'] < 0) {
                throw new \RuntimeException('Invalid CRMEvent ' . $basis . ' fee configuration.');
            }
            $fees[$basis] = $fee;
        }
        return round($fees['ticket']['type'] === 'percent'
            ? $subtotal * (float) $fees['ticket']['value'] / 100
            : $quantity * (float) $fees['ticket']['value'], 2)
            + round($fees['transaction']['type'] === 'percent'
                ? $subtotal * (float) $fees['transaction']['value'] / 100
                : (float) $fees['transaction']['value'], 2);
    }

    private function getBaseUrl(): string
    {
        $rawUrl = trim((string) $this->params->get('suitecrm_url', ''));
        $baseUrl = preg_replace('#/(index\.php|service/v4_1/rest\.php)$#i', '', rtrim($rawUrl, '/'));
        if ($baseUrl === '') {
            throw new \RuntimeException('SuiteCRM URL is not configured in the CRMEvent settings.');
        }
        return $baseUrl;
    }

    private function call(string $method, array $restData): array
    {
        try {
            return $this->callOnce($method, $restData);
        } catch (\RuntimeException $e) {
            if (!$this->retryWithFreshSession($method, $restData)) {
                throw $e;
            }
            $restData['session'] = $this->login();
            return $this->callOnce($method, $restData);
        }
    }

    private function callOnce(string $method, array $restData): array
    {
        $endpoint = $this->getBaseUrl() . '/service/v4_1/rest.php';
        $http = new Http();
        $response = $http->post($endpoint, array(
            'method'        => $method,
            'input_type'    => 'JSON',
            'response_type' => 'JSON',
            'rest_data'     => json_encode($restData),
        ));

        if ($response->code !== 200) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
            $error = json_decode((string) $response->body, true);
            $detail = is_array($error) ? ($error['description'] ?? $error['error'] ?? '') : '';
            throw new \RuntimeException('SuiteCRM API HTTP error ' . $response->code . (is_string($detail) && $detail !== '' ? ': ' . $detail : ''));
        }

        $decoded = json_decode((string) $response->body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid JSON response from SuiteCRM.');
        }

        if (!empty($decoded['error']) && is_string($decoded['error']) && empty($decoded['id'])) {
            throw new \RuntimeException($decoded['error']);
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
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                'SuiteCRM API error' . $context . ': ' . ($decoded['description'] ?? $decoded['name'])
            );
        }

        return $decoded;
    }

    /** Drops a possibly stale cached session and allows one retry for read-only calls. */
    private function retryWithFreshSession(string $method, array $restData): bool
    {
        if ($method === 'login' || !$this->sessionFromCache || empty($restData['session'])
            || !in_array($method, self::READ_METHODS, true)) {
            return false;
        }

        $this->sessionFromCache = false;
        $this->sessionId = null;
        $this->forgetCachedSession();

        return true;
    }

    private function login(): string
    {
        if ($this->sessionId !== null) {
            return $this->sessionId;
        }

        $cached = $this->getCachedSession();
        if ($cached !== null) {
            $this->sessionId = $cached;
            $this->sessionFromCache = true;
            return $cached;
        }

        $res = $this->call('login', array(
            'user_auth' => array(
                'user_name' => (string) $this->params->get('suitecrm_user', ''),
                'password'  => md5((string) $this->params->get('suitecrm_password', '')),
            ),
            'application_name' => 'WordPress_CRMEvent',
        ));

        if (empty($res['id'])) {
            throw new \RuntimeException('Failed to authenticate with SuiteCRM.');
        }

        $this->sessionId = (string) $res['id'];
        $this->storeCachedSession($this->sessionId);
        return $this->sessionId;
    }

    private function sessionCacheKey(): string
    {
        return 'crmevent_sc_' . md5(
            $this->getBaseUrl() . '|'
            . (string) $this->params->get('suitecrm_user', '') . '|'
            . md5((string) $this->params->get('suitecrm_password', ''))
        );
    }

    private function getCachedSession(): ?string
    {
        if (!function_exists('get_transient')) {
            return null;
        }
        $data = get_transient($this->sessionCacheKey());

        return is_string($data) && $data !== '' ? $data : null;
    }

    private function storeCachedSession(string $sessionId): void
    {
        if (function_exists('set_transient')) {
            set_transient($this->sessionCacheKey(), $sessionId, self::SESSION_CACHE_TTL);
        }
    }

    private function forgetCachedSession(): void
    {
        if (function_exists('delete_transient')) {
            delete_transient($this->sessionCacheKey());
        }
    }

    /** Serves public read-only data from transients for a short TTL. */
    private function cachedPublic(string $what, array $args, callable $callback): array
    {
        if (!function_exists('get_transient') || !function_exists('set_transient')) {
            return $callback();
        }
        $key = 'crmevent_pub_' . $what . '_' . md5((string) json_encode($args));
        $hit = get_transient($key);
        if (is_array($hit)) {
            return $hit;
        }

        $result = $callback();

        if (is_array($result)) {
            set_transient($key, $result, self::PUBLIC_CACHE_TTL);
        }

        return $result;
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

    /**
     * Fetches records by id via get_entries. Uses no query WHERE clause, so it
     * works on SuiteCRM 8 where disable_v4_api_query_where blocks get_entry_list
     * queries.
     *
     * @return array<int,array>
     */
    private function getEntries(string $module, array $ids, array $fields): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static function ($id): string {
                return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $id);
            },
            $ids
        ))));
        if (empty($ids)) {
            return array();
        }

        $res = $this->call('get_entries', array(
            'session'                   => $this->login(),
            'module_name'               => $module,
            'ids'                       => $ids,
            'select_fields'             => $fields,
            'link_name_to_fields_array' => array(),
            'track_view'                => false,
        ));

        return $this->flattenEntryList($res);
    }

    private function getEntryList(string $module, string $query, array $fields, ?callable $filter = null): array
    {
        try {
            return $this->getEntryListQuery($module, $query, $fields);
        } catch (\Throwable $e) {
            if ($filter === null || !$this->isQueryBlockedError($e)) {
                throw $e;
            }
            // SuiteCRM 8 blocks WHERE clauses in get_entry_list; fall back to
            // fetching all rows and filtering in PHP.
            return $this->getEntryListFiltered($module, $fields, $filter);
        }
    }

    /** True when SuiteCRM rejected the query WHERE clause (SuiteCRM 8). */
    private function isQueryBlockedError(\Throwable $e): bool
    {
        return (bool) preg_match('/disable_v4_api_query_where|query parameter blocked|you do not have access/i', $e->getMessage());
    }

    /** @return array<int,array> */
    private function getEntryListQuery(string $module, string $query, array $fields): array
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

    /**
     * get_entry_list without a WHERE clause, paged through all records and
     * filtered in PHP. Used when SuiteCRM 8's disable_v4_api_query_where
     * blocks queries.
     *
     * @return array<int,array>
     */
    private function getEntryListFiltered(string $module, array $fields, callable $filter): array
    {
        $session = $this->login();
        $rows = array();
        $offset = 0;

        do {
            $res = $this->call('get_entry_list', array(
                'session'                   => $session,
                'module_name'               => $module,
                'query'                     => '',
                'order_by'                  => '',
                'offset'                    => $offset,
                'select_fields'             => $fields,
                'link_name_to_fields_array' => array(),
                'max_results'               => 200,
                'deleted'                   => 0,
            ));

            $page = $this->flattenEntryList($res);
            foreach ($page as $row) {
                if ($filter($row)) {
                    $rows[] = $row;
                }
            }
            $nextOffset = isset($res['next_offset']) ? (int) $res['next_offset'] : $offset + count($page);

            if (count($page) < 200 || $nextOffset <= $offset) {
                break;
            }

            $offset = $nextOffset;
        } while (true);

        return $rows;
    }

    private function getContactsByEmail(string $email): array
    {
        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return array();
        }

        $queryEmail = strtoupper(str_replace("'", "''", $email));
        $fields = array('id', 'first_name', 'last_name', 'email1');
        try {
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
                $fields
            );
        } catch (\Throwable $e) {
            if (!$this->isQueryBlockedError($e)) {
                throw $e;
            }
            // SuiteCRM 8 blocks the query WHERE clause; match on the contact's
            // primary email field instead.
            $rows = $this->getEntryListFiltered('Contacts', $fields, static function (array $row) use ($email): bool {
                return strcasecmp((string) ($row['email1'] ?? ''), $email) === 0;
            });
        }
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

        $rows = $this->getEntries('ev_Registrations', array($id), array(
            'id', 'name', 'event_id', 'contact_id', 'purchased_by_contact_id', 'package_subscription_id', 'ticket_type_id', 'registration_status',
            'quantity', 'amount_paid', 'checkout_total', 'donation_amount', 'transaction_id', 'checkin_token',
            'checked_in_at', 'timeslot_start', 'selected_seat_ids', 'selected_ticket_type_map',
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
            'id', 'name', 'event_id', 'contact_id', 'purchased_by_contact_id', 'package_subscription_id', 'ticket_type_id', 'registration_status',
            'quantity', 'amount_paid', 'donation_amount', 'transaction_id', 'checkin_token',
            'checked_in_at', 'timeslot_start', 'selected_seat_ids', 'selected_ticket_type_map',
            'selected_ticket_price_map', 'assigned_seats_summary', 'ticket_action_history',
        );
        $contactIdList = "'" . implode("','", $contactIds) . "'";
        $registrationRows = $this->getEntryList(
            'ev_Registrations',
            "(ev_registrations.contact_id IN ({$contactIdList}) OR ev_registrations.purchased_by_contact_id IN ({$contactIdList}))",
            $registrationFields,
            static function (array $row) use ($contactIds): bool {
                return in_array((string) ($row['contact_id'] ?? ''), $contactIds, true)
                    || in_array((string) ($row['purchased_by_contact_id'] ?? ''), $contactIds, true);
            }
        );
        $registrationsById = array();
        foreach ($registrationRows as $registration) {
            if (!empty($registration['id'])) {
                $registrationsById[(string) $registration['id']] = $registration;
            }
        }
        $registrations = array_values($registrationsById);

        $eventIds = array_unique(array_filter(array_column($registrations, 'event_id')));
        $eventRows = $this->getEntries('FP_events', $eventIds, array('id', 'name', 'date_start', 'date_end'));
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

        $seatRows = $this->getEntries('ev_EventSeats', $seatIds, array('id', 'name', 'section_name'));
        $seatsById = array();
        foreach ($seatRows as $seat) {
            $seatsById[(string) $seat['id']] = $seat;
        }

        $ticketTypeIds = array_values(array_unique(array_filter($ticketTypeIds)));
        $ticketTypeRows = $this->getEntries('ev_TicketTypes', $ticketTypeIds, array('id', 'name', 'price', 'seat_type'));
        $ticketTypesById = array();
        foreach ($ticketTypeRows as $ticketType) {
            $ticketTypesById[(string) $ticketType['id']] = $ticketType;
        }

        foreach ($registrations as &$registration) {
            $registration['event'] = $eventsById[(string) ($registration['event_id'] ?? '')] ?? array();
            $seatList = $this->getRegistrationSeatIds($registration);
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
                    $seat = $seatsById[$seatId] ?? array('id' => $seatId, 'name' => strpos($seatId, 'GA-') === 0 ? 'General Admission' : $seatId);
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
            throw new \RuntimeException('This registration does not belong to your account.');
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
        return $this->cachedPublic('events', array(), function (): array {
            return $this->loadPublicEvents();
        });
    }

    private function loadPublicEvents(): array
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
                'venue_id_c', 'capacity_c', 'seats_remaining_c', 'is_public_c', 'timeslot_enabled_c',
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

    public function getPublicPackages(): array
    {
        return $this->cachedPublic('packages', array(), function (): array {
            return $this->loadPublicPackages();
        });
    }

    private function loadPublicPackages(): array
    {
        $packages = $this->getEntryList(
            'ev_Packages',
            "ev_packages.status = 'Active'",
            array('id', 'name', 'description', 'status', 'minimum_programs', 'prorate_after_start'),
            static function (array $row): bool {
                return (string) ($row['status'] ?? '') === 'Active';
            }
        );

        $result = array();
        foreach ($packages as $package) {
            $packageId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($package['id'] ?? ''));
            if ($packageId === '') {
                continue;
            }

            $events = $this->getPackageEventRows($packageId);
            if (!empty($events)) {
                $package['events'] = $events;
                $result[] = $package;
            }
        }

        return $result;
    }

    public function getPublicPackage(string $packageId, bool $allowInactive = false): array
    {
        return $this->cachedPublic('package', array($packageId, $allowInactive), function () use ($packageId, $allowInactive): array {
            return $this->loadPublicPackage($packageId, $allowInactive);
        });
    }

    private function loadPublicPackage(string $packageId, bool $allowInactive = false): array
    {
        $id = preg_replace('/[^a-zA-Z0-9\-]/', '', $packageId);
        if ($id === '') {
            throw new \RuntimeException('Invalid package ID.');
        }

        $rows = $this->getEntries('ev_Packages', array($id), array(
            'id', 'name', 'description', 'status', 'minimum_programs', 'exclude_fees', 'prorate_after_start'
        ));
        if (!$allowInactive) {
            $rows = array_values(array_filter($rows, static function (array $row): bool {
                return (string) ($row['status'] ?? '') === 'Active';
            }));
        }
        if (empty($rows)) {
            throw new \RuntimeException('This package is not available.');
        }

        $package = $rows[0];
        $package['minimum_programs'] = max(0, (int) ($package['minimum_programs'] ?? 0));
        $package['program_rule'] = $package['minimum_programs'] > 0;
        $prorate = !$allowInactive && !empty($package['prorate_after_start']);
        $package['prorated'] = false;
        $eventRows = $this->getPackageEventRows($id);
        if (empty($eventRows)) {
            throw new \RuntimeException('This package does not have any events configured.');
        }
        if (!array_filter($eventRows, static function (array $event): bool { return !empty($event['required']); })) {
            throw new \RuntimeException('This package must contain at least one required event.');
        }

        $eventMaps = array();
        foreach ($eventRows as $eventRow) {
            $eventId = (string) ($eventRow['event_id'] ?? '');
            if ($eventId === '') {
                continue;
            }

            try {
                $map = $this->filterMapTicketTypes($this->getEventSeatMap($eventId), array('package'));
            } catch (\RuntimeException $e) {
                if (empty($eventRow['required']) && $e->getMessage() === 'Event is not open for public registration.') {
                    continue;
                }
                if (!empty($eventRow['required'])) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    throw new \RuntimeException(
                        'A required event in this package is not available for public registration.',
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                        0,
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                        $e
                    );
                }
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw $e;
            }

            $eventRow['event'] = $map['event'] ?? array();
            if ($prorate) {
                $start = (string) ($eventRow['event']['date_start'] ?? '');
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $start, new \DateTimeZone('UTC'));
                if (!$date || $date->format('Y-m-d H:i:s') !== $start) {
                    throw new \RuntimeException('An event in this package has an invalid start date.');
                }
                if ($date->getTimestamp() <= time()) {
                    $package['prorated'] = true;
                    continue;
                }
            }
            $eventRow['event_name'] = (string) ($eventRow['event_name'] ?? '') ?: (string) ($eventRow['event']['name'] ?? 'Event');
            $eventRow['venue_name'] = (string) ($map['venue_name'] ?? '');
            $eventRow['layout'] = $map['layout'] ?? array();
            $eventRow['seats'] = $map['seats'] ?? array();
            $eventRow['timeslots'] = $map['timeslots'] ?? array();
            $eventRow['ticket_types'] = $map['ticket_types'] ?? array();
            $eventRow['fee_settings'] = $map['package_fee_settings'] ?? $map['fee_settings'] ?? array();
            $eventRow['program_id'] = (string) ($eventRow['event']['program_id_c'] ?? '');
            $eventRow['program_name'] = (string) ($eventRow['event']['program_name_c'] ?? '');
            $eventRow['general_admission'] = trim((string) ($eventRow['event']['venue_id_c'] ?? '')) === ''
                || empty($eventRow['seats']);
            $eventMaps[] = $eventRow;
        }

        $requiredIds = array();
        foreach ($eventMaps as $eventMap) {
            if (!empty($eventMap['required'])) {
                $requiredIds[] = (string) $eventMap['event_id'];
            }
        }
        if (empty($eventMaps)) {
            throw new \RuntimeException('This package has no upcoming events.');
        }
        if (empty($requiredIds) && !$package['prorated']) {
            throw new \RuntimeException('This package must contain at least one available required event.');
        }

        if ($package['minimum_programs'] > 0) {
            $availableProgramIds = array();
            $requiredProgramIds = array();
            foreach ($eventMaps as $eventMap) {
                $programId = (string) ($eventMap['program_id'] ?? '');
                if ($programId !== '') {
                    $availableProgramIds[$programId] = true;
                    if (!empty($eventMap['required'])) {
                        $requiredProgramIds[$programId] = true;
                    }
                }
            }
            if ($prorate) {
                $package['minimum_programs'] = min($package['minimum_programs'], count($availableProgramIds));
            } elseif (count($availableProgramIds) < $package['minimum_programs']) {
                throw new \RuntimeException(
                    'This package requires more distinct programs than are currently available.'
                );
            }
            $requiredEventCount = count($requiredIds);
            if ($requiredEventCount > count($requiredProgramIds)) {
                throw new \RuntimeException(
                    'This package has required events from the same program and cannot be purchased under its program rule.'
                );
            }
        }

        $mapEvents = array_values(array_filter($eventMaps, static function (array $eventMap): bool {
            return empty($eventMap['general_admission']);
        }));
        $sameVenue = count($mapEvents) > 1;
        $firstVenueId = (string) ($mapEvents[0]['event']['venue_id_c'] ?? '');
        $firstLayout = json_encode($mapEvents[0]['layout'] ?? array());
        foreach ($mapEvents as $eventMap) {
            if ((string) ($eventMap['event']['venue_id_c'] ?? '') !== $firstVenueId
                || json_encode($eventMap['layout'] ?? array()) !== $firstLayout) {
                $sameVenue = false;
                break;
            }
        }

        $package['events'] = $eventMaps;
        $package['fee_settings'] = !empty($package['exclude_fees']) ? array() : ($eventMaps[0]['fee_settings'] ?? array());
        $package['overlay_eligible'] = $sameVenue && $firstVenueId !== '';

        return $package;
    }

    public function getMySubscriptionLookup(string $email, bool $includeRenewalFields = true): array
    {
        $contacts = $this->getContactsByEmail($email);
        $contactIds = array_values(array_unique(array_filter(array_map(
            static function (array $contact): string {
                return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($contact['id'] ?? ''));
            },
            $contacts
        ))));
        if (empty($contactIds)) {
            return array(
                'contact_count' => count($contacts),
                'subscriptions' => array(),
                'renewal_fields_available' => true,
                'renewal_fields_error' => '',
            );
        }

        $contactList = "'" . implode("','", $contactIds) . "'";
        $rows = $this->getEntryList(
            'ev_PackageSubscriptions',
            "ev_package_subscriptions.contact_id IN ({$contactList})",
            array('id', 'name', 'contact_id', 'subscription_status', 'quantity'),
            static function (array $row) use ($contactIds): bool {
                return in_array((string) ($row['contact_id'] ?? ''), $contactIds, true);
            }
        );
        foreach ($rows as $row) {
            if (!array_key_exists('contact_id', $row)) {
                throw new \RuntimeException('SuiteCRM returned a subscription without its contact.');
            }
        }
        $subscriptions = array_values(array_filter($rows, static function (array $row) use ($contactIds): bool {
            return in_array((string) ($row['contact_id'] ?? ''), $contactIds, true);
        }));

        $renewalFieldsAvailable = !$includeRenewalFields || !$subscriptions;
        $renewalFieldsError = '';
        if ($includeRenewalFields && $subscriptions) {
            try {
                $renewalRows = $this->getEntryList(
                    'ev_PackageSubscriptions',
                    "ev_package_subscriptions.contact_id IN ({$contactList})",
                    array('id', 'contact_id', 'rolled_over_from_id', 'amount_paid'),
                    static function (array $row) use ($contactIds): bool {
                        return in_array((string) ($row['contact_id'] ?? ''), $contactIds, true);
                    }
                );
                $renewalFieldsById = array();
                foreach ($renewalRows as $row) {
                    if (!array_key_exists('contact_id', $row)) {
                        throw new \RuntimeException('SuiteCRM returned renewal data without its subscription contact.');
                    }
                    if (in_array((string) $row['contact_id'], $contactIds, true)) {
                        $renewalFieldsById[(string) ($row['id'] ?? '')] = $row;
                    }
                }
                foreach ($subscriptions as &$subscription) {
                    $renewalFields = $renewalFieldsById[(string) ($subscription['id'] ?? '')] ?? array();
                    $subscription['rolled_over_from_id'] = (string) ($renewalFields['rolled_over_from_id'] ?? '');
                    $subscription['amount_paid'] = $renewalFields['amount_paid'] ?? null;
                }
                unset($subscription);
                $renewalFieldsAvailable = true;
            } catch (\Throwable $e) {
                $renewalFieldsError = substr(str_ireplace($email, '[account email]', $e->getMessage()), 0, 300);
                error_log('CRMEvent renewal eligibility metadata unavailable: ' . $renewalFieldsError);
            }
        }

        return array(
            'contact_count' => count($contacts),
            'subscriptions' => $subscriptions,
            'renewal_fields_available' => $renewalFieldsAvailable,
            'renewal_fields_error' => $renewalFieldsError,
        );
    }

    public function renewalOperation(string $email, string $subscriptionId, string $operation, array $details = array()): array
    {
        if (!in_array($operation, array('quote', 'claim', 'status', 'complete'), true)
            || !preg_match('/^[a-zA-Z0-9\-]{1,64}$/D', $subscriptionId)) {
            throw new \RuntimeException('Invalid renewal request.');
        }

        $parts = parse_url($this->getBaseUrl());
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('Renewals require an HTTPS SuiteCRM connection.');
        }

        $lookup = $this->getMySubscriptionLookup($email);
        $subscription = null;
        foreach ($lookup['subscriptions'] as $candidate) {
            if (($candidate['id'] ?? '') === $subscriptionId) {
                $subscription = $candidate;
                break;
            }
        }
        if (!$subscription) {
            throw new \RuntimeException('This subscription does not belong to your account.');
        }
        if (in_array($operation, array('quote', 'claim'), true)
            && (($subscription['subscription_status'] ?? '') !== 'Pending'
                || empty($subscription['rolled_over_from_id'])
                || !is_numeric($subscription['amount_paid'] ?? null)
                || (float) $subscription['amount_paid'] !== 0.0)) {
            throw new \RuntimeException('This subscription is not eligible for online renewal.');
        }

        $payload = array(
            'session' => $this->login(),
            'operation' => $operation,
            'subscription_id' => $subscriptionId,
            'contact_id' => (string) $subscription['contact_id'],
        );
        foreach (array('attempt_id', 'transaction_id', 'expected_total', 'currency') as $key) {
            if (array_key_exists($key, $details)) {
                $payload[$key] = $details[$key];
            }
        }

        $response = (new Http())->postJson(
            $this->getBaseUrl() . '/index.php?entryPoint=crmeventRenewal',
            $payload
        );
        $result = json_decode((string) $response->body, true);
        if ($response->code < 200 || $response->code >= 300 || !is_array($result) || !empty($result['error'])) {
            throw new \RuntimeException('The renewal service could not complete the request.');
        }

        return $result;
    }

    public function getOwnedPackageSubscription(string $subscriptionId, string $email): array
    {
        $id = preg_replace('/[^a-zA-Z0-9\-]/', '', $subscriptionId);
        $contacts = $this->getContactsByEmail($email);
        $contactIds = array_values(array_unique(array_filter(array_map(
            static function (array $contact): string {
                return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($contact['id'] ?? ''));
            },
            $contacts
        ))));
        if ($id === '' || empty($contactIds)) {
            throw new \RuntimeException('This package subscription does not belong to your account.');
        }

        $subscriptions = $this->getEntries('ev_PackageSubscriptions', array($id), array(
            'id', 'name', 'package_id', 'subscription_status', 'selected_event_ids', 'quantity', 'contact_id'
        ));
        $subscriptions = array_values(array_filter($subscriptions, static function (array $row) use ($contactIds): bool {
            return in_array((string) ($row['contact_id'] ?? ''), $contactIds, true);
        }));
        if (empty($subscriptions)) {
            throw new \RuntimeException('This package subscription does not belong to your account.');
        }
        $subscription = $subscriptions[0];
        if ((string) ($subscription['subscription_status'] ?? '') !== 'Confirmed') {
            throw new \RuntimeException('This package subscription is not active.');
        }

        $package = $this->getPublicPackage((string) $subscription['package_id'], true);
        $selectedEventIds = $this->decodeJsonArray((string) ($subscription['selected_event_ids'] ?? '[]'));
        $selectedEventIds = array_values(array_map('strval', $selectedEventIds));
        $registrations = $this->getEntryList(
            'ev_Registrations',
            "ev_registrations.package_subscription_id = '{$id}'",
            array('id', 'event_id', 'registration_status', 'selected_seat_ids', 'package_subscription_id'),
            static function (array $row) use ($id): bool {
                return (string) ($row['package_subscription_id'] ?? '') === $id;
            }
        );
        $seatIdsByEvent = array();
        foreach ($registrations as $registration) {
            $eventId = (string) ($registration['event_id'] ?? '');
            if ($eventId !== '' && !in_array((string) ($registration['registration_status'] ?? ''), array('Cancelled', 'Failed'), true)) {
                $seatIdsByEvent[$eventId] = array_values(array_unique(array_merge(
                    $seatIdsByEvent[$eventId] ?? array(),
                    $this->decodeJsonArray((string) ($registration['selected_seat_ids'] ?? '[]'))
                )));
            }
        }

        $package['events'] = array_values(array_filter(
            $package['events'],
            static function (array $event) use ($selectedEventIds): bool {
                return in_array((string) ($event['event_id'] ?? ''), $selectedEventIds, true);
            }
        ));
        if (empty($package['events'])) {
            throw new \RuntimeException('This package subscription has no active event registrations.');
        }
        foreach ($package['events'] as &$event) {
            $event['selected_seat_ids'] = $seatIdsByEvent[(string) $event['event_id']] ?? array();
            $event['required'] = true;
        }
        unset($event);

        $firstMapEvent = null;
        foreach ($package['events'] as $event) {
            if (empty($event['general_admission'])) {
                $firstMapEvent = $event;
                break;
            }
        }
        $firstVenueId = (string) ($firstMapEvent['event']['venue_id_c'] ?? '');
        $firstLayout = json_encode($firstMapEvent['layout'] ?? array());
        $package['overlay_eligible'] = $firstVenueId !== '';
        foreach ($package['events'] as $event) {
            if (!empty($event['general_admission'])) {
                continue;
            }
            if ((string) ($event['event']['venue_id_c'] ?? '') !== $firstVenueId
                || json_encode($event['layout'] ?? array()) !== $firstLayout) {
                $package['overlay_eligible'] = false;
                break;
            }
        }
        $package['subscriber_view'] = true;
        $package['subscription'] = $subscription;

        return $package;
    }

    private function getPackageEventRows(string $packageId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9\-]/', '', $packageId);
        if ($id === '') {
            return array();
        }

        $rows = $this->getEntryList(
            'ev_PackageEvents',
            "ev_package_events.package_id = '{$id}'",
            array('id', 'package_id', 'event_id', 'event_name', 'required'),
            static function (array $row) use ($id): bool {
                return (string) ($row['package_id'] ?? '') === $id;
            }
        );

        $events = array();
        $seenEventIds = array();
        foreach ($rows as $row) {
            $eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($row['event_id'] ?? ''));
            if ($eventId === '') {
                continue;
            }
            if (isset($seenEventIds[$eventId])) {
                throw new \RuntimeException('This package contains the same event more than once.');
            }
            $seenEventIds[$eventId] = true;
            $row['event_id'] = $eventId;
            $row['required'] = in_array(strtolower((string) ($row['required'] ?? '0')), array('1', 'true', 'yes'), true);
            $events[] = $row;
        }

        return $events;
    }

    /**
     * Creates a package subscription and one standard registration per selected event.
     */
    public function createPendingPackageSubscription(array $payload): array
    {
        $packageId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($payload['package_id'] ?? ''));
        $selectedSeatsByEvent = $payload['selected_seats_by_event'] ?? array();
        $ticketTypesByEvent = $payload['ticket_types_by_event'] ?? array();
        if ($packageId === '' || !is_array($selectedSeatsByEvent) || !is_array($ticketTypesByEvent)) {
            throw new \RuntimeException('Invalid package checkout details.');
        }

        $perSeatPackageTypes = ($payload['ticket_types_by_event_format'] ?? '') === 'per_seat';
        foreach ($ticketTypesByEvent as $eventId => $eventTypes) {
            if (!is_array($eventTypes)) {
                throw new \RuntimeException('Invalid package ticket types.');
            }
            $eventSeatIds = is_array($selectedSeatsByEvent[$eventId] ?? null) ? $selectedSeatsByEvent[$eventId] : array();
            foreach (array_keys($eventTypes) as $key) {
                if (preg_match('/^GA-[1-9][0-9]*$/', (string) $key) || in_array((string) $key, $eventSeatIds, true)) {
                    $perSeatPackageTypes = true;
                }
            }
        }

        $package = $this->getPublicPackage($packageId);
        $availableEvents = array();
        foreach ($package['events'] as $event) {
            $availableEvents[(string) $event['event_id']] = $event;
        }

        $gaQuantities = array();
        foreach ((is_array($payload['ga_quantities_by_event'] ?? null) ? $payload['ga_quantities_by_event'] : array()) as $rawEventId => $qty) {
            $gaQuantities[preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $rawEventId)] = max(0, (int) $qty);
        }

        $selectedEventIds = array();
        $seatCount = null;
        $counts = array();
        foreach ($selectedSeatsByEvent as $rawEventId => $seatIds) {
            $eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $rawEventId);
            if ($eventId === '' || !isset($availableEvents[$eventId]) || !is_array($seatIds)) {
                throw new \RuntimeException('The package selection contains an event that is not available.');
            }
            if (!empty($availableEvents[$eventId]['general_admission'])) {
                continue;
            }
            $counts[$eventId] = count($seatIds);
        }
        foreach ($gaQuantities as $eventId => $qty) {
            if ($qty === 0) {
                continue;
            }
            if ($eventId === '' || empty($availableEvents[$eventId]['general_admission'])) {
                throw new \RuntimeException('The package selection contains an event that is not available.');
            }
            $counts[$eventId] = $qty;
        }
        foreach ($counts as $eventId => $count) {
            if ($count === 0) {
                continue;
            }
            if ($seatCount !== null && $count !== $seatCount) {
                throw new \RuntimeException('Choose the same number of seats for each selected package event.');
            }
            $seatCount = $count;
            $selectedEventIds[] = $eventId;
        }

        foreach ($availableEvents as $eventId => $event) {
            if (!empty($event['required']) && !in_array($eventId, $selectedEventIds, true)) {
                throw new \RuntimeException('Select seats for every required event in this package.');
            }
        }
        if (empty($selectedEventIds) || $seatCount === null) {
            throw new \RuntimeException('Select seats for at least one package event.');
        }

        $minimumPrograms = max(0, (int) ($package['minimum_programs'] ?? 0));
        if (!empty($package['program_rule']) || $minimumPrograms > 0) {
            $selectedProgramIds = array();
            foreach ($selectedEventIds as $eventId) {
                $programId = trim((string) ($availableEvents[$eventId]['program_id'] ?? ''));
                $programName = trim((string) ($availableEvents[$eventId]['program_name'] ?? ''));
                if ($programId === '') {
                    throw new \RuntimeException(
                        'Every selected event must belong to a program for this package.'
                    );
                }
                if (isset($selectedProgramIds[$programId])) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    throw new \RuntimeException(
                        'Choose only one event from each program. '
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                        . ($programName !== '' ? $programName : 'This program') . ' is selected more than once.'
                    );
                }
                $selectedProgramIds[$programId] = true;
            }
            if (count($selectedProgramIds) < $minimumPrograms) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw new \RuntimeException(
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    'Choose events from at least ' . $minimumPrograms . ' distinct programs.'
                );
            }
        }

        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName = trim((string) ($payload['last_name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? ''));
        $badgeName = trim((string) ($payload['badge_name'] ?? ($firstName . ' ' . $lastName)));
        if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Enter a valid name and email address.');
        }

        $contactId = $this->findOrCreateContact($firstName, $lastName, $email, $phone);
        $session = $this->login();
        $gatewayDriver = (string) $this->params->get('payment_gateway', 'none');
        $subscriptionStatus = 'Pending';
        $subscriptionRes = $this->call('set_entry', array(
            'session' => $session,
            'module_name' => 'ev_PackageSubscriptions',
            'name_value_list' => array(
                array('name' => 'name', 'value' => $package['name'] . ' - ' . $firstName . ' ' . $lastName),
                array('name' => 'package_id', 'value' => $packageId),
                array('name' => 'contact_id', 'value' => $contactId),
                array('name' => 'subscription_status', 'value' => $subscriptionStatus),
                array('name' => 'quantity', 'value' => $seatCount),
                array('name' => 'amount_paid', 'value' => 0),
                array('name' => 'payment_method', 'value' => 'Credit Card'),
                array('name' => 'payment_gateway', 'value' => $gatewayDriver),
                array('name' => 'selected_event_ids', 'value' => json_encode($selectedEventIds)),
            ),
        ));
        if (empty($subscriptionRes['id'])) {
            throw new \RuntimeException('Failed to create package subscription in SuiteCRM.');
        }

        $subscriptionId = (string) $subscriptionRes['id'];
        $registrations = array();
        $totalAmount = 0.0;
        try {
            foreach ($selectedEventIds as $eventId) {
                $registrationPayload = array(
                    'event_id' => $eventId,
                    'general_admission' => !empty($availableEvents[$eventId]['general_admission']),
                    'ga_quantity' => $gaQuantities[$eventId] ?? 0,
                    'timeslot_start' => $payload['timeslots_by_event'][$eventId] ?? '',
                    'seat_ids' => $selectedSeatsByEvent[$eventId] ?? array(),
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $email,
                    'phone' => $phone,
                    'badge_name' => $badgeName,
                    'custom_fields' => (array) ($payload['custom_fields'] ?? array()),
                    'package_subscription_id' => $subscriptionId,
                );
                $registrationPayload[$perSeatPackageTypes ? 'ticket_type_ids_by_seat' : 'package_ticket_types_auto'] =
                    $ticketTypesByEvent[$eventId] ?? array();
                $registration = $this->createPendingRegistration($registrationPayload);
                $registrations[] = $registration;
                $totalAmount += (float) $registration['total_amount'];
            }
            $fee = $this->checkoutFee($package['fee_settings'] ?? array(), $totalAmount, $seatCount);
            $totalAmount = round($totalAmount + $fee, 2);
            $snapshot = $this->call('set_entry', array(
                'session' => $session,
                'module_name' => 'ev_PackageSubscriptions',
                'name_value_list' => array(
                    array('name' => 'id', 'value' => $subscriptionId),
                    array('name' => 'checkout_fee', 'value' => $fee),
                    array('name' => 'checkout_total', 'value' => $totalAmount),
                ),
            ));
            if (empty($snapshot['id'])) {
                throw new \RuntimeException('Failed to save the package checkout total.');
            }
        } catch (\Throwable $e) {
            $cleanupErrors = array();
            foreach ($registrations as $registration) {
                try {
                    $this->cancelFailedRegistration((string) $registration['registration_id'], 'Package checkout could not create every event registration.');
                } catch (\Throwable $cleanupError) {
                    $cleanupErrors[] = $cleanupError->getMessage();
                }
            }
            try {
                $this->setPackageSubscriptionStatus($subscriptionId, 'Cancelled', 0);
            } catch (\Throwable $cleanupError) {
                $cleanupErrors[] = $cleanupError->getMessage();
            }
            if (!empty($cleanupErrors)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw new \RuntimeException(
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    'Package registration failed: ' . $e->getMessage() . '. Cleanup was incomplete: ' . implode('; ', $cleanupErrors),
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    0,
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    $e
                );
            }
            throw $e;
        }

        $totalAmount = round($totalAmount, 2);
        $requiresCharge = $gatewayDriver !== 'none' && $totalAmount > 0;
        if (!$requiresCharge) {
            try {
                $this->finalizePackageSubscription(
                    array_column($registrations, 'registration_id'), $subscriptionId, $totalAmount
                );
            } catch (\Throwable $e) {
                $cleanupErrors = array();
                foreach ($registrations as $registration) {
                    try {
                        $this->cancelFailedRegistration(
                            (string) $registration['registration_id'],
                            'Package subscription confirmation failed.'
                        );
                    } catch (\Throwable $cleanupError) {
                        $cleanupErrors[] = $cleanupError->getMessage();
                    }
                }
                try {
                    $this->setPackageSubscriptionStatus($subscriptionId, 'Cancelled', 0);
                } catch (\Throwable $cleanupError) {
                    $cleanupErrors[] = $cleanupError->getMessage();
                }
                if (!empty($cleanupErrors)) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                    throw new \RuntimeException(
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                        'Package confirmation failed: ' . $e->getMessage() . '. Cleanup was incomplete: ' . implode('; ', $cleanupErrors),
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                        0,
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                        $e
                    );
                }
                throw $e;
            }
        }

        return array(
            'subscription_id' => $subscriptionId,
            'package_id' => $packageId,
            'package_name' => (string) $package['name'],
            'registrations' => $registrations,
            'registration_ids' => array_map(static function (array $registration): string {
                return (string) $registration['registration_id'];
            }, $registrations),
            'total_amount' => $totalAmount,
            'requires_charge' => $requiresCharge,
            'payment_gateway' => $gatewayDriver,
            'status' => $requiresCharge ? 'Pending' : 'Confirmed',
        );
    }

    private function setPackageSubscriptionStatus(string $subscriptionId, string $status, float $amountPaid, string $transactionRef = ''): void
    {
        $fields = array(
            array('name' => 'id', 'value' => $subscriptionId),
            array('name' => 'subscription_status', 'value' => $status),
            array('name' => 'amount_paid', 'value' => round($amountPaid, 2)),
        );
        if ($transactionRef !== '') {
            $fields[] = array('name' => 'transaction_id', 'value' => $transactionRef);
        }

        $this->call('set_entry', array(
            'session' => $this->login(),
            'module_name' => 'ev_PackageSubscriptions',
            'name_value_list' => $fields,
        ));
    }

    public function finalizePackageSubscription(array $registrationIds, string $subscriptionId, float $amountPaid, string $transactionRef = ''): void
    {
        foreach ($registrationIds as $registrationId) {
            $this->finalizeRegistrationPayment((string) $registrationId, $this->getRegistrationPendingAmount((string) $registrationId), $transactionRef);
        }
        $this->setPackageSubscriptionStatus($subscriptionId, 'Confirmed', $amountPaid, $transactionRef);
    }

    private function getRegistrationPendingAmount(string $registrationId): float
    {
        $registration = $this->getRegistration($registrationId);
        if (!$registration) {
            throw new \RuntimeException('A package event registration could not be found.');
        }

        $priceMap = $this->decodeJsonArray((string) ($registration['selected_ticket_price_map'] ?? '{}'));
        return round(array_sum(array_map('floatval', $priceMap)), 2);
    }

    public function getRegistrationPaymentAmount(string $registrationId): float
    {
        $registration = $this->getRegistration($registrationId);
        if (!$registration || (string) ($registration['registration_status'] ?? '') !== 'Pending') {
            throw new \RuntimeException('This registration is no longer pending payment.');
        }
        if (isset($registration['checkout_total']) && $registration['checkout_total'] !== '') {
            return (float) $registration['checkout_total'];
        }
        return $this->getRegistrationPendingAmount($registrationId);
    }

    public function cancelPackageSubscription(array $registrationIds, string $subscriptionId, string $reason): void
    {
        foreach ($registrationIds as $registrationId) {
            $this->cancelFailedRegistration((string) $registrationId, $reason);
        }
        $this->setPackageSubscriptionStatus($subscriptionId, 'Cancelled', 0);
    }

    public function getPackageSubscriptionPaymentData(string $subscriptionId): array
    {
        $id = preg_replace('/[^a-zA-Z0-9\-]/', '', $subscriptionId);
        if ($id === '') {
            throw new \RuntimeException('Invalid package subscription ID.');
        }

        $subscriptions = $this->getEntries('ev_PackageSubscriptions', array($id), array(
            'id', 'name', 'package_id', 'subscription_status', 'contact_id', 'checkout_total'
        ));
        if (empty($subscriptions)) {
            throw new \RuntimeException('The package subscription could not be found.');
        }
        if ((string) ($subscriptions[0]['subscription_status'] ?? '') !== 'Pending') {
            throw new \RuntimeException('This package checkout is no longer pending payment.');
        }

        $registrations = $this->getEntryList(
            'ev_Registrations',
            "ev_registrations.package_subscription_id = '{$id}'",
            array('id', 'name', 'event_id', 'timeslot_start', 'assigned_seats_summary', 'selected_ticket_price_map', 'package_subscription_id'),
            static function (array $row) use ($id): bool {
                return (string) ($row['package_subscription_id'] ?? '') === $id;
            }
        );
        if (empty($registrations)) {
            throw new \RuntimeException('The package has no event registrations to pay for.');
        }

        $packages = $this->getEntries(
            'ev_Packages',
            array(preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($subscriptions[0]['package_id'] ?? ''))),
            array('id', 'name')
        );
        $eventIds = array_values(array_unique(array_filter(array_column($registrations, 'event_id'))));
        $eventRows = $this->getEntries('FP_events', $eventIds, array('id', 'name'));
        $eventNames = array_column($eventRows, 'name', 'id');
        $confirmationRegistrations = array();
        $registrationIds = array();
        $totalAmount = 0.0;
        foreach ($registrations as $registration) {
            $confirmationRegistrations[] = array(
                'event_id' => (string) ($registration['event_id'] ?? ''),
                'event_name' => (string) ($eventNames[(string) ($registration['event_id'] ?? '')] ?? 'Event'),
                'timeslot_start' => (string) ($registration['timeslot_start'] ?? ''),
                'seats' => array((string) ($registration['assigned_seats_summary'] ?? '')),
            );
            $registrationIds[] = (string) $registration['id'];
            $priceMap = $this->decodeJsonArray((string) ($registration['selected_ticket_price_map'] ?? '{}'));
            $totalAmount += array_sum(array_map('floatval', $priceMap));
        }

        return array(
            'subscription_id' => $id,
            'subscription' => $subscriptions[0],
            'package_name' => (string) ($packages[0]['name'] ?? 'Event package'),
            'registration_ids' => $registrationIds,
            'registrations' => $confirmationRegistrations,
            'total_amount' => isset($subscriptions[0]['checkout_total']) && $subscriptions[0]['checkout_total'] !== ''
                ? (float) $subscriptions[0]['checkout_total'] : round($totalAmount, 2),
        );
    }

    public function getEventSeatMap(string $eventId): array
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9\-]/', '', $eventId);
        if ($cleanId === '') {
            throw new \RuntimeException('Invalid event ID.');
        }

        $url = $this->getBaseUrl() . '/index.php?entryPoint=crmevent_publicmap&event_id=' . urlencode($cleanId);
        $response = (new Http())->get($url);

        $decoded = json_decode((string) $response->body, true);
        if ($response->code !== 200 || !is_array($decoded)) {
            $errMsg = is_array($decoded) && !empty($decoded['error'])
                ? $decoded['error']
                : ('Failed to load seat map (HTTP ' . $response->code . ').');
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
            throw new \RuntimeException($errMsg);
        }

        return $decoded;
    }

    public function getEventSeatMapData(string $eventId): array
    {
        return $this->filterMapTicketTypes($this->getEventSeatMap($eventId), array('single'));
    }

    /**
     * Keeps only ticket types enabled for at least one of the given channels ('single', 'package').
     */
    public function filterMapTicketTypes(array $mapData, array $channels): array
    {
        $mapData['ticket_types'] = array_values(array_filter(
            is_array($mapData['ticket_types'] ?? null) ? $mapData['ticket_types'] : array(),
            static function (array $type) use ($channels): bool {
                foreach ($channels as $channel) {
                    $flag = $channel === 'package' ? ($type['available_package'] ?? 1) : ($type['available_single'] ?? 1);
                    if ((string) $flag !== '0') {
                        return true;
                    }
                }
                return false;
            }
        ));

        return $mapData;
    }

    /**
     * Channels a ticket's current ticket type is sold through; exchanges stay within them.
     */
    private function getTicketChannels(array $registration, string $seatId): array
    {
        $typeMap = $this->decodeJsonArray((string) ($registration['selected_ticket_type_map'] ?? '{}'));
        $typeId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($typeMap[$seatId] ?? ($registration['ticket_type_id'] ?? '')));
        if ($typeId === '') {
            return array('single', 'package');
        }
        $rows = $this->getEntries('ev_TicketTypes', array($typeId), array('id', 'available_single', 'available_package'));
        if (empty($rows)) {
            return array('single', 'package');
        }
        $channels = array();
        if ((string) ($rows[0]['available_single'] ?? '1') !== '0') {
            $channels[] = 'single';
        }
        if ((string) ($rows[0]['available_package'] ?? '1') !== '0') {
            $channels[] = 'package';
        }

        return $channels ?: array('single', 'package');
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
    private function validateTimeslot(array $mapData, string $start): string
    {
        if (empty($mapData['event']['timeslot_enabled_c'])) {
            return '';
        }
        foreach (($mapData['timeslots'] ?? array()) as $slot) {
            if (is_array($slot) && (string) ($slot['start'] ?? '') === $start && $start !== '') {
                $startTime = strtotime($start . ' UTC');
                if ($startTime === false || $startTime <= time()) {
                    throw new \RuntimeException('That time slot has already started. Select an upcoming time slot.');
                }
                return $start;
            }
        }
        throw new \RuntimeException('Select an available time slot for this event.');
    }

    private function ticketPriceForSeatType(array $ticketType, string $seatType): ?float
    {
        $prices = $ticketType['seat_type_prices'] ?? null;
        if (is_object($prices)) {
            $prices = (array) $prices;
        }
        if (is_array($prices)) {
            $price = $prices[$seatType] ?? null;
        } elseif ($prices === null || $prices === '') {
            $legacySeatType = trim((string) ($ticketType['seat_type'] ?? '')) ?: 'Standard';
            $price = $seatType === $legacySeatType ? ($ticketType['price'] ?? null) : null;
        } else {
            $price = null;
        }
        return is_numeric($price) && is_finite((float) $price) && (float) $price >= 0
            ? round((float) $price, 2) : null;
    }

    public function createPendingRegistration(array $payload): array
    {
        $eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($payload['event_id'] ?? ''));
        $seatIds = isset($payload['seat_ids']) && is_array($payload['seat_ids']) ? $payload['seat_ids'] : array();
        $ticketTypeIdsBySeatType = isset($payload['ticket_type_ids_by_seat_type'])
            && is_array($payload['ticket_type_ids_by_seat_type'])
            ? $payload['ticket_type_ids_by_seat_type']
            : array();
        $perSeatProvided = array_key_exists('ticket_type_ids_by_seat', $payload);
        $ticketTypesBySeat = $perSeatProvided && is_array($payload['ticket_type_ids_by_seat'])
            ? $payload['ticket_type_ids_by_seat'] : array();

        $gaQuantity = max(0, (int) ($payload['ga_quantity'] ?? 0));
        if ($gaQuantity > 10000) {
            throw new \RuntimeException('Too many general admission tickets requested.');
        }
        if ($eventId === '') {
            throw new \RuntimeException('Please select at least one seat.');
        }

        $mapData = $this->getEventSeatMap($eventId);
        $isGeneralAdmission = trim((string) ($mapData['event']['venue_id_c'] ?? '')) === '' || empty($mapData['seats']);
        if (array_key_exists('package_ticket_types_auto', $payload)) {
            $autoTypes = is_array($payload['package_ticket_types_auto']) ? $payload['package_ticket_types_auto'] : array();
            $seatTypes = array();
            if ($isGeneralAdmission) {
                $seatTypes['Standard'] = true;
            } else {
                foreach (($mapData['seats'] ?? array()) as $seat) {
                    $seatTypes[trim((string) ($seat['seat_type'] ?? '')) ?: 'Standard'] = true;
                }
            }
            foreach (array_keys($autoTypes) as $key) {
                if (!isset($seatTypes[(string) $key])) {
                    $perSeatProvided = true;
                    break;
                }
            }
            if ($perSeatProvided) {
                $ticketTypesBySeat = $autoTypes;
            } else {
                $ticketTypeIdsBySeatType = $autoTypes;
            }
        }
        if ((!$isGeneralAdmission && empty($seatIds)) || ($isGeneralAdmission && $gaQuantity < 1)) {
            throw new \RuntimeException('Please select at least one ticket.');
        }
        $timeslotStart = $this->validateTimeslot($mapData, (string) ($payload['timeslot_start'] ?? ''));
        $isPackageSale = trim((string) ($payload['package_subscription_id'] ?? '')) !== '';
        $mapData = $this->filterMapTicketTypes($mapData, array($isPackageSale ? 'package' : 'single'));
        if ($isGeneralAdmission) {
            $eventInfo = $mapData['event'] ?? array();
            $capacity = (int) ($eventInfo['capacity_c'] ?? 0);
            if (empty($eventInfo['timeslot_enabled_c']) && $capacity > 0 && $gaQuantity > (int) ($eventInfo['seats_remaining_c'] ?? 0)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw new \RuntimeException('Not enough general admission tickets remain for ' . (string) ($eventInfo['name'] ?? 'this event') . '.');
            }
            $seatIds = array();
            for ($i = 1; $i <= $gaQuantity; $i++) {
                $seatIds[] = 'GA-' . $i;
            }
            $mapData['seats'] = array();
            foreach ($seatIds as $gaId) {
                $mapData['seats'][] = array(
                    'id' => $gaId,
                    'name' => 'General Admission',
                    'seat_status' => 'Available',
                    'seat_type' => 'Standard',
                );
            }
        }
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
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw new \RuntimeException('Seat ' . $seatsById[$seatId]['name'] . ' is no longer available.');
            }
            $seatType = trim((string) ($seatsById[$seatId]['seat_type'] ?? '')) ?: 'Standard';
            $ticketTypeId = preg_replace(
                '/[^a-zA-Z0-9\-]/',
                '',
                (string) ($perSeatProvided ? ($ticketTypesBySeat[$seatId] ?? '') : ($ticketTypeIdsBySeatType[$seatType] ?? ''))
            );
            if ($ticketTypeId === '' || !isset($ticketTypesById[$ticketTypeId])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw new \RuntimeException('No active ticket type is selected for ' . $seatType . ' seats.');
            }

            $ticketType = $ticketTypesById[$ticketTypeId];
            $seatPrice = $this->ticketPriceForSeatType($ticketType, $seatType);
            if ($seatPrice === null) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
                throw new \RuntimeException('The selected ticket type does not match the seat type for seat ' . $seatId . '.');
            }

            $cleanSeatIds[] = $seatId;
            $selectedLabels[] = $seatsById[$seatId]['name'];
            $selectedTicketTypeMap[$seatId] = $ticketTypeId;
            $selectedTicketPriceMap[$seatId] = $seatPrice;
            $usedTicketTypeIds[$ticketTypeId] = true;
            $totalAmount += $selectedTicketPriceMap[$seatId];
        }

        $quantity = count($cleanSeatIds);
        $totalAmount = round($totalAmount, 2);
        $checkoutFee = $isPackageSale ? 0.0 : $this->checkoutFee($mapData['fee_settings'] ?? array(), $totalAmount, $quantity);
        $totalAmount = round($totalAmount + $checkoutFee, 2);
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
        $initialStatus = ($requiresCharge || ($isPackageSale && $gatewayDriver !== 'none'))
            ? 'Pending'
            : (string) $this->params->get('default_registration_status', 'Confirmed');

        $eventName = $mapData['event']['name'] ?? 'Event';
        $regName = $eventName . ' - ' . $firstName . ' ' . $lastName . ' (' . ($isGeneralAdmission ? 'GA x ' . $quantity : implode(', ', $selectedLabels)) . ')';

        $registrationFields = array(
            array('name' => 'name', 'value' => $regName),
            array('name' => 'event_id', 'value' => $eventId),
            array('name' => 'timeslot_start', 'value' => $timeslotStart),
            array('name' => 'contact_id', 'value' => $contactId),
            array('name' => 'ticket_type_id', 'value' => $registrationTicketTypeId),
            array('name' => 'quantity', 'value' => $quantity),
            array('name' => 'amount_paid', 'value' => $requiresCharge ? 0 : $totalAmount),
            array('name' => 'checkout_fee', 'value' => $checkoutFee),
            array('name' => 'checkout_total', 'value' => $totalAmount),
            array('name' => 'payment_method', 'value' => 'Credit Card'),
            array('name' => 'registration_status', 'value' => $initialStatus),
            array('name' => 'badge_name', 'value' => $badgeName),
            array('name' => 'selected_seat_ids', 'value' => json_encode($isGeneralAdmission ? array() : $cleanSeatIds)),
            array('name' => 'selected_ticket_type_map', 'value' => json_encode($selectedTicketTypeMap)),
            array('name' => 'selected_ticket_price_map', 'value' => json_encode($selectedTicketPriceMap)),
            array('name' => 'assigned_seats_summary', 'value' => $isGeneralAdmission ? 'General Admission x ' . $quantity : implode(', ', $selectedLabels)),
            array('name' => 'payment_gateway', 'value' => $gatewayDriver),
        );
        $packageSubscriptionId = preg_replace(
            '/[^a-zA-Z0-9\-]/',
            '',
            (string) ($payload['package_subscription_id'] ?? '')
        );
        if ($packageSubscriptionId !== '') {
            $registrationFields[] = array('name' => 'package_subscription_id', 'value' => $packageSubscriptionId);
        }
        foreach ((array) ($payload['custom_fields'] ?? array()) as $cfName => $cfValue) {
            $cfName  = (string) $cfName;
            $cfValue = is_scalar($cfValue) ? trim((string) $cfValue) : '';
            if ($cfName === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $cfName) || $cfValue === '') {
                continue;
            }
            $registrationFields[] = array('name' => $cfName, 'value' => $cfValue);
        }

        $res = $this->call('set_entry', array(
            'session'         => $session,
            'module_name'     => 'ev_Registrations',
            'name_value_list' => $registrationFields,
        ));

        if (empty($res['id'])) {
            throw new \RuntimeException('Failed to create registration in SuiteCRM.');
        }

        return array(
            'registration_id' => (string) $res['id'],
            'event_id'        => $eventId,
            'event_name'      => $eventName,
            'timeslot_start'  => $timeslotStart,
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
        $rows = $id === '' ? array() : $this->getEntries('FP_events', array($id), array('id', 'name', 'date_start', 'date_end'));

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
        if (empty($seatIds) && (int) ($registration['quantity'] ?? 0) > 0) {
            $typeMap = $this->decodeJsonArray((string) ($registration['selected_ticket_type_map'] ?? '{}'));
            $seatIds = array_values(array_filter(array_map('strval', array_keys($typeMap)), static function (string $id): bool { return (bool) preg_match('/^GA-[1-9][0-9]*$/', $id); }));
            if (empty($seatIds)) {
                for ($i = 1; $i <= (int) $registration['quantity']; $i++) { $seatIds[] = 'GA-' . $i; }
            }
        }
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
        $this->ensureFutureEventIsUpcoming(array('date_start' => !empty($registration['timeslot_start']) ? $registration['timeslot_start'] . ' UTC' : ($event['date_start'] ?? '')));

        $seatRows = $this->getEntries('ev_EventSeats', array($ticket['seat_id']), array('id', 'name', 'section_name'));

        return array(
            'registration_id' => (string) $registration['id'],
            'event_name' => (string) ($event['name'] ?? ''),
            'event_date' => (string) (($registration['timeslot_start'] ?? '') ?: ($event['date_start'] ?? '')),
            'timeslot_start' => (string) ($registration['timeslot_start'] ?? ''),
            'seat_id' => $ticket['seat_id'],
            'seat_name' => (string) ($seatRows[0]['name'] ?? (strpos($ticket['seat_id'], 'GA-') === 0 ? 'General Admission' : $ticket['seat_id'])),
            'price' => $ticket['price'],
            'ticket_channels' => $this->getTicketChannels($registration, $ticket['seat_id']),
        );
    }

    public function returnTicket(string $registrationId, string $seatId, string $email): void
    {
        $registration = $this->getOwnedRegistration($registrationId, $email);
        $ticket = $this->validateActionableTicket($registration, $seatId);
        $event = $this->getEvent((string) ($registration['event_id'] ?? ''));
        $this->ensureFutureEventIsUpcoming(array('date_start' => !empty($registration['timeslot_start']) ? $registration['timeslot_start'] . ' UTC' : ($event['date_start'] ?? '')));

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
            array('id', 'transaction_id'),
            static function (array $row) use ($cleanKey): bool {
                return (string) ($row['transaction_id'] ?? '') === $cleanKey;
            }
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
        $isGa = empty($this->decodeJsonArray((string) ($registration['selected_seat_ids'] ?? '[]')));
        $remainingSeatIds = array_values(array_filter(
            $ticket['seat_ids'],
            static function (string $id) use ($seatId): bool {
                return $id !== $seatId;
            }
        ));

        $typeMap = $ticket['ticket_type_map'];
        if ($isGa && empty($typeMap) && !empty($registration['ticket_type_id'])) {
            foreach ($ticket['seat_ids'] as $gaId) { $typeMap[$gaId] = (string) $registration['ticket_type_id']; }
        }
        unset($typeMap[$seatId]);
        $priceMap = $this->decodeJsonArray((string) ($registration['selected_ticket_price_map'] ?? '{}'));
        unset($priceMap[$seatId]);

        $remainingTypeIds = array_values(array_unique(array_filter(array_map('strval', array_values($typeMap)))));
        if (empty($remainingTypeIds) && !empty($registration['ticket_type_id']) && !empty($remainingSeatIds)) {
            $remainingTypeIds[] = (string) $registration['ticket_type_id'];
        }
        $newTicketTypeId = count($remainingTypeIds) === 1 ? $remainingTypeIds[0] : '';
        $seatRows = ($isGa || empty($remainingSeatIds)) ? array() : $this->getEntries('ev_EventSeats', $remainingSeatIds, array('id', 'name'));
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
                array('name' => 'selected_seat_ids', 'value' => json_encode($isGa ? array() : $remainingSeatIds)),
                array('name' => 'selected_ticket_type_map', 'value' => json_encode($typeMap)),
                array('name' => 'selected_ticket_price_map', 'value' => json_encode($priceMap)),
                array('name' => 'assigned_seats_summary', 'value' => $isGa ? 'General Admission x ' . count($remainingSeatIds) : implode(', ', $seatNames)),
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
        if (preg_match('/^GA-[1-9][0-9]*$/', $seatId)) { return 'General Admission'; }
        $rows = $this->getEntries('ev_EventSeats', array(preg_replace('/[^a-zA-Z0-9\-]/', '', $seatId)), array('id', 'name'));

        return (string) ($rows[0]['name'] ?? $seatId);
    }

    public function createTicketExchange(
        string $registrationId,
        string $seatId,
        string $targetEventId,
        string $targetSeatId,
        string $targetTicketTypeId,
        string $email,
        string $targetTimeslotStart = ''
    ): array {
        $source = $this->getOwnedRegistration($registrationId, $email);
        $sourceTicket = $this->validateActionableTicket($source, $seatId);
        $sourceEvent = $this->getEvent((string) ($source['event_id'] ?? ''));
        $this->ensureFutureEventIsUpcoming(array('date_start' => !empty($source['timeslot_start']) ? $source['timeslot_start'] . ' UTC' : ($sourceEvent['date_start'] ?? '')));

        $targetEventId = preg_replace('/[^a-zA-Z0-9\-]/', '', $targetEventId);
        $targetSeatId = preg_replace('/[^a-zA-Z0-9\-]/', '', $targetSeatId);
        $targetTicketTypeId = preg_replace('/[^a-zA-Z0-9\-]/', '', $targetTicketTypeId);
        if ($targetEventId === '' || $targetSeatId === '' || $targetTicketTypeId === '') {
            throw new \RuntimeException('Select a future event, an available seat, and its ticket type.');
        }
                $mapData = $this->filterMapTicketTypes(
            $this->getEventSeatMap($targetEventId),
            $this->getTicketChannels($source, (string) $sourceTicket['seat_id'])
        );
        $targetTimeslotStart = $this->validateTimeslot($mapData, $targetTimeslotStart);
        if ($targetEventId === (string) ($source['event_id'] ?? '') && ($targetTimeslotStart === '' || $targetTimeslotStart === (string) ($source['timeslot_start'] ?? ''))) {
            throw new \RuntimeException('Choose a different event or time slot for the exchange.');
        }
        $this->ensureFutureEventIsUpcoming(array('date_start' => $targetTimeslotStart !== '' ? $targetTimeslotStart . ' UTC' : ($mapData['event']['date_start'] ?? '')));
        $targetIsGa = trim((string) ($mapData['event']['venue_id_c'] ?? '')) === '' || empty($mapData['seats']);
        if ($targetIsGa) { $targetSeatId = 'GA-1'; $mapData['seats'] = array(array('id' => 'GA-1', 'name' => 'General Admission', 'seat_status' => 'Available', 'seat_type' => 'Standard')); }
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
        $newPrice = $ticketType ? $this->ticketPriceForSeatType($ticketType, trim((string) ($seat['seat_type'] ?? '')) ?: 'Standard') : null;
        if ($newPrice === null) {
            throw new \RuntimeException('The selected ticket type does not match the replacement seat type.');
        }

        $oldPrice = (float) $sourceTicket['price'];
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

        $replacementFields = array(
            array('name' => 'name', 'value' => $eventName . ' - Ticket exchange'),
            array('name' => 'event_id', 'value' => $targetEventId),
            array('name' => 'timeslot_start', 'value' => $targetTimeslotStart),
            array('name' => 'contact_id', 'value' => $contactId),
            array('name' => 'purchased_by_contact_id', 'value' => (string) ($source['purchased_by_contact_id'] ?? '')),
            array('name' => 'ticket_type_id', 'value' => $targetTicketTypeId),
            array('name' => 'quantity', 'value' => 1),
            array('name' => 'amount_paid', 'value' => $chargeAmount > 0 ? 0 : $amountAccounted),
            array('name' => 'payment_method', 'value' => 'Credit Card'),
            array('name' => 'donation_amount', 'value' => 0),
            array('name' => 'registration_status', 'value' => $chargeAmount > 0 ? 'Pending' : 'Confirmed'),
            array('name' => 'selected_seat_ids', 'value' => json_encode($targetIsGa ? array() : array($targetSeatId))),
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
        );
        $packageSubscriptionId = preg_replace(
            '/[^a-zA-Z0-9\-]/',
            '',
            (string) ($source['package_subscription_id'] ?? '')
        );
        if ($packageSubscriptionId !== '') {
            $replacementFields[] = array('name' => 'package_subscription_id', 'value' => $packageSubscriptionId);
        }

        $registration = $this->call('set_entry', array(
            'session' => $this->login(),
            'module_name' => 'ev_Registrations',
            'name_value_list' => $replacementFields,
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
                $sourceEvent = $this->getEvent((string) ($source['event_id'] ?? ''));
                $this->ensureFutureEventIsUpcoming(array('date_start' => !empty($source['timeslot_start']) ? $source['timeslot_start'] . ' UTC' : ($sourceEvent['date_start'] ?? '')));
                if (round((float) $ticket['price'], 2) !== round((float) ($actionData['source_price'] ?? -1), 2)) {
                    throw new \RuntimeException('The source ticket price changed during checkout. Please contact the event organizer.');
                }
            }
            $replacementEvent = $this->getEvent((string) ($replacement['event_id'] ?? ''));
            $this->ensureFutureEventIsUpcoming(array('date_start' => !empty($replacement['timeslot_start']) ? $replacement['timeslot_start'] . ' UTC' : ($replacementEvent['date_start'] ?? '')));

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
        $registration = $this->getRegistration($registrationId);
        if (!$registration) {
            throw new \RuntimeException('The registration could not be found.');
        }
        if ((string) ($registration['registration_status'] ?? '') !== 'Pending') {
            throw new \RuntimeException('Only a pending registration can be cancelled.');
        }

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