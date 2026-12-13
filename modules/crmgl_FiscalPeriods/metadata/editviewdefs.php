<?php
$viewdefs['crmgl_FiscalPeriods']['EditView'] = array(
    'templateMeta' => array(
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('name', 'period_status'),
            array('start_date', 'end_date'),
            array('assigned_user_name'),
            array('description'),
        ),
    ),
);
