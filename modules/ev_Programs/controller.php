<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_ProgramsController extends SugarController
{
    public function action_CreateProgramEvent()
    {
        $this->view = 'createprogramevent';
    }

    public function action_CreateEventSeries()
    {
        $this->view = 'createeventseries';
    }
}
