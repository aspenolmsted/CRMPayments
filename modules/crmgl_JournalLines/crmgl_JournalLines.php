<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class crmgl_JournalLines extends Basic
{
    public $new_schema = true;
    public $module_dir = 'crmgl_JournalLines';
    public $object_name = 'crmgl_JournalLines';
    public $table_name = 'crmgl_journal_lines';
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

    public $journal_entry_id;
    public $journal_entry_name;
    public $line_number;
    public $gl_account_id;
    public $gl_account_name;
    public $debit_amount;
    public $credit_amount;
    public $fund_id;
    public $fund_name;
    public $line_memo;

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }
}
