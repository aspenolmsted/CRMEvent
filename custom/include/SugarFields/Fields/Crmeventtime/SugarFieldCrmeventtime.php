<?php

require_once 'include/SugarFields/Fields/Time/SugarFieldTime.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventTime.php';

class SugarFieldCrmeventtime extends SugarFieldTime
{
    public function save(&$bean, $params, $field, $properties, $prefix = '')
    {
        $massUpdate = isset($params['massupdate'])
            && ($params['massupdate'] === true || $params['massupdate'] === 'true');
        if (!$massUpdate) {
            parent::save($bean, $params, $field, $properties, $prefix);
            return;
        }

        $bean->crmevent_mass_update = true;
        $key = $prefix . $field;
        if (!isset($params[$key]) || $params[$key] === '') {
            return;
        }
        $parsed = is_string($params[$key])
            ? CRMEventTime::parse($params[$key], $field === 'timeslot_end_c')
            : null;
        if ($parsed === null) {
            throw new InvalidArgumentException('Invalid timeslot time. Enter a time in HH:MM format.');
        }
        $seconds = $parsed['seconds'] % 86400;
        $bean->$field = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
