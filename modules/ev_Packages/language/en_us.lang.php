<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    'LBL_MODULE_NAME' => 'Event Packages',
    'LBL_MODULE_TITLE' => 'Event Packages',
    'LBL_SEARCH_FORM_TITLE' => 'Package Search',
    'LBL_LIST_FORM_TITLE' => 'Package List',
    'LBL_NEW_FORM_TITLE' => 'New Package',
    'LNK_NEW_RECORD' => 'Create Package',
    'LNK_LIST' => 'View Packages',
    'LBL_NAME' => 'Package Name',
    'LBL_DESCRIPTION' => 'Description',
    'LBL_STATUS' => 'Status',
    'LBL_MINIMUM_PROGRAMS' => 'Minimum Distinct Programs',
    'LBL_EXCLUDE_FEES' => 'Exclude Checkout Fees',
    'LBL_PACKAGE_EVENTS' => 'Package Events',
    'LBL_PACKAGE_SUBSCRIPTIONS' => 'Subscriptions',
    'LBL_ROLLOVER' => 'Roll Over Subscriptions',
    'LBL_ROLLOVER_TITLE' => 'Roll Over Subscriptions',
    'LBL_ROLLOVER_HELP' => 'Copies every confirmed subscription from the chosen package into this package as pending, holding the same seats as each subscriber has at the seating source event. Subscribers keep the seats until they renew or you release the unrenewed packages.',
    'LBL_ROLLOVER_SEAT_SOURCE' => 'Seating source event',
    'LBL_ROLLOVER_CHOOSE_SOURCE' => 'Choose an event',
    'LBL_ROLLOVER_SUBMIT' => 'Roll Over',
    'LBL_ROLLOVER_RESULT' => 'Rolled over %d subscription(s).',
    'LBL_ROLLOVER_SKIPPED' => 'Skipped',
    'LBL_ROLLOVER_FAILED' => 'Failed',
    'LBL_ROLLOVER_INVALID_TOKEN' => 'The form has expired. Reload the page and try again.',
    'LBL_ROLLOVER_NOT_FOUND' => 'Package not found.',
    'LBL_ROLLOVER_RETURN' => 'Return to package',
    'LBL_RELEASE_UNRENEWED' => 'Release Unrenewed Packages',
    'LBL_RELEASE_TITLE' => 'Release Unrenewed Packages',
    'LBL_RELEASE_HELP' => 'Cancels every rolled-over subscription in this package that is still pending payment and frees its seats.',
    'LBL_RELEASE_SUBMIT' => 'Release Unrenewed Packages',
    'LBL_RELEASE_RESULT' => 'Released %d unrenewed subscription(s).',
];
