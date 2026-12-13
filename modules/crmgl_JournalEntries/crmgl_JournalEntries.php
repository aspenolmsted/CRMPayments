<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class crmgl_JournalEntries extends Basic
{
    public $new_schema = true;
    public $module_dir = 'crmgl_JournalEntries';
    public $object_name = 'crmgl_JournalEntries';
    public $table_name = 'crmgl_journal_entries';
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

    public $posting_date;
    public $fiscal_period_id;
    public $fiscal_period_name;
    public $status;
    public $source_module;
    public $source_id;
    public $event_trigger;
    public $total_debit;
    public $total_credit;
    public $reversed_by_id;
    public $reversed_by_name;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
