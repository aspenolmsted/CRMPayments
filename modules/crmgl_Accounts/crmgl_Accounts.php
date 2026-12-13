<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class crmgl_Accounts extends Basic
{
    public $new_schema = true;
    public $module_dir = 'crmgl_Accounts';
    public $object_name = 'crmgl_Accounts';
    public $table_name = 'crmgl_accounts';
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

    public $account_code;
    public $account_type;
    public $normal_balance;
    public $fund_id;
    public $fund_name;
    public $is_active;
    public $current_balance;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
