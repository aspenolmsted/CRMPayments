<?php
$dictionary['Contact']['fields']['crmgl_payments'] = array(
    'name' => 'crmgl_payments',
    'type' => 'link',
    'relationship' => 'contacts_crmgl_payments',
    'source' => 'non-db',
    'vname' => 'LBL_CRMGL_PAYMENTS',
);
$dictionary['Contact']['relationships']['contacts_crmgl_payments'] = array(
    'lhs_module' => 'Contacts',
    'lhs_table' => 'contacts',
    'lhs_key' => 'id',
    'rhs_module' => 'crmgl_Payments',
    'rhs_table' => 'crmgl_payments',
    'rhs_key' => 'contact_id',
    'relationship_type' => 'one-to-many',
);
