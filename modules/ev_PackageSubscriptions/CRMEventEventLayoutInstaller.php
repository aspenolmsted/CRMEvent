<?php

class CRMEventEventLayoutInstaller
{
    public static function install(): void
    {
        $directory = 'custom/modules/FP_events/metadata';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create event metadata directory.');
        }
        foreach (array('editviewdefs.php' => 'EditView', 'detailviewdefs.php' => 'DetailView') as $file => $view) {
            $target = $directory . '/' . $file;
            $source = is_file($target) ? $target : 'modules/FP_events/metadata/' . $file;
            $contents = file_get_contents($source);
            if ($contents === false) {
                throw new RuntimeException('Unable to read event ' . $view . ' layout.');
            }
            $original = $contents;
            $contents = preg_replace(
                array(
                    '/\n\/\/ CRMEvent timeslot time controls(?: v2)?\r?\n.*?\nunset\(\$crmeventTimeControls\);[ \t]*\r?\n/s',
                    '/\n\/\/ CRMEvent timeslot time fields v3\r?\n.*?\$crmeventCell, \$crmeventName, \$crmeventPrefix, \$crmeventHour, \$crmeventTimeRow\);[ \t]*\r?\n/s',
                ),
                "\n",
                $contents
            );
            if ($contents === null) {
                throw new RuntimeException('Unable to migrate event timeslot layout.');
            }
            $inPhp = false;
            foreach (token_get_all($contents) as $token) {
                if (is_array($token) && ($token[0] === T_OPEN_TAG || $token[0] === T_OPEN_TAG_WITH_ECHO)) {
                    $inPhp = true;
                } elseif (is_array($token) && $token[0] === T_CLOSE_TAG) {
                    $inPhp = false;
                }
            }
            $addition = '';
            if (strpos($contents, 'CRMEvent event timeslot configuration fields') === false) {
                $addition = ($inPhp ? "\n" : "\n<?php\n") . <<<'PHP'
// CRMEvent event timeslot configuration fields
$crmeventPanels = &$viewdefs['FP_events']['VIEW_NAME']['panels'];
if (!is_array($crmeventPanels)) {
    $crmeventPanels = array();
}
if (empty($crmeventPanels)) {
    $crmeventPanels['default'] = array();
}
$crmeventValues = array();
array_walk_recursive($crmeventPanels, static function ($value) use (&$crmeventValues) {
    $crmeventValues[] = $value;
});
$crmeventRows = array(
    array('exclude_fees_c'),
    array('timeslot_enabled_c', 'timeslot_start_c'),
    array('timeslot_end_c', 'timeslot_interval_c'),
    array('timeslot_capacity_c'),
);
foreach ($crmeventRows as $crmeventRow) {
    $crmeventMissing = array();
    foreach ($crmeventRow as $crmeventField) {
        if (!in_array($crmeventField, $crmeventValues, true)) {
            $crmeventMissing[] = $crmeventField;
            $crmeventValues[] = $crmeventField;
        }
    }
    if ($crmeventMissing) {
        foreach ($crmeventPanels as &$crmeventPanel) {
            if (is_array($crmeventPanel)) {
                $crmeventPanel[] = $crmeventMissing;
                break;
            }
        }
        unset($crmeventPanel);
    }
}
unset($crmeventPanels, $crmeventValues, $crmeventRows, $crmeventRow, $crmeventMissing, $crmeventField);
PHP;
                $inPhp = true;
            }
            if (strpos($contents, 'CRMEvent native timeslot time fields') === false) {
                $addition .= ($inPhp ? "\n" : "\n<?php\n") . <<<'PHP'
// CRMEvent native timeslot time fields
$crmeventCleanTimeFields = static function (&$node) use (&$crmeventCleanTimeFields) {
    if (!is_array($node)) {
        return;
    }
    $list = $node && array_keys($node) === range(0, count($node) - 1);
    foreach ($node as $key => &$value) {
        $name = is_array($value) ? ($value['name'] ?? '') : $value;
        if (is_string($name) && preg_match('/^timeslot_(start|end)_(hour|minute|meridiem)_c$/', $name)) {
            unset($node[$key]);
        } else {
            if (is_array($value)) {
                $crmeventCleanTimeFields($value);
            }
        }
    }
    unset($value);
    if ($list) {
        $node = array_values($node);
    }
};
$crmeventCleanTimeFields($viewdefs['FP_events']['VIEW_NAME']['panels']);
unset($crmeventCleanTimeFields);
if ('VIEW_NAME' === 'EditView') {
    $viewdefs['FP_events']['EditView']['templateMeta']['includes'][] = array(
        'file' => 'modules/ev_PackageSubscriptions/js/event-timeslot-time.js',
    );
}
PHP;
                $inPhp = true;
            }
            if ($view === 'EditView' && strpos($contents, 'CRMEvent event program field') === false) {
                $addition .= ($inPhp ? "\n" : "\n<?php\n") . <<<'PHP'
// CRMEvent event program field
$crmeventPanels = &$viewdefs['FP_events']['EditView']['panels'];
if (!is_array($crmeventPanels)) {
    $crmeventPanels = array();
}
if (empty($crmeventPanels)) {
    $crmeventPanels['default'] = array();
}
$crmeventValues = array();
array_walk_recursive($crmeventPanels, static function ($value) use (&$crmeventValues) {
    $crmeventValues[] = $value;
});
if (!in_array('program_name_c', $crmeventValues, true)) {
    foreach ($crmeventPanels as &$crmeventPanel) {
        if (is_array($crmeventPanel)) {
            $crmeventPanel[] = array('program_name_c');
            break;
        }
    }
    unset($crmeventPanel);
}
unset($crmeventPanels, $crmeventValues);
PHP;
            }
            if ($addition === '' && $contents === $original) {
                continue;
            }
            $contents .= str_replace('VIEW_NAME', $view, $addition) . "\n";
            if (file_put_contents($target, $contents, LOCK_EX) === false) {
                throw new RuntimeException('Unable to update event ' . $view . ' layout.');
            }
        }
    }
}
