<?php
$viewdefs['crmgl_Accounts']['EditView'] = array(
    'templateMeta' => array(
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('account_code', 'name'),
            array('account_type', 'normal_balance'),
            array('fund_name', 'is_active'),
            array('assigned_user_name'),
            array('description'),
        ),
    ),
);
