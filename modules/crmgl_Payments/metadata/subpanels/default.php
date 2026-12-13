<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }
$subpanel_layout = array(
    'top_buttons' => array(
        array('widget_class' => 'SubPanelTopCreateButton'),
    ),
    'where' => '',
    'list_fields' => array(
        'name' => array('vname' => 'LBL_NAME', 'widget_class' => 'SubPanelDetailViewLink', 'width' => '18%', 'default' => true),
        'payment_date' => array('vname' => 'LBL_PAYMENT_DATE', 'width' => '14%', 'default' => true),
        'payment_method' => array('vname' => 'LBL_PAYMENT_METHOD', 'width' => '16%', 'default' => true),
        'gross_amount' => array('vname' => 'LBL_GROSS_AMOUNT', 'width' => '14%', 'default' => true),
        'net_amount' => array('vname' => 'LBL_NET_AMOUNT', 'width' => '14%', 'default' => true),
        'status' => array('vname' => 'LBL_STATUS', 'width' => '14%', 'default' => true),
        'edit_button' => array('vname' => 'LBL_EDIT_BUTTON', 'widget_class' => 'SubPanelEditButton', 'module' => 'crmgl_Payments', 'width' => '5%', 'default' => true),
    ),
);
