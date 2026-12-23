<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

require_once 'modules/crmgl_JournalEntries/crmgl_JournalService.php';
require_once 'modules/crmgl_Payments/crmgl_CombinedPaymentService.php';

class crmgl_SourceSyncHooks
{
    private static function normalizeMethod(?string $raw): string
    {
        $val = strtolower(trim((string) $raw));
        if ($val === '') {
            return 'Credit Card';
        }
        if (strpos($val, 'split') !== false) {
            return 'Split Tender';
        }
        if (strpos($val, 'cash') !== false) {
            return 'Cash';
        }
        if (strpos($val, 'check') !== false) {
            return 'Check';
        }
        if (strpos($val, 'ach') !== false || strpos($val, 'bank') !== false) {
            return 'ACH';
        }
        if (strpos($val, 'wire') !== false) {
            return 'Wire';
        }
        if (strpos($val, 'daf') !== false) {
            return 'DAF';
        }
        if (strpos($val, 'stock') !== false) {
            return 'Stock';
        }
        if (strpos($val, 'comp') !== false || strpos($val, 'waiv') !== false || strpos($val, 'in-kind') !== false) {
            return 'Comp';
        }
        return 'Credit Card';
    }

    private static function methodFromBean($bean): string
    {
        $raw = (string) ($bean->payment_method ?? '');
        if ($raw === '') {
            $raw = (string) ($bean->payment_gateway ?? '');
        }
        return self::normalizeMethod($raw);
    }

    private static function ensureAutoPayment(
        string $sourceModule,
        string $sourceId,
        float $amount,
        string $date,
        string $method,
        string $refNumber = '',
        string $contactId = '',
        string $accountId = ''
    ): void {
        if ($amount <= 0 || $sourceModule === '' || $sourceId === '') {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $sm = $db->quote($sourceModule);
        $sid = $db->quote($sourceId);
        $result = $db->query("SELECT id FROM crmgl_payments WHERE source_module = '{$sm}' AND source_id = '{$sid}' AND status = 'Completed' AND deleted = 0 LIMIT 1");
        if (!$result) {
            throw new RuntimeException("Cannot check existing payments for {$sourceModule} {$sourceId}.");
        }
        $existing = $db->fetchByAssoc($result);
        if ($existing || $method === 'Split Tender') {
            crmgl_CombinedPaymentService::post($sourceModule, $sourceId);
            return;
        }

        $pay = BeanFactory::newBean('crmgl_Payments');
        $pay->payment_date = substr(trim($date ?: gmdate('Y-m-d')), 0, 10);
        $pay->payment_method = $method;
        $pay->gross_amount = round($amount, 2);
        $pay->fee_amount = 0.00;
        $pay->reference_number = $refNumber;
        $pay->status = 'Completed';
        $pay->source_module = $sourceModule;
        $pay->source_id = $sourceId;
        $pay->contact_id = $contactId;
        $pay->account_id = $accountId;
        $pay->save();
    }

    // 1. AOS_Invoices
    public function onInvoiceSave(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->status ?? '');
        if (!in_array($status, array('Unpaid', 'Paid', 'Partially Paid'), true)) {
            return;
        }
        $total = round((float) ($bean->total_amount ?? 0), 2);
        if ($total <= 0) {
            return;
        }
        $date = (string) ($bean->invoice_date ?? substr((string) ($bean->date_entered ?? gmdate('Y-m-d')), 0, 10));
        $memo = 'Invoice ' . ($bean->number ?? $bean->name ?? $bean->id);

        crmgl_JournalService::postEntry(
            'AOS_Invoices',
            (string) $bean->id,
            'on_invoice_issued',
            $date,
            $memo,
            array(
                array('account_code' => '1100', 'debit' => $total, 'credit' => 0, 'memo' => $memo),
                array('account_code' => '4000', 'debit' => 0, 'credit' => $total, 'memo' => $memo),
            )
        );
    }

