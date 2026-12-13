<?php
$viewdefs['crmgl_Accounts']['DetailView'] = array(
    'templateMeta' => array(
        'form' => array('buttons' => array('EDIT', 'DUPLICATE', 'DELETE')),
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('account_code', 'name'),
            array('account_type', 'normal_balance'),
            array('fund_name', 'is_active'),
            array('current_balance', 'assigned_user_name'),
            array('description'),
        ),
    ),
);
