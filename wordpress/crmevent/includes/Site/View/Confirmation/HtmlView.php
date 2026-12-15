<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Confirmation;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\Factory;

class HtmlView extends BaseHtmlView
{
    public string $registrationId = '';
    public string $eventId = '';
    public string $txRef = '';
    public ?array $packageConfirmation = null;
    public ?array $singleConfirmation = null;

    public function display($tpl = null): void
    {
        $input = Factory::getApplication()->input;
        $this->registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('registration_id', ''));
        $this->eventId        = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('event_id', ''));
        $this->txRef          = $input->getString('tx_ref', '');
        $state = Factory::getApplication()->getUserState('com_crmevent.single_confirmation');
        if (is_array($state) && (string) ($state['registration_id'] ?? '') === $this->registrationId) {
            $this->singleConfirmation = $state;
            Factory::getApplication()->setUserState('com_crmevent.single_confirmation', null);
        }
        $subscriptionId = preg_replace('/[^a-zA-Z0-9\-]/', '', $input->getString('subscription_id', ''));
        if ($subscriptionId !== '') {
            $state = Factory::getApplication()->getUserState('com_crmevent.package_confirmation');
            if (is_array($state) && (string) ($state['subscription_id'] ?? '') === $subscriptionId) {
                $this->packageConfirmation = $state;
            } else {
                $this->packageConfirmation = array('subscription_id' => $subscriptionId);
            }
            Factory::getApplication()->setUserState('com_crmevent.package_confirmation', null);
        }

        parent::display($tpl);
    }
}