<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\View\Subscriptions;

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    public bool $isLoggedIn = false;
    public string $accountEmail = '';
    public string $loadError = '';
    public array $subscriptions = array();
    public bool $renewalsEnabled = false;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate', true);
        $user = $app->getIdentity();
        $this->isLoggedIn = !$user->guest;
        $params = ComponentHelper::getParams('com_crmevent');
        $this->renewalsEnabled = (bool) ((int) $params->get('enable_renewals', 0))
            && $params->get('payment_gateway', 'none') === 'stripe';
        if ($this->isLoggedIn) {
            $this->accountEmail = trim((string) $user->email);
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
