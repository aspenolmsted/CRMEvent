<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/views/view.edit.php');

class ev_PackageEventsViewEdit extends ViewEdit
{
    public function display()
    {
        $packageId = '';
        if (empty($this->bean->id) && empty($this->bean->package_id)) {
            if (!empty($_REQUEST['package_id'])) {
                $packageId = $_REQUEST['package_id'];
            } elseif (($_REQUEST['return_module'] ?? '') === 'ev_Packages' && !empty($_REQUEST['return_id'])) {
                $packageId = $_REQUEST['return_id'];
            }
        }

        if ($packageId !== '') {
            $package = BeanFactory::getBean('ev_Packages', $packageId);
            if ($package && !empty($package->id)) {
                $this->bean->package_id = $package->id;
                $this->bean->package_name = $package->name;
            }
        }

        parent::display();
    }
}
