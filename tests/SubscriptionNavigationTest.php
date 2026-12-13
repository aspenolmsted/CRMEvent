<?php

define('sugarEntry', true);

class ACLController
{
    public static function checkAccess($module, $action, $owner)
    {
        return true;
    }
}

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../modules/ev_PackageSubscriptions/language/en_us.lang.php';
require __DIR__ . '/../modules/ev_PackageSubscriptions/Menu.php';

$subscriptionBeans = array_values(array_filter($installdefs['beans'], function ($bean) {
    return $bean['module'] === 'ev_PackageSubscriptions';
}));
$menuLinks = array_column($module_menu, 0);

if (count($subscriptionBeans) !== 1 || $subscriptionBeans[0]['tab'] !== true
    || !in_array('index.php?module=ev_PackageSubscriptions&action=Enroll', $menuLinks, true)
    || !in_array('index.php?module=ev_PackageSubscriptions&action=index&return_module=ev_PackageSubscriptions&return_action=DetailView', $menuLinks, true)) {
    throw new RuntimeException('Package Subscriptions must be navigable with enrollment and list actions');
}

echo "Subscription navigation tests passed\n";
