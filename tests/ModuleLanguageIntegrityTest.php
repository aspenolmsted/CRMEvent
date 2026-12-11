<?php

define('sugarEntry', true);

$modulesDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'modules';
$inheritedLabels = array(
    'LBL_ASSIGNED_TO_NAME',
    'LBL_CREATED_BY',
    'LBL_DATE_ENTERED',
    'LBL_DATE_MODIFIED',
    'LBL_DESCRIPTION',
    'LBL_MODIFIED_BY',
    'LBL_NAME',
    'LBL_NO_TEMPLATE',
    'LBL_PDF_NAME',
    'LBL_SELECT_TEMPLATE',
);
$missing = array();

foreach (glob($modulesDirectory . DIRECTORY_SEPARATOR . 'ev_*', GLOB_ONLYDIR) as $moduleDirectory) {
    $module = basename($moduleDirectory);
    $languageFile = $moduleDirectory . DIRECTORY_SEPARATOR . 'language' . DIRECTORY_SEPARATOR . 'en_us.lang.php';
    if (!is_file($languageFile)) {
        continue;
    }

    preg_match_all(
        '/[\'"](LBL_[A-Z0-9_]+|LNK_[A-Z0-9_]+)[\'"]/',
        (string) file_get_contents($languageFile),
        $declarationMatches
    );
    $declared = array_fill_keys($declarationMatches[1] ?? array(), true);

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($moduleDirectory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php'
            || $file->getPathname() === $languageFile) {
            continue;
        }

        preg_match_all(
            '/[\'"](LBL_[A-Z0-9_]+|LNK_[A-Z0-9_]+)[\'"]/',
            (string) file_get_contents($file->getPathname()),
            $referenceMatches
        );
        foreach ($referenceMatches[1] ?? array() as $label) {
            if (!isset($declared[$label]) && !in_array($label, $inheritedLabels, true)) {
                $missing[] = $module . ': ' . $label;
            }
        }
    }
}

$missing = array_values(array_unique($missing));
if (!empty($missing)) {
    throw new RuntimeException("Undeclared module language strings:\n" . implode("\n", $missing));
}

echo "Module language integrity tests passed\n";
