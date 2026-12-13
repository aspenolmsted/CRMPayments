<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

require_once 'modules/crmgl_JournalEntries/crmgl_JournalService.php';

class crmgl_JournalHooks
{
    public function beforeSaveEntry(&$bean, $event, $arguments)
    {
        $oldStatus = (string) ($bean->fetched_row['status'] ?? 'Draft');
        if ($oldStatus === 'Posted' || $oldStatus === 'Reversed') {
            // Only allow linking reversed_by_id when reversing
            if ($bean->status === 'Reversed' && !empty($bean->reversed_by_id)) {
                return;
            }
            throw new RuntimeException('Posted or Reversed Journal Entries are immutable. Use Reverse Entry instead.');
        }

        if (empty($bean->posting_date)) {
            $bean->posting_date = gmdate('Y-m-d');
        }

        if (empty($bean->fiscal_period_id)) {
            $period = crmgl_JournalService::getOpenPeriodForDate((string) $bean->posting_date);
            if ($period) {
                $bean->fiscal_period_id = (string) $period['id'];
            }
        }

        if ((string) $bean->status === 'Posted') {
            $db = DBManagerFactory::getInstance();
            $pid = $db->quote((string) ($bean->fiscal_period_id ?? ''));
            $pStatus = (string) $db->getOne("SELECT period_status FROM crmgl_fiscal_periods WHERE id = '{$pid}' AND deleted = 0");
            if ($pStatus !== 'Open') {
                throw new RuntimeException('Cannot post Journal Entry: Fiscal Period is not Open.');
            }

            $eid = $db->quote((string) $bean->id);
            $totals = $db->fetchOne("
                SELECT COUNT(id) AS cnt, COALESCE(SUM(debit_amount), 0) AS dr, COALESCE(SUM(credit_amount), 0) AS cr
                FROM crmgl_journal_lines
                WHERE journal_entry_id = '{$eid}' AND deleted = 0
            ");
            $dr = round((float) ($totals['dr'] ?? 0), 2);
            $cr = round((float) ($totals['cr'] ?? 0), 2);
            $cnt = (int) ($totals['cnt'] ?? 0);
            if ($cnt < 2 || abs($dr - $cr) > 0.005) {
                throw new RuntimeException('Cannot post Journal Entry: Debits (' . $dr . ') must equal Credits (' . $cr . ') with at least 2 lines.');
            }
            $bean->total_debit = $dr;
            $bean->total_credit = $cr;
        }
    }

    public function beforeSaveLine(&$bean, $event, $arguments)
    {
        if (empty($bean->journal_entry_id)) {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $eid = $db->quote((string) $bean->journal_entry_id);
        $status = (string) $db->getOne("SELECT status FROM crmgl_journal_entries WHERE id = '{$eid}' AND deleted = 0");
        if ($status === 'Posted' || $status === 'Reversed') {
            throw new RuntimeException('Cannot modify or add lines to a Posted or Reversed Journal Entry.');
        }
    }
}
