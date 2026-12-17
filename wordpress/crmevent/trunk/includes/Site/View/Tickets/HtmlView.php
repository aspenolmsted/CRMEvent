<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Tickets;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class HtmlView extends BaseHtmlView
{
    public bool $isLoggedIn = false;
    public string $accountEmail = '';
    public int $matchingContactCount = 0;
    public array $registrations = array();

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();
        $this->isLoggedIn = !$user->guest;
        $this->accountEmail = trim((string) $user->email);

        if ($this->isLoggedIn) {
            if (!filter_var($this->accountEmail, FILTER_VALIDATE_EMAIL)) {
                $app->enqueueMessage('Your account does not have a valid email address.', 'error');
            } else {
                try {
                    $lookup = (new SuiteCrmClient())->getMyRegistrationLookup($this->accountEmail);
                    $this->matchingContactCount = (int) ($lookup['contact_count'] ?? 0);
                    $this->registrations = $lookup['registrations'] ?? array();
                } catch (\Throwable $e) {
                    $app->enqueueMessage('Unable to load your tickets: ' . $e->getMessage(), 'error');
                }
            }
        }

        parent::display($tpl);
    }
}
