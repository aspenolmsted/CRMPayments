<?php
$layout_defs['Accounts']['subpanel_setup']['crmgl_payments'] = array(
    'order' => 120,
    'module' => 'crmgl_Payments',
    'subpanel_name' => 'default',
    'sort_order' => 'desc',
    'sort_by' => 'payment_date',
    'title_key' => 'LBL_CRMGL_PAYMENTS',
    'get_subpanel_data' => 'crmgl_payments',
    'top_buttons' => array(
        array('widget_class' => 'SubPanelTopCreateButton'),
    ),
);
