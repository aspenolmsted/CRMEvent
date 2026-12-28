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
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;
use Alliance\Library\CrmPayments\PaymentGatewayService;

class TicketController extends BaseController
{
    private function getUserEmail(): string
    {
        $user = $this->app->getIdentity();
        $email = trim((string) $user->email);
        if ($user->guest || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Log in with a valid email address to manage tickets.');
        }

        return $email;
    }

    private function getTicketsUrl(): string
    {
        return Uri::base() . 'index.php?option=com_crmevent&view=tickets';
    }

    private function getExchangeUrl(string $registrationId, string $seatId): string
    {
        return Uri::base() . 'index.php?option=com_crmevent&view=exchange'
            . '&registration_id=' . urlencode($registrationId)
            . '&seat_id=' . urlencode($seatId);
    }

    public function returnTicket(): bool
    {
        $redirectUrl = $this->getTicketsUrl();
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(__('Invalid security token. Please try again.', 'crmevent'), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }

        try {
            $client = new SuiteCrmClient();
            $client->returnTicket(
                $this->app->input->getString('registration_id', ''),
                $this->app->input->getString('seat_id', ''),
                $this->getUserEmail()
            );
            $this->app->enqueueMessage(__('The ticket was returned and its paid value was recorded as a donation. No refund was issued.', 'crmevent'), 'success');
        } catch (\Throwable $e) {
            $this->app->enqueueMessage(__('Unable to return this ticket:', 'crmevent') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirect($redirectUrl);
        return true;
    }

    public function exchange(): bool
    {
        $email = '';
        $registrationId = '';
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(__('Invalid security token. Please try again.', 'crmevent'), 'error');
            $this->setRedirect($this->getTicketsUrl());
            return false;
        }

        $client = new SuiteCrmClient();
        $pending = null;
        $paymentCompleted = false;
        $paymentDeclined = false;
        $finalizationStarted = false;
        try {
            $email = $this->getUserEmail();
            $input = $this->app->input;
            $pending = $client->createTicketExchange(
                $input->getString('registration_id', ''),
                $input->getString('source_seat_id', ''),
                $input->getString('target_event_id', ''),
                $input->getString('target_seat_id', ''),
                $input->getString('target_ticket_type_id', ''),
                $email,
                $input->getString('target_timeslot_start', '')
            );
            $registrationId = (string) $pending['registration_id'];
            $chargeAmount = (float) $pending['charge_amount'];

            if ($chargeAmount <= 0) {
                $finalizationStarted = true;
                $client->finalizeTicketExchange($registrationId, $email);
                $this->app->enqueueMessage(__('The ticket exchange is complete. Any lower-priced difference was donated; no refund was issued.', 'crmevent'), 'success');
                $this->setRedirect($this->getTicketsUrl());
                return true;
            }

            $params = ComponentHelper::getParams('com_crmevent');
            $callbackToken = PaymentCallback::issue('exchange', $registrationId);
            $returnUrl = Uri::base() . 'index.php?option=com_crmevent&task=ticket.paypalExchangeReturn'
                . '&registration_id=' . urlencode($registrationId)
                . '&callback_token=' . urlencode($callbackToken);
            $cancelUrl = Uri::base() . 'index.php?option=com_crmevent&task=ticket.paypalExchangeCancel'
                . '&registration_id=' . urlencode($registrationId)
                . '&callback_token=' . urlencode($callbackToken);

            $paymentService = new PaymentGatewayService();
            $payResult = $paymentService->purchase($params, array(
                'amount' => $chargeAmount,
                'currency' => (string) $params->get('currency', 'USD'),
                'description' => 'Ticket exchange - ' . (string) $pending['event_name'],
                'reference_id' => $registrationId,
                'payment_method_token' => trim($input->getString('payment_method_token', '')),
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ));

            if ($payResult->isRedirect && !empty($payResult->redirectUrl)) {
                $this->setRedirect($payResult->redirectUrl);
                return true;
            }
            if (!$payResult->isSuccessful) {
                $paymentDeclined = true;
                throw new \RuntimeException($payResult->message ?: 'The exchange payment was declined.');
            }

            $paymentCompleted = true;
            $finalizationStarted = true;
            $client->finalizeTicketExchange(
                $registrationId,
                $email,
                (string) ($payResult->transactionReference ?? ''),
                true
            );
            $this->app->enqueueMessage(__('The ticket exchange is complete.', 'crmevent'), 'success');
            $this->setRedirect($this->getTicketsUrl());
            return true;
        } catch (\Throwable $e) {
            if ($registrationId !== '' && $paymentDeclined) {
                try {
                    $client->cancelFailedRegistration($registrationId, $e->getMessage());
                } catch (\Throwable $cancelError) {
                    $this->app->enqueueMessage('The pending replacement seat could not be released: ' . $cancelError->getMessage(), 'error');
                }
            }

            if ($paymentCompleted || $finalizationStarted) {
                $this->app->enqueueMessage(
                    'The exchange could not be finalized. Your replacement ticket remains in SuiteCRM for review; contact the event organizer. No refund was issued. Details: ' . $e->getMessage(),
                    'error'
                );
            } else {
                $this->app->enqueueMessage('Unable to exchange this ticket: ' . $e->getMessage(), 'error');
            }
            $this->setRedirect(
                $email !== '' && isset($pending['registration_id'])
                    ? $this->getTicketsUrl()
                    : $this->getExchangeUrl(
                        $this->app->input->getString('registration_id', ''),
                        $this->app->input->getString('source_seat_id', '')
                    )
            );
            return false;
        }
    }

    public function paypalExchangeReturn(): bool
    {
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $this->app->input->getString('registration_id', ''));
        $client = new SuiteCrmClient();
        $paymentCompleted = false;
        $paymentDeclined = false;
        $pendingStatus = '';

        if (!PaymentCallback::consume(
            $this->app->input->getString('callback_token', ''),
            'exchange',
            $registrationId
        )) {
            $this->app->enqueueMessage('This payment callback is invalid or has expired.', 'error');
            $this->setRedirect($this->getTicketsUrl());
            return false;
        }

        try {
            $email = $this->getUserEmail();
            $pending = $client->getPendingExchange($registrationId, $email);
            $pendingStatus = (string) ($pending['status'] ?? '');
            if (($pending['status'] ?? '') === 'Pending') {
                $params = ComponentHelper::getParams('com_crmevent');
                $paymentService = new PaymentGatewayService();
                $payResult = $paymentService->completePurchase($params, array(
                    'amount' => (float) $pending['charge_amount'],
                    'currency' => (string) $params->get('currency', 'USD'),
                    'reference_id' => $registrationId,
                    'return_url' => Uri::getInstance()->toString(),
                    'cancel_url' => Uri::getInstance()->toString(),
                ));
                if (!$payResult->isSuccessful) {
                    $paymentDeclined = true;
                    throw new \RuntimeException($payResult->message ?: 'The exchange payment could not be completed.');
                }
                $paymentCompleted = true;
                $transactionRef = (string) ($payResult->transactionReference ?? '');
            } else {
                $transactionRef = '';
            }

            $client->finalizeTicketExchange($registrationId, $email, $transactionRef, $paymentCompleted);
            $this->app->enqueueMessage('The ticket exchange is complete.', 'success');
            $this->setRedirect($this->getTicketsUrl());
            return true;
        } catch (\Throwable $e) {
            if ($paymentDeclined && $pendingStatus === 'Pending') {
                try {
                    $client->cancelFailedRegistration($registrationId, $e->getMessage());
                } catch (\Throwable $cancelError) {
                    $this->app->enqueueMessage('The pending replacement seat could not be released: ' . $cancelError->getMessage(), 'error');
                }
                $this->app->enqueueMessage('The exchange payment failed: ' . $e->getMessage(), 'error');
            } elseif ($paymentCompleted) {
                $this->app->enqueueMessage(
                    'Payment succeeded, but the ticket transfer could not be completed. Contact the event organizer; no refund was issued. Details: ' . $e->getMessage(),
                    'error'
                );
            } else {
                $this->app->enqueueMessage('Unable to complete the ticket exchange: ' . $e->getMessage(), 'error');
            }
            $this->setRedirect($this->getTicketsUrl());
            return false;
        }
    }

    public function paypalExchangeCancel(): bool
    {
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $this->app->input->getString('registration_id', ''));
        if (!PaymentCallback::consume(
            $this->app->input->getString('callback_token', ''),
            'exchange',
            $registrationId
        )) {
            $this->app->enqueueMessage('This payment callback is invalid or has expired.', 'error');
            $this->setRedirect($this->getTicketsUrl());
            return false;
        }
        try {
            $email = $this->getUserEmail();
            $pending = (new SuiteCrmClient())->getPendingExchange($registrationId, $email);
            if (($pending['status'] ?? '') === 'Pending') {
                (new SuiteCrmClient())->cancelFailedRegistration($registrationId, 'Customer cancelled exchange payment at PayPal.');
            }
            $this->app->enqueueMessage('The exchange payment was cancelled. Your original ticket remains valid.', 'warning');
        } catch (\Throwable $e) {
            $this->app->enqueueMessage('Unable to cancel this exchange: ' . $e->getMessage(), 'error');
        }

        $this->setRedirect($this->getTicketsUrl());
        return false;
    }
}
