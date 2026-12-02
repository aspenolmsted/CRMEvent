<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class BaseController
{
    protected Application $app;
    private string $redirect = '';

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    protected function setRedirect(string $url): void
    {
        $this->redirect = $url;
    }

    public function getRedirect(): string
    {
        return $this->redirect;
    }
}
