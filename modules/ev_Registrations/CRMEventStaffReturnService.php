<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/ev_Registrations/CRMEventStaffReturn.php';
require_once 'modules/ev_EventTicketTypes/CRMEventTicketInventory.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventReturnLock.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventReturnSettings.php';

class CRMEventStaffReturnService
{
    private const ACTIVE = ['Confirmed', 'Paid', 'Checked In', 'Checked_In'];
    private const INACTIVE = ['Returned', 'Cancelled', 'Failed', 'Exchanged'];

    private static function id($id): string
    {
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9-]{1,36}\z/D', $id)) {
            throw new RuntimeException('Invalid return record.');
        }
        return $id;
    }

    private static function rows(string $sql): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query($sql);
        if (!$result) {
            throw new RuntimeException('Unable to load return records.');
        }
        $rows = [];
        while ($row = $db->fetchByAssoc($result)) {
            $rows[] = $row;
        }
        return $rows;
    }

    private static function bean(string $module, string $id, string $access)
    {
        if (!ACLController::checkAccess($module, $access, true)) {
            throw new RuntimeException('You are not authorized to access a return record.');
        }
        $bean = BeanFactory::newBean($module);
        if (!$bean || !$bean->retrieve($id) || empty($bean->id) || !empty($bean->deleted)
            || !$bean->ACLAccess($access)) {
            throw new RuntimeException('A return record is unavailable or inaccessible.');
        }
        return $bean;
    }

    private static function cents($amount): int
    {
        if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount < 0
            || abs((float) $amount * 100 - round((float) $amount * 100)) > 0.0001) {
            throw new RuntimeException('A recorded payment amount is invalid.');
        }
        return (int) round((float) $amount * 100);
    }

    private static function history($raw): array
    {
        $raw = html_entity_decode((string) $raw, ENT_QUOTES, 'UTF-8');
        if (trim($raw) === '') {
            return [];
        }
        $history = json_decode($raw, true);
        if (!is_array($history) || array_values($history) !== $history) {
            throw new RuntimeException('The return history is invalid; reconcile this record manually.');
        }
        return $history;
    }

    private static function availableFee($record, string $historyField): int
    {
        $remaining = self::cents($record->checkout_fee ?? 0);
        foreach (self::history($record->$historyField ?? '') as $entry) {
            if (is_array($entry) && ($entry['type'] ?? '') === 'staff_return') {
                if (!isset($entry['fee_cents']) || !is_int($entry['fee_cents']) || $entry['fee_cents'] < 0) {
                    throw new RuntimeException('The returned checkout fee history is invalid.');
                }
                $remaining -= $entry['fee_cents'];
            }
        }
        if ($remaining < 0) {
            throw new RuntimeException('The checkout fee has already been returned more than once.');
        }
        return $remaining;
    }

    private static function registrations(string $subscriptionId): array
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote($subscriptionId);
        return self::rows("SELECT id, event_id FROM ev_registrations WHERE package_subscription_id = '{$id}' AND deleted = 0 ORDER BY id");
    }

    private static function rootRegistration(string $id): array
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote($id);
        $rows = self::rows("SELECT id, event_id, package_subscription_id FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
        if (count($rows) !== 1) {
            throw new RuntimeException('The registration is unavailable.');
        }
        return $rows[0];
    }

    private static function checkStorage(bool $package, bool $donation): void
    {
        $required = ['ev_registrations', 'ev_event_seats', 'ev_event_ticket_types'];
        if ($package) {
            $required[] = 'ev_package_subscriptions';
        }
        if ($donation) {
            $required[] = 'fr_donations';
            $required[] = 'fr_funds';
        }
        $optional = ['ev_registrations_audit', 'fp_events_cstm', 'fp_events_contacts'];
        if ($package) {
            $optional[] = 'ev_package_subscriptions_audit';
        }
        if ($donation) {
            $optional = array_merge($optional, ['fr_donations_audit', 'fr_donations_cstm', 'contacts_cstm', 'securitygroups_records']);
        }
        $db = DBManagerFactory::getInstance();
        $names = array_merge($required, $optional);
        $list = implode(',', array_map(static function ($name) use ($db) {
            return "'" . $db->quote($name) . "'";
        }, $names));
        $rows = self::rows("SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$list})");
        $seen = [];
        foreach ($rows as $row) {
            $name = (string) $row['table_name'];
            $seen[$name] = true;
            if (strcasecmp((string) ($row['engine'] ?? ''), 'InnoDB') !== 0) {
                throw new RuntimeException('Returns require transactional InnoDB tables; contact your administrator.');
            }
        }
        foreach ($required as $name) {
            if (empty($seen[$name])) {
                throw new RuntimeException('A required return table is unavailable; contact your administrator.');
            }
        }
    }

    private static function event(string $eventId): array
    {
        $db = DBManagerFactory::getInstance();
        $eventId = $db->quote(self::id($eventId));
        $rows = self::rows("SELECT id, name, date_start FROM fp_events WHERE id = '{$eventId}' AND deleted = 0");
        if (count($rows) !== 1) {
            throw new RuntimeException('An event is unavailable.');
        }
        return $rows[0];
    }

    private static function noExchangeClaims(string $registrationId, array $selected): void
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote($registrationId);
        $rows = self::rows("SELECT ticket_action_data FROM ev_registrations WHERE deleted = 0
            AND registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged')
            AND ticket_action_data LIKE '%{$id}%'");
        foreach ($rows as $row) {
            $action = json_decode(html_entity_decode((string) $row['ticket_action_data'], ENT_QUOTES, 'UTF-8'), true);
            if (is_array($action) && ($action['type'] ?? '') === 'exchange'
                && ($action['source_registration_id'] ?? '') === $registrationId
                && in_array((string) ($action['source_seat_id'] ?? ''), $selected, true)) {
                throw new RuntimeException('A selected ticket has an active exchange. Reconcile the exchange before returning it.');
            }
        }
    }

    private static function verifyRegistration($bean): void
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote(self::id((string) $bean->id));
        $rows = self::rows("SELECT registration_status, quantity, amount_paid, donation_amount, selected_seat_ids,
            selected_ticket_type_map, selected_ticket_price_map, ticket_action_history
            FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
        if (count($rows) !== 1 || (string) $rows[0]['registration_status'] !== (string) $bean->registration_status
            || (int) $rows[0]['quantity'] !== (int) $bean->quantity
            || self::cents($rows[0]['amount_paid']) !== self::cents($bean->amount_paid)
            || self::cents($rows[0]['donation_amount'] ?? 0) !== self::cents($bean->donation_amount ?? 0)) {
            throw new RuntimeException('The saved registration could not be verified.');
        }
        foreach (['selected_seat_ids', 'selected_ticket_type_map', 'selected_ticket_price_map', 'ticket_action_history'] as $field) {
            $stored = json_decode(html_entity_decode((string) $rows[0][$field], ENT_QUOTES, 'UTF-8'), true);
            $expected = json_decode((string) $bean->$field, true);
            if (!is_array($stored) || $stored !== $expected) {
                throw new RuntimeException('The saved ticket selection or return history could not be verified.');
            }
        }
        $seatRows = self::rows("SELECT id, seat_status FROM ev_event_seats WHERE registration_id = '{$id}' AND deleted = 0 ORDER BY id");
        foreach ($seatRows as $seat) {
            if ((string) ($seat['seat_status'] ?? '') !== 'Sold') {
                throw new RuntimeException('The remaining seat status could not be verified.');
            }
        }
        $actualSeats = array_column($seatRows, 'id');
        $expectedSeats = json_decode((string) $bean->selected_seat_ids, true);
        sort($actualSeats, SORT_STRING);
        sort($expectedSeats, SORT_STRING);
        if ($actualSeats !== $expectedSeats) {
            throw new RuntimeException('The returned seats could not be verified.');
        }
        if ($db->tableExists('fp_events_cstm')) {
            $event = $db->quote(self::id((string) $bean->event_id));
            $capacity = self::rows("SELECT capacity_c, seats_remaining_c FROM fp_events_cstm WHERE id_c = '{$event}'");
            if ($capacity) {
                $booked = self::rows("SELECT COALESCE(SUM(quantity), 0) AS booked FROM ev_registrations
                    WHERE event_id = '{$event}' AND registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged') AND deleted = 0");
                if (count($booked) !== 1 || (int) $capacity[0]['seats_remaining_c']
                    !== max(0, (int) $capacity[0]['capacity_c'] - (int) $booked[0]['booked'])) {
                    throw new RuntimeException('Event capacity could not be verified after the return.');
                }
            }
        }
    }

    private static function verifySubscription($bean): void
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote(self::id((string) $bean->id));
        $rows = self::rows("SELECT subscription_status, amount_paid, return_history FROM ev_package_subscriptions WHERE id = '{$id}' AND deleted = 0");
        if (count($rows) !== 1 || (string) $rows[0]['subscription_status'] !== (string) $bean->subscription_status
            || self::cents($rows[0]['amount_paid']) !== self::cents($bean->amount_paid)
            || self::history($rows[0]['return_history']) !== self::history($bean->return_history)) {
            throw new RuntimeException('The saved package return could not be verified.');
        }
    }

    private static function verifyDonationRollups(string $fundId, string $contactId): void
    {
        $db = DBManagerFactory::getInstance();
        $fund = $db->quote($fundId);
        $contact = $db->quote($contactId);
        $fundRows = self::rows("SELECT total_received FROM fr_funds WHERE id = '{$fund}' AND deleted = 0");
        $fundTotals = self::rows("SELECT COALESCE(SUM(amount), 0) AS total FROM fr_donations
            WHERE fund_id = '{$fund}' AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed' AND deleted = 0");
        if (count($fundRows) !== 1 || count($fundTotals) !== 1
            || abs((float) $fundRows[0]['total_received'] - (float) $fundTotals[0]['total']) > 0.000001) {
            throw new RuntimeException('The CRMFund fund total could not be verified.');
        }
        if ($db->tableExists('contacts_cstm')) {
            $contacts = self::rows("SELECT lifetime_giving_c, largest_gift_c, last_gift_date_c, donor_status_c
                FROM contacts_cstm WHERE id_c = '{$contact}'");
            $totals = self::rows("SELECT COALESCE(SUM(amount), 0) AS total, COALESCE(MAX(amount), 0) AS largest,
                MAX(date_received) AS last_date, COUNT(id) AS gift_count FROM fr_donations
                WHERE contact_id = '{$contact}' AND COALESCE(NULLIF(status, ''), 'Completed') = 'Completed' AND deleted = 0");
            if (count($contacts) !== 1 || count($totals) !== 1
                || abs((float) $contacts[0]['lifetime_giving_c'] - (float) $totals[0]['total']) > 0.000001
                || abs((float) $contacts[0]['largest_gift_c'] - (float) $totals[0]['largest']) > 0.000001
                || (string) ($contacts[0]['last_gift_date_c'] ?? '') !== (string) ($totals[0]['last_date'] ?? '')
                || (string) $contacts[0]['donor_status_c'] !== ((int) $totals[0]['gift_count'] > 0 ? 'Active' : 'Prospect')) {
                throw new RuntimeException('The CRMFund donor totals could not be verified.');
            }
        }
    }

    /**
     * With no request, return choices. With a request, preview it. With a
     * fingerprint, revalidate and commit the reviewed return.
     */
    public static function run(string $module, string $record, ?array $request = null, ?string $fingerprint = null): array
    {
        global $current_user;
        $staffId = self::id((string) ($current_user->id ?? ''));
        if (!in_array($module, ['ev_Registrations', 'ev_PackageSubscriptions'], true)) {
            throw new RuntimeException('Invalid return module.');
        }
        $record = self::id($record);
        $root = $module === 'ev_Registrations' ? self::rootRegistration($record) : null;
        $subscriptionId = $root ? (string) ($root['package_subscription_id'] ?? '') : $record;
        if ($subscriptionId !== '') {
            self::id($subscriptionId);
        }
        $subLock = CRMEventReturnLock::acquire($subscriptionId);
        $locks = [];
        $transaction = false;
        $commitStarted = false;
        $committed = false;
        $db = DBManagerFactory::getInstance();
        try {
            $rows = $subscriptionId !== '' ? self::registrations($subscriptionId) : [$root];
            if (!$rows) {
                throw new RuntimeException('There are no registrations to return.');
            }
            $locks = CRMEventTicketInventory::acquire(array_column($rows, 'event_id'));
            if ($fingerprint !== null) {
                if (!$db->query('START TRANSACTION')) {
                    throw new RuntimeException('Unable to begin the return transaction.');
                }
                $transaction = true;
            }
            $currentRows = $subscriptionId !== '' ? self::registrations($subscriptionId) : [self::rootRegistration($record)];
            if (array_map(static function ($row) { return [$row['id'], $row['event_id']]; }, $rows)
                !== array_map(static function ($row) { return [$row['id'], $row['event_id']]; }, $currentRows)) {
                throw new RuntimeException('The registrations changed. Reload and review the return.');
            }
            $subscription = $subscriptionId !== '' ? self::bean('ev_PackageSubscriptions', $subscriptionId, 'edit') : null;
            if ($subscription && (string) $subscription->subscription_status !== 'Confirmed') {
                throw new RuntimeException('Only confirmed subscriptions can be returned. Reconcile pending or in-progress renewals first.');
            }
            if ($subscription && trim((string) ($subscription->selected_event_ids ?? '')) !== '') {
                $expectedEvents = json_decode(html_entity_decode((string) $subscription->selected_event_ids, ENT_QUOTES, 'UTF-8'), true);
                if (!is_array($expectedEvents) || array_diff($expectedEvents, array_column($rows, 'event_id'))) {
                    throw new RuntimeException('Package registrations are incomplete. Reconcile the subscription before returning tickets.');
                }
            }
            $fee = $subscription ? self::availableFee($subscription, 'return_history') : 0;
            $records = [];
            $totalPaid = 0;
            $rootFound = $root === null;
            foreach ($rows as $row) {
                $id = self::id((string) $row['id']);
                $registration = self::bean('ev_Registrations', $id, 'edit');
                if ((string) $registration->event_id !== (string) $row['event_id']
                    || (string) ($registration->package_subscription_id ?? '') !== $subscriptionId) {
                    throw new RuntimeException('A registration changed. Reload and review the return.');
                }
                if ($id === $record) {
                    $rootFound = true;
                }
                $status = (string) $registration->registration_status;
                if (in_array($status, self::INACTIVE, true)) {
                    if ($subscription && self::cents($registration->amount_paid ?? 0) !== 0) {
                        throw new RuntimeException('An inactive package registration has an unreconciled payment.');
                    }
                    continue;
                }
                if (!in_array($status, self::ACTIVE, true)) {
                    throw new RuntimeException('A registration is pending or otherwise unavailable. Reconcile it before returning tickets.');
                }
                $event = self::event((string) $registration->event_id);
                $start = (string) (($registration->timeslot_start ?? '') ?: ($event['date_start'] ?? ''));
                $tickets = ev_RegistrationTicketRenderer::getTickets($registration);
                $ids = array_column($tickets, 'id');
                $regFee = $subscription ? 0 : self::availableFee($registration, 'ticket_action_history');
                $all = CRMEventStaffReturn::plan($registration, $ids, $start, true, $regFee);
                $totalPaid += self::cents($registration->amount_paid ?? 0);
                $records[$id] = compact('registration', 'event', 'start', 'tickets', 'all', 'regFee');
            }
            if (!$rootFound || !$records || ($root && !isset($records[$record]))) {
                throw new RuntimeException('The selected registration is no longer returnable.');
            }
            if ($subscription && self::cents($subscription->amount_paid ?? 0) !== $totalPaid + $fee) {
                throw new RuntimeException('Package payment totals do not match its registrations and fee. Reconcile the subscription before returning tickets.');
            }
            $availableFee = $subscription ? $fee : $records[$record]['regFee'];
            $choices = [];
            foreach ($records as $id => $entry) {
                if ($module === 'ev_Registrations' && $id !== $record) {
                    continue;
                }
                foreach ($entry['tickets'] as $ticket) {
                    $seat = (string) $ticket['id'];
                    $choices[] = [
                        'registration_id' => $id,
                        'seat_id' => $seat,
                        'label' => (string) $entry['event']['name'] . ' / ' . (string) $ticket['name'],
                        'cents' => $entry['all']['ticket_prices'][$seat],
                    ];
                }
            }
            if ($request === null) {
                return ['choices' => $choices, 'available_fee_cents' => $availableFee, 'package' => $module === 'ev_PackageSubscriptions'];
            }
            $mode = $request['mode'] ?? '';
            $reference = $request['reference'] ?? '';
            $includeFee = $request['include_fee'] ?? false;
            $override = $request['override'] ?? false;
            $selected = $request['selected'] ?? [];
            if (!in_array($mode, ['donation', 'refund'], true) || !is_string($reference) || strlen($reference) > 150
                || !is_bool($includeFee) || !is_bool($override) || !is_array($selected)) {
                throw new RuntimeException('Invalid return options.');
            }
            if ($mode === 'donation' && $reference !== '') {
                throw new RuntimeException('A refund reference can only be used for a refund.');
            }
            $fundId = '';
            $fundCurrency = '';
            if ($mode === 'donation') {
                $fundId = CRMEventReturnSettings::fundId();
                if ($fundId === '') {
                    throw new RuntimeException('An administrator must configure the CRMFund return donation fund.');
                }
                self::id($fundId);
                $fund = self::bean('fr_Funds', $fundId, 'view');
                if (!empty($fund->fund_status) && (string) $fund->fund_status !== 'Active') {
                    throw new RuntimeException('The configured CRMFund fund is not active.');
                }
                $fundCurrency = (string) (($fund->currency_id ?? '') ?: '-99');
                if (!ACLController::checkAccess('fr_Donations', 'edit', true)) {
                    throw new RuntimeException('You are not authorized to create CRMFund donations.');
                }
            }
            $plans = [];
            $ticketTotal = 0;
            $currencies = [];
            foreach ($records as $id => $entry) {
                $ids = $module === 'ev_PackageSubscriptions' ? $entry['all']['all_ids'] : ($id === $record ? $selected : []);
                if (!$ids) {
                    continue;
                }
                self::noExchangeClaims($id, $ids);
                $plan = CRMEventStaffReturn::plan($entry['registration'], $ids, $entry['start'], $override, $entry['regFee']);
                $plans[$id] = ['ids' => $ids, 'plan' => $plan];
                $ticketTotal += $plan['ticket_cents'];
                $currencies[(string) (($entry['registration']->currency_id ?? '') ?: '-99')] = true;
            }
            if (!$plans) {
                throw new RuntimeException('Select one or more tickets to return.');
            }
            if (count($currencies) !== 1) {
                throw new RuntimeException('The selected registrations use different currencies. Reconcile them before returning the package.');
            }
            $currencyId = (string) key($currencies);
            if ($mode === 'donation' && $fundCurrency !== $currencyId) {
                throw new RuntimeException('The CRMFund fund currency does not match the ticket currency.');
            }
            $feeCents = $includeFee ? $availableFee : 0;
            $amount = $ticketTotal + $feeCents;
            if ($mode === 'donation' && $amount === 0) {
                throw new RuntimeException('A zero-value return cannot create a CRMFund donation.');
            }
            $state = [];
            foreach ($records as $id => $entry) {
                $bean = $entry['registration'];
                $state[$id] = [
                    $bean->event_id, $bean->registration_status, $bean->quantity, $bean->amount_paid,
                    $bean->selected_seat_ids, $bean->selected_ticket_type_map, $bean->selected_ticket_price_map,
                    $bean->ticket_type_id, $bean->ticket_action_history, $bean->scanned_ticket_data,
                    $bean->checked_in_at, $bean->checkout_fee, $bean->donation_amount,
                    $bean->contact_id, $bean->purchased_by_contact_id, $bean->currency_id ?? '',
                    $entry['start'], $entry['event']['name'], $entry['tickets'],
                ];
            }
            $signature = hash('sha256', json_encode([
                $module, $record, $request, $state, $subscription ? [
                    $subscription->subscription_status, $subscription->amount_paid, $subscription->checkout_fee,
                    $subscription->return_history ?? '', $subscription->contact_id,
                ] : null, $availableFee, $fundId, $fundCurrency, $plans,
            ], JSON_THROW_ON_ERROR));
            $result = ['amount_cents' => $amount, 'ticket_cents' => $ticketTotal, 'fee_cents' => $feeCents,
                'fingerprint' => $signature, 'mode' => $mode, 'reference' => $reference, 'choices' => $choices,
                'selected' => $plans, 'override' => $override];
            if ($fingerprint === null) {
                return $result;
            }
            if (!hash_equals($signature, $fingerprint)) {
                throw new RuntimeException('The return changed since review. Review it again before completing it.');
            }
            self::checkStorage($subscription !== null, $mode === 'donation');
            $returnId = bin2hex(random_bytes(16));
            $donationId = '';
            if ($mode === 'donation') {
                $contactId = (string) ($subscription->contact_id ?? (($records[$record]['registration']->contact_id ?? '')
                    ?: ($records[$record]['registration']->purchased_by_contact_id ?? '')));
                self::id($contactId);
                self::bean('Contacts', $contactId, 'view');
                $donation = BeanFactory::newBean('fr_Donations');
                if (!$donation) {
                    throw new RuntimeException('Unable to create a CRMFund donation.');
                }
                $donation->assigned_user_id = $staffId;
                if (!$donation->ACLAccess('edit')) {
                    throw new RuntimeException('Unable to create a CRMFund donation.');
                }
                $donation->name = 'CRMEvent staff ticket return';
                $donation->amount = $amount / 100;
                $donation->tax_deductible_amount = $amount / 100;
                $donation->currency_id = $currencyId;
                $donation->date_received = gmdate('Y-m-d');
                $donation->status = 'Completed';
                $donation->gift_type = 'In-Kind';
                $donation->payment_method = 'In-Kind';
                $donation->transaction_id = 'CRMEVENT-RETURN-' . $returnId;
                $donation->contact_id = $contactId;
                $donation->fund_id = $fundId;
                $donation->description = 'Staff return ' . $returnId . ' for ' . $module . ' ' . $record;
                $donationId = (string) $donation->save();
                if ($donationId === '') {
                    throw new RuntimeException('Unable to save the CRMFund donation.');
                }
                $donationKey = $db->quote(self::id($donationId));
                $savedDonations = self::rows("SELECT amount, tax_deductible_amount, currency_id, status, contact_id, fund_id, transaction_id
                    FROM fr_donations WHERE id = '{$donationKey}' AND deleted = 0");
                if (count($savedDonations) !== 1 || self::cents($savedDonations[0]['amount']) !== $amount
                    || self::cents($savedDonations[0]['tax_deductible_amount']) !== $amount
                    || (string) $savedDonations[0]['currency_id'] !== $currencyId
                    || (string) $savedDonations[0]['status'] !== 'Completed'
                    || (string) $savedDonations[0]['contact_id'] !== $contactId
                    || (string) $savedDonations[0]['fund_id'] !== $fundId
                    || (string) $savedDonations[0]['transaction_id'] !== 'CRMEVENT-RETURN-' . $returnId) {
                    throw new RuntimeException('The CRMFund donation could not be verified.');
                }
                self::verifyDonationRollups($fundId, $contactId);
            }
            foreach ($plans as $id => $selectedPlan) {
                $entry = $records[$id];
                $bean = $entry['registration'];
                $plan = $selectedPlan['plan'];
                $regFee = $subscription ? 0 : $feeCents;
                $history = self::history($bean->ticket_action_history ?? '');
                $history[] = ['type' => 'staff_return', 'id' => $returnId, 'date' => gmdate('c'),
                    'user_id' => $staffId, 'seat_ids' => $selectedPlan['ids'],
                    'treatment' => $mode, 'ticket_cents' => $plan['ticket_cents'], 'fee_cents' => $regFee,
                    'reference' => $reference, 'donation_id' => $donationId, 'override' => $plan['override_required']];
                $bean->ticket_action_history = json_encode($history, JSON_THROW_ON_ERROR);
                $bean->selected_seat_ids = json_encode($plan['selected_seat_ids'], JSON_THROW_ON_ERROR);
                $bean->selected_ticket_type_map = json_encode((object) $plan['selected_ticket_type_map'], JSON_THROW_ON_ERROR);
                $bean->selected_ticket_price_map = json_encode((object) $plan['selected_ticket_price_map'], JSON_THROW_ON_ERROR);
                $bean->ticket_type_id = $plan['ticket_type_id'];
                $bean->quantity = $plan['quantity'];
                $bean->amount_paid = (self::cents($bean->amount_paid) - $plan['ticket_cents'] - $regFee) / 100;
                if ($mode === 'donation') {
                    $bean->donation_amount = (self::cents($bean->donation_amount ?? 0) + $plan['ticket_cents'] + $regFee) / 100;
                }
                $names = [];
                $remainingTickets = [];
                foreach ($entry['tickets'] as $ticket) {
                    if (in_array((string) $ticket['id'], $plan['remaining_ids'], true)) {
                        $names[] = (string) $ticket['name'];
                        $remainingTickets[] = $ticket;
                    }
                }
                $bean->assigned_seats_summary = $plan['general_admission']
                    ? 'General Admission x ' . $plan['quantity'] : implode(', ', $names);
                if ($plan['quantity'] === 0) {
                    $bean->registration_status = 'Returned';
                } elseif (in_array((string) $bean->registration_status, ['Checked In', 'Checked_In'], true)) {
                    $scans = ev_RegistrationTicketScanner::decodeScans(
                        html_entity_decode((string) ($bean->scanned_ticket_data ?? ''), ENT_QUOTES, 'UTF-8')
                    );
                    $remainingBarcodes = ev_RegistrationTicketScanner::ticketIds($bean, $remainingTickets);
                    if ($scans && count(array_intersect($remainingBarcodes, array_keys($scans))) !== count($remainingBarcodes)) {
                        $bean->registration_status = 'Confirmed';
                    }
                }
                if (!$bean->save()) {
                    throw new RuntimeException('Unable to save a returned registration.');
                }
                self::verifyRegistration($bean);
            }
            if ($subscription) {
                $history = self::history($subscription->return_history ?? '');
                $history[] = ['type' => 'staff_return', 'id' => $returnId, 'date' => gmdate('c'),
                    'user_id' => $staffId, 'treatment' => $mode,
                    'ticket_cents' => $ticketTotal, 'fee_cents' => $feeCents, 'reference' => $reference,
                    'donation_id' => $donationId, 'registration_ids' => array_keys($plans)];
                $subscription->return_history = json_encode($history, JSON_THROW_ON_ERROR);
                $subscription->amount_paid = (self::cents($subscription->amount_paid) - $amount) / 100;
                $remaining = 0;
                foreach ($records as $id => $entry) {
                    $remaining += isset($plans[$id]) ? $plans[$id]['plan']['quantity'] : (int) $entry['registration']->quantity;
                }
                if ($remaining === 0) {
                    $subscription->subscription_status = 'Returned';
                }
                if (!$subscription->save()) {
                    throw new RuntimeException('Unable to save the package return.');
                }
                self::verifySubscription($subscription);
            }
            $commitStarted = true;
            if (!$db->query('COMMIT')) {
                throw new RuntimeException('The return outcome could not be verified. Do not retry; reconcile the records and payment.');
            }
            $transaction = false;
            $committed = true;
            $result['return_id'] = $returnId;
            $result['donation_id'] = $donationId;
            return $result;
        } catch (Throwable $e) {
            if ($transaction) {
                try {
                    if (!$db->query('ROLLBACK')) {
                        throw new RuntimeException('Rollback returned failure.');
                    }
                } catch (Throwable $rollback) {
                    LoggerManager::getLogger()->error('CRMEvent return rollback failed: ' . $rollback->getMessage());
                    throw new RuntimeException('The return outcome could not be verified. Do not retry; reconcile the records and payment.', 0, $e);
                }
            }
            if ($commitStarted) {
                throw new RuntimeException('The return outcome could not be verified. Do not retry; reconcile the records and payment.', 0, $e);
            }
            throw $e;
        } finally {
            $releaseFailure = null;
            try {
                CRMEventTicketInventory::release($locks);
            } catch (Throwable $e) {
                $releaseFailure = $e;
                LoggerManager::getLogger()->error('CRMEvent inventory lock release failed: ' . $e->getMessage());
            }
            try {
                CRMEventReturnLock::release($subLock);
            } catch (Throwable $e) {
                $releaseFailure = $releaseFailure ?: $e;
                LoggerManager::getLogger()->error('CRMEvent subscription lock release failed: ' . $e->getMessage());
            }
            if ($releaseFailure) {
                if ($committed) {
                    throw new RuntimeException('The return outcome could not be verified. Do not retry; reconcile the records and payment.', 0, $releaseFailure);
                }
                throw $releaseFailure;
            }
        }
    }
}