    // 2. CRMEvent: ev_Registrations (Tickets)
    public function onRegistrationSave(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->registration_status ?? '');
        if (!in_array($status, array('Confirmed', 'Paid', 'Checked In', 'Checked_In'), true)) {
            return;
        }
        $amount = round((float) ($bean->amount_paid ?? 0), 2);
        if ($amount <= 0) {
            return;
        }
        $date = substr((string) ($bean->date_entered ?? gmdate('Y-m-d')), 0, 10);
        $contactId = (string) (($bean->purchased_by_contact_id ?? '') ?: ($bean->contact_id ?? ''));
        self::ensureAutoPayment(
            'ev_Registrations',
            (string) $bean->id,
            $amount,
            $date,
            self::methodFromBean($bean),
            (string) ($bean->transaction_id ?? ''),
            $contactId
        );
    }

    public function onSubscriptionSave(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->subscription_status ?? '');
        if (!in_array($status, array('Confirmed', 'Active', 'Paid'), true)) {
            return;
        }
        $fee = round((float) ($bean->checkout_fee ?? 0), 2);
        if ($fee < 0) {
            throw new RuntimeException("Invalid checkout fee for package subscription {$bean->id}.");
        }
        if ($fee === 0.0) {
            return;
        }
        $amountPaid = round((float) ($bean->amount_paid ?? 0), 2);
        if ($amountPaid <= 0 || $fee > $amountPaid) {
            throw new RuntimeException("Invalid paid amount or checkout fee for package subscription {$bean->id}.");
        }
        $date = substr((string) ($bean->date_entered ?? gmdate('Y-m-d')), 0, 10);
        $memo = 'Package checkout fee ' . ($bean->name ?? $bean->id);

        crmgl_JournalService::postEntry(
            'ev_PackageSubscriptions',
            (string) $bean->id,
            'on_package_checkout_fee',
            $date,
            $memo,
            array(
                array('account_code' => crmgl_CombinedPaymentService::assetCode(self::methodFromBean($bean)), 'debit' => $fee, 'credit' => 0, 'memo' => $memo),
                array('account_code' => '4110', 'debit' => 0, 'credit' => $fee, 'memo' => $memo),
            )
        );
    }

    // 4. CRMFund: fr_Donations (Donations)
    public function onDonationSave(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->status ?? 'Completed');
        if ($status !== 'Completed') {
            return;
        }
        $amount = round((float) ($bean->amount ?? 0), 2);
        if ($amount <= 0) {
            return;
        }
        $date = substr((string) ($bean->date_received ?: gmdate('Y-m-d')), 0, 10);
        if (($bean->gift_type ?? '') === 'Pledge Payment') {
            if (crmgl_JournalService::entryExists('fr_Donations', (string) $bean->id, 'on_donation_completed')) {
                $GLOBALS['log']->error("CRMPayments GL: Pledge payment donation {$bean->id} has an existing donation revenue entry; reconcile it before posting the payment.");
                return;
            }
        }
        self::ensureAutoPayment(
            'fr_Donations',
            (string) $bean->id,
            $amount,
            $date,
            self::methodFromBean($bean),
            (string) ($bean->transaction_id ?? ''),
            (string) ($bean->contact_id ?? ''),
            (string) ($bean->account_id ?? '')
        );
    }

    // 5. CRMFund: fr_Pledges (Pledges)
    public function onPledgeSave(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->status ?? '');
        if (!in_array($status, array('Active', 'Completed'), true)) {
            return;
        }
        $commitment = round((float) ($bean->total_commitment ?? 0), 2);
        if ($commitment <= 0) {
            return;
        }
        $date = substr((string) ($bean->start_date ?: gmdate('Y-m-d')), 0, 10);
        $fundId = (string) ($bean->fund_id ?? '');
        $memo = 'Pledge Commitment ' . ($bean->name ?? $bean->id);

        crmgl_JournalService::postEntry(
            'fr_Pledges',
            (string) $bean->id,
            'on_pledge_committed',
            $date,
            $memo,
            array(
                array('account_code' => '1150', 'debit' => $commitment, 'credit' => 0, 'fund_id' => $fundId, 'memo' => $memo),
                array('account_code' => '4210', 'debit' => 0, 'credit' => $commitment, 'fund_id' => $fundId, 'memo' => $memo),
            )
        );
    }

    // 6. CRMFund: fr_Memberships (Memberships)
    public function onMembershipSave(&$bean, $event, $arguments)
    {
        $status = (string) ($bean->membership_status ?? '');
        if ($status !== 'Active') {
            return;
        }
        // Avoid double-counting if this membership is already linked to a CRMFund Donation
        if (!empty($bean->donation_id)) {
            return;
        }
        if (empty($bean->level_id)) {
            return;
        }

        $db = DBManagerFactory::getInstance();
        $lid = $db->quote((string) $bean->level_id);
        $dues = round((float) $db->getOne("SELECT dues_amount FROM fr_membership_levels WHERE id = '{$lid}' AND deleted = 0"), 2);
        if ($dues <= 0) {
            return;
        }

        $date = substr((string) ($bean->start_date ?: gmdate('Y-m-d')), 0, 10);
        self::ensureAutoPayment(
            'fr_Memberships',
            (string) $bean->id,
            $dues,
            $date,
            self::methodFromBean($bean),
            '',
            (string) ($bean->contact_id ?? '')
        );
    }
}
