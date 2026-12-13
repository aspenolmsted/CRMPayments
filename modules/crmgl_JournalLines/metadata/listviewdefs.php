<?php
$listViewDefs['crmgl_JournalLines'] = array(
    'JOURNAL_ENTRY_NAME' => array('width' => '20%', 'label' => 'LBL_JOURNAL_ENTRY_NAME', 'id' => 'JOURNAL_ENTRY_ID', 'module' => 'crmgl_JournalEntries', 'default' => true, 'link' => true),
    'LINE_NUMBER' => array('width' => '8%', 'label' => 'LBL_LINE_NUMBER', 'default' => true),
    'GL_ACCOUNT_NAME' => array('width' => '24%', 'label' => 'LBL_GL_ACCOUNT_NAME', 'id' => 'GL_ACCOUNT_ID', 'module' => 'crmgl_Accounts', 'default' => true, 'link' => true),
    'DEBIT_AMOUNT' => array('width' => '14%', 'label' => 'LBL_DEBIT_AMOUNT', 'default' => true),
    'CREDIT_AMOUNT' => array('width' => '14%', 'label' => 'LBL_CREDIT_AMOUNT', 'default' => true),
    'LINE_MEMO' => array('width' => '20%', 'label' => 'LBL_LINE_MEMO', 'default' => true),
);
