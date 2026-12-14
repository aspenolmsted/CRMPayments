<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$app_list_strings['moduleList']['crmgl_Accounts'] = 'GL Accounts';
$app_list_strings['moduleList']['crmgl_FiscalPeriods'] = 'Fiscal Periods';
$app_list_strings['moduleList']['crmgl_Payments'] = 'Payments';
$app_list_strings['moduleList']['crmgl_JournalEntries'] = 'Journal Entries';
$app_list_strings['moduleList']['crmgl_JournalLines'] = 'Journal Lines';

$app_list_strings['moduleListSingular']['crmgl_Accounts'] = 'GL Account';
$app_list_strings['moduleListSingular']['crmgl_FiscalPeriods'] = 'Fiscal Period';
$app_list_strings['moduleListSingular']['crmgl_Payments'] = 'Payment';
$app_list_strings['moduleListSingular']['crmgl_JournalEntries'] = 'Journal Entry';
$app_list_strings['moduleListSingular']['crmgl_JournalLines'] = 'Journal Line';

$app_strings['LBL_GROUPTAB_CRMPAYMENTS'] = 'CRMPayments';

$app_list_strings['crmgl_account_type_list'] = array(
    'Asset' => 'Asset',
    'Liability' => 'Liability',
    'Equity' => 'Equity',
    'Revenue' => 'Revenue',
    'Expense' => 'Expense',
);

$app_list_strings['crmgl_normal_balance_list'] = array(
    'Debit' => 'Debit',
    'Credit' => 'Credit',
);

$app_list_strings['crmgl_period_status_list'] = array(
    'Open' => 'Open',
    'Closed' => 'Closed',
    'Locked' => 'Locked',
);

$app_list_strings['crmgl_payment_method_list'] = array(
    'Cash' => 'Cash',
    'Check' => 'Check',
    'Credit Card' => 'Credit Card',
    'ACH' => 'ACH / Bank Transfer',
    'Wire' => 'Wire Transfer',
    'DAF' => 'Donor-Advised Fund (DAF)',
    'Stock' => 'Stock / Securities',
    'Comp' => 'Comp / Waived',
);

$app_list_strings['crmgl_source_payment_method_list'] = array(
    '' => '',
    'Cash' => 'Cash',
    'Check' => 'Check',
    'Credit Card' => 'Credit Card',
    'ACH' => 'ACH / Bank Transfer',
    'Wire' => 'Wire Transfer',
    'DAF' => 'Donor-Advised Fund (DAF)',
    'Stock' => 'Stock / Securities',
    'Comp' => 'Comp / Waived',
    'Split Tender' => 'Split Tender (add payments manually)',
);

$app_list_strings['crmgl_payment_status_list'] = array(
    'Pending' => 'Pending',
    'Completed' => 'Completed',
    'Failed' => 'Failed',
    'Refunded' => 'Refunded',
);

$app_list_strings['crmgl_journal_status_list'] = array(
    'Draft' => 'Draft',
    'Posted' => 'Posted',
    'Reversed' => 'Reversed',
);

$app_list_strings['crmgl_source_module_list'] = array(
    '' => '-- Manual / None --',
    'AOS_Invoices' => 'Invoice',
    'ev_Registrations' => 'Ticket Registration',
    'ev_PackageSubscriptions' => 'Package Subscription',
    'fr_Donations' => 'Donation',
    'fr_Pledges' => 'Pledge',
    'fr_Memberships' => 'Membership',
    'crmgl_Payments' => 'Payment',
);
