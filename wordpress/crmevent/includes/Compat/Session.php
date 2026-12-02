<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Session
{
    public const FIELD = '_crmevent_token';
    public const ACTION = 'crmevent_form';

    public static function checkToken(): bool
    {
        $token = isset($_REQUEST[self::FIELD]) ? sanitize_text_field(wp_unslash($_REQUEST[self::FIELD])) : '';

        return $token !== '' && wp_verify_nonce($token, self::ACTION) !== false;
    }
}
