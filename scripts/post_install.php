<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

function post_install()
{
    global $db;

    require_once 'modules/crmgl_Payments/CRMGLMenuInstaller.php';
    require_once 'modules/crmgl_Payments/CRMGLReportInstaller.php';

    echo CRMGLMenuInstaller::install() . PHP_EOL;
    $reportResult = CRMGLReportInstaller::install();
    echo $reportResult['message'] . PHP_EOL;

    $accounts = array(
        array('1000', 'Operating Checking', 'Asset', 'Debit'),
        array('1010', 'Undeposited Cash', 'Asset', 'Debit'),
        array('1015', 'Undeposited Checks', 'Asset', 'Debit'),
        array('1020', 'Payment Gateway Clearing', 'Asset', 'Debit'),
        array('1100', 'Accounts Receivable', 'Asset', 'Debit'),
        array('1150', 'Pledges Receivable', 'Asset', 'Debit'),
        array('1200', 'Unbilled Clearing', 'Asset', 'Debit'),
        array('2300', 'Deferred Ticket Revenue', 'Liability', 'Credit'),
        array('2310', 'Deferred Subscription Revenue', 'Liability', 'Credit'),
        array('2320', 'Unearned Membership Dues', 'Liability', 'Credit'),
        array('4000', 'Invoice Sales & Service Revenue', 'Revenue', 'Credit'),
        array('4100', 'Event Ticket Revenue', 'Revenue', 'Credit'),
        array('4110', 'Event Checkout Fee Revenue', 'Revenue', 'Credit'),
        array('4200', 'Contributed Donation Revenue', 'Revenue', 'Credit'),
        array('4210', 'Pledge Revenue', 'Revenue', 'Credit'),
        array('4300', 'Package Subscription Revenue', 'Revenue', 'Credit'),
        array('4400', 'Membership Dues Revenue', 'Revenue', 'Credit'),
        array('5100', 'Merchant & Gateway Processing Fees', 'Expense', 'Debit'),
        array('5200', 'Comps, Discounts & Waivers', 'Expense', 'Debit'),
    );

    foreach ($accounts as $acct) {
        $code = $db->quote($acct[0]);
        $exists = $db->getOne("SELECT id FROM crmgl_accounts WHERE account_code = '{$code}' AND deleted = 0");
        if ($exists) {
            continue;
        }
        $bean = BeanFactory::newBean('crmgl_Accounts');
        $bean->account_code = $acct[0];
        $bean->name = $acct[1];
        $bean->account_type = $acct[2];
        $bean->normal_balance = $acct[3];
        $bean->is_active = 1;
        $bean->current_balance = 0;
        $bean->save();
    }

    // Seed current calendar month fiscal period as Open
    $periodName = gmdate('Y-m');
    $pEsc = $db->quote($periodName);
    $pExists = $db->getOne("SELECT id FROM crmgl_fiscal_periods WHERE name = '{$pEsc}' AND deleted = 0");
    if (!$pExists) {
        $fp = BeanFactory::newBean('crmgl_FiscalPeriods');
        $fp->name = $periodName;
        $fp->start_date = gmdate('Y-m-01');
        $fp->end_date = gmdate('Y-m-t');
        $fp->period_status = 'Open';
        $fp->save();
    }

    $exists = $db->getOne("SELECT id FROM schedulers WHERE job = 'function::crmpaymentsLicenseValidation' AND deleted = 0");
    if (!$exists) {
        $scheduler = BeanFactory::newBean('Schedulers');
        $scheduler->name = 'CRMPayments License Validation';
        $scheduler->job = 'function::crmpaymentsLicenseValidation';
        $scheduler->date_time_start = '2015-01-01 00:00:00';
        $scheduler->date_time_end = null;
        $scheduler->job_interval = '0::3::*::*::*';
        $scheduler->status = 'Active';
        $scheduler->catch_up = 0;
        $scheduler->save();
    }
}
