<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';

class CRMEventRenewal
{
    private static function id($value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-zA-Z0-9-]{1,64}\z/', $value)) {
            throw new InvalidArgumentException('Invalid renewal identifier.');
        }
        return $value;
    }

    private static function subscription(string $subscriptionId, string $contactId)
    {
        $subscriptionId = self::id($subscriptionId);
        $contactId = self::id($contactId);
        $bean = BeanFactory::getBean('ev_PackageSubscriptions', $subscriptionId);
        if (!$bean || empty($bean->id) || !empty($bean->deleted)
            || (string) $bean->contact_id !== $contactId || !$bean->ACLAccess('edit')
            || empty($bean->rolled_over_from_id)) {
            throw new RuntimeException('Renewal subscription is unavailable.');
        }
        return $bean;
    }

    private static function registrations($subscription, string $transactionId = ''): array
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote((string) $subscription->id);
        $result = $db->query("SELECT id FROM ev_registrations WHERE package_subscription_id = '{$id}' AND deleted = 0", true);
        $registrations = array();
        while ($row = $db->fetchByAssoc($result)) {
            $bean = BeanFactory::getBean('ev_Registrations', $row['id']);
            if (!$bean || empty($bean->id) || !empty($bean->deleted) || !$bean->ACLAccess('edit')
                || !in_array((string) $bean->registration_status, array('Pending', 'Confirmed'), true)
                || ((string) $bean->registration_status === 'Confirmed'
                    && ($transactionId === '' || (string) ($bean->transaction_id ?? '') !== $transactionId))
                || ((string) $bean->registration_status === 'Pending'
                    && (!empty($bean->transaction_id) || (float) ($bean->amount_paid ?? 0) !== 0.0))) {
                throw new RuntimeException('A renewal registration is unavailable.');
            }
            $prices = json_decode(html_entity_decode((string) $bean->selected_ticket_price_map, ENT_QUOTES, 'UTF-8'), true);
            if (!is_array($prices) || count($prices) !== (int) $bean->quantity
                || (int) $bean->quantity !== (int) $subscription->quantity) {
                throw new RuntimeException('A renewal registration has no ticket price snapshot.');
            }
            $seats = json_decode(html_entity_decode((string) $bean->selected_seat_ids, ENT_QUOTES, 'UTF-8'), true);
            if (!is_array($seats) || ($seats && count($seats) !== (int) $bean->quantity)) {
                throw new RuntimeException('A renewal registration has invalid reserved seats.');
            }
            foreach ($seats as $seatId) {
                $seat = $db->quote(self::id($seatId));
                $registration = $db->quote((string) $bean->id);
                $event = $db->quote((string) $bean->event_id);
                $seatResult = $db->query("
                    SELECT id FROM ev_event_seats WHERE id = '{$seat}' AND registration_id = '{$registration}'
                      AND event_id = '{$event}' AND deleted = 0 AND seat_status IN ('Reserved', 'Sold')
                ", true);
                if (!$db->fetchByAssoc($seatResult)) {
                    throw new RuntimeException('A renewal seat is no longer reserved.');
                }
            }
            $amount = 0.0;
            foreach ($prices as $price) {
                if (!is_numeric($price) || !is_finite((float) $price) || (float) $price < 0) {
                    throw new RuntimeException('A renewal registration has an invalid ticket price.');
                }
                $amount += (float) $price;
            }
            $registrations[] = array('bean' => $bean, 'amount' => round($amount, 2));
        }
        if (!$registrations) {
            throw new RuntimeException('The renewal has no event registrations.');
        }
        return $registrations;
    }

    public static function quote(string $subscriptionId, string $contactId): array
    {
        $subscription = self::subscription($subscriptionId, $contactId);
        if ((string) $subscription->subscription_status !== 'Pending'
            || (float) $subscription->amount_paid !== 0.0 || !empty($subscription->transaction_id)) {
            throw new RuntimeException('This subscription is not available for renewal.');
        }
        $package = BeanFactory::getBean('ev_Packages', (string) $subscription->package_id);
        if (!$package || empty($package->id) || !empty($package->deleted) || !$package->ACLAccess('view')) {
            throw new RuntimeException('Renewal package is unavailable.');
        }
        $registrations = self::registrations($subscription);
        $subtotal = round(array_sum(array_column($registrations, 'amount')), 2);
        if (!is_numeric($subscription->checkout_total)
            || abs($subtotal - round((float) $subscription->checkout_total, 2)) > 0.001) {
            throw new RuntimeException('Renewal total does not match the reserved tickets.');
        }
        $quantity = (int) $subscription->quantity;
        if ($quantity < 1) {
            throw new RuntimeException('Invalid renewal quantity.');
        }
        $rates = CRMEventFees::forPurchase(CRMEventFees::settings(), 'package', !empty($package->exclude_fees));
        $fee = CRMEventFees::amount($rates, $subtotal, $quantity);
        return array('subtotal' => $subtotal, 'fee' => $fee, 'total' => round($subtotal + $fee, 2), 'quantity' => $quantity);
    }

    public static function claim(string $subscriptionId, string $contactId, $expectedTotal, string $currency): array
    {
        $quote = self::quote($subscriptionId, $contactId);
        if (!is_numeric($expectedTotal) || !is_finite((float) $expectedTotal)
            || abs(round((float) $expectedTotal, 2) - $quote['total']) > 0.001 || $quote['total'] <= 0
            || !preg_match('/\A[A-Z]{3}\z/', $currency)) {
            throw new RuntimeException('The renewal total changed or does not require a card payment.');
        }
        $db = DBManagerFactory::getInstance();
        $id = $db->quote(self::id($subscriptionId));
        $contact = $db->quote(self::id($contactId));
        $attempt = bin2hex(random_bytes(32));
        $subtotal = number_format($quote['subtotal'], 2, '.', '');
        $fee = number_format($quote['fee'], 2, '.', '');
        $total = number_format($quote['total'], 2, '.', '');
        $quantity = (int) $quote['quantity'];
        $result = $db->query("
            UPDATE ev_package_subscriptions
            SET subscription_status = 'RenewalProcessing', renewal_attempt_id = '{$attempt}',
                renewal_currency = '{$currency}', checkout_fee = {$fee}, checkout_total = {$total}
            WHERE id = '{$id}' AND contact_id = '{$contact}' AND deleted = 0
              AND subscription_status = 'Pending' AND rolled_over_from_id IS NOT NULL AND rolled_over_from_id <> ''
              AND (transaction_id IS NULL OR transaction_id = '') AND COALESCE(amount_paid, 0) = 0
              AND checkout_total = {$subtotal} AND quantity = {$quantity}
        ", true);
        if ($db->getAffectedRowCount($result) !== 1) {
            throw new RuntimeException('The renewal is no longer available.');
        }
        return array_merge(array('attempt_id' => $attempt, 'currency' => $currency), $quote);
    }

    public static function status(string $subscriptionId, string $contactId): array
    {
        $bean = self::subscription($subscriptionId, $contactId);
        if (!in_array((string) $bean->subscription_status, array('RenewalProcessing', 'Confirmed'), true)
            || empty($bean->renewal_attempt_id)) {
            throw new RuntimeException('No renewal payment is in progress.');
        }
        $total = round((float) $bean->checkout_total, 2);
        $fee = round((float) $bean->checkout_fee, 2);
        return array(
            'attempt_id' => (string) $bean->renewal_attempt_id,
            'currency' => (string) $bean->renewal_currency,
            'subtotal' => round($total - $fee, 2),
            'fee' => $fee,
            'total' => $total,
            'quantity' => (int) $bean->quantity,
            'status' => (string) $bean->subscription_status,
        );
    }

    public static function complete(string $subscriptionId, string $contactId, string $attemptId, string $transactionId): array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $attemptId)
            || !preg_match('/\A[a-zA-Z0-9_-]{1,128}\z/', $transactionId)) {
            throw new InvalidArgumentException('Invalid renewal payment reference.');
        }
        $bean = self::subscription($subscriptionId, $contactId);
        if (!hash_equals((string) $bean->renewal_attempt_id, $attemptId)) {
            throw new RuntimeException('Renewal payment does not match this subscription.');
        }
        if ((string) $bean->subscription_status === 'Confirmed' && (string) $bean->transaction_id === $transactionId) {
            return array('status' => 'Confirmed');
        }
        if ((string) $bean->subscription_status !== 'RenewalProcessing') {
            throw new RuntimeException('The renewal is no longer being processed.');
        }
        $registrations = self::registrations($bean, $transactionId);
        $db = DBManagerFactory::getInstance();
        $id = $db->quote(self::id($subscriptionId));
        $reference = $db->quote($transactionId);
        $result = $db->query("
            UPDATE ev_package_subscriptions SET transaction_id = '{$reference}', payment_gateway = 'Stripe'
            WHERE id = '{$id}' AND deleted = 0 AND subscription_status = 'RenewalProcessing'
              AND renewal_attempt_id = '{$attemptId}' AND (transaction_id IS NULL OR transaction_id = '' OR transaction_id = '{$reference}')
        ", true);
        if ($db->getAffectedRowCount($result) !== 1 && (string) $bean->transaction_id !== $transactionId) {
            throw new RuntimeException('Unable to record the renewal payment.');
        }
        foreach ($registrations as $registration) {
            $record = $registration['bean'];
            $record->registration_status = 'Confirmed';
            $record->amount_paid = $registration['amount'];
            $record->transaction_id = $transactionId;
            $record->payment_gateway = 'Stripe';
            $record->payment_method = 'Credit Card';
            if (!$record->save()) {
                throw new RuntimeException('Payment was recorded, but a registration could not be confirmed.');
            }
        }
        $bean->transaction_id = $transactionId;
        $bean->payment_gateway = 'Stripe';
        $bean->payment_method = 'Credit Card';
        $bean->amount_paid = (float) $bean->checkout_total;
        $bean->subscription_status = 'Confirmed';
        if (!$bean->save()) {
            throw new RuntimeException('Payment was recorded, but the subscription could not be confirmed.');
        }
        return array('status' => 'Confirmed');
    }
}
