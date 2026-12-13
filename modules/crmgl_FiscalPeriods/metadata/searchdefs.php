<?php
$searchdefs['crmgl_FiscalPeriods'] = array(
    'templateMeta' => array('maxColumns' => '3', 'maxColumnsBasic' => '3', 'widths' => array('label' => '10', 'field' => '30')),
    'layout' => array(
        'basic_search' => array('name', 'period_status'),
        'advanced_search' => array('name', 'period_status', 'start_date', 'end_date'),
    ),
);
