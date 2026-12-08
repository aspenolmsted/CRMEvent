<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_Programs/EventSeries.php';

class ev_ProgramsViewCreateEventSeries extends SugarView
{
    private $program;
    private $error = '';
    private $result = '';
    private $finished = false;

    public function preDisplay()
    {
        global $mod_strings, $timedate, $current_user;

        if (!ACLController::checkAccess('ev_Programs', 'view', true)
            || !ACLController::checkAccess('FP_events', 'edit', true)) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        $id = $_REQUEST['record'] ?? '';
        if ($id === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $id = $_REQUEST['return_id'] ?? '';
        }
        $id = is_string($id) ? $id : '';
        $this->program = BeanFactory::getBean('ev_Programs', $id);
        if (!$this->program || empty($this->program->id) || !empty($this->program->deleted)) {
            sugar_die($mod_strings['LBL_SERIES_NOT_FOUND']);
        }
        if (!$this->program->ACLAccess('view')) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        parent::preDisplay();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $token = $_POST['series_token'] ?? '';
        if (!is_string($token) || empty($_SESSION['ev_event_series_token'])
            || !hash_equals($_SESSION['ev_event_series_token'], $token)) {
            $this->error = $mod_strings['LBL_SERIES_INVALID_TOKEN'];
            $this->finished = true;
            return;
        }
        unset($_SESSION['ev_event_series_token']);

        try {
            $inputs = [];
            foreach (['start_date', 'end_date', 'start_time', 'end_time'] as $field) {
                $inputs[$field] = is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
            }
            $timezone = $timedate->tzUser(new DateTime('now', new DateTimeZone('UTC')))->getTimezone();
            $events = EventSeries::build($inputs['start_date'], $inputs['end_date'], $inputs['start_time'], $inputs['end_time'], $timezone);
            if (mb_strlen($this->program->name . ' ' . $inputs['start_date'], 'UTF-8') > 255) {
                throw new InvalidArgumentException('LBL_SERIES_NAME_TOO_LONG');
            }
        } catch (InvalidArgumentException $e) {
            $this->error = $mod_strings[$e->getMessage()];
            return;
        }

        $created = 0;
        try {
            foreach ($events as $item) {
                $event = BeanFactory::newBean('FP_events');
                $event->name = $this->program->name . ' ' . $item['date'];
                $event->program_id_c = $this->program->id;
                $event->assigned_user_id = $current_user->id;
                $minutes = (int) (($item['end']->getTimestamp() - $item['start']->getTimestamp()) / 60);
                $event->duration_hours = intdiv($minutes, 60);
                $event->duration_minutes = $minutes % 60;
                $event->date_start = $timedate->asDb($item['start']);
                $event->date_end = $timedate->asDb($item['end']);
                if (!$event->save()) {
                    throw new RuntimeException('Event save returned no ID');
                }
                $created++;
            }
            $this->result = sprintf($mod_strings['LBL_SERIES_CREATED'], $created);
        } catch (Throwable $e) {
            $GLOBALS['log']->error('Event series creation failed: ' . $e->getMessage());
            $this->error = sprintf($mod_strings['LBL_SERIES_SAVE_FAILED'], $created);
        }
        $this->finished = true;
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public function display()
    {
        global $mod_strings;

        $url = 'index.php?module=ev_Programs&action=DetailView&record=' . rawurlencode($this->program->id);
        echo '<h2>' . $this->h($mod_strings['LBL_CREATE_EVENT_SERIES']) . ': ' . $this->h($this->program->name) . '</h2>';
        if ($this->error !== '') {
            echo '<p class="error" role="alert">' . $this->h($this->error) . '</p>';
        }
        if ($this->result !== '') {
            echo '<p role="status">' . $this->h($this->result) . '</p>';
        }
        if (!$this->finished) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['ev_event_series_token'] = $token;
            echo '<p>' . $this->h($mod_strings['LBL_SERIES_HELP']) . '</p>';
            echo '<form method="post" action="index.php">';
            foreach (['module' => 'ev_Programs', 'action' => 'CreateEventSeries', 'record' => $this->program->id, 'series_token' => $token] as $name => $value) {
                echo '<input type="hidden" name="' . $this->h($name) . '" value="' . $this->h($value) . '">';
            }
            foreach (['start_date' => ['date', 'LBL_SERIES_START_DATE'], 'end_date' => ['date', 'LBL_SERIES_END_DATE'], 'start_time' => ['time', 'LBL_SERIES_START_TIME'], 'end_time' => ['time', 'LBL_SERIES_END_TIME']] as $name => $field) {
                $value = is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
                echo '<p><label for="' . $name . '">' . $this->h($mod_strings[$field[1]]) . '</label> ';
                echo '<input required type="' . $field[0] . '" id="' . $name . '" name="' . $name . '" value="' . $this->h($value) . '"></p>';
            }
            echo '<button type="submit" class="button primary">' . $this->h($mod_strings['LBL_SERIES_CREATE']) . '</button> ';
            echo '</form>';
        }
        echo '<p><a href="' . $this->h($url) . '">' . $this->h($mod_strings['LBL_SERIES_RETURN']) . '</a></p>';
    }
}
