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
checkModuleMenu(
    in_array('<basepath>/scripts/post_install.php', $installdefs['post_execute'], true),
    'Post-install script must be registered in the manifest'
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
        is_file('custom/include/tabConfig.php'),
        'CRMPayments filter must be persisted to SuiteCRM tab configuration'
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
