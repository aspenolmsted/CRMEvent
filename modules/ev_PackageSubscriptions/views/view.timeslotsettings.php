<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventStaffTimeslots.php';
require_once 'modules/ev_Registrations/CRMEventTimeslots.php';

class ev_PackageSubscriptionsViewTimeslotsettings extends SugarView
{
    private $error = '';
    private $saved = false;

    public function preDisplay()
    {
        global $current_user;
        if (!is_admin($current_user)) {
            sugar_die('Administrator access required.');
        }
        parent::preDisplay();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        try {
            $token = $_POST['timeslot_settings_token'] ?? '';
            if (!is_string($token) || empty($_SESSION['crmevent_timeslot_settings_token'])
                || !hash_equals($_SESSION['crmevent_timeslot_settings_token'], $token)) {
                throw new RuntimeException('The form has expired. Reload and try again.');
            }
            $available = $this->events();
            $positions = $_POST['position'] ?? array();
            if (!is_array($positions)) {
                throw new RuntimeException('Invalid event selection.');
            }
            $selected = array();
            foreach ($positions as $id => $position) {
                if ($position === '') {
                    continue;
                }
                if (!isset($available[$id]) || !is_string($position) || !ctype_digit($position)) {
                    throw new RuntimeException('Enter a nonnegative order for each selected event.');
                }
                $selected[$id] = (int) $position;
            }
            asort($selected, SORT_NUMERIC);
            $timezone = $_POST['timeslot_timezone'] ?? null;
            if (!is_string($timezone) || !in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
                throw new RuntimeException('Choose a valid timeslot timezone.');
            }
            if ($timezone !== CRMEventTimeslots::timezone()->getName()
                && ($_POST['confirm_timezone_change'] ?? '') !== '1') {
                throw new RuntimeException('Confirm that you have reviewed existing registrations before changing the timeslot timezone.');
            }
            CRMEventStaffTimeslots::saveTimezone($timezone);
            CRMEventStaffTimeslots::saveEvents(array_keys($selected));
            unset($_SESSION['crmevent_timeslot_settings_token']);
            $this->saved = true;
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    private function events(): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT e.id FROM fp_events e
            WHERE e.deleted = 0
              AND NOT EXISTS (SELECT 1 FROM ev_event_seats s WHERE s.event_id = e.id AND s.deleted = 0)
            ORDER BY e.name");
        if (!$result) {
            throw new RuntimeException('Unable to load events.');
        }
        $events = array();
        while ($row = $db->fetchByAssoc($result)) {
            $event = BeanFactory::getBean('FP_events', (string) $row['id']);
            if ($event && !empty($event->id) && $event->ACLAccess('view') && CRMEventTimeslots::isEnabled($event)) {
                $events[(string) $event->id] = (string) $event->name;
            }
        }
        return $events;
    }

    public function display()
    {
        try {
            $events = $this->events();
            $chosen = array_flip(CRMEventStaffTimeslots::configuredEvents());
            $timezone = CRMEventTimeslots::timezone()->getName();
        } catch (Throwable $e) {
            echo '<div role="alert">' . $this->h($e->getMessage()) . '</div>';
            return;
        }
        if (empty($_SESSION['crmevent_timeslot_settings_token'])) {
            $_SESSION['crmevent_timeslot_settings_token'] = bin2hex(random_bytes(32));
        }
        echo '<div style="padding:15px;max-width:800px"><h2>Timeslot Events</h2>';
        if ($this->error !== '') {
            echo '<div role="alert">' . $this->h($this->error) . '</div>';
        }
        if ($this->saved) {
            echo '<div role="status">Settings saved.</div>';
        }
        echo '<form method="post" action="index.php?module=ev_PackageSubscriptions&amp;action=TimeslotSettings">';
        echo '<input type="hidden" name="timeslot_settings_token" value="' . $this->h($_SESSION['crmevent_timeslot_settings_token']) . '">';
        echo '<p><label>Timeslot timezone <select name="timeslot_timezone">';
        foreach (timezone_identifiers_list(DateTimeZone::ALL_WITH_BC) as $name) {
            echo '<option value="' . $this->h($name) . '"' . ($name === $timezone ? ' selected' : '') . '>' . $this->h($name) . '</option>';
        }
        echo '</select></label></p><p>Changing the timezone changes slot times for all users. Existing registrations keep their original times and may not count against the new slots.</p>';
        echo '<p><label><input type="checkbox" name="confirm_timezone_change" value="1"> I have reviewed existing registrations and understand the timezone change.</label></p>';
        echo '<p>Enter an order number to show an event; leave it blank to hide it. Lower numbers appear first.</p>';
        foreach ($events as $id => $name) {
            echo '<p><label>' . $this->h($name) . ' <input type="number" min="0" name="position[' . $this->h($id)
                . ']" value="' . (isset($chosen[$id]) ? (string) ($chosen[$id] + 1) : '') . '"></label></p>';
        }
        echo '<button class="button primary" type="submit">Save</button></form></div>';
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
