<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_Packages extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_Packages';
    public $object_name = 'ev_Packages';
    public $table_name = 'ev_packages';
    public $importable = true;
    public $id;
    public $name;
    public $description;
    public $status;
    public $minimum_programs;
    public $exclude_fees;
    public $prorate_after_start;
    public $assigned_user_id;
    public $deleted;

    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
