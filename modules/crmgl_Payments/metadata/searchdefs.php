<?php
$searchdefs['crmgl_Payments'] = array(
    'templateMeta' => array('maxColumns' => '3', 'maxColumnsBasic' => '3', 'widths' => array('label' => '10', 'field' => '30')),
    'layout' => array(
        'basic_search' => array('name', 'payment_method', 'status', 'reference_number'),
        'advanced_search' => array('name', 'payment_date', 'payment_method', 'status', 'source_module', 'deposit_batch_id', 'contact_name'),
    ),
);
