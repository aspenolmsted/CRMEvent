<?php

define('sugarEntry', true);

$script = __DIR__ . '/../scripts/post_install.php';
require $script;
require $script;

if (!function_exists('post_install')) {
    throw new RuntimeException('The post_install hook was not defined.');
}

$contents = file_get_contents($script);
if (strpos($contents, "if (!function_exists('post_install'))") === false) {
    throw new RuntimeException('The post_install hook must guard against repeated declaration.');
}

echo "Post-install hook tests passed\n";
