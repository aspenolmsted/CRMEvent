<?php

define('sugarEntry', true);

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.ev_events.php';
require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventMenuInstaller.php';

function checkMenuFilter($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$expectedModules = array(
    'ev_Programs',
    'FP_events',
    'ev_Packages',
    'ev_PackageSubscriptions',
    'ev_Registrations',
    'ev_TicketTypes',
    'ev_Venues',
    'ev_EventSeats',
);

checkMenuFilter(
    CRMEventMenuInstaller::MODULES === $expectedModules,
    'CRMEvent menu filter must contain all user-facing event modules'
);
checkMenuFilter(
    ($app_strings[CRMEventMenuInstaller::GROUP_LABEL] ?? '') === 'CRMEvent',
    'CRMEvent menu filter label must be installed'
);

$beansByModule = array();
foreach ($installdefs['beans'] as $bean) {
    $beansByModule[$bean['module']] = $bean;
}
foreach (CRMEventMenuInstaller::MODULES as $module) {
    if ($module === 'FP_events') {
        continue;
    }
    checkMenuFilter(
        isset($beansByModule[$module]) && $beansByModule[$module]['tab'] === true,
        $module . ' must be registered as an available SuiteCRM tab'
    );
}

checkMenuFilter(
    in_array('ev_Packages', CRMEventMenuInstaller::MODULES, true)
        && in_array('ev_PackageSubscriptions', CRMEventMenuInstaller::MODULES, true),
    'Event Packages and Package Subscriptions must be included in the CRMEvent menu filter'
);

$postInstall = file_get_contents(__DIR__ . '/../scripts/post_install.php');
checkMenuFilter(
    strpos($postInstall, 'CRMEventMenuInstaller::install()') !== false,
    'Module menu filter installation must run from the post-install hook'
);
checkMenuFilter(
    in_array('<basepath>/scripts/post_install.php', $installdefs['post_execute'], true),
    'Post-install script must be registered in the manifest'
);

$originalCwd = getcwd();
$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crmevent-menu-' . bin2hex(random_bytes(5));
mkdir($tempRoot, 0775, true);
$GLOBALS['tabStructure'] = array(
    'LBL_GROUPTAB_ALL' => array(
        'label' => 'LBL_GROUPTAB_ALL',
        'modules' => array('Home', 'ev_Registrations', 'Accounts'),
    ),
    'LBL_GROUPTAB_CRM_LEGACY' => array(
        'label' => 'LBL_GROUPTAB_CRM_LEGACY',
        'modules' => array('ev_Packages', 'Contacts'),
    ),
    'LBL_GROUPTAB_EMPTY' => array(
        'label' => 'LBL_GROUPTAB_EMPTY',
        'modules' => array('ev_Programs'),
    ),
);

try {
    chdir($tempRoot);
    CRMEventMenuInstaller::install();
    $installed = $GLOBALS['tabStructure'];
    $installedModules = $installed[CRMEventMenuInstaller::GROUP_LABEL]['modules'] ?? array();
    checkMenuFilter($installedModules === $expectedModules, 'Installed CRMEvent filter has the wrong module order');
    checkMenuFilter(
        ($installed['LBL_GROUPTAB_ALL']['modules'] ?? array()) === array('Home', 'Accounts'),
        'CRMEvent modules must be removed from existing menu filters'
    );
    checkMenuFilter(
        ($installed['LBL_GROUPTAB_CRM_LEGACY']['modules'] ?? array()) === array('Contacts'),
        'CRMEvent package tabs must not remain in other filters'
    );
    checkMenuFilter(
        is_file('custom/include/tabConfig.php'),
        'CRMEvent filter must be persisted to SuiteCRM tab configuration'
    );
    checkMenuFilter(
        isset($installed['LBL_GROUPTAB_EMPTY']) && $installed['LBL_GROUPTAB_EMPTY']['modules'] === array(),
        'Empty menu groups must be preserved'
    );
    $GLOBALS['tabStructure'] = array(
        'LBL_GROUPTAB_BASE' => array(
            'label' => 'LBL_GROUPTAB_BASE',
            'modules' => array('Home', 'ev_Registrations', 'Accounts'),
        ),
        'LBL_GROUPTAB_NEW' => array(
            'label' => 'LBL_GROUPTAB_NEW',
            'modules' => array('Calendar', 'ev_Packages'),
        ),
    );
    include 'custom/include/tabConfig.php';
    checkMenuFilter(
        ($GLOBALS['tabStructure']['LBL_GROUPTAB_BASE']['modules'] ?? array()) === array('Home', 'Accounts')
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_NEW']['modules'] ?? array()) === array('Calendar')
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_EMPTY']['modules'] ?? null) === array(),
        'Persisted filters must preserve saved groups and filter newly loaded groups'
    );
    checkMenuFilter(
        CRMEventMenuInstaller::filterTabStructure($installed) === $installed,
        'Repeated menu filtering must be idempotent'
    );
    checkMenuFilter(
        ($GLOBALS['tabStructure'][CRMEventMenuInstaller::GROUP_LABEL]['modules'] ?? array()) === $expectedModules,
        'New groups must not add unrelated modules to CRMEvent'
    );
} finally {
    chdir($originalCwd);
    if (is_file($tempRoot . DIRECTORY_SEPARATOR . 'custom/include/tabConfig.php')) {
        unlink($tempRoot . DIRECTORY_SEPARATOR . 'custom/include/tabConfig.php');
    }
    if (is_dir($tempRoot . DIRECTORY_SEPARATOR . 'custom/include')) {
        rmdir($tempRoot . DIRECTORY_SEPARATOR . 'custom/include');
    }
    if (is_dir($tempRoot . DIRECTORY_SEPARATOR . 'custom')) {
        rmdir($tempRoot . DIRECTORY_SEPARATOR . 'custom');
    }
    if (is_dir($tempRoot)) {
        rmdir($tempRoot);
    }
}

echo "Module menu filter tests passed\n";
