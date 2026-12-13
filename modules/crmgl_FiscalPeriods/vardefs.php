<?php
if (!defined('sugarEntry') || !sugarEntry) { die('Not A Valid Entry Point'); }

$dictionary['crmgl_FiscalPeriods'] = array(
    'table' => 'crmgl_fiscal_periods',
    'audited' => true,
    'inline_edit' => true,
    'duplicate_merge' => false,
    'fields' => array(
        'start_date' => array(
            'name' => 'start_date',
            'vname' => 'LBL_START_DATE',
            'type' => 'date',
            'required' => true,
            'audited' => true,
        ),
        'end_date' => array(
            'name' => 'end_date',
            'vname' => 'LBL_END_DATE',
            'type' => 'date',
            'required' => true,
            'audited' => true,
        ),
        'period_status' => array(
            'name' => 'period_status',
            'vname' => 'LBL_PERIOD_STATUS',
            'type' => 'enum',
            'options' => 'crmgl_period_status_list',
            'len' => 32,
            'required' => true,
            'default' => 'Open',
            'audited' => true,
        ),
        'journal_entries' => array(
            'name' => 'journal_entries',
            'type' => 'link',
            'relationship' => 'crmgl_fiscal_periods_journal_entries',
            'source' => 'non-db',
            'vname' => 'LBL_JOURNAL_ENTRIES',
        ),
    ),
    'relationships' => array(
        'crmgl_fiscal_periods_journal_entries' => array(
            'lhs_module' => 'crmgl_FiscalPeriods',
            'lhs_table' => 'crmgl_fiscal_periods',
            'lhs_key' => 'id',
            'rhs_module' => 'crmgl_JournalEntries',
            'rhs_table' => 'crmgl_journal_entries',
            'rhs_key' => 'fiscal_period_id',
            'relationship_type' => 'one-to-many',
        ),
    ),
    'indices' => array(
        array(
            'name' => 'idx_crmgl_periods_dates',
            'type' => 'index',
            'fields' => array('start_date', 'end_date', 'period_status', 'deleted'),
        ),
    ),
    'optimistic_locking' => true,
    'unified_search' => true,
);

VardefManager::createVardef('crmgl_FiscalPeriods', 'crmgl_FiscalPeriods', array('basic', 'assignable'));
