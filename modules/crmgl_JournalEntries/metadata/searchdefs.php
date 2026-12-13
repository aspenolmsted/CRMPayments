<?php
$searchdefs['crmgl_JournalEntries'] = array(
    'templateMeta' => array('maxColumns' => '3', 'maxColumnsBasic' => '3', 'widths' => array('label' => '10', 'field' => '30')),
    'layout' => array(
        'basic_search' => array('name', 'source_module', 'status'),
        'advanced_search' => array('name', 'posting_date', 'source_module', 'event_trigger', 'status', 'fiscal_period_name'),
    ),
);
