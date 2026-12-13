<?php
$searchdefs['crmgl_Accounts'] = array(
    'templateMeta' => array('maxColumns' => '3', 'maxColumnsBasic' => '3', 'widths' => array('label' => '10', 'field' => '30')),
    'layout' => array(
        'basic_search' => array('account_code', 'name', 'account_type'),
        'advanced_search' => array('account_code', 'name', 'account_type', 'normal_balance', 'is_active'),
    ),
);
