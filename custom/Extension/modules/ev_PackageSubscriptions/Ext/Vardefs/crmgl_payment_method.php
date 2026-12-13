<?php
$dictionary['ev_PackageSubscriptions']['fields']['payment_method'] = array(
    'name' => 'payment_method',
    'vname' => 'LBL_CRMGL_PAYMENT_METHOD',
    'type' => 'enum',
    'options' => 'crmgl_source_payment_method_list',
    'len' => 50,
    'default' => '',
    'comment' => 'Tender used; Split Tender suppresses the auto-created Payment',
);
