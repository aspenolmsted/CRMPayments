<?php
$viewdefs['crmgl_JournalEntries']['EditView'] = array(
    'templateMeta' => array(
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('name', 'status'),
            array('posting_date', 'fiscal_period_name'),
            array('source_module', 'source_id'),
            array('event_trigger', 'assigned_user_name'),
            array('description'),
        ),
    ),
);
