<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\View\Packages;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseHtmlView;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class HtmlView extends BaseHtmlView
{
    public array $packages = array();

    public function display($tpl = null): void
    {
        try {
            $this->packages = (new SuiteCrmClient())->getPublicPackages();
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');
        }

        parent::display($tpl);
    }
}
