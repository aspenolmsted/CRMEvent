<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';

class ev_TicketTypesViewAssignEvents extends SugarView
{
    private $ticketType;
    private $error = '';
    private $results = [];
    private $selectedEvents = [];
    private $quantityInput = '0';

    public function preDisplay()
    {
        global $mod_strings;

        foreach (['ev_TicketTypes' => 'edit', 'ev_EventTicketTypes' => 'edit', 'FP_events' => 'edit'] as $module => $action) {
            if (!ACLController::checkAccess($module, $action, true)) {
                ACLController::displayNoAccess();
                sugar_die('');
            }
        }
        $id = $_REQUEST['record'] ?? '';
        if ($id === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $id = $_REQUEST['return_id'] ?? '';
        }
        $this->ticketType = BeanFactory::getBean('ev_TicketTypes', is_string($id) ? $id : '');
        if (!$this->ticketType || empty($this->ticketType->id) || !empty($this->ticketType->deleted)) {
            sugar_die($mod_strings['LBL_ASSIGN_TYPE_NOT_FOUND']);
        }
        if (!$this->ticketType->ACLAccess('edit')) {
            ACLController::displayNoAccess();
            sugar_die('');
        }
        parent::preDisplay();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $id = (string) $this->ticketType->id;
        $token = $_POST['assign_token'] ?? '';
        $savedToken = $_SESSION['crmevent_assign_tokens'][$id] ?? '';
        if (!is_string($token) || !is_string($savedToken) || $savedToken === '' || !hash_equals($savedToken, $token)) {
            $this->error = $mod_strings['LBL_ASSIGN_INVALID_TOKEN'];
            return;
        }
        unset($_SESSION['crmevent_assign_tokens'][$id]);

        $inputQuantity = $_POST['quantity_available'] ?? null;
        if (is_string($inputQuantity)) {
            $this->quantityInput = $inputQuantity;
        }
        $quantity = filter_var($inputQuantity, FILTER_VALIDATE_INT);
        $ids = $_POST['event_ids'] ?? null;
        if (is_array($ids)) {
            foreach ($ids as $eventId) {
                if (is_string($eventId) && preg_match('/^[a-zA-Z0-9-]+$/D', $eventId)) {
                    $this->selectedEvents[$eventId] = true;
                }
            }
        }
        if ($quantity === false || $quantity < 0 || $quantity > 2147483647 || !is_array($ids) || !$ids) {
            $this->error = $mod_strings['LBL_ASSIGN_INVALID_INPUT'];
            return;
        }
        $events = [];
        foreach ($ids as $eventId) {
            if (!is_string($eventId) || !preg_match('/^[a-zA-Z0-9-]+$/D', $eventId)) {
                $this->error = $mod_strings['LBL_ASSIGN_INVALID_INPUT'];
                return;
            }
            if (isset($events[$eventId])) {
                continue;
            }
            $event = BeanFactory::getBean('FP_events', $eventId);
            if (!$event || empty($event->id) || !empty($event->deleted)
                || !$event->ACLAccess('view') || !$event->ACLAccess('edit')) {
                $this->error = $mod_strings['LBL_ASSIGN_EVENT_UNAVAILABLE'];
                return;
            }
            $events[$eventId] = $event;
        }

        $db = DBManagerFactory::getInstance();
        $typeId = $db->quote($id);
        $created = 0;
        $skipped = 0;
        foreach ($events as $eventId => $event) {
            $escapedEvent = $db->quote($eventId);
            $result = $db->query("SELECT id FROM ev_event_ticket_types WHERE event_id = '{$escapedEvent}'
                AND ticket_type_id = '{$typeId}' AND deleted = 0");
            if (!$result) {
                $GLOBALS['log']->error('Unable to check ticket type assignment for event ' . $eventId);
                $this->results[] = sprintf($mod_strings['LBL_ASSIGN_SAVE_FAILED'], (string) $event->name);
                continue;
            }
            if ($db->fetchByAssoc($result)) {
                $skipped++;
                continue;
            }
            try {
                global $current_user;
                $assignment = BeanFactory::newBean('ev_EventTicketTypes');
                if (!$assignment) {
                    throw new RuntimeException('Unable to create an event ticket type bean.');
                }
                $assignment->event_id = $eventId;
                $assignment->event_name = (string) $event->name;
                $assignment->ticket_type_id = $id;
                $assignment->ticket_type_name = (string) $this->ticketType->name;
                $assignment->quantity_available = $quantity;
                $assignment->assigned_user_id = (string) $current_user->id;
                if (!$assignment->ACLAccess('edit')) {
                    throw new RuntimeException('No permission to create this assignment.');
                }
                if (!$assignment->save()) {
                    throw new RuntimeException('Assignment save returned no ID.');
                }
                $created++;
            } catch (EventTicketTypeAlreadyAssignedException $e) {
                $skipped++;
            } catch (Throwable $e) {
                $GLOBALS['log']->error('Ticket type assignment failed for event ' . $eventId . ': ' . $e->getMessage());
                $this->results[] = sprintf($mod_strings['LBL_ASSIGN_SAVE_FAILED'], (string) $event->name);
            }
        }
        array_unshift($this->results, sprintf($mod_strings['LBL_ASSIGN_RESULT'], $created, $skipped));
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private function events(): array
    {
        global $mod_strings, $timedate;

        $db = DBManagerFactory::getInstance();
        $typeId = $db->quote((string) $this->ticketType->id);
        $links = $db->query("SELECT event_id FROM ev_event_ticket_types WHERE ticket_type_id = '{$typeId}' AND deleted = 0");
        if (!$links) {
            throw new RuntimeException($mod_strings['LBL_ASSIGN_LOAD_FAILED']);
        }
        $assigned = [];
        while ($row = $db->fetchByAssoc($links)) {
            $assigned[(string) $row['event_id']] = true;
        }
        $result = $db->query('SELECT id FROM fp_events WHERE deleted = 0 ORDER BY date_start DESC, name');
        if (!$result) {
            throw new RuntimeException($mod_strings['LBL_ASSIGN_LOAD_FAILED']);
        }
        $events = [];
        $programs = [];
        $canViewPrograms = ACLController::checkAccess('ev_Programs', 'view', true);
        while ($row = $db->fetchByAssoc($result)) {
            $event = BeanFactory::getBean('FP_events', (string) $row['id']);
            if (!$event || empty($event->id) || !empty($event->deleted)
                || !$event->ACLAccess('view') || !$event->ACLAccess('edit')) {
                continue;
            }
            $programId = (string) ($event->program_id_c ?? '');
            $programName = $mod_strings['LBL_ASSIGN_NO_PROGRAM'];
            if ($programId !== '') {
                if (!array_key_exists($programId, $programs)) {
                    $program = $canViewPrograms ? BeanFactory::getBean('ev_Programs', $programId) : null;
                    $programs[$programId] = $program && !empty($program->id) && empty($program->deleted) && $program->ACLAccess('view')
                        ? (string) $program->name : null;
                }
                if ($programs[$programId] === null) {
                    $programId = '';
                    $programName = $mod_strings['LBL_ASSIGN_PROGRAM_UNAVAILABLE'];
                } else {
                    $programName = $programs[$programId];
                }
            }
            $date = '';
            $displayDate = $mod_strings['LBL_ASSIGN_NO_DATE'];
            $rawDate = (string) ($event->fetched_row['date_start'] ?? '');
            if ($rawDate !== '') {
                $start = DateTime::createFromFormat('!Y-m-d H:i:s', $rawDate, new DateTimeZone('UTC'));
                if (!$start || $start->format('Y-m-d H:i:s') !== $rawDate) {
                    $displayDate = $mod_strings['LBL_ASSIGN_INVALID_EVENT_DATE'];
                } else {
                    $local = $timedate->tzUser($start);
                    $date = $local->format('Y-m-d');
                    $displayDate = $local->format('Y-m-d H:i T');
                }
            }
            $events[] = [
                'id' => (string) $event->id,
                'name' => (string) $event->name,
                'program_id' => $programId,
                'program_name' => $programName,
                'date' => $date,
                'display_date' => $displayDate,
                'assigned' => isset($assigned[(string) $event->id]),
            ];
        }
        return $events;
    }

    public function display()
    {
        global $mod_strings;

        echo '<h2>' . $this->h($mod_strings['LBL_ASSIGN_EVENTS']) . ': ' . $this->h($this->ticketType->name) . '</h2>';
        if ($this->error !== '') {
            echo '<p class="error" role="alert">' . $this->h($this->error) . '</p>';
        }
        foreach ($this->results as $result) {
            echo '<p role="status">' . $this->h($result) . '</p>';
        }
        try {
            $events = $this->events();
        } catch (RuntimeException $e) {
            $GLOBALS['log']->error('Unable to load events for ticket type assignment: ' . $e->getMessage());
            echo '<p class="error" role="alert">' . $this->h($e->getMessage()) . '</p>';
            return;
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION['crmevent_assign_tokens'][(string) $this->ticketType->id] = $token;
        $programs = [];
        foreach ($events as $event) {
            if ($event['program_id'] !== '') {
                $programs[$event['program_id']] = $event['program_name'];
            }
        }
        natcasesort($programs);
        echo '<p>' . $this->h($mod_strings['LBL_ASSIGN_HELP']) . '</p>';
        echo '<form method="post" action="index.php" id="crmevent-assign-events">';
        foreach (['module' => 'ev_TicketTypes', 'action' => 'AssignEvents', 'record' => $this->ticketType->id, 'assign_token' => $token] as $name => $value) {
            echo '<input type="hidden" name="' . $this->h($name) . '" value="' . $this->h($value) . '">';
        }
        echo '<p><label for="assign-search">' . $this->h($mod_strings['LBL_ASSIGN_SEARCH']) . '</label> <input type="search" id="assign-search"> ';
        echo '<label for="assign-program">' . $this->h($mod_strings['LBL_ASSIGN_PROGRAM']) . '</label> <select id="assign-program"><option value="">' . $this->h($mod_strings['LBL_ASSIGN_ALL_PROGRAMS']) . '</option>';
        foreach ($programs as $id => $name) {
            echo '<option value="' . $this->h($id) . '">' . $this->h($name) . '</option>';
        }
        echo '</select></p><p><label for="assign-from">' . $this->h($mod_strings['LBL_ASSIGN_FROM']) . '</label> <input type="date" id="assign-from"> ';
        echo '<label for="assign-to">' . $this->h($mod_strings['LBL_ASSIGN_TO']) . '</label> <input type="date" id="assign-to"></p>';
        echo '<p><button type="button" class="button" id="assign-select-visible">' . $this->h($mod_strings['LBL_ASSIGN_SELECT_VISIBLE']) . '</button> ';
        echo '<button type="button" class="button" id="assign-clear">' . $this->h($mod_strings['LBL_ASSIGN_CLEAR']) . '</button> ';
        echo '<span role="status"><strong id="assign-count">0</strong> ' . $this->h($mod_strings['LBL_ASSIGN_SELECTED']) . '</span></p>';
        if (!$events) {
            echo '<p>' . $this->h($mod_strings['LBL_ASSIGN_NO_EVENTS']) . '</p>';
        }
        echo '<table class="list view" id="assign-events-table"><thead><tr><th>' . $this->h($mod_strings['LBL_ASSIGN_SELECT']) . '</th><th>' . $this->h($mod_strings['LBL_ASSIGN_EVENT']) . '</th><th>' . $this->h($mod_strings['LBL_ASSIGN_PROGRAM']) . '</th><th>' . $this->h($mod_strings['LBL_ASSIGN_DATE']) . '</th></tr></thead><tbody>';
        foreach ($events as $event) {
            echo '<tr data-name="' . $this->h($event['name'] . ' ' . $event['program_name']) . '" data-program="' . $this->h($event['program_id']) . '" data-date="' . $this->h($event['date']) . '"><td>';
            if ($event['assigned']) {
                echo $this->h($mod_strings['LBL_ASSIGN_ALREADY']);
            } else {
                echo '<input type="checkbox" name="event_ids[]" value="' . $this->h($event['id']) . '" aria-label="' . $this->h($event['name']) . '"'
                    . (isset($this->selectedEvents[$event['id']]) ? ' checked' : '') . '>';
            }
            echo '</td><td>' . $this->h($event['name']) . '</td><td>' . $this->h($event['program_name']) . '</td><td>' . $this->h($event['display_date']) . '</td></tr>';
        }
        echo '</tbody></table><p><label for="assign-quantity">' . $this->h($mod_strings['LBL_ASSIGN_QUANTITY']) . '</label> ';
        echo '<input required type="number" min="0" max="2147483647" step="1" id="assign-quantity" name="quantity_available" value="' . $this->h($this->quantityInput) . '"></p>';
        echo '<button type="submit" class="button primary">' . $this->h($mod_strings['LBL_ASSIGN_SUBMIT']) . '</button></form>';
        $url = 'index.php?module=ev_TicketTypes&action=DetailView&record=' . rawurlencode((string) $this->ticketType->id);
        echo '<p><a href="' . $this->h($url) . '">' . $this->h($mod_strings['LBL_ASSIGN_RETURN']) . '</a></p>';
        echo getVersionedScript('modules/ev_TicketTypes/js/assign-events.js');
    }
}
