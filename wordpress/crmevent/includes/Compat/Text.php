<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

/**
 * Looks up COM_CRMEVENT_* strings from languages/en-GB.ini; unknown keys are returned unchanged.
 */
class Text
{
    private static ?array $strings = null;

    private static function load(): array
    {
        if (self::$strings === null) {
            $file = CRMEVENT_PATH . 'languages/en-GB.ini';
            $parsed = is_readable($file) ? parse_ini_file($file, false, INI_SCANNER_RAW) : false;
            self::$strings = array();
            if (is_array($parsed)) {
                foreach ($parsed as $key => $value) {
                    $value = trim((string) $value);
                    if (strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"') {
                        $value = substr($value, 1, -1);
                    }
                    self::$strings[strtoupper($key)] = str_replace('"_QQ_"', '"', $value);
                }
            }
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
