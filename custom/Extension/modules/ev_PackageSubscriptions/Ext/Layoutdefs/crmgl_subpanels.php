<?php
$layout_defs['ev_PackageSubscriptions']['subpanel_setup']['crmgl_payments'] = array(
    'order' => 95,
    'module' => 'crmgl_Payments',
    'subpanel_name' => 'default',
    'sort_order' => 'desc',
    'sort_by' => 'payment_date',
    'title_key' => 'LBL_CRMGL_PAYMENTS',
    'get_subpanel_data' => 'function:getPaymentsSql',
    'function_parameters' => array(
        'import_function_file' => 'modules/crmgl_Payments/crmgl_SubpanelHelper.php',
        'import_function_class' => 'crmgl_SubpanelHelper',
    ),
    'top_buttons' => array(
        array('widget_class' => 'SubPanelTopCreateButton'),
    ),
);

$layout_defs['ev_PackageSubscriptions']['subpanel_setup']['crmgl_journal_entries'] = array(
    'order' => 96,
    'module' => 'crmgl_JournalEntries',
    'subpanel_name' => 'default',
    'sort_order' => 'desc',
    'sort_by' => 'posting_date',
    'title_key' => 'LBL_CRMGL_JOURNAL_ENTRIES',
    'get_subpanel_data' => 'function:getJournalEntriesSql',
    'function_parameters' => array(
        'import_function_file' => 'modules/crmgl_Payments/crmgl_SubpanelHelper.php',
        'import_function_class' => 'crmgl_SubpanelHelper',
    ),
    'top_buttons' => array(),
);
