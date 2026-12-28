<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\Controller;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseController;
use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\PaymentCallback;
use Alliance\CrmEvent\Compat\Session;
use Alliance\CrmEvent\Compat\Uri;
use Alliance\CrmEvent\Site\Helper\RegistrationFields;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;
use Alliance\Library\CrmPayments\PaymentGatewayService;

class RegistrationController extends BaseController
{
    private function getSeatmapRedirectUrl(string $eventId): string
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9\-]/', '', $eventId);
        if ($cleanId === '') {
            return Uri::base() . 'index.php?option=com_crmevent&view=events';
        }

        return Uri::base() . 'index.php?option=com_crmevent&view=seatmap&event_id=' . urlencode($cleanId);
    }

    public function register(): bool
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(__('Invalid security token. Please try submitting your registration again.', 'crmevent'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_crmevent&view=events');
            return false;
        }

        $input        = $this->app->input;
        $eventId      = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('event_id', ''));
        $firstName    = trim($input->getString('first_name', ''));
        $lastName     = trim($input->getString('last_name', ''));
        $email        = trim($input->getString('email', ''));
        $phone        = trim($input->getString('phone', ''));
        $badgeName    = trim($input->getString('badge_name', ''));
        $pmToken      = trim($input->getString('payment_method_token', ''));

        $rawSeatsJson = $input->getString('selected_seat_ids', '[]');
        $seatIds      = json_decode($rawSeatsJson, true);
        if (!is_array($seatIds)) {
            $seatIds = array();
        }
        $rawTicketTypes = $input->getString('ticket_type_ids_by_seat_type', '{}');
        $ticketTypeIdsBySeatType = json_decode($rawTicketTypes, true);
        if (!is_array($ticketTypeIdsBySeatType)) {
            $ticketTypeIdsBySeatType = array();
        }
        $rawPerSeatTypes = $input->getString('ticket_type_ids_by_seat', '');
        $ticketTypeIdsBySeat = $rawPerSeatTypes === '' ? null : json_decode($rawPerSeatTypes, true);
        if ($rawPerSeatTypes !== '' && !is_array($ticketTypeIdsBySeat)) {
            $ticketTypeIdsBySeat = array();
        }

        $redirectUrl = $this->getSeatmapRedirectUrl($eventId);

        if ($eventId === '' || (empty($seatIds) && $input->getInt('ga_quantity', 0) < 1)) {
            $this->app->enqueueMessage(__('Please select at least one available seat before submitting.', 'crmevent'), 'warning');
            $this->setRedirect($redirectUrl);
            return false;
        }

        if ($firstName === '' || $lastName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->app->enqueueMessage(__('Please enter a valid first name, last name, and email address.', 'crmevent'), 'warning');
            $this->setRedirect($redirectUrl);
            return false;
        }

        try {
            $customFields = RegistrationFields::collect($input);
        } catch (\RuntimeException $e) {
            $this->app->enqueueMessage($e->getMessage(), 'warning');
            $this->setRedirect($redirectUrl);
            return false;
        }

        $client         = new SuiteCrmClient();
        $registrationId = '';

        try {
            $registrationPayload = array(
                'event_id'                        => $eventId,
                'ticket_type_ids_by_seat_type'    => $ticketTypeIdsBySeatType,
                'seat_ids'                        => $seatIds,
                'general_admission'               => $input->getInt('ga_quantity', 0) > 0,
                'ga_quantity'                     => $input->getInt('ga_quantity', 0),
                'timeslot_start'                  => $input->getString('timeslot_start', ''),
                'first_name'                      => $firstName,
                'last_name'                       => $lastName,
                'email'                           => $email,
                'phone'                           => $phone,
                'badge_name'                      => $badgeName,
                'custom_fields'                   => $customFields,
            );
            if ($ticketTypeIdsBySeat !== null) {
                $registrationPayload['ticket_type_ids_by_seat'] = $ticketTypeIdsBySeat;
            }
            $pending = $client->createPendingRegistration($registrationPayload);

            $registrationId = (string) $pending['registration_id'];
            $this->app->setUserState('com_crmevent.single_confirmation', $pending);
            $totalAmount    = (float) $pending['total_amount'];
            $expectedTotal = trim($input->getString('expected_total', ''));
            if (!is_numeric($expectedTotal) || (int) round((float) $expectedTotal * 100) !== (int) round($totalAmount * 100)) {
                throw new \RuntimeException('The price or fees changed. Please review the updated total and try again.');
            }
            $requiresCharge = !empty($pending['requires_charge']);
            $txRef          = '';

            if ($requiresCharge && $totalAmount > 0) {
                $params = ComponentHelper::getParams('com_crmevent');

                $callbackToken = PaymentCallback::issue('registration', $registrationId);
                $returnUrl = Uri::base() . 'index.php?option=com_crmevent&task=registration.paypalReturn'
                    . '&registration_id=' . urlencode($registrationId)
                    . '&event_id=' . urlencode($eventId)
                    . '&callback_token=' . urlencode($callbackToken);
                $cancelUrl = Uri::base() . 'index.php?option=com_crmevent&task=registration.paypalCancel'
                    . '&registration_id=' . urlencode($registrationId)
                    . '&event_id=' . urlencode($eventId)
                    . '&callback_token=' . urlencode($callbackToken);

                $description = ($pending['event_name'] ?? 'Event') . ' - ' . $firstName . ' ' . $lastName
                    . ' (' . implode(', ', $pending['seats']) . ')';

                $paymentService = new PaymentGatewayService();
                $payResult      = $paymentService->purchase($params, array(
                    'amount'               => $totalAmount,
                    'currency'             => (string) $params->get('currency', 'USD'),
                    'description'          => $description,
                    'reference_id'         => $registrationId,
                    'payment_method_token' => $pmToken,
                    'return_url'           => $returnUrl,
                    'cancel_url'           => $cancelUrl,
                ));

                if ($payResult->isRedirect && !empty($payResult->redirectUrl)) {
                    $this->setRedirect($payResult->redirectUrl);
                    return true;
                }

                if (!$payResult->isSuccessful) {
                    throw new \RuntimeException($payResult->message ?: __('Payment was declined.', 'crmevent'));
                }

                $txRef = (string) ($payResult->transactionReference ?? '');
                $client->finalizeRegistrationPayment($registrationId, $totalAmount, $txRef);
            }

            $confirmUrl = Uri::base() . 'index.php?option=com_crmevent&view=confirmation'
                . '&registration_id=' . urlencode($registrationId)
                . '&event_id=' . urlencode($eventId)
                . '&tx_ref=' . urlencode($txRef);

            $this->setRedirect($confirmUrl);
            return true;
        } catch (\Throwable $e) {
            if ($registrationId !== '') {
                try {
                    $client->cancelFailedRegistration($registrationId, $e->getMessage());
                } catch (\Throwable $ignore) {
                }
            }

            $this->app->enqueueMessage(__('Registration failed:', 'crmevent') . ' ' . $e->getMessage(), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }
    }

    public function paypalReturn(): bool
    {
        $input          = $this->app->input;
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('registration_id', ''));
        $eventId        = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('event_id', ''));
        $redirectUrl    = $this->getSeatmapRedirectUrl($eventId);

        if (!PaymentCallback::consume(
            $input->getString('callback_token', ''),
            'registration',
            $registrationId
        )) {
            $this->app->enqueueMessage('This payment callback is invalid or has expired.', 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }

        if ($registrationId === '') {
            $this->app->enqueueMessage(__('Missing registration reference from PayPal return.', 'crmevent'), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }

        $client = new SuiteCrmClient();

        try {
            $amount = $client->getRegistrationPaymentAmount($registrationId);
        } catch (\Throwable $e) {
            $this->app->enqueueMessage(__('PayPal checkout failed:', 'crmevent') . ' ' . $e->getMessage(), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }

        try {
            $params     = ComponentHelper::getParams('com_crmevent');
            $currentUrl = Uri::getInstance()->toString();

            $paymentService = new PaymentGatewayService();
            $payResult      = $paymentService->completePurchase($params, array(
                'amount'       => $amount,
                'currency'     => (string) $params->get('currency', 'USD'),
                'reference_id' => $registrationId,
                'return_url'   => $currentUrl,
                'cancel_url'   => $currentUrl,
            ));

            if (!$payResult->isSuccessful) {
                throw new \RuntimeException($payResult->message ?: 'PayPal payment could not be completed.');
            }

            $txRef = (string) ($payResult->transactionReference ?? '');
            $client->finalizeRegistrationPayment($registrationId, $amount, $txRef);

            $confirmUrl = Uri::base() . 'index.php?option=com_crmevent&view=confirmation'
                . '&registration_id=' . urlencode($registrationId)
                . '&event_id=' . urlencode($eventId)
                . '&tx_ref=' . urlencode($txRef);

            $this->setRedirect($confirmUrl);
            return true;
        } catch (\Throwable $e) {
            try {
                $client->cancelFailedRegistration($registrationId, $e->getMessage());
            } catch (\Throwable $ignore) {
            }

            $this->app->enqueueMessage(__('PayPal checkout failed:', 'crmevent') . ' ' . $e->getMessage(), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }
    }

    public function paypalCancel(): bool
    {
        $input          = $this->app->input;
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('registration_id', ''));
        $eventId        = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('event_id', ''));

        if (!PaymentCallback::consume(
            $input->getString('callback_token', ''),
            'registration',
            $registrationId
        )) {
            $this->app->enqueueMessage('This payment callback is invalid or has expired.', 'error');
            $this->setRedirect($this->getSeatmapRedirectUrl($eventId));
            return false;
        }

        if ($registrationId !== '') {
            try {
                (new SuiteCrmClient())->cancelFailedRegistration($registrationId, 'Cancelled at PayPal checkout.');
            } catch (\Throwable $ignore) {
            }
        }

        $this->app->enqueueMessage(__('PayPal payment was cancelled and your selected seats have been released.', 'crmevent'), 'warning');
        $this->setRedirect($this->getSeatmapRedirectUrl($eventId));
        return false;
    }

    private function getPackageRedirectUrl(string $packageId): string
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9\-]/', '', $packageId);
        if ($cleanId === '') {
            return Uri::base() . 'index.php?option=com_crmevent&view=packages';
        }

        return Uri::base() . 'index.php?option=com_crmevent&view=package&package_id=' . urlencode($cleanId);
    }

    private function setPackageConfirmation(array $pending, string $transactionRef): string
    {
        $items = array();
        foreach ($pending['registrations'] as $registration) {
            $items[] = array(
                'event_name' => (string) ($registration['event_name'] ?? 'Event'),
                'event_id' => (string) ($registration['event_id'] ?? ''),
                'seats' => $registration['seats'] ?? array(),
                'timeslot_start' => (string) ($registration['timeslot_start'] ?? ''),
            );
        }

        $this->app->setUserState('com_crmevent.package_confirmation', array(
            'subscription_id' => (string) $pending['subscription_id'],
            'package_name' => (string) $pending['package_name'],
            'registrations' => $items,
            'transaction_id' => $transactionRef,
        ));

        return Uri::base() . 'index.php?option=com_crmevent&view=confirmation&subscription_id='
            . urlencode((string) $pending['subscription_id'])
            . '&tx_ref=' . urlencode($transactionRef);
    }

    public function purchasePackage(): bool
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(__('Invalid security token. Please try submitting your registration again.', 'crmevent'), 'error');
            $this->setRedirect($this->getPackageRedirectUrl($this->app->input->getString('package_id', '')));
            return false;
        }

        $input = $this->app->input;
        $packageId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('package_id', ''));
        $selectedSeats = json_decode($input->getString('selected_seats_by_event', '{}'), true);
        $ticketTypes = json_decode($input->getString('ticket_types_by_event', '{}'), true);
        $gaQuantities = json_decode($input->getString('ga_quantities_by_event', '{}'), true);
        $timeslots = json_decode($input->getString('timeslots_by_event', '{}'), true);
        $redirectUrl = $this->getPackageRedirectUrl($packageId);
        if (!is_array($selectedSeats) || !is_array($ticketTypes) || !is_array($gaQuantities) || !is_array($timeslots)) {
            $this->app->enqueueMessage('The package seat selection is invalid. Please select your seats again.', 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }

        try {
            $customFields = RegistrationFields::collect($input);
        } catch (\RuntimeException $e) {
            $this->app->enqueueMessage($e->getMessage(), 'warning');
            $this->setRedirect($redirectUrl);
            return false;
        }

        $client = new SuiteCrmClient();
        $pending = null;
        try {
            $pending = $client->createPendingPackageSubscription(array(
                'package_id' => $packageId,
                'selected_seats_by_event' => $selectedSeats,
                'ticket_types_by_event' => $ticketTypes,
                'ticket_types_by_event_format' => $input->getString('ticket_types_by_event_format', ''),
                'ga_quantities_by_event' => $gaQuantities,
                'timeslots_by_event' => $timeslots,
                'first_name' => trim($input->getString('first_name', '')),
                'last_name' => trim($input->getString('last_name', '')),
                'email' => trim($input->getString('email', '')),
                'phone' => trim($input->getString('phone', '')),
                'badge_name' => trim($input->getString('badge_name', '')),
                'custom_fields' => $customFields,
            ));

            $totalAmount = (float) $pending['total_amount'];
            $expectedTotal = trim($input->getString('expected_total', ''));
            if (!is_numeric($expectedTotal) || (int) round((float) $expectedTotal * 100) !== (int) round($totalAmount * 100)) {
                throw new \RuntimeException('The price or fees changed. Please review the updated total and try again.');
            }
            $txRef = '';
            if (!empty($pending['requires_charge']) && $totalAmount > 0) {
                $params = ComponentHelper::getParams('com_crmevent');
                $callbackToken = PaymentCallback::issue('package', (string) $pending['subscription_id']);
                $returnUrl = Uri::base() . 'index.php?option=com_crmevent&task=registration.packagePaypalReturn'
                    . '&subscription_id=' . urlencode((string) $pending['subscription_id'])
                    . '&callback_token=' . urlencode($callbackToken);
                $cancelUrl = Uri::base() . 'index.php?option=com_crmevent&task=registration.packagePaypalCancel'
                    . '&subscription_id=' . urlencode((string) $pending['subscription_id'])
                    . '&callback_token=' . urlencode($callbackToken);

                $paymentService = new PaymentGatewayService();
                $payResult = $paymentService->purchase($params, array(
                    'amount' => $totalAmount,
                    'currency' => (string) $params->get('currency', 'USD'),
                    'description' => (string) $pending['package_name'] . ' package subscription',
                    'reference_id' => (string) $pending['subscription_id'],
                    'payment_method_token' => trim($input->getString('payment_method_token', '')),
                    'return_url' => $returnUrl,
                    'cancel_url' => $cancelUrl,
                ));

                if ($payResult->isRedirect && !empty($payResult->redirectUrl)) {
                    $this->setRedirect($payResult->redirectUrl);
                    return true;
                }
                if (!$payResult->isSuccessful) {
                    throw new \RuntimeException($payResult->message ?: __('Payment was declined.', 'crmevent'));
                }

                $txRef = (string) ($payResult->transactionReference ?? '');
                $client->finalizePackageSubscription(
                    $pending['registration_ids'],
                    (string) $pending['subscription_id'],
                    $totalAmount,
                    $txRef
                );
            }

            $this->setRedirect($this->setPackageConfirmation($pending, $txRef));
            return true;
        } catch (\Throwable $e) {
            if (is_array($pending)) {
                try {
                    $client->cancelPackageSubscription(
                        $pending['registration_ids'],
                        (string) $pending['subscription_id'],
                        $e->getMessage()
                    );
                } catch (\Throwable $cleanupError) {
                    $this->app->enqueueMessage('Package seat cleanup failed: ' . $cleanupError->getMessage(), 'error');
                }
            }
            $this->app->enqueueMessage(__('Registration failed:', 'crmevent') . ' ' . $e->getMessage(), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }
    }

    public function packagePaypalReturn(): bool
    {
        $subscriptionId = preg_replace(
            '/[^a-zA-Z0-9\-]/',
            '',
            $this->app->input->getString('subscription_id', '')
        );
        if ($subscriptionId === '') {
            $this->app->enqueueMessage('The PayPal package reference is missing.', 'error');
            $this->setRedirect($this->getPackageRedirectUrl(''));
            return false;
        }
        if (!PaymentCallback::consume(
            $this->app->input->getString('callback_token', ''),
            'package',
            $subscriptionId
        )) {
            $this->app->enqueueMessage('This payment callback is invalid or has expired.', 'error');
            $this->setRedirect($this->getPackageRedirectUrl(''));
            return false;
        }

        $client = new SuiteCrmClient();
        try {
            $paymentData = $client->getPackageSubscriptionPaymentData($subscriptionId);
            $params = ComponentHelper::getParams('com_crmevent');
            $currentUrl = Uri::getInstance()->toString();
            $paymentService = new PaymentGatewayService();
            $payResult = $paymentService->completePurchase($params, array(
                'amount' => (float) $paymentData['total_amount'],
                'currency' => (string) $params->get('currency', 'USD'),
                'reference_id' => $subscriptionId,
                'return_url' => $currentUrl,
                'cancel_url' => $currentUrl,
            ));
            if (!$payResult->isSuccessful) {
                throw new \RuntimeException($payResult->message ?: 'PayPal package payment could not be completed.');
            }

            $txRef = (string) ($payResult->transactionReference ?? '');
            $client->finalizePackageSubscription(
                $paymentData['registration_ids'],
                $subscriptionId,
                (float) $paymentData['total_amount'],
                $txRef
            );

            $packageName = (string) ($paymentData['package_name'] ?? 'Event package');
            $this->app->setUserState('com_crmevent.package_confirmation', array(
                'subscription_id' => $subscriptionId,
                'package_name' => $packageName,
                'registrations' => $paymentData['registrations'] ?? array(),
                'transaction_id' => $txRef,
            ));
            $this->setRedirect(
                Uri::base() . 'index.php?option=com_crmevent&view=confirmation&subscription_id='
                . urlencode($subscriptionId) . '&tx_ref=' . urlencode($txRef)
            );
            return true;
        } catch (\Throwable $e) {
            try {
                $paymentData = $client->getPackageSubscriptionPaymentData($subscriptionId);
                $client->cancelPackageSubscription($paymentData['registration_ids'], $subscriptionId, $e->getMessage());
            } catch (\Throwable $cleanupError) {
                $this->app->enqueueMessage('Package seat cleanup failed: ' . $cleanupError->getMessage(), 'error');
            }
            $this->app->enqueueMessage(__('PayPal checkout failed:', 'crmevent') . ' ' . $e->getMessage(), 'error');
            $this->setRedirect($this->getPackageRedirectUrl(''));
            return false;
        }
    }

    public function packagePaypalCancel(): bool
    {
        $subscriptionId = preg_replace(
            '/[^a-zA-Z0-9\-]/',
            '',
            $this->app->input->getString('subscription_id', '')
        );
        if (!PaymentCallback::consume(
            $this->app->input->getString('callback_token', ''),
            'package',
            $subscriptionId
        )) {
            $this->app->enqueueMessage('This payment callback is invalid or has expired.', 'error');
            $this->setRedirect($this->getPackageRedirectUrl(''));
            return false;
        }
        if ($subscriptionId !== '') {
            try {
                $client = new SuiteCrmClient();
                $paymentData = $client->getPackageSubscriptionPaymentData($subscriptionId);
                $client->cancelPackageSubscription(
                    $paymentData['registration_ids'],
                    $subscriptionId,
                    'Cancelled at PayPal checkout.'
                );
            } catch (\Throwable $e) {
                $this->app->enqueueMessage('Unable to release package seats: ' . $e->getMessage(), 'error');
            }
        }

        $this->app->enqueueMessage(__('PayPal payment was cancelled and your selected seats have been released.', 'crmevent'), 'warning');
        $this->setRedirect($this->getPackageRedirectUrl(''));
        return false;
    }
}