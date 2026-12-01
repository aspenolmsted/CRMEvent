<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Controller;

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient;
use Alliance\Library\CrmPayments\PaymentGatewayService;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;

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
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_INVALID_SECURITY_REGISTRATION'), 'error');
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

        $redirectUrl = $this->getSeatmapRedirectUrl($eventId);

        if ($eventId === '' || empty($seatIds)) {
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_SELECT_SEAT'), 'warning');
            $this->setRedirect($redirectUrl);
            return false;
        }

        if ($firstName === '' || $lastName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_VALID_PROFILE'), 'warning');
            $this->setRedirect($redirectUrl);
            return false;
        }

        $client         = new SuiteCrmClient();
        $registrationId = '';

        try {
            $pending = $client->createPendingRegistration(array(
                'event_id'                        => $eventId,
                'ticket_type_ids_by_seat_type'    => $ticketTypeIdsBySeatType,
                'seat_ids'                        => $seatIds,
                'first_name'                      => $firstName,
                'last_name'                       => $lastName,
                'email'                           => $email,
                'phone'                           => $phone,
                'badge_name'                      => $badgeName,
            ));

            $registrationId = (string) $pending['registration_id'];
            $totalAmount    = (float) $pending['total_amount'];
            $requiresCharge = !empty($pending['requires_charge']);
            $txRef          = '';

            if ($requiresCharge && $totalAmount > 0) {
                $params = ComponentHelper::getParams('com_crmevent');

                $returnUrl = Uri::base() . 'index.php?option=com_crmevent&task=registration.paypalReturn'
                    . '&registration_id=' . urlencode($registrationId)
                    . '&event_id=' . urlencode($eventId)
                    . '&amount=' . urlencode(number_format($totalAmount, 2, '.', ''));
                $cancelUrl = Uri::base() . 'index.php?option=com_crmevent&task=registration.paypalCancel'
                    . '&registration_id=' . urlencode($registrationId)
                    . '&event_id=' . urlencode($eventId);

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
                    throw new \RuntimeException($payResult->message ?: Text::_('COM_CRMEVENT_PAYMENT_DECLINED'));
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

            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_REGISTRATION_FAILED') . ' ' . $e->getMessage(), 'error');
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

        if ($registrationId === '') {
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_MISSING_PAYPAL_REFERENCE'), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }

        $client = new SuiteCrmClient();

        try {
            $params     = ComponentHelper::getParams('com_crmevent');
            $amount     = (float) $input->getFloat('amount', $input->getFloat('amt', 0.0));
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

            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_PAYPAL_FAILED') . ' ' . $e->getMessage(), 'error');
            $this->setRedirect($redirectUrl);
            return false;
        }
    }

    public function paypalCancel(): bool
    {
        $input          = $this->app->input;
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('registration_id', ''));
        $eventId        = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('event_id', ''));

        if ($registrationId !== '') {
            try {
                (new SuiteCrmClient())->cancelFailedRegistration($registrationId, 'Cancelled at PayPal checkout.');
            } catch (\Throwable $ignore) {
            }
        }

        $this->app->enqueueMessage(Text::_('COM_CRMEVENT_PAYPAL_CANCELLED'), 'warning');
        $this->setRedirect($this->getSeatmapRedirectUrl($eventId));
        return false;
    }
}