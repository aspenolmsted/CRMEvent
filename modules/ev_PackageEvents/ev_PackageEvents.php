<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_PackageEvents extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_PackageEvents';
    public $object_name = 'ev_PackageEvents';
    public $table_name = 'ev_package_events';
    public $importable = true;
    public $id;
    public $name;
    public $description;
    public $package_id;
    public $package_name;
    public $event_id;
    public $event_name;
    public $required;
    public $assigned_user_id;
    public $deleted;

    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
