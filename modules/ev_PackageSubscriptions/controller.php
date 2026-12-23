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

    public function action_ReturnSettings()
    {
        $this->view = 'returnsettings';
    }

    public function action_LicenseSettings()
    {
        $this->view = 'licensesettings';
    }

    public function action_ReturnTickets()
    {
        $this->view = 'returntickets';
    }

}
