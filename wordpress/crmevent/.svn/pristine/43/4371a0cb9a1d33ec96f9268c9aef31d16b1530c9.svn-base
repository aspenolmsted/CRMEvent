<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class BaseHtmlView
{
    private string $output = '';

    public function display($tpl = null): void
    {
        $name = strtolower(basename(str_replace('\\', '/', dirname(str_replace('\\', '/', static::class)))));
        $template = CRMEVENT_PATH . 'tmpl/' . $name . '/default.php';

        ob_start();
        if (is_readable($template)) {
            include $template;
        }
        $this->output = (string) ob_get_clean();
    }

    public function getOutput(): string
    {
        return $this->output;
    }
}
