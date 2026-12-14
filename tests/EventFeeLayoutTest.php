<?php

require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventEventLayoutInstaller.php';

$originalDirectory = getcwd();
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crmevent-layout-' . bin2hex(random_bytes(8));
$base = $directory . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'FP_events' . DIRECTORY_SEPARATOR . 'metadata';
$custom = $directory . DIRECTORY_SEPARATOR . 'custom' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'FP_events' . DIRECTORY_SEPARATOR . 'metadata';
mkdir($base, 0755, true);
mkdir($custom, 0755, true);
$edit = $custom . DIRECTORY_SEPARATOR . 'editviewdefs.php';
$detail = $base . DIRECTORY_SEPARATOR . 'detailviewdefs.php';
file_put_contents($edit, '<?php $viewdefs["FP_events"]["EditView"]["panels"]["custom"] = [["name"]]; ?>');
file_put_contents($detail, '<?php $viewdefs["FP_events"]["DetailView"]["panels"]["default"] = [["description"]];');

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
            || !in_array($view === 'EditView' ? 'name' : 'description', $values, true)) {
            throw new RuntimeException('Event layout lost existing fields or omitted the fee checkbox.');
        }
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

echo "Event fee layout tests passed\n";
