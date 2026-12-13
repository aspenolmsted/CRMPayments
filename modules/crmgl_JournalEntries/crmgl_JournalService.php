<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

class crmgl_JournalService
{
    public static function getAccountIdByCode(string $code): string
    {
        $db = DBManagerFactory::getInstance();
        $escaped = $db->quote(trim($code));
        $id = $db->getOne("SELECT id FROM crmgl_accounts WHERE account_code = '{$escaped}' AND deleted = 0 LIMIT 1");
        return $id ? (string) $id : '';
    }

    public static function getOpenPeriodForDate(string $date): ?array
    {
        $db = DBManagerFactory::getInstance();
        $d = $db->quote(substr(trim($date), 0, 10));
        $res = $db->query("
            SELECT id, name, period_status
            FROM crmgl_fiscal_periods
            WHERE deleted = 0
              AND start_date <= '{$d}'
              AND end_date >= '{$d}'
            ORDER BY start_date DESC
            LIMIT 1
        ");
        $row = $res ? $db->fetchByAssoc($res) : null;
        return $row ?: null;
    }

    public static function entryExists(string $sourceModule, string $sourceId, string $eventTrigger): bool
    {
        $db = DBManagerFactory::getInstance();
        $sm = $db->quote($sourceModule);
        $sid = $db->quote($sourceId);
        $et = $db->quote($eventTrigger);
        $id = $db->getOne("
            SELECT id
            FROM crmgl_journal_entries
            WHERE source_module = '{$sm}'
              AND source_id = '{$sid}'
              AND event_trigger = '{$et}'
              AND status IN ('Draft', 'Posted')
              AND deleted = 0
            LIMIT 1
        ");
        return !empty($id);
    }

    /**
     * Atomically creates and posts a balanced journal entry if one does not already exist
     * for (sourceModule, sourceId, eventTrigger).
     *
     * @param array $lines Array of ['account_code' => string, 'debit' => float, 'credit' => float, 'fund_id' => string, 'memo' => string]
     * @param bool $manageTransaction Set false only when the caller owns the transaction.
     */
    public static function postEntry(
        string $sourceModule,
        string $sourceId,
        string $eventTrigger,
        string $postingDate,
        string $memo,
        array $lines,
        bool $manageTransaction = true
    ): string {
        if ($sourceModule === '' || $sourceId === '' || count($lines) < 2) {
            return '';
        }
        if (self::entryExists($sourceModule, $sourceId, $eventTrigger)) {
            return '';
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $resolvedLines = array();

        foreach ($lines as $idx => $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            if ($debit <= 0 && $credit <= 0) {
                continue;
            }
            $acctId = self::getAccountIdByCode((string) ($line['account_code'] ?? ''));
            if ($acctId === '') {
                $GLOBALS['log']->error("CRMPayments GL: Missing GL account code " . ($line['account_code'] ?? ''));
                return '';
            }
            $totalDebit = round($totalDebit + $debit, 2);
            $totalCredit = round($totalCredit + $credit, 2);
            $resolvedLines[] = array(
                'line_number' => $idx + 1,
                'gl_account_id' => $acctId,
                'debit' => $debit,
                'credit' => $credit,
                'fund_id' => (string) ($line['fund_id'] ?? ''),
                'memo' => (string) ($line['memo'] ?? $memo),
            );
        }

        if (count($resolvedLines) < 2 || abs($totalDebit - $totalCredit) > 0.005) {
            $GLOBALS['log']->error("CRMPayments GL: Unbalanced or insufficient lines for {$sourceModule}:{$sourceId}");
            return '';
        }

        $cleanDate = substr(trim($postingDate ?: gmdate('Y-m-d')), 0, 10);
        $period = self::getOpenPeriodForDate($cleanDate);
        if (!$period || ($period['period_status'] ?? '') !== 'Open') {
            $GLOBALS['log']->error("CRMPayments GL: No Open fiscal period for date {$cleanDate}");
            return '';
        }

        $db = DBManagerFactory::getInstance();
        if ($manageTransaction) {
            $db->query('START TRANSACTION');
        }
        try {
            $je = BeanFactory::newBean('crmgl_JournalEntries');
            $je->name = 'JE-' . str_replace('-', '', $cleanDate) . '-' . strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 6));
            $je->posting_date = $cleanDate;
            $je->fiscal_period_id = (string) $period['id'];
            $je->status = 'Draft';
            $je->source_module = $sourceModule;
            $je->source_id = $sourceId;
            $je->event_trigger = $eventTrigger;
            $je->total_debit = $totalDebit;
            $je->total_credit = $totalCredit;
            $je->description = $memo;
            $je->save();

            foreach ($resolvedLines as $rl) {
                $jl = BeanFactory::newBean('crmgl_JournalLines');
                $jl->journal_entry_id = $je->id;
                $jl->line_number = $rl['line_number'];
                $jl->gl_account_id = $rl['gl_account_id'];
                $jl->debit_amount = $rl['debit'];
                $jl->credit_amount = $rl['credit'];
                $jl->fund_id = $rl['fund_id'];
                $jl->line_memo = $rl['memo'];
                $jl->save();

                self::adjustAccountBalance((string) $rl['gl_account_id'], $rl['debit'], $rl['credit']);
            }

            $je->status = 'Posted';
            $je->save();

            if ($manageTransaction) {
                $db->query('COMMIT');
            }
            return (string) $je->id;
        } catch (Throwable $e) {
            if (!$manageTransaction) {
                throw $e;
            }
            $db->query('ROLLBACK');
            $GLOBALS['log']->error('CRMPayments GL postEntry failed: ' . $e->getMessage());
            return '';
        }
    }

    public static function reverseEntry(string $entryId): string
    {
        $db = DBManagerFactory::getInstance();
        $orig = BeanFactory::getBean('crmgl_JournalEntries', $entryId);
        if (!$orig || empty($orig->id) || $orig->status !== 'Posted' || !empty($orig->reversed_by_id)) {
            return '';
        }

        $today = gmdate('Y-m-d');
        $period = self::getOpenPeriodForDate($today);
        if (!$period || ($period['period_status'] ?? '') !== 'Open') {
            return '';
        }

        $eid = $db->quote($entryId);
        $res = $db->query("SELECT * FROM crmgl_journal_lines WHERE journal_entry_id = '{$eid}' AND deleted = 0 ORDER BY line_number ASC");
        $origLines = array();
        while ($res && ($row = $db->fetchByAssoc($res))) {
            $origLines[] = $row;
        }
        if (count($origLines) < 2) {
            return '';
        }

        $db->query('START TRANSACTION');
        try {
            $rev = BeanFactory::newBean('crmgl_JournalEntries');
            $rev->name = 'REV-' . $orig->name;
            $rev->posting_date = $today;
            $rev->fiscal_period_id = (string) $period['id'];
            $rev->status = 'Draft';
            $rev->source_module = $orig->source_module;
            $rev->source_id = $orig->source_id;
            $rev->event_trigger = 'reversal_' . $orig->id;
            $rev->total_debit = $orig->total_credit;
            $rev->total_credit = $orig->total_debit;
            $rev->description = 'Reversal of ' . $orig->name;
            $rev->save();

            foreach ($origLines as $idx => $ol) {
                $jl = BeanFactory::newBean('crmgl_JournalLines');
                $jl->journal_entry_id = $rev->id;
                $jl->line_number = $idx + 1;
                $jl->gl_account_id = $ol['gl_account_id'];
                $jl->debit_amount = (float) $ol['credit_amount'];
                $jl->credit_amount = (float) $ol['debit_amount'];
                $jl->fund_id = (string) ($ol['fund_id'] ?? '');
                $jl->line_memo = 'Reversal: ' . ($ol['line_memo'] ?? '');
                $jl->save();

                self::adjustAccountBalance((string) $ol['gl_account_id'], (float) $ol['credit_amount'], (float) $ol['debit_amount']);
            }

            $rev->status = 'Posted';
            $rev->save();

            $revId = $db->quote((string) $rev->id);
            $db->query("UPDATE crmgl_journal_entries SET status = 'Reversed', reversed_by_id = '{$revId}' WHERE id = '{$eid}'");

            $db->query('COMMIT');
            return (string) $rev->id;
        } catch (Throwable $e) {
            $db->query('ROLLBACK');
            $GLOBALS['log']->error('CRMPayments GL reverseEntry failed: ' . $e->getMessage());
            return '';
        }
    }

    public static function adjustAccountBalance(string $accountId, float $debit, float $credit): void
    {
        $db = DBManagerFactory::getInstance();
        $aid = $db->quote($accountId);
        $row = $db->fetchOne("SELECT normal_balance, current_balance FROM crmgl_accounts WHERE id = '{$aid}' AND deleted = 0");
        if (!$row) {
            return;
        }
        $delta = (($row['normal_balance'] ?? 'Debit') === 'Debit')
            ? ($debit - $credit)
            : ($credit - $debit);
        $newBal = round((float) ($row['current_balance'] ?? 0) + $delta, 2);
        $db->query("UPDATE crmgl_accounts SET current_balance = {$newBal} WHERE id = '{$aid}'");
    }
}
