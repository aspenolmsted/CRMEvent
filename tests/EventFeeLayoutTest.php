<?php

require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventEventLayoutInstaller.php';

$originalDirectory = getcwd();
$directory = __DIR__ . DIRECTORY_SEPARATOR . '.layout-test-' . bin2hex(random_bytes(8));
$base = $directory . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'FP_events' . DIRECTORY_SEPARATOR . 'metadata';
$custom = $directory . DIRECTORY_SEPARATOR . 'custom' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'FP_events' . DIRECTORY_SEPARATOR . 'metadata';
mkdir($base, 0755, true);
mkdir($custom, 0755, true);
$edit = $custom . DIRECTORY_SEPARATOR . 'editviewdefs.php';
$detail = $base . DIRECTORY_SEPARATOR . 'detailviewdefs.php';
file_put_contents($edit, '<?php $viewdefs["FP_events"]["EditView"]["panels"]["custom"] = [["name"], [["name" => "timeslot_start_c", "label" => "Existing label"]]]; ?>');
file_put_contents($detail, '<?php $viewdefs["FP_events"]["DetailView"]["panels"]["default"] = [["description"], "timeslot_end_c"];');

try {
    chdir($directory);
    CRMEventEventLayoutInstaller::install();
    $firstEdit = file_get_contents($edit);
    CRMEventEventLayoutInstaller::install();
    if ($firstEdit !== file_get_contents($edit)) {
        throw new RuntimeException('Event layout installation is not idempotent.');
    }
    foreach (['editviewdefs.php' => 'EditView', 'detailviewdefs.php' => 'DetailView'] as $file => $view) {
        $viewdefs = [];
        require $custom . DIRECTORY_SEPARATOR . $file;
        $panels = $viewdefs['FP_events'][$view]['panels'];
        $values = [];
        array_walk_recursive($panels, static function ($value) use (&$values) { $values[] = $value; });
        if (!in_array('exclude_fees_c', $values, true)
            || !in_array('timeslot_enabled_c', $values, true)
            || !in_array('timeslot_start_c', $values, true)
            || !in_array('timeslot_end_c', $values, true)
            || in_array('timeslot_start_hour_c', $values, true)
            || !in_array('timeslot_interval_c', $values, true)
            || !in_array('timeslot_capacity_c', $values, true)
            || !in_array($view === 'EditView' ? 'name' : 'description', $values, true)) {
            throw new RuntimeException('Event layout lost existing fields or omitted fee/timeslot configuration.');
        }
        if ($view === 'EditView') {
            if (($panels['custom'][1][0]['label'] ?? '') !== 'Existing label') {
                throw new RuntimeException('An existing event field customization was lost.');
            }
            if (count(array_keys($values, 'program_name_c', true)) !== 1) {
                throw new RuntimeException('Program is missing or duplicated in the Event edit layout.');
            }
        }
    }

    $dictionary = ['FP_events' => ['fields' => []]];
    require __DIR__ . '/../custom/Extension/modules/FP_events/Ext/Vardefs/ev_event_registration_fields.php';
    foreach (['timeslot_enabled_c', 'timeslot_start_c', 'timeslot_end_c', 'timeslot_interval_c', 'timeslot_capacity_c'] as $field) {
        if (!isset($dictionary['FP_events']['fields'][$field])) {
            throw new RuntimeException('Missing event timeslot field definition: ' . $field);
        }
    }
    if (($dictionary['FP_events']['fields']['timeslot_enabled_c']['default'] ?? null) !== 0
        || ($dictionary['FP_events']['fields']['timeslot_start_c']['type'] ?? '') !== 'time'
        || ($dictionary['FP_events']['fields']['timeslot_start_c']['dbType'] ?? '') !== 'varchar'
        || ($dictionary['FP_events']['fields']['timeslot_start_c']['len'] ?? 0) !== 8
        || ($dictionary['FP_events']['fields']['timeslot_end_c']['type'] ?? '') !== 'time'
        || ($dictionary['FP_events']['fields']['timeslot_end_c']['dbType'] ?? '') !== 'varchar'
        || ($dictionary['FP_events']['fields']['timeslot_end_c']['len'] ?? 0) !== 8
        || strpos($dictionary['FP_events']['fields']['timeslot_start_c']['comment'] ?? '', 'HH:MM or HH:MM:SS') === false
        || ($dictionary['FP_events']['fields']['timeslot_interval_c']['type'] ?? '') !== 'int'
        || ($dictionary['FP_events']['fields']['timeslot_capacity_c']['type'] ?? '') !== 'int') {
        throw new RuntimeException('Event timeslot fields have unexpected types or are enabled by default.');
    }
    $legacyEdit = preg_replace('/\\n\\/\\/ CRMEvent native timeslot time fields.*\\z/s', '', $firstEdit)
        . "\n// CRMEvent timeslot time controls v2\n"
        . '$crmeventTimeControls = static function (&$node) {};'
        . "\nunset(\$crmeventTimeControls);\n"
        . "// CRMEvent timeslot time fields v3\n"
        . '$viewdefs["FP_events"]["EditView"]["panels"]["custom"] = [["timeslot_start_hour_c"]];'
        . "\nunset(\$crmeventPanel, \$crmeventNewRows, \$crmeventRow, \$crmeventOtherFields, \$crmeventTimeRows,\n"
        . "    \$crmeventCell, \$crmeventName, \$crmeventPrefix, \$crmeventHour, \$crmeventTimeRow);\n"
        . "\$viewdefs['FP_events']['EditView']['panels']['custom'][] = ['description'];\n";
    file_put_contents($edit, $legacyEdit);
    CRMEventEventLayoutInstaller::install();
    $upgradedEdit = file_get_contents($edit);
    if (strpos($upgradedEdit, 'CRMEvent native timeslot time fields') === false
        || strpos($upgradedEdit, 'CRMEvent timeslot time controls v2') !== false
        || strpos($upgradedEdit, 'CRMEvent timeslot time fields v3') !== false) {
        throw new RuntimeException('Existing event layouts were not upgraded with time controls.');
    }
    $viewdefs = [];
    require $edit;
    if (!in_array(['description'], $viewdefs['FP_events']['EditView']['panels']['custom'], true)) {
        throw new RuntimeException('Upgrade removed a later layout customization.');
    }
    $values = [];
    array_walk_recursive($viewdefs['FP_events']['EditView']['panels'], static function ($value) use (&$values) { $values[] = $value; });
    if (count(array_keys($values, 'program_name_c', true)) !== 1) {
        throw new RuntimeException('Upgrade did not add the Event Program field exactly once.');
    }

    file_put_contents($edit, '<?php $viewdefs["FP_events"]["EditView"]["panels"]["custom"] = [[["name" => "program_name_c", "label" => "My program"]]];');
    CRMEventEventLayoutInstaller::install();
    $viewdefs = [];
    require $edit;
    $values = [];
    array_walk_recursive($viewdefs['FP_events']['EditView']['panels'], static function ($value) use (&$values) { $values[] = $value; });
    if (count(array_keys($values, 'program_name_c', true)) !== 1
        || $viewdefs['FP_events']['EditView']['panels']['custom'][0][0]['label'] !== 'My program') {
        throw new RuntimeException('An existing Program field was duplicated or changed.');
    }

    $mod_strings = [];
    require __DIR__ . '/../custom/Extension/modules/FP_events/Ext/Language/en_us.ev_events.php';
    if (($mod_strings['LBL_TIMESLOT_DAILY_START'] ?? '') !== 'Daily Timeslot Start'
        || ($mod_strings['LBL_TIMESLOT_DAILY_END'] ?? '') !== 'Daily Timeslot End') {
        throw new RuntimeException('Timeslot labels should not include parenthetical text.');
    }
} finally {
    chdir($originalDirectory);
    unlink($edit);
    unlink($custom . DIRECTORY_SEPARATOR . 'detailviewdefs.php');
    unlink($detail);
    rmdir($custom);
    rmdir(dirname($custom));
    rmdir(dirname(dirname($custom)));
    rmdir($directory . DIRECTORY_SEPARATOR . 'custom');
    rmdir($base);
    rmdir(dirname($base));
    rmdir(dirname(dirname($base)));
    rmdir($directory);
}

