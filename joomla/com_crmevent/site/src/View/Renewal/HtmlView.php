<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\View\Renewal;

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment;
use Alliance\Component\Crmevent\Site\Helper\StripeRenewalIntentGateway;
use Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    public string $subscriptionId = '';
    public string $publishableKey = '';
    public ?array $quote = null;
    public string $error = '';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate', true);
        $app->setHeader('Referrer-Policy', 'no-referrer', true);
        $identity = $app->getIdentity();
        $params = ComponentHelper::getParams('com_crmevent');
        $this->subscriptionId = $app->input->getString('subscription_id', '');
        try {
            if ($identity->guest || !filter_var((string) $identity->email, FILTER_VALIDATE_EMAIL)
                || !(int) $params->get('enable_renewals', 0)) {
                throw new \RuntimeException('Renewal is unavailable.');
            }
            $this->publishableKey = StripeRenewalIntentGateway::publishableKey($params);
            $payment = new EmbeddedRenewalPayment(new SuiteCrmClient($params), new StripeRenewalIntentGateway($params), (string) $params->get('currency', 'USD'));
            $this->quote = $payment->displayQuote((string) $identity->email, $this->subscriptionId);
        } catch (\Throwable $e) {
            $this->error = 'COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT';
        }
        parent::display($tpl);
    }
}
