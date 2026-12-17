<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class HTMLHelper
{
    public static function _(string $type, ...$args): string
    {
        if ($type === 'form.token') {
            return wp_nonce_field(Session::ACTION, Session::FIELD, false, false);
        }

        return '';
    }
}
