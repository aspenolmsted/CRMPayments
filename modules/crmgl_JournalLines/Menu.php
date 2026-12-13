<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('crmgl_JournalLines', 'edit', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_JournalLines&action=EditView&return_module=crmgl_JournalLines&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'crmgl_JournalLines',
    );
}

if (ACLController::checkAccess('crmgl_JournalLines', 'list', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_JournalLines&action=index&return_module=crmgl_JournalLines&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'crmgl_JournalLines',
    );
}

