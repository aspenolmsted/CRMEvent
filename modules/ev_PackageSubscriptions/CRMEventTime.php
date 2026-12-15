<?php

class CRMEventTime
{
    public static function parse(string $value, bool $end = false): ?array
    {
        $value = trim($value);
        if ($end && in_array($value, array('24:00', '24:00:00'), true)) {
            return array('hour' => '12', 'minute' => '00', 'meridiem' => 'AM', 'seconds' => 86400);
        }
        if (!preg_match('/^(\d{1,2}):([0-5]\d)(?::([0-5]\d))?\s*([ap]m)?$/i', $value, $match)) {
            return null;
        }
        $hour = (int) $match[1];
        $meridiem = strtoupper($match[4] ?? '');
        if ($meridiem !== '') {
            if ($hour < 1 || $hour > 12) {
                return null;
            }
            $hour = $hour % 12 + ($meridiem === 'PM' ? 12 : 0);
        } elseif ($hour > 23) {
            return null;
        }
        $seconds = $hour * 3600 + (int) $match[2] * 60 + (int) ($match[3] ?? 0);
        if ($end && $seconds === 0) {
            $seconds = 86400;
        }
        return array(
            'hour' => sprintf('%02d', $hour % 12 ?: 12),
            'minute' => $match[2],
            'meridiem' => $hour >= 12 ? 'PM' : 'AM',
            'seconds' => $seconds,
        );
    }

    public static function fromParts(string $hour, string $minute, string $meridiem): ?string
    {
        if (!preg_match('/^(0[1-9]|1[0-2])$/', $hour)
            || !preg_match('/^[0-5]\d$/', $minute)
            || !in_array($meridiem, array('AM', 'PM'), true)) {
            return null;
        }
        return sprintf('%02d:%s', (int) $hour % 12 + ($meridiem === 'PM' ? 12 : 0), $minute);
    }
}
