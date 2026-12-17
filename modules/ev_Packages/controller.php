<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_PackagesController extends SugarController
{
    public function action_Rollover()
    {
        $this->view = 'rollover';
    }

    public function action_AssignEvents()
    {
        $this->view = 'assignevents';
    }

    public function action_ReleaseUnrenewed()
    {
        $this->view = 'releaseunrenewed';
    }
}
