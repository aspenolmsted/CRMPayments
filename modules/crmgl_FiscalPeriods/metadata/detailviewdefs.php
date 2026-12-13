<?php
$viewdefs['crmgl_FiscalPeriods']['DetailView'] = array(
    'templateMeta' => array(
        'form' => array('buttons' => array('EDIT', 'DUPLICATE', 'DELETE')),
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
