<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationsController extends SugarController
{
    public function action_Timeslots()
    {
        $this->view = 'timeslots';
    }

    public function action_TimeslotRegister()
    {
        $this->view = 'timeslotregister';
    }

    public function action_ReturnTickets()
    {
        $this->view = 'returntickets';
    }
}
