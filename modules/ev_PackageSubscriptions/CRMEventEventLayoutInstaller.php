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
            if (strpos($contents, 'CRMEvent exclude fees field') !== false) {
                continue;
            }
            $inPhp = false;
            foreach (token_get_all($contents) as $token) {
                if (is_array($token) && ($token[0] === T_OPEN_TAG || $token[0] === T_OPEN_TAG_WITH_ECHO)) {
                    $inPhp = true;
                } elseif (is_array($token) && $token[0] === T_CLOSE_TAG) {
                    $inPhp = false;
                }
            }
            $addition = ($inPhp ? "\n" : "\n<?php\n") . <<<'PHP'
// CRMEvent exclude fees field
$crmeventPanels = &$viewdefs['FP_events']['VIEW_NAME']['panels'];
if (!empty($crmeventPanels)) {
    $crmeventHasFeeField = false;
    array_walk_recursive($crmeventPanels, static function ($value) use (&$crmeventHasFeeField) {
        if ($value === 'exclude_fees_c') {
            $crmeventHasFeeField = true;
        }
    });
    if (!$crmeventHasFeeField) {
        foreach ($crmeventPanels as &$crmeventPanel) {
            $crmeventPanel[] = array('exclude_fees_c');
            break;
        }
        unset($crmeventPanel);
    }
}
unset($crmeventPanels, $crmeventHasFeeField);
PHP;
            $contents .= str_replace('VIEW_NAME', $view, $addition) . "\n";
            if (file_put_contents($target, $contents, LOCK_EX) === false) {
                throw new RuntimeException('Unable to update event ' . $view . ' layout.');
            }
        }
    }
}
