<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }
$subpanel_layout = array(
    'top_buttons' => array(
        array('widget_class' => 'SubPanelTopCreateButton'),
    ),
    'where' => '',
    'list_fields' => array(
        'line_number' => array('vname' => 'LBL_LINE_NUMBER', 'width' => '8%', 'default' => true),
        'gl_account_name' => array('vname' => 'LBL_GL_ACCOUNT_NAME', 'module' => 'crmgl_Accounts', 'widget_class' => 'SubPanelDetailViewLink', 'target_record_key' => 'gl_account_id', 'target_module' => 'crmgl_Accounts', 'width' => '26%', 'default' => true),
        'debit_amount' => array('vname' => 'LBL_DEBIT_AMOUNT', 'width' => '15%', 'default' => true),
        'credit_amount' => array('vname' => 'LBL_CREDIT_AMOUNT', 'width' => '15%', 'default' => true),
        'fund_name' => array('vname' => 'LBL_FUND_NAME', 'module' => 'fr_Funds', 'widget_class' => 'SubPanelDetailViewLink', 'target_record_key' => 'fund_id', 'target_module' => 'fr_Funds', 'width' => '16%', 'default' => true),
        'line_memo' => array('vname' => 'LBL_LINE_MEMO', 'width' => '15%', 'default' => true),
        'edit_button' => array('vname' => 'LBL_EDIT_BUTTON', 'widget_class' => 'SubPanelEditButton', 'module' => 'crmgl_JournalLines', 'width' => '5%', 'default' => true),
    ),
);
