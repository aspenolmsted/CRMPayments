<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class crmgl_Payments extends Basic
{
    public $new_schema = true;
    public $module_dir = 'crmgl_Payments';
    public $object_name = 'crmgl_Payments';
    public $table_name = 'crmgl_payments';
    public $importable = true;

    public $id;
    public $name;
    public $date_entered;
    public $date_modified;
    public $modified_user_id;
    public $modified_by_name;
    public $created_by;
    public $created_by_name;
    public $description;
    public $deleted;
    public $assigned_user_id;
    public $assigned_user_name;

    public $payment_date;
    public $payment_method;
    public $gross_amount;
    public $fee_amount;
    public $net_amount;
    public $currency_id;
    public $reference_number;
    public $deposit_batch_id;
    public $status;
    public $source_module;
    public $source_id;
    public $contact_id;
    public $contact_name;
    public $account_id;
    public $account_name;
    public $parent_payment_id;
    public $journal_entry_id;
    public $journal_entry_name;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
