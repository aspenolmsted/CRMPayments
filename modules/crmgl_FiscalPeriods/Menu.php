<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('crmgl_FiscalPeriods', 'edit', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_FiscalPeriods&action=EditView&return_module=crmgl_FiscalPeriods&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'crmgl_FiscalPeriods',
    );
}

if (ACLController::checkAccess('crmgl_FiscalPeriods', 'list', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_FiscalPeriods&action=index&return_module=crmgl_FiscalPeriods&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'crmgl_FiscalPeriods',
    );
}

