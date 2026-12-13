<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('crmgl_Payments', 'edit', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_Payments&action=EditView&return_module=crmgl_Payments&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'crmgl_Payments',
    );
}

if (ACLController::checkAccess('crmgl_Payments', 'list', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_Payments&action=index&return_module=crmgl_Payments&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'crmgl_Payments',
    );
}

if (ACLController::checkAccess('crmgl_Payments', 'import', true)) {
    $module_menu[] = array(
        'index.php?module=Import&action=Step1&import_module=crmgl_Payments&return_module=crmgl_Payments&return_action=index',
        $mod_strings['LNK_IMPORT'],
        'Import',
        'crmgl_Payments',
    );
}
