<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class ComponentHelper
{
    public const OPTION = 'crmevent_settings';

    public static function getParams(string $component = 'com_crmevent'): Params
    {
        $options = get_option(self::OPTION, array());

        return new Params(is_array($options) ? $options : array());
    }
}
