<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Subscriptions;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class HtmlView extends BaseHtmlView
{
    public bool $isLoggedIn = false;
    public string $accountEmail = '';
    public string $loadError = '';
    public array $subscriptions = array();

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $identity = $app->getIdentity();
        $this->isLoggedIn = !$identity->guest;
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');

        if ($this->isLoggedIn) {
            $this->accountEmail = trim((string) $identity->email);
            if (!filter_var($this->accountEmail, FILTER_VALIDATE_EMAIL)) {
                $this->loadError = 'COM_CRMEVENT_SUBSCRIPTIONS_INVALID_EMAIL';
            } else {
                try {
                    $lookup = (new SuiteCrmClient())->getMySubscriptionLookup($this->accountEmail);
                    $this->subscriptions = $lookup['subscriptions'];
                } catch (\Throwable $e) {
                    $this->loadError = 'COM_CRMEVENT_SUBSCRIPTIONS_LOAD_FAILED';
                }
            }
        }

        parent::display($tpl);
    }
}
