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
    public $return_history;
    public $assigned_user_id;
    public $deleted;

    public function save($check_notify = false)
    {
        require_once 'modules/ev_PackageSubscriptions/CRMEventReturnLock.php';
        $lock = CRMEventReturnLock::acquire((string) ($this->id ?? ''));
        try {
            if (!empty($this->id) && empty($this->new_with_id)) {
                $db = DBManagerFactory::getInstance();
                $id = $db->quote((string) $this->id);
                $result = $db->query("SELECT return_history, subscription_status, package_id, contact_id, quantity,
                    amount_paid, checkout_fee, checkout_total, selected_event_ids
                    FROM ev_package_subscriptions WHERE id = '{$id}' AND deleted = 0");
                if (!$result) {
                    throw new RuntimeException('Unable to verify package return history.');
                }
                $row = $db->fetchByAssoc($result);
                if ($row) {
                    require_once 'modules/ev_Registrations/CRMEventStaffReturn.php';
                    CRMEventStaffReturn::assertSubscriptionUpdate($row, $this);
                }
            }
            return parent::save($check_notify);
        } finally {
            CRMEventReturnLock::release($lock);
        }
    }

    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }
}
