<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }
$subpanel_layout = array(
    'top_buttons' => array(),
    'where' => '',
    'list_fields' => array(
        'name' => array('vname' => 'LBL_NAME', 'widget_class' => 'SubPanelDetailViewLink', 'width' => '22%', 'default' => true),
        'posting_date' => array('vname' => 'LBL_POSTING_DATE', 'width' => '14%', 'default' => true),
        'event_trigger' => array('vname' => 'LBL_EVENT_TRIGGER', 'width' => '18%', 'default' => true),
        'total_debit' => array('vname' => 'LBL_TOTAL_DEBIT', 'width' => '15%', 'default' => true),
        'total_credit' => array('vname' => 'LBL_TOTAL_CREDIT', 'width' => '15%', 'default' => true),
        'status' => array('vname' => 'LBL_STATUS', 'width' => '16%', 'default' => true),
    ),
);
