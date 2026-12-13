<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class crmgl_FiscalPeriods extends Basic
{
    public $new_schema = true;
    public $module_dir = 'crmgl_FiscalPeriods';
    public $object_name = 'crmgl_FiscalPeriods';
    public $table_name = 'crmgl_fiscal_periods';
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

    public $start_date;
    public $end_date;
    public $period_status;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
