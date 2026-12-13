<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

class crmgl_SubpanelHelper
{
    public static function getPaymentsSql($params): string
    {
        $db = DBManagerFactory::getInstance();
        $focus = $GLOBALS['app']->controller->bean ?? null;
        if (!$focus || empty($focus->id) || empty($focus->module_dir)) {
            return 'SELECT crmgl_payments.* FROM crmgl_payments WHERE 1 = 0';
        }
        $mod = $db->quote((string) $focus->module_dir);
        $id = $db->quote((string) $focus->id);
        return "SELECT crmgl_payments.* FROM crmgl_payments WHERE source_module = '{$mod}' AND source_id = '{$id}' AND deleted = 0";
    }

    public static function getJournalEntriesSql($params): string
    {
        $db = DBManagerFactory::getInstance();
        $focus = $GLOBALS['app']->controller->bean ?? null;
        if (!$focus || empty($focus->id) || empty($focus->module_dir)) {
            return 'SELECT crmgl_journal_entries.* FROM crmgl_journal_entries WHERE 1 = 0';
        }
        $mod = $db->quote((string) $focus->module_dir);
        $id = $db->quote((string) $focus->id);
        return "
            SELECT crmgl_journal_entries.* FROM crmgl_journal_entries
            WHERE deleted = 0
              AND (
                  (source_module = '{$mod}' AND source_id = '{$id}')
                  OR (source_module = 'crmgl_Payments' AND source_id IN (
                      SELECT id FROM crmgl_payments WHERE source_module = '{$mod}' AND source_id = '{$id}' AND deleted = 0
                  ))
              )
        ";
    }
}

// SugarBean calls subpanel functions as plain global functions
if (!function_exists('getPaymentsSql')) {
    function getPaymentsSql($params)
    {
        return crmgl_SubpanelHelper::getPaymentsSql($params);
    }
}

if (!function_exists('getJournalEntriesSql')) {
    function getJournalEntriesSql($params)
    {
        return crmgl_SubpanelHelper::getJournalEntriesSql($params);
    }
}
