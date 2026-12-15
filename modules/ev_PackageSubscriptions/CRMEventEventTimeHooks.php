<?php

require_once 'modules/ev_PackageSubscriptions/CRMEventTime.php';

class CRMEventEventTimeHooks
{
    public function afterRetrieve($bean): void
    {
        global $timedate, $disable_date_format;
        if (!empty($disable_date_format)) {
            return;
        }
        foreach (array('start', 'end') as $boundary) {
            $field = 'timeslot_' . $boundary . '_c';
            $raw = (string) ($bean->fetched_row[$field] ?? '');
            $parsed = CRMEventTime::parse($raw, $boundary === 'end');
            if ($parsed === null) {
                continue;
            }
            $seconds = $parsed['seconds'] % 86400;
            $value = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
            $bean->$field = $timedate->to_display_time($value, true, false);
        }
    }

    public function beforeSave($bean): void
    {
        foreach (array('start', 'end') as $boundary) {
            $field = 'timeslot_' . $boundary . '_c';
            $raw = (string) ($bean->fetched_row[$field] ?? '');
            $original = CRMEventTime::parse($raw, $boundary === 'end');
            $current = CRMEventTime::parse((string) ($bean->$field ?? ''), $boundary === 'end');
            if ($original !== null && isset($_POST[$field]) && empty($_POST[$field . '_crmevent_ready'])
                && ($original['seconds'] % 900 !== 0)
                && ($current === null || $current['seconds'] !== $original['seconds'])) {
                throw new RuntimeException('Unable to safely save the existing timeslot ' . $boundary
                    . ' time. Reload the page and ensure the CRMEvent time control is available.');
            }
            if ($original !== null && $current !== null
                && intdiv($original['seconds'], 60) === intdiv($current['seconds'], 60)) {
                $bean->$field = $raw;
            }
        }
    }
}
