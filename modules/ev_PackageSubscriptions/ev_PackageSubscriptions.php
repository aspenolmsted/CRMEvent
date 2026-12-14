<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_PackageSubscriptions extends Basic
{
    public $new_schema = true;
    public $module_dir = 'ev_PackageSubscriptions';
    public $object_name = 'ev_PackageSubscriptions';
    public $table_name = 'ev_package_subscriptions';
    public $importable = true;
    public $id;
    public $name;
    public $description;
    public $package_id;
    public $package_name;
    public $contact_id;
    public $contact_name;
    public $subscription_status;
    public $quantity;
    public $amount_paid;
    public $checkout_fee;
    public $checkout_total;
    public $payment_method;
    public $transaction_id;
    public $payment_gateway;
    public $selected_event_ids;
    public $assigned_user_id;
    public $deleted;

    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
