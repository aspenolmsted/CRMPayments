<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

require_once 'include/MVC/Controller/SugarController.php';
require_once 'modules/crmgl_JournalEntries/crmgl_JournalService.php';

class crmgl_JournalEntriesController extends SugarController
{
    public function action_reverse()
    {
        $recordId = trim((string) ($_REQUEST['record'] ?? ''));
        if ($recordId !== '' && ACLController::checkAccess('crmgl_JournalEntries', 'edit', true)) {
            $reversalId = crmgl_JournalService::reverseEntry($recordId);
            if ($reversalId !== '') {
                SugarApplication::redirect('index.php?module=crmgl_JournalEntries&action=DetailView&record=' . urlencode($reversalId));
                return;
            }
        }
        SugarApplication::redirect('index.php?module=crmgl_JournalEntries&action=DetailView&record=' . urlencode($recordId));
    }
}
