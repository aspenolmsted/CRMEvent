<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

if (!function_exists('post_install')) {
    function post_install()
    {
        require_once('modules/ev_PackageSubscriptions/CRMEventMenuInstaller.php');
        require_once('modules/ev_PackageSubscriptions/CRMEventReportInstaller.php');
        require_once('modules/ev_PackageSubscriptions/CRMEventEventLayoutInstaller.php');

        CRMEventEventLayoutInstaller::install();
        echo CRMEventMenuInstaller::install() . PHP_EOL;
        $result = CRMEventReportInstaller::install();
        echo $result['message'] . PHP_EOL;
    }
}
