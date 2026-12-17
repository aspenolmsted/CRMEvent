<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

/**
 * Looks up COM_CRMEVENT_* strings from the bundled language array; unknown keys are returned unchanged.
 */
class Text
{
    private static ?array $strings = null;

    private static function load(): array
    {
        if (self::$strings === null) {
            $file = CRMEVENT_PATH . 'languages/en-GB.php';
            $strings = is_readable($file) ? require $file : array();
            self::$strings = is_array($strings) ? $strings : array();
        }

        return self::$strings;
    }

    public static function _(string $key): string
    {
        $strings = self::load();
        $upper = strtoupper($key);

        return $strings[$upper] ?? $key;
    }

    public static function sprintf(string $key, ...$args): string
    {
        return vsprintf(self::_($key), $args);
    }
}
