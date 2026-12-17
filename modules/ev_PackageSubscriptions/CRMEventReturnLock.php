<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventReturnLock
{
    public static function acquire(string $subscriptionId): string
    {
        if ($subscriptionId === '') {
            return '';
        }
        $db = DBManagerFactory::getInstance();
        $lock = 'crmevent-sub-' . sha1($subscriptionId);
        $result = $db->query("SELECT GET_LOCK('" . $db->quote($lock) . "', 10) AS acquired");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || (int) $row['acquired'] !== 1) {
            throw new RuntimeException('Unable to lock the package subscription. Please try again.');
        }
        return $lock;
    }

    public static function release(string $lock): void
    {
        if ($lock === '') {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT RELEASE_LOCK('" . $db->quote($lock) . "') AS released");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || (int) $row['released'] !== 1) {
            throw new RuntimeException('Unable to release the package subscription lock.');
        }
    }
}
