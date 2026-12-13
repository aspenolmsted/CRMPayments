<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('crmgl_JournalEntries', 'edit', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_JournalEntries&action=EditView&return_module=crmgl_JournalEntries&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'crmgl_JournalEntries',
    );
}

if (ACLController::checkAccess('crmgl_JournalEntries', 'list', true)) {
    $module_menu[] = array(
        'index.php?module=crmgl_JournalEntries&action=index&return_module=crmgl_JournalEntries&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'crmgl_JournalEntries',
    );
}

