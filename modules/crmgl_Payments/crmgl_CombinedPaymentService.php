<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

require_once 'modules/crmgl_JournalEntries/crmgl_JournalService.php';

class crmgl_CombinedPaymentService
{
    private const SOURCES = array(
        'fr_Donations' => array('fr_donations', 'on_donation_completed'),
        'ev_Registrations' => array('ev_registrations', 'on_ticket_paid'),
        'ev_PackageSubscriptions' => array('ev_package_subscriptions', 'on_subscription_paid'),
        'fr_Memberships' => array('fr_memberships', 'on_membership_activated'),
    );

    public static function supports(string $module): bool
    {
        return isset(self::SOURCES[$module]);
    }

    private static function findId(string $sql): string
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query($sql);
        if (!$result) {
            throw new RuntimeException('Could not check the existing journal or payment records.');
        }
        $row = $db->fetchByAssoc($result);
        return (string) ($row['id'] ?? '');
    }

    private static function source(string $module, string $id): array
    {
        $db = DBManagerFactory::getInstance();
        $sid = $db->quote($id);
        $table = self::SOURCES[$module][0];
        $fields = array(
            'fr_Donations' => 'id, name, status, amount, fund_id, gift_type',
            'ev_Registrations' => 'id, name, registration_status, amount_paid, checkout_fee, package_subscription_id',
            'ev_PackageSubscriptions' => 'id, name, subscription_status, amount_paid',
            'fr_Memberships' => 'id, name, membership_status, level_id',
        );
        $row = $db->fetchOne("SELECT {$fields[$module]} FROM {$table} WHERE id = '{$sid}' AND deleted = 0");
        if (!$row || empty($row['id'])) {
            throw new RuntimeException("Cannot find {$module} {$id} for payment.");
        }
        $bean = (object) $row;
        $fund = '';
        if ($module === 'fr_Donations') {
            if (($bean->status ?? '') !== 'Completed') {
                throw new RuntimeException('The donation must be completed before recording its payment.');
            }
            $amount = (float) ($bean->amount ?? 0);
            $fund = (string) ($bean->fund_id ?? '');
            $code = ($bean->gift_type ?? '') === 'Pledge Payment' ? '1150' : '4200';
            if ($code === '4200' && $fund !== '') {
                $fid = $db->quote($fund);
                $custom = trim((string) $db->getOne("SELECT gl_account_number FROM fr_funds WHERE id = '{$fid}' AND deleted = 0"));
                if ($custom !== '' && crmgl_JournalService::getAccountIdByCode($custom) !== '') {
                    $code = $custom;
                }
            }
        } elseif ($module === 'ev_Registrations') {
            if (!in_array((string) ($bean->registration_status ?? ''), array('Confirmed', 'Paid', 'Checked In', 'Checked_In'), true)) {
                throw new RuntimeException('The registration must be confirmed before recording its payment.');
            }
            $subscriptionId = (string) ($bean->package_subscription_id ?? '');
            if ($subscriptionId !== '' && (self::hasRecordedEntry('ev_PackageSubscriptions', $subscriptionId)
                || self::isLegacy('ev_PackageSubscriptions', $subscriptionId))) {
                throw new RuntimeException('The package subscription already has a journal; reconcile it before posting its registrations.');
            }
            $amount = (float) ($bean->amount_paid ?? 0);
            $code = '4100';
        } elseif ($module === 'ev_PackageSubscriptions') {
            if (!in_array((string) ($bean->subscription_status ?? ''), array('Confirmed', 'Active', 'Paid'), true)) {
                throw new RuntimeException('The subscription must be active before recording its payment.');
            }
            $amount = (float) ($bean->amount_paid ?? 0);
            $code = '4300';
        } else {
            $membership = BeanFactory::getBean($module, $id);
            if (($bean->membership_status ?? '') !== 'Active' || !empty($membership->donation_id) || empty($bean->level_id)) {
                throw new RuntimeException('The membership must be active and not linked to a donation before recording its payment.');
            }
            $level = $db->quote((string) $bean->level_id);
            $amount = (float) $db->getOne("SELECT dues_amount FROM fr_membership_levels WHERE id = '{$level}' AND deleted = 0");
            $code = '4400';
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException("The amount for {$module} {$id} must be positive.");
        }
        $checkoutFee = $module === 'ev_Registrations'
            ? round((float) ($bean->checkout_fee ?? 0), 2)
            : 0.0;
        if ($checkoutFee < 0 || $checkoutFee > $amount) {
            throw new RuntimeException("The checkout fee for {$module} {$id} must be between zero and the amount paid.");
        }
        return array(
            'amount' => $amount,
            'checkout_fee' => $checkoutFee,
            'fund' => $fund,
            'code' => $code,
            'name' => (string) ($bean->name ?? $id),
        );
    }

    private static function entryId(string $module, string $id): string
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->quote($module);
        $id = $db->quote($id);
        return self::findId("SELECT id FROM crmgl_journal_entries WHERE source_module = '{$module}' AND source_id = '{$id}' AND event_trigger = 'on_combined_payment' AND status = 'Posted' AND deleted = 0 LIMIT 1");
    }

    private static function hasRecordedEntry(string $module, string $id): bool
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->quote($module);
        $id = $db->quote($id);
        return self::findId("SELECT id FROM crmgl_journal_entries WHERE source_module = '{$module}' AND source_id = '{$id}' AND event_trigger = 'on_combined_payment' AND status IN ('Draft', 'Posted', 'Reversed') AND deleted = 0 LIMIT 1") !== '';
    }

    public static function isLegacy(string $module, string $id): bool
    {
        if (!self::supports($module) || $id === '' || self::hasRecordedEntry($module, $id)) {
            return false;
        }
        $db = DBManagerFactory::getInstance();
        $sm = $db->quote($module);
        $sid = $db->quote($id);
        $trigger = $db->quote(self::SOURCES[$module][1]);
        if (self::findId("SELECT id FROM crmgl_journal_entries WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND event_trigger = '{$trigger}' AND status IN ('Draft', 'Reversed') AND deleted = 0 LIMIT 1") !== '') {
            throw new RuntimeException("A previous journal for {$module} {$id} requires reconciliation.");
        }
        if (self::findId("SELECT id FROM crmgl_journal_entries WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND event_trigger = '{$trigger}' AND status = 'Posted' AND deleted = 0 LIMIT 1") !== '') {
            return true;
        }
        return self::findId("SELECT id FROM crmgl_payments WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND status = 'Completed' AND journal_entry_id IS NOT NULL AND journal_entry_id <> '' AND deleted = 0 LIMIT 1") !== '';
    }

    public static function validatePayment($bean): void
    {
        $module = (string) ($bean->source_module ?? '');
        $id = (string) ($bean->source_id ?? '');
        $status = (string) ($bean->status ?? '');
        if ($module === 'ev_PackageSubscriptions' && in_array($status, array('Completed', 'Refunded'), true)
            && ($id === '' || (!self::hasRecordedEntry($module, $id) && !self::isLegacy($module, $id)))) {
            throw new RuntimeException('Record package payments against the event registrations, not the subscription.');
        }
        if (!self::supports($module) || $id === '' || !in_array($status, array('Completed', 'Refunded'), true)) {
            return;
        }
        if (self::isLegacy($module, $id)) {
            return;
        }
        $entryId = self::entryId($module, $id);
        if ($entryId === '' && self::hasRecordedEntry($module, $id)) {
            throw new RuntimeException('The combined journal is not posted; reconcile it before recording another payment.');
        }
        $gross = round((float) ($bean->gross_amount ?? 0), 2);
        $fee = round((float) ($bean->fee_amount ?? 0), 2);
        if ($gross <= 0 || $fee < 0 || $fee > $gross) {
            throw new RuntimeException('The payment amount must be positive and its fee must be between zero and the payment amount.');
        }
        if ($status === 'Refunded') {
            if ($entryId === '') {
                throw new RuntimeException('Cannot refund this payment until the complete combined journal entry has posted.');
            }
            return;
        }
        if ($entryId !== '') {
            throw new RuntimeException('The combined journal entry is already posted; an additional payment requires reconciliation.');
        }
        $source = self::source($module, $id);
        $db = DBManagerFactory::getInstance();
        $sm = $db->quote($module);
        $sid = $db->quote($id);
        $pid = $db->quote((string) ($bean->id ?? ''));
        $other = $db->getOne("SELECT COALESCE(SUM(gross_amount), 0) FROM crmgl_payments WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND status = 'Completed' AND deleted = 0 AND id <> '{$pid}'");
        if ($other === false || $other === null) {
            throw new RuntimeException('Could not calculate the completed payment total.');
        }
        if (round($other + $gross, 2) > $source['amount']) {
            throw new RuntimeException('Completed payments cannot exceed the source amount.');
        }
    }

    public static function assetCode(string $method): string
    {
        if ($method === 'Cash') {
            return '1010';
        }
        if ($method === 'Check') {
            return '1015';
        }
        if ($method === 'Comp') {
            return '5200';
        }
        return '1020';
    }

    public static function post(string $module, string $id, string $postingDate = ''): string
    {
        if (!self::supports($module) || $module === 'ev_PackageSubscriptions' || $id === '' || self::isLegacy($module, $id)) {
            return '';
        }
        $db = DBManagerFactory::getInstance();
        $sm = $db->quote($module);
        $sid = $db->quote($id);
        $table = self::SOURCES[$module][0];
        if (!$db->query('START TRANSACTION')) {
            throw new RuntimeException("Could not start the combined posting transaction for {$module} {$id}.");
        }
        try {
            $lock = $db->query("SELECT id FROM {$table} WHERE id = '{$sid}' AND deleted = 0 FOR UPDATE");
            if (!$lock || !$db->fetchByAssoc($lock)) {
                throw new RuntimeException("Cannot lock {$module} {$id} for posting.");
            }
            $existing = self::entryId($module, $id);
            if ($existing !== '') {
                $unlinked = self::findId("SELECT id FROM crmgl_payments WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND status = 'Completed' AND (journal_entry_id IS NULL OR journal_entry_id = '') AND deleted = 0 LIMIT 1");
                if ($unlinked !== '') {
                    throw new RuntimeException("An additional payment exists for {$module} {$id} after its journal was posted; reconcile it.");
                }
                self::commit($db);
                return $existing;
            }
            if (self::hasRecordedEntry($module, $id)) {
                throw new RuntimeException("A previous combined journal for {$module} {$id} requires reconciliation.");
            }
            if (self::isLegacy($module, $id)) {
                self::commit($db);
                return '';
            }
            $source = self::source($module, $id);
            $result = $db->query("SELECT id, name, payment_date, payment_method, gross_amount, fee_amount, date_modified FROM crmgl_payments WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND status = 'Completed' AND deleted = 0 ORDER BY date_modified, id FOR UPDATE");
            if (!$result) {
                throw new RuntimeException("Cannot read payments for {$module} {$id}.");
            }
            $payments = array();
            $total = 0.0;
            while ($row = $db->fetchByAssoc($result)) {
                $gross = round((float) $row['gross_amount'], 2);
                $fee = round((float) $row['fee_amount'], 2);
                if ($gross <= 0 || $fee < 0 || $fee > $gross) {
                    throw new RuntimeException("Invalid payment amount or fee for {$row['id']}.");
                }
                $total = round($total + $gross, 2);
                $payments[] = $row;
            }
            if ($total > $source['amount']) {
                throw new RuntimeException("Payments exceed the amount of {$module} {$id}; reconcile the payments.");
            }
            if ($total < $source['amount']) {
                self::commit($db);
                return '';
            }
            $memo = $module . ' ' . $source['name'];
            $lines = array();
            foreach ($payments as $payment) {
                $gross = round((float) $payment['gross_amount'], 2);
                $fee = round((float) $payment['fee_amount'], 2);
                $paymentMemo = 'Payment ' . $payment['name'] . ' (' . $payment['payment_method'] . ')';
                $lines[] = array('account_code' => self::assetCode((string) $payment['payment_method']), 'debit' => round($gross - $fee, 2), 'credit' => 0, 'fund_id' => $source['fund'], 'memo' => $paymentMemo);
                if ($fee > 0) {
                    $lines[] = array('account_code' => '5100', 'debit' => $fee, 'credit' => 0, 'fund_id' => $source['fund'], 'memo' => 'Processing fee: ' . $payment['name']);
                }
            }
            $revenue = round($total - $source['checkout_fee'], 2);
            if ($revenue > 0) {
                $lines[] = array('account_code' => $source['code'], 'debit' => 0, 'credit' => $revenue, 'fund_id' => $source['fund'], 'memo' => $memo);
            }
            if ($source['checkout_fee'] > 0) {
                $lines[] = array('account_code' => '4110', 'debit' => 0, 'credit' => $source['checkout_fee'], 'fund_id' => $source['fund'], 'memo' => 'Checkout fee: ' . $source['name']);
            }
            if ($postingDate === '') {
                $last = end($payments);
                foreach ($payments as $payment) {
                    if ($payment['date_modified'] === $last['date_modified'] && $payment['payment_date'] !== $last['payment_date']) {
                        throw new RuntimeException('Cannot determine the final payment date; re-save the final payment to retry posting.');
                    }
                }
                $postingDate = (string) $last['payment_date'];
            }
            $entryId = crmgl_JournalService::postEntry($module, $id, 'on_combined_payment', $postingDate, $memo, $lines, false);
            if ($entryId === '') {
                throw new RuntimeException("Could not post the combined journal for {$module} {$id}; check the GL log.");
            }
            $jid = $db->quote($entryId);
            foreach ($payments as $payment) {
                $pid = $db->quote((string) $payment['id']);
                if (!$db->query("UPDATE crmgl_payments SET journal_entry_id = '{$jid}' WHERE id = '{$pid}' AND deleted = 0")) {
                    throw new RuntimeException("Could not link payment {$payment['id']} to its journal.");
                }
            }
            self::commit($db);
            return $entryId;
        } catch (Throwable $e) {
            $db->query('ROLLBACK');
            $GLOBALS['log']->error('CRMPayments GL combined posting failed: ' . $e->getMessage());
            throw $e;
        }
    }

    private static function commit($db): void
    {
        if (!$db->query('COMMIT')) {
            throw new RuntimeException('Could not commit the combined posting transaction.');
        }
    }

    public static function refundAccount(string $module, string $id): array
    {
        $entryId = self::entryId($module, $id);
        if ($entryId === '') {
            throw new RuntimeException('Cannot refund before the combined journal has posted.');
        }
        $db = DBManagerFactory::getInstance();
        $jid = $db->quote($entryId);
        $line = $db->fetchOne("SELECT a.account_code, l.fund_id FROM crmgl_journal_lines l INNER JOIN crmgl_accounts a ON a.id = l.gl_account_id WHERE l.journal_entry_id = '{$jid}' AND l.deleted = 0 AND l.credit_amount > 0 LIMIT 1");
        if (!$line || empty($line['account_code'])) {
            throw new RuntimeException('Cannot determine the revenue account from the combined journal.');
        }
        return array('code' => (string) $line['account_code'], 'fund' => (string) ($line['fund_id'] ?? ''));
    }
}
