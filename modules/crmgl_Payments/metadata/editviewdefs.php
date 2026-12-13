<?php
$viewdefs['crmgl_Payments']['EditView'] = array(
    'templateMeta' => array(
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('name', 'status'),
            array('payment_date', 'payment_method'),
            array('gross_amount', 'fee_amount'),
            array('reference_number', 'deposit_batch_id'),
            array('source_module', 'source_id'),
            array('contact_name', 'account_name'),
            array('assigned_user_name'),
            array('description'),
        ),
    ),
);
