<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

require_once 'modules/crmgl_JournalEntries/crmgl_JournalService.php';
require_once 'modules/crmgl_Payments/crmgl_CombinedPaymentService.php';

class crmgl_PaymentHooks
{
    public function beforeSavePayment(&$bean, $event, $arguments)
    {
        try {
            require_once 'modules/crmgl_Payments/CRMPaymentsLicense.php';
            if (!CRMPaymentsLicense::isValid() && !empty($GLOBALS['log'])) {
                $GLOBALS['log']->warn('CRMPayments license is not currently valid.');
            }
        } catch (Throwable $e) {
            if (!empty($GLOBALS['log'])) {
                $GLOBALS['log']->error('Unable to check CRMPayments license status.');
            }
        }

        if (!empty($bean->fetched_row['journal_entry_id'])) {
            throw new RuntimeException('Cannot edit a Payment that has already been posted to the General Ledger. Record a Refunded payment instead.');
        }
        if (!empty($bean->id)) {
            $db = DBManagerFactory::getInstance();
            $id = $db->quote((string) $bean->id);
            $result = $db->query("SELECT journal_entry_id FROM crmgl_payments WHERE id = '{$id}' AND deleted = 0");
            if (!$result) {
                throw new RuntimeException('Cannot check whether the payment has already been posted.');
            }
            $payment = $db->fetchByAssoc($result);
            if (!empty($payment['journal_entry_id'])) {
                throw new RuntimeException('Cannot edit a Payment that has already been posted to the General Ledger. Record a Refunded payment instead.');
            }
        }

        if (($bean->source_module ?? '') === 'fr_Pledges'
            && (empty($bean->fetched_row['id']) || ($bean->fetched_row['source_module'] ?? '') !== 'fr_Pledges')) {
            throw new RuntimeException('Payments must be linked to a donation, not directly to a pledge.');
        }

        if (empty($bean->payment_date)) {
            $bean->payment_date = gmdate('Y-m-d');
        }

        $gross = round((float) ($bean->gross_amount ?? 0), 2);
        $fee = round((float) ($bean->fee_amount ?? 0), 2);
        $bean->net_amount = round($gross - $fee, 2);
        crmgl_CombinedPaymentService::validatePayment($bean);

        if (empty($bean->name)) {
            $bean->name = 'PAY-' . str_replace('-', '', substr((string) $bean->payment_date, 0, 10))
                . '-' . strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 5));
        }
    }

    public function afterSavePayment(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->status ?? '');
        if (!in_array($status, array('Completed', 'Refunded'), true)) {
            return;
        }
        if (!empty($bean->journal_entry_id)) {
            return;
        }

        $gross = round((float) ($bean->gross_amount ?? 0), 2);
        $fee = round((float) ($bean->fee_amount ?? 0), 2);
        $net = round($gross - $fee, 2);
        if ($gross <= 0) {
            return;
        }

        $method = (string) ($bean->payment_method ?? 'Credit Card');
        $sourceModule = (string) ($bean->source_module ?? '');
        $sourceId = (string) ($bean->source_id ?? '');
        $combined = crmgl_CombinedPaymentService::supports($sourceModule)
            && $sourceId !== ''
            && !crmgl_CombinedPaymentService::isLegacy($sourceModule, $sourceId);
        if ($combined && $status === 'Completed') {
            $bean->journal_entry_id = crmgl_CombinedPaymentService::post($sourceModule, $sourceId, (string) $bean->payment_date);
            self::rollupSourcePaymentTotals($sourceModule, $sourceId);
            return;
        }

        // Map tender method to Asset account
        $assetCode = crmgl_CombinedPaymentService::assetCode($method);

        // Map source module to Receivable or Unbilled Clearing offset account
        $offsetCode = '1200'; // Unbilled Clearing
        if ($sourceModule === 'AOS_Invoices') {
            $offsetCode = '1100'; // Accounts Receivable
        } elseif ($sourceModule === 'fr_Pledges') {
            $offsetCode = '1150'; // Pledges Receivable
        } elseif ($sourceModule === 'fr_Donations' && $sourceId !== '') {
            $db = DBManagerFactory::getInstance();
            $sid = $db->quote($sourceId);
            $donation = $db->fetchOne("SELECT gift_type FROM fr_donations WHERE id = '{$sid}' AND deleted = 0");
            if (!$donation) {
                $GLOBALS['log']->error("CRMPayments GL: Cannot find source donation {$sourceId} for payment.");
                return;
            }
            if (($donation['gift_type'] ?? '') === 'Pledge Payment') {
                if (crmgl_JournalService::entryExists('fr_Donations', $sourceId, 'on_donation_completed')) {
                    $GLOBALS['log']->error("CRMPayments GL: Pledge payment donation {$sourceId} has an existing donation revenue entry; reconcile it before posting the payment.");
                    return;
                }
                $offsetCode = '1150';
            }
        }

        $fundId = self::resolveSourceFundId($sourceModule, $sourceId);
        if ($combined && $status === 'Refunded') {
            $refundAccount = crmgl_CombinedPaymentService::refundAccount($sourceModule, $sourceId);
            $offsetCode = $refundAccount['code'];
            $fundId = $refundAccount['fund'];
        }
        $memo = 'Payment ' . $bean->name . ' (' . $method . ')';

        if ($status === 'Completed') {
            $lines = array(
                array('account_code' => $assetCode, 'debit' => $net, 'credit' => 0, 'fund_id' => $fundId, 'memo' => $memo),
            );
            if ($fee > 0) {
                $lines[] = array('account_code' => '5100', 'debit' => $fee, 'credit' => 0, 'fund_id' => $fundId, 'memo' => 'Processing fee: ' . $bean->name);
            }
            $lines[] = array('account_code' => $offsetCode, 'debit' => 0, 'credit' => $gross, 'fund_id' => $fundId, 'memo' => $memo);
        } else {
            // Refunded reversal
            $lines = array(
                array('account_code' => $offsetCode, 'debit' => $gross, 'credit' => 0, 'fund_id' => $fundId, 'memo' => 'Refund: ' . $bean->name),
                array('account_code' => $assetCode, 'debit' => 0, 'credit' => $net, 'fund_id' => $fundId, 'memo' => 'Refund: ' . $bean->name),
            );
            if ($fee > 0) {
                $lines[] = array('account_code' => '5100', 'debit' => 0, 'credit' => $fee, 'fund_id' => $fundId, 'memo' => 'Fee refund: ' . $bean->name);
            }
        }

        $jeId = crmgl_JournalService::postEntry(
            'crmgl_Payments',
            (string) $bean->id,
            $status === 'Refunded' ? 'on_payment_refunded' : 'on_payment_completed',
            (string) $bean->payment_date,
            $memo,
            $lines
        );

        if ($jeId !== '') {
            $db = DBManagerFactory::getInstance();
            $pid = $db->quote((string) $bean->id);
            $jid = $db->quote($jeId);
            $db->query("UPDATE crmgl_payments SET journal_entry_id = '{$jid}' WHERE id = '{$pid}'");
            $bean->journal_entry_id = $jeId;
        }

        self::rollupSourcePaymentTotals($sourceModule, $sourceId);
    }

    private static function resolveSourceFundId(string $sourceModule, string $sourceId): string
    {
        if ($sourceId === '') {
            return '';
        }
        $db = DBManagerFactory::getInstance();
        $sid = $db->quote($sourceId);
        if ($sourceModule === 'fr_Donations' && $db->tableExists('fr_donations')) {
            return (string) $db->getOne("SELECT fund_id FROM fr_donations WHERE id = '{$sid}' AND deleted = 0");
        }
        if ($sourceModule === 'fr_Pledges' && $db->tableExists('fr_pledges')) {
            return (string) $db->getOne("SELECT fund_id FROM fr_pledges WHERE id = '{$sid}' AND deleted = 0");
        }
        return '';
    }

    public static function rollupSourcePaymentTotals(string $sourceModule, string $sourceId): void
    {
        if ($sourceModule === '' || $sourceId === '') {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $sm = $db->quote($sourceModule);
        $sid = $db->quote($sourceId);

        $row = $db->fetchOne("
            SELECT
                COALESCE(SUM(CASE WHEN status = 'Completed' THEN gross_amount ELSE 0 END), 0) AS paid,
                COALESCE(SUM(CASE WHEN status = 'Refunded' THEN gross_amount ELSE 0 END), 0) AS refunded
            FROM crmgl_payments
            WHERE source_module = '{$sm}'
              AND source_id = '{$sid}'
              AND deleted = 0
        ");
        $netPaid = round((float) ($row['paid'] ?? 0) - (float) ($row['refunded'] ?? 0), 2);

        if ($sourceModule === 'AOS_Invoices' && $db->tableExists('aos_invoices')) {
            $inv = $db->fetchOne("SELECT total_amount, status FROM aos_invoices WHERE id = '{$sid}' AND deleted = 0");
            if ($inv) {
                $total = round((float) ($inv['total_amount'] ?? 0), 2);
                if ($total > 0 && $netPaid >= $total && ($inv['status'] ?? '') !== 'Paid') {
                    $db->query("UPDATE aos_invoices SET status = 'Paid' WHERE id = '{$sid}'");
                }
            }
        } elseif ($sourceModule === 'fr_Pledges' && $db->tableExists('fr_pledges')) {
            $pl = $db->fetchOne("SELECT total_commitment FROM fr_pledges WHERE id = '{$sid}' AND deleted = 0");
            if ($pl) {
                $commit = round((float) ($pl['total_commitment'] ?? 0), 2);
                $bal = max(0.0, round($commit - $netPaid, 2));
                $newStatus = ($commit > 0 && $bal <= 0.0) ? 'Completed' : 'Active';
                $db->query("UPDATE fr_pledges SET amount_paid = {$netPaid}, balance_remaining = {$bal}, status = '{$newStatus}' WHERE id = '{$sid}'");
            }
        }
    }
}
