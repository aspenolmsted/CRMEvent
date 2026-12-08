<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    'LBL_MODULE_NAME' => 'Programs',
    'LBL_MODULE_TITLE' => 'Programs',
    'LBL_SEARCH_FORM_TITLE' => 'Program Search',
    'LBL_LIST_FORM_TITLE' => 'Program List',
    'LBL_NEW_FORM_TITLE' => 'New Program',
    'LNK_NEW_RECORD' => 'Create Program',
    'LNK_LIST' => 'View Programs',
    'LBL_NAME' => 'Program Name',
    'LBL_DESCRIPTION' => 'Description',
    'LBL_EVENTS' => 'Events',
    'LBL_CREATE_EVENT_SERIES' => 'Create Event Series',
    'LBL_SERIES_HELP' => 'Create one event per day, including the first and last dates. Times use your SuiteCRM timezone.',
    'LBL_SERIES_START_DATE' => 'First event date',
    'LBL_SERIES_END_DATE' => 'Last event date',
    'LBL_SERIES_START_TIME' => 'Start time',
    'LBL_SERIES_END_TIME' => 'End time',
    'LBL_SERIES_CREATE' => 'Create Events',
    'LBL_SERIES_RETURN' => 'Return to Program',
    'LBL_SERIES_INVALID_DATE' => 'Enter valid dates with the last date on or after the first date.',
    'LBL_SERIES_INVALID_TIME' => 'Enter valid times with the end time after the start time on the same day.',
    'LBL_SERIES_INVALID_LOCAL_TIME' => 'A selected time does not exist in your timezone on one of the selected dates.',
    'LBL_SERIES_INVALID_TOKEN' => 'This form has expired. Return to the program and open a new form.',
    'LBL_SERIES_NAME_TOO_LONG' => 'The program name is too long to use with an event date.',
    'LBL_SERIES_CREATED' => 'Events created: %d.',
    'LBL_SERIES_SAVE_FAILED' => 'Event creation failed after %d confirmed saves. An additional event may have been saved; check the program before trying again.',
    'LBL_SERIES_NOT_FOUND' => 'Program not found.',
];
