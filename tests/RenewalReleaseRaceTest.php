<?php

define('sugarEntry', true);

class ReleaseTestBean
{
    public $id;
    public $subscription_status = 'Pending';
    public function __construct($id) { $this->id = $id; }
    public function ACLAccess($action) { return true; }
    public function save() { throw new RuntimeException('A claimed subscription must not be changed.'); }
}

class BeanFactory
{
    public static function getBean($module, $id)
    {
        return new ReleaseTestBean($id);
    }
}

class ReleaseTestDatabase
{
    public $affected = 0;
    public function quote($value) { return addslashes($value); }
    public function getAffectedRowCount($result) { return $this->affected; }
    public function query($sql, $dieOnError = false)
    {
        if (strpos($sql, 'SELECT id, name FROM ev_package_subscriptions') !== false) {
            return (object) ['rows' => [['id' => 'sub-1', 'name' => 'Subscriber']]];
        }
        if (strpos($sql, "SET subscription_status = 'RenewalReleasing'") !== false) {
            $this->affected = 0;
            return true;
        }
        throw new RuntimeException('A concurrent renewal must not release registrations.');
    }
    public function fetchByAssoc($result) { return array_shift($result->rows); }
}

class DBManagerFactory
{
    public static function getInstance() { return new ReleaseTestDatabase(); }
}

require_once __DIR__ . '/../modules/ev_Packages/CRMEventPackageRollover.php';

$report = CRMEventPackageRollover::releaseUnrenewed('package-1');
if ($report['released'] !== 0 || count($report['failed']) !== 1
    || strpos($report['failed'][0], 'no longer available') === false) {
    throw new RuntimeException('Release did not reject a concurrently claimed renewal.');
}
echo "Renewal release race test passed\n";
