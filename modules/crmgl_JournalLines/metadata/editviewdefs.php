<?php
$viewdefs['crmgl_JournalLines']['EditView'] = array(
    'templateMeta' => array(
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('journal_entry_name', 'line_number'),
            array('gl_account_name', 'fund_name'),
            array('debit_amount', 'credit_amount'),
            array('line_memo'),
        ),
    ),
);
