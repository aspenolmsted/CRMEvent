<?php

class CRMEventStaffTimeslots
{
    public static function saveTimezone(string $name): void
    {
        if (!in_array($name, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
            throw new RuntimeException('Choose a valid timeslot timezone.');
        }
        $admin = BeanFactory::getBean('Administration');
        if (!$admin) {
            throw new RuntimeException('Unable to save the timeslot timezone.');
        }
        $admin->saveSetting('crmevent', 'timeslot_timezone', $name);
        if ($admin->retrieveSettings('crmevent', true) === null
            || ($admin->settings['crmevent_timeslot_timezone'] ?? null) !== $name) {
            throw new RuntimeException('Unable to save the timeslot timezone.');
        }
    }

    public static function configuredEvents(): array
    {
        $admin = BeanFactory::getBean('Administration');
        if (!$admin || $admin->retrieveSettings('crmevent') === null) {
            throw new RuntimeException('Unable to load timeslot screen settings.');
        }
        $json = html_entity_decode((string) ($admin->settings['crmevent_staff_timeslot_events'] ?? '[]'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $ids = json_decode($json, true);
        if (!is_array($ids)) {
            throw new RuntimeException('Invalid timeslot screen settings.');
        }
        foreach ($ids as $id) {
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9-]+$/', $id)) {
                throw new RuntimeException('Invalid timeslot screen settings.');
            }
        }
        return array_values(array_unique($ids));
    }

    public static function saveEvents(array $ids): void
    {
        foreach ($ids as $id) {
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9-]+$/', $id)) {
                throw new RuntimeException('Invalid event selection.');
            }
        }
        $ids = array_values(array_unique($ids));
        $json = json_encode($ids);
        $admin = BeanFactory::getBean('Administration');
        if (!$admin) {
            throw new RuntimeException('Unable to save timeslot screen settings.');
        }
        $admin->saveSetting('crmevent', 'staff_timeslot_events', $json);
        if (self::configuredEvents() !== $ids) {
            throw new RuntimeException('Unable to save timeslot screen settings.');
        }
    }

    public static function selection(array $slots, string $selected, string $previous = ''): string
    {
        if ($selected === '') {
            throw new RuntimeException('Choose a timeslot.');
        }
        foreach ($slots as $slot) {
            if (($slot['start'] ?? '') === $selected
                && ((int) ($slot['remaining'] ?? 0) > 0 || $selected === $previous)) {
                return $selected;
            }
        }
        if ($previous !== '' && $selected === $previous) {
            return $selected;
        }
        throw new RuntimeException('The selected timeslot is no longer available.');
    }
}
