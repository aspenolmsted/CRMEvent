<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\View\Package;

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    public ?array $package = null;
    public bool $isSubscriberView = false;
    public bool $needsLogin = false;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $packageId = $app->input->getString('package_id', '');
        $subscriptionId = $app->input->getString('subscription_id', '');

        if ($subscriptionId !== '') {
            $user = $app->getIdentity();
            if ($user->guest || !filter_var((string) $user->email, FILTER_VALIDATE_EMAIL)) {
                $this->needsLogin = true;
            } else {
                try {
                    $this->package = (new SuiteCrmClient())->getOwnedPackageSubscription(
                        $subscriptionId,
                        (string) $user->email
                    );
                    $this->isSubscriberView = true;
                } catch (\Throwable $e) {
                    $app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        } elseif ($packageId !== '') {
            try {
                $this->package = (new SuiteCrmClient())->getPublicPackage($packageId);
            } catch (\Throwable $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        parent::display($tpl);
    }
}
