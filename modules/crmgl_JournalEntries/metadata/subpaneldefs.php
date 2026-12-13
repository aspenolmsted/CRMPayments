<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }
$layout_defs['crmgl_JournalEntries'] = array(
    'subpanel_setup' => array(
        'journal_lines' => array(
            'order' => 10,
            'module' => 'crmgl_JournalLines',
            'subpanel_name' => 'default',
            'sort_order' => 'asc',
            'sort_by' => 'line_number',
            'title_key' => 'LBL_JOURNAL_LINES',
            'get_subpanel_data' => 'journal_lines',
            'top_buttons' => array(
                array('widget_class' => 'SubPanelTopCreateButton'),
            ),
        ),
    ),
);
