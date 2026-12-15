<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_PackageSubscriptionsController extends SugarController
{
    public function action_Enroll()
    {
        $this->view = 'enroll';
    }

    public function action_FeeSettings()
    {
        $this->view = 'feesettings';
    }

    public function action_TimeslotSettings()
    {
        $this->view = 'timeslotsettings';
    }

}
