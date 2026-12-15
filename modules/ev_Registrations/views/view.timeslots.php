<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_Registrations/CRMEventTimeslots.php';

class ev_RegistrationsViewTimeslots extends SugarView
{
    public $options = array('show_header' => false, 'show_footer' => false, 'show_title' => false);

    public function display()
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        if (!ACLController::checkAccess('ev_Registrations', 'edit', true)
            || !ACLController::checkAccess('FP_events', 'view', true)) {
            http_response_code(403);
            echo json_encode(array('error' => 'Access denied.'));
            return;
        }
        $id = (string) ($_GET['event_id'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9-]+$/', $id)) {
            http_response_code(400);
            echo json_encode(array('error' => 'Invalid event.'));
            return;
        }
        $event = BeanFactory::getBean('FP_events', $id);
        if (!$event || empty($event->id) || !$event->ACLAccess('view')) {
            http_response_code(404);
            echo json_encode(array('error' => 'Event not found.'));
            return;
        }
        try {
            $enabled = CRMEventTimeslots::isEnabled($event);
            if ($enabled) {
                $db = DBManagerFactory::getInstance();
                $eventId = $db->quote($id);
                $result = $db->query("SELECT id FROM ev_event_seats WHERE event_id = '{$eventId}' AND deleted = 0 LIMIT 1");
                if (!$result) {
                    throw new RuntimeException('Unable to verify event seating.');
                }
                $enabled = !$db->fetchByAssoc($result);
            }
            echo json_encode(array(
                'enabled' => $enabled,
                'slots' => $enabled ? CRMEventTimeslots::slots($event) : array(),
            ));
        } catch (Throwable $e) {
            $GLOBALS['log']->error('CRMEvent timeslot availability failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(array('error' => 'Unable to load timeslots.'));
        }
    }
}
