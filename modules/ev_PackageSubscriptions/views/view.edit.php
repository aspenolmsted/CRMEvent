<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/views/view.edit.php');

class ev_PackageSubscriptionsViewEdit extends ViewEdit
{
    public function display()
    {
        $record = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_REQUEST['record'] ?? ''));
        $url = 'index.php?module=ev_PackageSubscriptions&action=Enroll';
        if ($record !== '') {
            $url .= '&record=' . urlencode($record);
        }
        SugarApplication::redirect($url);
    }
}
