<?php
$viewdefs['crmgl_JournalEntries']['DetailView'] = array(
    'templateMeta' => array(
        'form' => array(
            'buttons' => array(
                'EDIT',
                'DUPLICATE',
                'DELETE',
                array(
                    'customCode' => '<input type="button" class="button" value="{$MOD.LBL_REVERSE_ENTRY}" onclick="if (confirm(\'Create and post a reversing journal entry in the current open period?\')) window.location=\'index.php?module=crmgl_JournalEntries&amp;action=reverse&amp;record={$fields.id.value}\';" />',
                ),
            ),
        ),
        'maxColumns' => '2',
        'widths' => array(array('label' => '10', 'field' => '30'), array('label' => '10', 'field' => '30')),
    ),
    'panels' => array(
        'default' => array(
            array('name', 'status'),
            array('posting_date', 'fiscal_period_name'),
            array('total_debit', 'total_credit'),
            array('source_module', 'source_id'),
            array('event_trigger', 'reversed_by_name'),
            array('assigned_user_name'),
            array('description'),
        ),
    ),
);
