<?php

$manifest = array(
    'acceptable_sugar_versions' => array(
        'regex_matches' => array(
            '^6\.5\.[0-9]+$',
            '^7\.[0-9]+\.[0-9]+$',
            '^8\.[0-9]+\.[0-9]+$',
        ),
    ),
    'acceptable_sugar_flavors' => array(
        'CE',
        'PRO',
        'ENT',
    ),
    'readme' => 'README.md',
    'key' => 'crmpay_payments_gl',
    'author' => 'Aspen Olmsted',
    'description' => 'Lightweight Payments and Double-Entry General Ledger (GL) extension for SuiteCRM integrating AOS_Invoices, CRMEvent (ev_Registrations, ev_PackageSubscriptions), and CRMFund (fr_Donations, fr_Pledges, fr_Memberships).',
    'icon' => '',
    'is_uninstallable' => true,
    'name' => 'CRMPayments & GL',
    'published_date' => '2026-12-22 12:00:00',
    'type' => 'module',
    'version' => '1.0.1',
    'remove_tables' => 'prompt',
);

$installdefs = array(
    'id' => 'crmpay_payments_gl',

    // 1. Register Custom Beans & Modules
    'beans' => array(
        array(
            'module' => 'crmgl_Accounts',
            'class' => 'crmgl_Accounts',
            'path' => 'modules/crmgl_Accounts/crmgl_Accounts.php',
            'tab' => true,
        ),
        array(
            'module' => 'crmgl_FiscalPeriods',
            'class' => 'crmgl_FiscalPeriods',
            'path' => 'modules/crmgl_FiscalPeriods/crmgl_FiscalPeriods.php',
            'tab' => true,
        ),
        array(
            'module' => 'crmgl_Payments',
            'class' => 'crmgl_Payments',
            'path' => 'modules/crmgl_Payments/crmgl_Payments.php',
            'tab' => true,
        ),
        array(
            'module' => 'crmgl_JournalEntries',
            'class' => 'crmgl_JournalEntries',
            'path' => 'modules/crmgl_JournalEntries/crmgl_JournalEntries.php',
            'tab' => true,
        ),
        array(
            'module' => 'crmgl_JournalLines',
            'class' => 'crmgl_JournalLines',
            'path' => 'modules/crmgl_JournalLines/crmgl_JournalLines.php',
            'tab' => false,
        ),
    ),

    // 2. Copy Module Directories & Custom Extensions
    'copy' => array(
        array(
            'from' => '<basepath>/modules/crmgl_Accounts',
            'to' => 'modules/crmgl_Accounts',
        ),
        array(
            'from' => '<basepath>/modules/crmgl_FiscalPeriods',
            'to' => 'modules/crmgl_FiscalPeriods',
        ),
        array(
            'from' => '<basepath>/modules/crmgl_Payments',
            'to' => 'modules/crmgl_Payments',
        ),
        array(
            'from' => '<basepath>/modules/crmgl_JournalEntries',
            'to' => 'modules/crmgl_JournalEntries',
        ),
        array(
            'from' => '<basepath>/modules/crmgl_JournalLines',
            'to' => 'modules/crmgl_JournalLines',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Contacts',
            'to' => 'custom/Extension/modules/Contacts',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Accounts',
            'to' => 'custom/Extension/modules/Accounts',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/AOS_Invoices',
            'to' => 'custom/Extension/modules/AOS_Invoices',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/ev_Registrations',
            'to' => 'custom/Extension/modules/ev_Registrations',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/ev_PackageSubscriptions',
            'to' => 'custom/Extension/modules/ev_PackageSubscriptions',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/fr_Donations',
            'to' => 'custom/Extension/modules/fr_Donations',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/fr_Pledges',
            'to' => 'custom/Extension/modules/fr_Pledges',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/fr_Memberships',
            'to' => 'custom/Extension/modules/fr_Memberships',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration',
            'to' => 'custom/Extension/modules/Administration',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Schedulers',
            'to' => 'custom/Extension/modules/Schedulers',
        ),
    ),

    // 3. Application Language & Dropdown Lists
    'language' => array(
        array(
            'from' => '<basepath>/custom/Extension/application/Ext/Language/en_us.crmgl_payments.php',
            'to_module' => 'application',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration/Ext/Language/en_us.crmpayments_license.php',
            'to_module' => 'Administration',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Schedulers/Ext/Language/en_us.crmpayments_license.php',
            'to_module' => 'Schedulers',
            'language' => 'en_us',
        ),
    ),

    // 4. Logic Hooks (Core GL Guardrails + Source Module Automation)
    'logic_hooks' => array(
        // Payments hooks
        array(
            'module' => 'crmgl_Payments',
            'hook' => 'before_save',
            'order' => 10,
            'description' => 'Validate payment defaults, net amount, and immutability once posted',
            'file' => 'modules/crmgl_Payments/crmgl_PaymentHooks.php',
            'class' => 'crmgl_PaymentHooks',
            'function' => 'beforeSavePayment',
        ),
        array(
            'module' => 'crmgl_Payments',
            'hook' => 'after_save',
            'order' => 10,
            'description' => 'Generate balanced GL journal entry and update parent balance on payment save',
            'file' => 'modules/crmgl_Payments/crmgl_PaymentHooks.php',
            'class' => 'crmgl_PaymentHooks',
            'function' => 'afterSavePayment',
        ),
        // Journal Entry & Line hooks
        array(
            'module' => 'crmgl_JournalEntries',
            'hook' => 'before_save',
            'order' => 10,
            'description' => 'Enforce open fiscal period, zero-sum balance, and posted immutability',
            'file' => 'modules/crmgl_JournalEntries/crmgl_JournalHooks.php',
            'class' => 'crmgl_JournalHooks',
            'function' => 'beforeSaveEntry',
        ),
        array(
            'module' => 'crmgl_JournalLines',
            'hook' => 'before_save',
            'order' => 10,
            'description' => 'Block editing lines attached to a Posted journal entry',
            'file' => 'modules/crmgl_JournalEntries/crmgl_JournalHooks.php',
            'class' => 'crmgl_JournalHooks',
            'function' => 'beforeSaveLine',
        ),
        // Source module listeners
        array(
            'module' => 'AOS_Invoices',
            'hook' => 'after_save',
            'order' => 20,
            'description' => 'Post AR/Revenue accrual entry when an Invoice is issued or paid',
            'file' => 'modules/crmgl_Payments/crmgl_SourceSyncHooks.php',
            'class' => 'crmgl_SourceSyncHooks',
            'function' => 'onInvoiceSave',
        ),
        array(
            'module' => 'ev_Registrations',
            'hook' => 'after_save',
            'order' => 20,
            'description' => 'Sync ticket order revenue and gateway payment to GL',
            'file' => 'modules/crmgl_Payments/crmgl_SourceSyncHooks.php',
            'class' => 'crmgl_SourceSyncHooks',
            'function' => 'onRegistrationSave',
        ),
        array(
            'module' => 'ev_PackageSubscriptions',
            'hook' => 'after_save',
            'order' => 20,
            'description' => 'Post package checkout fees once; registrations post ticket revenue to GL',
            'file' => 'modules/crmgl_Payments/crmgl_SourceSyncHooks.php',
            'class' => 'crmgl_SourceSyncHooks',
            'function' => 'onSubscriptionSave',
        ),
        array(
            'module' => 'fr_Donations',
            'hook' => 'after_save',
            'order' => 20,
            'description' => 'Sync completed donation revenue (fund-coded) and payment to GL',
            'file' => 'modules/crmgl_Payments/crmgl_SourceSyncHooks.php',
            'class' => 'crmgl_SourceSyncHooks',
            'function' => 'onDonationSave',
        ),
        array(
            'module' => 'fr_Pledges',
            'hook' => 'after_save',
            'order' => 20,
            'description' => 'Post Pledge Receivable and Pledge Revenue when a Pledge becomes Active',
            'file' => 'modules/crmgl_Payments/crmgl_SourceSyncHooks.php',
            'class' => 'crmgl_SourceSyncHooks',
            'function' => 'onPledgeSave',
        ),
        array(
            'module' => 'fr_Memberships',
            'hook' => 'after_save',
            'order' => 20,
            'description' => 'Sync membership dues revenue and payment to GL',
            'file' => 'modules/crmgl_Payments/crmgl_SourceSyncHooks.php',
            'class' => 'crmgl_SourceSyncHooks',
            'function' => 'onMembershipSave',
        ),
    ),

);
