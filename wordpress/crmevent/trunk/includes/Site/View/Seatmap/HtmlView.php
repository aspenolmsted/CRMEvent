<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Seatmap;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class HtmlView extends BaseHtmlView
{
    public ?array $mapData = null;
    public ?array $confirmation = null;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $eventId = $app->input->getString('event_id', '');
        $this->confirmation = $app->getUserState('com_crmevent.confirmation');
        $app->setUserState('com_crmevent.confirmation', null);

        if (!empty($eventId)) {
            try {
                $client = new SuiteCrmClient();
                $this->mapData = $client->getEventSeatMapData($eventId);
            } catch (\Throwable $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        parent::display($tpl);
    }
}
