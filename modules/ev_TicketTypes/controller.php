<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_TicketTypesController extends SugarController
{
    protected function action_delete()
    {
        try {
            parent::action_delete();
        } catch (TicketTypeInUseException $e) {
            sugar_die(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }

    protected function action_massupdate()
    {
        try {
            parent::action_massupdate();
        } catch (TicketTypeInUseException $e) {
            sugar_die(htmlspecialchars('Some selected ticket types may already have been deleted. ' . $e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }

    public function action_ConfigurePrices()
    {
        $this->view = 'configureprices';
    }

    public function action_AssignEvents()
    {
        $this->view = 'assignevents';
    }
}
