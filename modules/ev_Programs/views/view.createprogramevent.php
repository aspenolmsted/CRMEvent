<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';

class ev_ProgramsViewCreateProgramEvent extends SugarView
{
    private $program;

    public function preDisplay()
    {
        global $mod_strings;

        if (!ACLController::checkAccess('ev_Programs', 'view', true)
            || !ACLController::checkAccess('FP_events', 'edit', true)) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        $id = $_REQUEST['record'] ?? '';
        if ($id === '') {
            $id = $_REQUEST['return_id'] ?? '';
        }
        $this->program = BeanFactory::getBean('ev_Programs', is_string($id) ? $id : '');
        if (!$this->program || empty($this->program->id) || !empty($this->program->deleted)) {
            sugar_die($mod_strings['LBL_SERIES_NOT_FOUND']);
        }
        if (!$this->program->ACLAccess('view')) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        parent::preDisplay();
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public function display()
    {
        global $mod_strings, $timedate;

        $native = ($_GET['crmevent_native'] ?? '') === '1';
        $date = is_string($_GET['start_date'] ?? null) ? $_GET['start_date'] : '';
        $time = is_string($_GET['start_time'] ?? null) ? $_GET['start_time'] : '';
        $endTime = is_string($_GET['end_time'] ?? null) ? $_GET['end_time'] : '';
        $error = '';
        if ($date !== '' || $time !== '' || $endTime !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
                || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
                || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time)
                || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $endTime)) {
                $error = $mod_strings['LBL_PROGRAM_EVENT_INVALID'];
            } else {
                $timezone = $timedate->tzUser(new DateTime('now', new DateTimeZone('UTC')))->getTimezone();
                $start = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, $timezone);
                $end = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $endTime, $timezone);
                if (!$start || !$end || $start->format('Y-m-d H:i') !== $date . ' ' . $time
                    || $end->format('Y-m-d H:i') !== $date . ' ' . $endTime) {
                    $error = $mod_strings['LBL_SERIES_INVALID_LOCAL_TIME'];
                }
            }
            if ($error === '' && mb_strlen($this->program->name . ' ' . $date, 'UTF-8') > 255) {
                $error = $mod_strings['LBL_SERIES_NAME_TOO_LONG'];
            }
            if ($error === '') {
                $minutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
                $params = [
                    'module' => 'FP_events',
                    'action' => 'EditView',
                    'return_module' => 'ev_Programs',
                    'return_action' => 'DetailView',
                    'return_id' => $this->program->id,
                    'return_relationship' => 'ev_programs_fp_events',
                    'relate_to' => 'ev_programs_fp_events',
                    'relate_id' => $this->program->id,
                    'program_id_c' => $this->program->id,
                    'program_name_c' => $this->program->name,
                    'name' => $this->program->name . ' ' . $date,
                    'date_start' => $native ? $timedate->asDb($start) : $timedate->asUser($start),
                    'date_end' => $native ? $timedate->asDb($end) : $timedate->asUser($end),
                ];
                if ($minutes > 0) {
                    $params['duration_hours'] = intdiv($minutes, 60);
                    $params['duration_minutes'] = $minutes % 60;
                }
                $url = 'index.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
                echo '<script>window.location.replace(' . json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
                echo '<noscript><p>' . $this->h($mod_strings['LBL_PROGRAM_EVENT_JAVASCRIPT_REQUIRED']) . ' ';
                echo '<a href="' . $this->h($url) . '">' . $this->h($mod_strings['LBL_PROGRAM_EVENT_NEXT']) . '</a></p></noscript>';
                return;
            }
        }

        echo '<h2>' . $this->h($mod_strings['LBL_CREATE_PROGRAM_EVENT']) . ': ' . $this->h($this->program->name) . '</h2>';
        if ($error !== '') {
            echo '<p class="error" role="alert">' . $this->h($error) . '</p>';
        }
        echo '<p>' . $this->h($mod_strings['LBL_PROGRAM_EVENT_HELP']) . '</p>';
        echo '<p>' . $this->h($mod_strings['LBL_PROGRAM_EVENT_END_BEFORE_START']) . '</p>';
        echo '<form method="get" action="index.php">';
        foreach (['module' => 'ev_Programs', 'action' => 'CreateProgramEvent', 'record' => $this->program->id, 'crmevent_native' => $native ? '1' : '0'] as $name => $value) {
            echo '<input type="hidden" name="' . $this->h($name) . '" value="' . $this->h($value) . '">';
        }
        foreach (['start_date' => ['date', 'LBL_PROGRAM_EVENT_START_DATE', $date], 'start_time' => ['time', 'LBL_PROGRAM_EVENT_START_TIME', $time], 'end_time' => ['time', 'LBL_PROGRAM_EVENT_END_TIME', $endTime]] as $name => $field) {
            echo '<p><label for="' . $name . '">' . $this->h($mod_strings[$field[1]]) . '</label> ';
            echo '<input required type="' . $field[0] . '" id="' . $name . '" name="' . $name . '" value="' . $this->h($field[2]) . '"></p>';
        }
        echo '<button type="submit" class="button primary">' . $this->h($mod_strings['LBL_PROGRAM_EVENT_NEXT']) . '</button></form>';
        $return = 'index.php?module=ev_Programs&action=DetailView&record=' . rawurlencode($this->program->id);
        echo '<p><a href="' . $this->h($return) . '">' . $this->h($mod_strings['LBL_SERIES_RETURN']) . '</a></p>';
    }
}
