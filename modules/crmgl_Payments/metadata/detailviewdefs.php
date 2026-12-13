<?php
$viewdefs['crmgl_Payments']['DetailView'] = array(
    'templateMeta' => array(
        'form' => array('buttons' => array('EDIT', 'DUPLICATE', 'DELETE')),
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('name', 'status'),
            array('payment_date', 'payment_method'),
            array('gross_amount', 'fee_amount'),
            array('net_amount', 'reference_number'),
            array('source_module', 'source_id'),
            array('contact_name', 'account_name'),
            array('deposit_batch_id', 'journal_entry_name'),
            array('assigned_user_name'),
            array('description'),
        ),
    ),
);
