<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('crmgl_Accounts', 'edit', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_Accounts&action=EditView&return_module=crmgl_Accounts&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'crmgl_Accounts',
    );
}

if (ACLController::checkAccess('crmgl_Accounts', 'list', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_Accounts&action=index&return_module=crmgl_Accounts&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'crmgl_Accounts',
    );
}

if (ACLController::checkAccess('crmgl_Accounts', 'import', true)) {
    $module_menu[] = array(
        'index.php?module=Import&action=Step1&import_module=crmgl_Accounts&return_module=crmgl_Accounts&return_action=index',
        $mod_strings['LNK_IMPORT'],
        'Import',
        'crmgl_Accounts',
    );
}
