<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Factory
{
    private static ?Application $app = null;

    public static function getApplication(): Application
    {
        if (self::$app === null) {
            self::$app = new Application();
        }

        return self::$app;
    }
}
