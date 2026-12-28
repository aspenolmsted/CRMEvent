<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Renewal;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Site\Helper\EmbeddedRenewalPayment;
use Alliance\CrmEvent\Site\Helper\StripeRenewalIntentGateway;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class HtmlView extends BaseHtmlView
{
    public string $subscriptionId = '';
    public string $publishableKey = '';
    public ?array $quote = null;
    public string $error = '';
    public bool $isLoggedIn = false;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $identity = $app->getIdentity();
        $this->isLoggedIn = !$identity->guest;
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Referrer-Policy: no-referrer');
        $this->subscriptionId = $app->input->getString('subscription_id', '');
        $params = ComponentHelper::getParams('com_crmevent');

        try {
            if (!$this->isLoggedIn || !filter_var((string) $identity->email, FILTER_VALIDATE_EMAIL)
                || !(int) $params->get('enable_renewals', 0)
                || $params->get('payment_gateway', 'none') !== 'stripe') {
                throw new \RuntimeException('Renewal is unavailable.');
            }
            $this->publishableKey = StripeRenewalIntentGateway::publishableKey($params);
            $payment = new EmbeddedRenewalPayment(
                new SuiteCrmClient($params),
                new StripeRenewalIntentGateway($params),
                (string) $params->get('currency', 'USD')
            );
            $this->quote = $payment->displayQuote((string) $identity->email, $this->subscriptionId);
        } catch (\Throwable $e) {
            $this->error = __('The renewal could not be verified. Contact the event organizer; do not retry.', 'crmevent');
        }

        parent::display($tpl);
    }
}
