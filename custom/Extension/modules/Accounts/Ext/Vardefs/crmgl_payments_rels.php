<?php
$dictionary['Account']['fields']['crmgl_payments'] = array(
    'name' => 'crmgl_payments',
    'type' => 'link',
    'relationship' => 'accounts_crmgl_payments',
    'source' => 'non-db',
    'vname' => 'LBL_CRMGL_PAYMENTS',
);
$dictionary['Account']['relationships']['accounts_crmgl_payments'] = array(
    'lhs_module' => 'Accounts',
    'lhs_table' => 'accounts',
    'lhs_key' => 'id',
    'rhs_module' => 'crmgl_Payments',
    'rhs_table' => 'crmgl_payments',
    'rhs_key' => 'account_id',
    'relationship_type' => 'one-to-many',
);
