<?php

define('sugarEntry', true);

require __DIR__ . '/../manifest.php';
require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.crmgl_payments.php';
require __DIR__ . '/../modules/crmgl_Payments/CRMGLMenuInstaller.php';

function checkModuleMenu($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$expectedModules = array(
    'crmgl_Accounts',
    'crmgl_FiscalPeriods',
    'crmgl_Payments',
    'crmgl_JournalEntries',
);

checkModuleMenu(
    CRMGLMenuInstaller::MODULES === $expectedModules,
    'CRMPayments menu filter must contain every user-facing payment and GL module'
);
checkModuleMenu(
    ($app_strings[CRMGLMenuInstaller::GROUP_LABEL] ?? '') === 'CRMPayments',
    'CRMPayments menu filter label must be installed'
);

$beansByModule = array();
foreach ($installdefs['beans'] as $bean) {
    $beansByModule[$bean['module']] = $bean;
}
foreach (CRMGLMenuInstaller::MODULES as $module) {
    checkModuleMenu(
        isset($beansByModule[$module]) && $beansByModule[$module]['tab'] === true,
        $module . ' must be registered as an available SuiteCRM tab'
    );
}
checkModuleMenu(
    isset($beansByModule['crmgl_JournalLines']) && $beansByModule['crmgl_JournalLines']['tab'] === false,
    'Journal Lines must remain a non-tab module'
);

$postInstall = file_get_contents(__DIR__ . '/../scripts/post_install.php');
checkModuleMenu(
    strpos($postInstall, 'CRMGLMenuInstaller::install()') !== false,
    'Module menu filter installation must run from the post-install hook'
);
$originalCwd = getcwd();
$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crmpayments-menu-' . bin2hex(random_bytes(5));
mkdir($tempRoot, 0775, true);
$GLOBALS['tabStructure'] = array(
    'LBL_GROUPTAB_ALL' => array(
        'label' => 'LBL_GROUPTAB_ALL',
        'modules' => array('Home', 'crmgl_Payments', 'Accounts'),
    ),
    'LBL_GROUPTAB_LEGACY' => array(
        'label' => 'LBL_GROUPTAB_LEGACY',
        'modules' => array('crmgl_Accounts', 'Contacts'),
    ),
    'LBL_GROUPTAB_EMPTY' => array(
        'label' => 'LBL_GROUPTAB_EMPTY',
        'modules' => array('crmgl_Accounts'),
    ),
);

try {
    chdir($tempRoot);
    CRMGLMenuInstaller::install();
    $installed = $GLOBALS['tabStructure'];
    checkModuleMenu(
        ($installed[CRMGLMenuInstaller::GROUP_LABEL]['modules'] ?? array()) === $expectedModules,
        'Installed CRMPayments filter has the wrong module order'
    );
    checkModuleMenu(
        ($installed['LBL_GROUPTAB_ALL']['modules'] ?? array()) === array('Home', 'Accounts'),
        'CRMPayments modules must be removed from existing menu filters'
    );
    checkModuleMenu(
        ($installed['LBL_GROUPTAB_LEGACY']['modules'] ?? array()) === array('Contacts'),
        'CRMPayments modules must not remain in other filters'
    );
    checkModuleMenu(
        array_key_exists('LBL_GROUPTAB_EMPTY', $installed)
            && ($installed['LBL_GROUPTAB_EMPTY']['modules'] ?? null) === array(),
        'Empty menu groups must be preserved rather than deleted'
    );
    checkModuleMenu(
        is_file('custom/include/tabConfig.php'),
        'CRMPayments filter must be persisted to SuiteCRM tab configuration'
    );
    $tabConfig = file_get_contents('custom/include/tabConfig.php');
    checkModuleMenu(
        strpos($tabConfig, 'CRMGLMenuInstaller::filterTabStructure') !== false,
        'The persisted menu filter must update the current tab structure at load time'
    );

    $GLOBALS['tabStructure'] = array(
        'LBL_GROUPTAB_BASE' => array(
            'label' => 'LBL_GROUPTAB_BASE',
            'modules' => array('Home', 'crmgl_Payments', 'Accounts'),
        ),
        'LBL_GROUPTAB_NEW' => array(
            'label' => 'LBL_GROUPTAB_NEW',
            'modules' => array('Calendar', 'crmgl_Accounts'),
        ),
    );
    include 'custom/include/tabConfig.php';
    checkModuleMenu(
        ($GLOBALS['tabStructure']['LBL_GROUPTAB_BASE']['modules'] ?? array()) === array('Home', 'Accounts')
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_NEW']['modules'] ?? array()) === array('Calendar')
            && array_key_exists('LBL_GROUPTAB_EMPTY', $GLOBALS['tabStructure'])
            && ($GLOBALS['tabStructure']['LBL_GROUPTAB_EMPTY']['modules'] ?? null) === array(),
        'The persisted filter must preserve saved custom groups and filter newly loaded groups'
    );

    $reinstalled = CRMGLMenuInstaller::filterTabStructure($installed);
    checkModuleMenu($reinstalled === $installed, 'Repeated menu filtering must be idempotent');

    $updatedTabs = $installed;
    $updatedTabs['LBL_GROUPTAB_NEW'] = array(
        'label' => 'LBL_GROUPTAB_NEW',
        'modules' => array('Home', 'crmgl_Payments', 'Calendar'),
    );
    $updatedTabs = CRMGLMenuInstaller::filterTabStructure($updatedTabs);
    checkModuleMenu(
        ($updatedTabs['LBL_GROUPTAB_NEW']['modules'] ?? array()) === array('Home', 'Calendar'),
        'Newly added menu groups must be filtered without adding them to CRMPayments'
    );
} finally {
    chdir($originalCwd);
    $tabConfig = $tempRoot . DIRECTORY_SEPARATOR . 'custom' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'tabConfig.php';
    $includeDirectory = dirname($tabConfig);
    $customDirectory = dirname($includeDirectory);
    if (is_file($tabConfig)) {
        unlink($tabConfig);
    }
    if (is_dir($includeDirectory)) {
        rmdir($includeDirectory);
    }
    if (is_dir($customDirectory)) {
        rmdir($customDirectory);
    }
    if (is_dir($tempRoot)) {
        rmdir($tempRoot);
    }
}

echo "CRMPayments module menu filter tests passed\n";
