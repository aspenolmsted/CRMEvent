<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\View\Exchange;

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    public bool $isLoggedIn = false;
    public array $sourceTicket = array();
    public array $events = array();
    public array $mapData = array();
    public string $targetEventId = '';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();
        $this->isLoggedIn = !$user->guest;

        if ($this->isLoggedIn && filter_var((string) $user->email, FILTER_VALIDATE_EMAIL)) {
            try {
                $client = new SuiteCrmClient();
                $registrationId = $app->input->getString('registration_id', '');
                $seatId = $app->input->getString('seat_id', '');
                $this->sourceTicket = $client->getExchangeSourceTicket($registrationId, $seatId, (string) $user->email);
                $this->events = array_values(array_filter(
                    $client->getPublicEvents(),
                    static function (array $event): bool {
                        $start = strtotime((string) ($event['date_start'] ?? ''));
                        return !empty($event['timeslot_enabled_c']) || ($start !== false && $start > time());
                    }
                ));

                $this->targetEventId = preg_replace(
                    '/[^a-zA-Z0-9\-]/',
                    '',
                    $app->input->getString('target_event_id', '')
                );
                if ($this->targetEventId !== '') {
                    $isEligibleEvent = false;
                    foreach ($this->events as $event) {
                        if ((string) ($event['id'] ?? '') === $this->targetEventId) {
                            $isEligibleEvent = true;
                            break;
                        }
                    }
                    if (!$isEligibleEvent) {
                        throw new \RuntimeException('Choose an upcoming public event for the exchange.');
                    }
                    $this->mapData = $client->filterMapTicketTypes(
                        $client->getEventSeatMap($this->targetEventId),
                        (array) ($this->sourceTicket['ticket_channels'] ?? array('single', 'package'))
                    );
                }
            } catch (\Throwable $e) {
                $app->enqueueMessage('Unable to prepare this exchange: ' . $e->getMessage(), 'error');
                $this->sourceTicket = array();
                $this->mapData = array();
            }
        } elseif ($this->isLoggedIn) {
            $app->enqueueMessage('Your Joomla account does not have a valid email address.', 'error');
        }

        parent::display($tpl);
    }
}
