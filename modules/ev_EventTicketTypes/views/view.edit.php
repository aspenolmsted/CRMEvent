<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/views/view.edit.php';

class ev_EventTicketTypesViewEdit extends ViewEdit
{
    public function display()
    {
        if (empty($this->bean->id) && !empty($_REQUEST['return_id'])) {
            $module = (string) ($_REQUEST['return_module'] ?? '');
            if ($module === 'FP_events' || $module === 'ev_TicketTypes') {
                $parent = BeanFactory::getBean($module, (string) $_REQUEST['return_id']);
                if ($parent && !empty($parent->id) && $parent->ACLAccess('view')) {
                    if ($module === 'FP_events') {
                        $this->bean->event_id = $parent->id;
                        $this->bean->event_name = $parent->name;
                    } else {
                        $this->bean->ticket_type_id = $parent->id;
                        $this->bean->ticket_type_name = $parent->name;
                    }
                }
            }
        }
        parent::display();
    }
}
