<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_Programs extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_Programs';
    public $object_name = 'ev_Programs';
    public $table_name = 'ev_programs';
    public $importable = true;
    public $id;
    public $name;
    public $description;
    public $assigned_user_id;
    public $deleted;

    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
