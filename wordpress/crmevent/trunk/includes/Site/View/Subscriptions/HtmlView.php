<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Subscriptions;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class HtmlView extends BaseHtmlView
{
    public bool $isLoggedIn = false;
    public string $accountEmail = '';
    public string $loadError = '';
    public string $loadErrorDetail = '';
    public array $subscriptions = array();
    public bool $renewalsEnabled = false;
    public bool $renewalFieldsAvailable = false;
    public string $renewalFieldsError = '';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $identity = $app->getIdentity();
        $this->isLoggedIn = !$identity->guest;
        $params = ComponentHelper::getParams('com_crmevent');
        $this->renewalsEnabled = (bool) ((int) $params->get('enable_renewals', 0))
            && $params->get('payment_gateway', 'none') === 'stripe';
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');

        if ($this->isLoggedIn) {
            $this->accountEmail = trim((string) $identity->email);
            if (!filter_var($this->accountEmail, FILTER_VALIDATE_EMAIL)) {
                $this->loadError = __('Your account does not have a valid email address.', 'crmevent');
            } else {
                try {
                    $lookup = (new SuiteCrmClient())->getMySubscriptionLookup($this->accountEmail, $this->renewalsEnabled);
                    $this->subscriptions = $lookup['subscriptions'];
                    $this->renewalFieldsAvailable = $lookup['renewal_fields_available'];
                    $this->renewalFieldsError = $lookup['renewal_fields_error'];
                } catch (\Throwable $e) {
                    $this->loadError = __('Unable to load your subscriptions.', 'crmevent');
                    if (current_user_can('manage_options')) {
                        $this->loadErrorDetail = $e->getMessage();
                    }
                    error_log('CRMEvent subscriptions lookup failed: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
                }
            }
        }

        parent::display($tpl);
    }
}