require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php';
$timedate = new class {
    public function to_display_time($value, $meridiem, $timezone) {
        return (new DateTimeImmutable($value))->format('h:iA');
    }
};
$hooks = new CRMEventEventTimeHooks();
$event = (object) ['fetched_row' => ['timeslot_start_c' => '13:17:30', 'timeslot_end_c' => '24:00']];
$hooks->afterRetrieve($event);
if ($event->timeslot_start_c !== '01:17PM' || $event->timeslot_end_c !== '12:00AM') {
    throw new RuntimeException('Legacy or midnight times were not formatted for the native control.');
}
$hooks->beforeSave($event);
if ($event->timeslot_start_c !== '13:17:30' || $event->timeslot_end_c !== '24:00') {
    throw new RuntimeException('Unchanged seconds or midnight were not preserved.');
}
$event->timeslot_start_c = '15:45:00';
$hooks->beforeSave($event);
if ($event->timeslot_start_c !== '15:45:00') {
    throw new RuntimeException('A changed time was overwritten.');
}
$_POST['timeslot_start_c'] = '01:30PM';
try {
    $hooks->beforeSave($event);
    throw new RuntimeException('An unavailable control silently changed a non-quarter-hour time.');
} catch (RuntimeException $error) {
    if (strpos($error->getMessage(), 'Unable to safely save') === false) {
        throw $error;
    }
}
unset($_POST['timeslot_start_c']);

echo "Event fee layout tests passed\n";
