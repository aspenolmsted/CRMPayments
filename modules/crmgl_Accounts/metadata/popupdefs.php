<?php
$popupMeta = array(
    'moduleMain' => 'crmgl_Accounts',
    'varName' => 'crmgl_Accounts',
    'orderBy' => 'account_code',
    'whereClauses' => array('account_code' => 'crmgl_accounts.account_code', 'name' => 'crmgl_accounts.name'),
    'searchInputs' => array('account_code', 'name', 'account_type'),
    'listviewdefs' => array(
        'ACCOUNT_CODE' => array('width' => '20%', 'label' => 'LBL_ACCOUNT_CODE', 'default' => true, 'link' => true),
        'NAME' => array('width' => '45%', 'label' => 'LBL_NAME', 'default' => true, 'link' => true),
        'ACCOUNT_TYPE' => array('width' => '20%', 'label' => 'LBL_ACCOUNT_TYPE', 'default' => true),
        'NORMAL_BALANCE' => array('width' => '15%', 'label' => 'LBL_NORMAL_BALANCE', 'default' => true),
    ),
);
