<?php

define('sugarEntry', true);

class TestLog
{
    public $errors = array();

    public function error($message)
    {
        $this->errors[] = $message;
    }

    public function warn($message)
    {
    }
}

class TestDB
{
    public $donations = array();
    public $entries = array();
    public $lines = array();
    public $payments = array();
    public $sources = array();
    public $fundCodes = array();
    public $levels = array();
    public $periodStatus = 'Open';
    public $failNextPaymentLink = false;
    public $failNextLookup = false;
    private $snapshot;

    public function quote($value)
    {
        return str_replace("'", "''", $value);
    }

    public function getOne($sql)
    {
        if (strpos($sql, 'FROM crmgl_journal_entries') !== false) {
            preg_match("/source_module = '([^']*)'/", $sql, $module);
            preg_match("/source_id = '([^']*)'/", $sql, $id);
            preg_match("/event_trigger = '([^']*)'/", $sql, $trigger);
            preg_match("/status IN \\(([^)]*)\\)/", $sql, $statusList);
            preg_match("/status = '([^']*)'/", $sql, $statusSingle);
            foreach ($this->entries as $entry) {
                if ($entry->source_module === $module[1] && $entry->source_id === $id[1]
                    && $entry->event_trigger === $trigger[1]
                    && (empty($statusSingle) || $entry->status === $statusSingle[1])
                    && (empty($statusList) || strpos($statusList[1], "'" . $entry->status . "'") !== false)) {
                    return $entry->id;
                }
            }
            return false;
        }
        if (strpos($sql, 'FROM crmgl_accounts') !== false) {
            preg_match("/account_code = '([^']*)'/", $sql, $code);
            return $code[1];
        }
        if (strpos($sql, 'SELECT gl_account_number FROM fr_funds') !== false) {
            preg_match("/id = '([^']*)'/", $sql, $id);
            return $this->fundCodes[$id[1]] ?? '';
        }
        if (strpos($sql, 'SELECT dues_amount FROM fr_membership_levels') !== false) {
            preg_match("/id = '([^']*)'/", $sql, $id);
            return $this->levels[$id[1]] ?? 0;
        }
        if (strpos($sql, 'SUM(gross_amount)') !== false) {
            preg_match("/source_module = '([^']*)'/", $sql, $module);
            preg_match("/source_id = '([^']*)'/", $sql, $id);
            preg_match("/id <> '([^']*)'/", $sql, $pid);
            $total = 0;
            foreach ($this->payments as $payment) {
                if ($payment->source_module === $module[1] && $payment->source_id === $id[1]
                    && $payment->status === 'Completed' && $payment->id !== $pid[1]) {
                    $total += $payment->gross_amount;
                }
            }
            return $total;
        }
        if (strpos($sql, 'SELECT fund_id FROM fr_donations') !== false) {
            preg_match("/id = '([^']*)'/", $sql, $id);
            return $this->donations[$id[1]]->fund_id ?? '';
        }
        if (strpos($sql, 'SELECT id FROM crmgl_payments') !== false) {
            preg_match("/source_module = '([^']*)'/", $sql, $module);
            preg_match("/source_id = '([^']*)'/", $sql, $id);
            foreach ($this->payments as $payment) {
                if ($payment->source_module === $module[1] && $payment->source_id === $id[1]
                    && $payment->status === 'Completed'
                    && (strpos($sql, 'journal_entry_id IS NOT NULL') === false || !empty($payment->journal_entry_id))
                    && (strpos($sql, 'journal_entry_id IS NULL') === false || empty($payment->journal_entry_id))) {
                    return $payment->id;
                }
            }
            return false;
        }
        throw new RuntimeException('Unexpected getOne query: ' . $sql);
    }

    public function fetchOne($sql)
    {
        if (strpos($sql, 'SELECT id, name, ') === 0) {
            preg_match('/FROM (\\w+)/', $sql, $table);
            preg_match("/WHERE id = '([^']*)'/", $sql, $id);
            if ($table[1] === 'fr_memberships' && strpos($sql, 'donation_id') !== false) {
                throw new RuntimeException('The membership schema does not define donation_id.');
            }
            $modules = array(
                'fr_donations' => 'fr_Donations',
                'ev_registrations' => 'ev_Registrations',
                'ev_package_subscriptions' => 'ev_PackageSubscriptions',
                'fr_memberships' => 'fr_Memberships',
            );
            $module = $modules[$table[1]] ?? '';
            $source = $module === 'fr_Donations' ? ($this->donations[$id[1]] ?? null) : ($this->sources[$module][$id[1]] ?? null);
            return $source ? (array) $source : false;
        }
        if (strpos($sql, 'FROM crmgl_journal_lines l') !== false) {
            preg_match("/journal_entry_id = '([^']*)'/", $sql, $id);
            foreach ($this->lines as $line) {
                if ($line->journal_entry_id === $id[1] && $line->credit_amount > 0) {
                    return array('account_code' => $line->gl_account_id, 'fund_id' => $line->fund_id);
                }
            }
            return false;
        }
        if (strpos($sql, 'SELECT gift_type FROM fr_donations') !== false) {
            preg_match("/id = '([^']*)'/", $sql, $id);
            return isset($this->donations[$id[1]]) ? array('gift_type' => $this->donations[$id[1]]->gift_type) : false;
        }
        if (strpos($sql, 'SELECT normal_balance, current_balance FROM crmgl_accounts') !== false) {
            return array('normal_balance' => 'Debit', 'current_balance' => 0);
        }
        if (strpos($sql, 'FROM crmgl_payments') !== false) {
            return array('paid' => 0, 'refunded' => 0);
        }
        throw new RuntimeException('Unexpected fetchOne query: ' . $sql);
    }

    public function query($sql)
    {
        if ($sql === 'START TRANSACTION') {
            $this->snapshot = array(
                'entries' => array_map(function ($item) { return clone $item; }, $this->entries),
                'lines' => array_map(function ($item) { return clone $item; }, $this->lines),
                'payments' => array_map(function ($item) { return clone $item; }, $this->payments),
            );
            return true;
        }
        if ($sql === 'ROLLBACK') {
            $this->entries = $this->snapshot['entries'];
            $this->lines = $this->snapshot['lines'];
            $this->payments = $this->snapshot['payments'];
            $this->snapshot = null;
            return true;
        }
        if ($sql === 'COMMIT') {
            $this->snapshot = null;
            return true;
        }
        if (strpos($sql, 'SELECT journal_entry_id FROM crmgl_payments') === 0) {
            preg_match("/id = '([^']*)'/", $sql, $id);
            return new ArrayIterator(isset($this->payments[$id[1]])
                ? array(array('journal_entry_id' => $this->payments[$id[1]]->journal_entry_id ?? ''))
                : array());
        }
        if (strpos($sql, 'SELECT id FROM crmgl_journal_entries') === 0
            || strpos($sql, 'SELECT id FROM crmgl_payments') === 0) {
            if ($this->failNextLookup) {
                $this->failNextLookup = false;
                return false;
            }
            $id = $this->getOne($sql);
            return new ArrayIterator($id ? array(array('id' => $id)) : array());
        }
        if (strpos($sql, 'FROM crmgl_fiscal_periods') !== false) {
            return array('id' => 'period', 'period_status' => $this->periodStatus);
        }
        if (strpos($sql, 'FOR UPDATE') !== false && strpos($sql, 'SELECT id FROM ') === 0) {
            preg_match('/SELECT id FROM (\\w+)/', $sql, $table);
            if (!in_array($table[1], array('fr_donations', 'ev_registrations', 'ev_package_subscriptions', 'fr_memberships'), true)) {
                throw new RuntimeException('Unexpected source table: ' . $table[1]);
            }
            return array('id' => 'locked');
        }
        if (strpos($sql, 'SELECT id, name, payment_date') === 0) {
            preg_match("/source_module = '([^']*)'/", $sql, $module);
            preg_match("/source_id = '([^']*)'/", $sql, $id);
            $rows = array();
            foreach ($this->payments as $payment) {
                if ($payment->source_module === $module[1] && $payment->source_id === $id[1] && $payment->status === 'Completed') {
                    $rows[] = (array) $payment;
                }
            }
            return new ArrayIterator($rows);
        }
        if (strpos($sql, 'UPDATE crmgl_payments SET journal_entry_id') === 0) {
            if ($this->failNextPaymentLink) {
                $this->failNextPaymentLink = false;
                return false;
            }
            preg_match("/journal_entry_id = '([^']*)'/", $sql, $entry);
            preg_match("/WHERE id = '([^']*)'/", $sql, $id);
            $this->payments[$id[1]]->journal_entry_id = $entry[1];
            return true;
        }
        if (strpos($sql, 'UPDATE crmgl_accounts') === 0
            || strpos($sql, 'UPDATE crmgl_payments') === 0) {
            return true;
        }
        throw new RuntimeException('Unexpected query: ' . $sql);
    }

    public function fetchByAssoc($result)
    {
        if ($result instanceof ArrayIterator) {
            if (!$result->valid()) {
                return false;
            }
            $row = $result->current();
            $result->next();
            return $row;
        }
        return $result;
    }

    public function tableExists($table)
    {
        return $table === 'fr_donations';
    }
}

class DBManagerFactory
{
    public static function getInstance()
    {
        return $GLOBALS['testDb'];
    }
}

class TestBean extends stdClass
{
    private $module;

    public function __construct($module)
    {
        $this->module = $module;
    }

    public function save()
    {
        $db = DBManagerFactory::getInstance();
        if ($this->module === 'crmgl_JournalEntries') {
            if (empty($this->id)) {
                $this->id = 'entry-' . (count($db->entries) + 1);
            }
            $db->entries[$this->id] = clone $this;
        } elseif ($this->module === 'crmgl_JournalLines') {
            $db->lines[] = clone $this;
        } elseif ($this->module === 'crmgl_Payments') {
            $hook = new crmgl_PaymentHooks();
            $hook->beforeSavePayment($this, 'before_save', array());
            if (empty($this->id)) {
                $this->id = 'payment-' . (count($db->payments) + 1);
            }
            $this->date_modified = sprintf('2026-12-11 00:%02d:%02d', intdiv(count($db->payments), 60), count($db->payments) % 60);
            $db->payments[$this->id] = clone $this;
            $hook->afterSavePayment($this, 'after_save', array());
            $db->payments[$this->id] = clone $this;
        } else {
            throw new RuntimeException('Unexpected bean: ' . $this->module);
        }
        return $this->id ?? '';
    }
}

class BeanFactory
{
    public static function newBean($module)
    {
        return new TestBean($module);
    }

    public static function getBean($module, $id)
    {
        $db = DBManagerFactory::getInstance();
        return $module === 'fr_Donations' ? ($db->donations[$id] ?? null) : ($db->sources[$module][$id] ?? null);
    }
}

require __DIR__ . '/../modules/crmgl_Payments/crmgl_SourceSyncHooks.php';
require __DIR__ . '/../modules/crmgl_Payments/crmgl_PaymentHooks.php';

function checkPledgePayment($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function makeDonation($id, $giftType, $method = 'Credit Card')
{
    return (object) array(
        'id' => $id,
        'name' => $id,
        'status' => 'Completed',
        'amount' => 100,
        'date_received' => '2026-12-11',
        'fund_id' => 'fund',
        'gift_type' => $giftType,
        'payment_method' => $method,
    );
}

function entryLines($entryId)
{
    return array_values(array_filter(DBManagerFactory::getInstance()->lines, function ($line) use ($entryId) {
        return $line->journal_entry_id === $entryId;
    }));
}

$GLOBALS['testDb'] = new TestDB();
$GLOBALS['log'] = new TestLog();
$db = DBManagerFactory::getInstance();
$sourceHook = new crmgl_SourceSyncHooks();

$pledge = makeDonation('pledge-donation', 'Pledge Payment');
$db->donations[$pledge->id] = $pledge;
$sourceHook->onDonationSave($pledge, 'after_save', array());
checkPledgePayment(count($db->payments) === 1 && count($db->entries) === 1, 'Pledge donation must create one payment and no revenue entry.');
$entry = reset($db->entries);
$lines = entryLines($entry->id);
checkPledgePayment($entry->source_module === 'fr_Donations' && $entry->status === 'Posted', 'Payment entry must be posted.');
checkPledgePayment(count($lines) === 2 && $lines[0]->gl_account_id === '1020' && $lines[0]->debit_amount === 100.0
    && $lines[1]->gl_account_id === '1150' && $lines[1]->credit_amount === 100.0
    && $lines[1]->fund_id === 'fund', 'Pledge payment must debit gateway clearing and credit fund-coded pledge receivable.');
$sourceHook->onDonationSave($pledge, 'after_save', array());
checkPledgePayment(count($db->payments) === 1 && count($db->entries) === 1, 'Re-saving must not duplicate a payment or entry.');

$ordinary = makeDonation('ordinary-donation', 'One-Time');
$db->donations[$ordinary->id] = $ordinary;
$sourceHook->onDonationSave($ordinary, 'after_save', array());
checkPledgePayment(count($db->payments) === 2 && count($db->entries) === 2, 'Ordinary donations must create one combined entry.');
$ordinaryEntry = $db->entries['entry-2'];
$ordinaryLines = entryLines($ordinaryEntry->id);
checkPledgePayment(count($ordinaryLines) === 2 && $ordinaryLines[0]->gl_account_id === '1020'
    && $ordinaryLines[0]->debit_amount === 100.0 && $ordinaryLines[1]->gl_account_id === '4200'
    && $ordinaryLines[1]->credit_amount === 100.0, 'Ordinary donation must debit tender and credit donation revenue.');
$sourceHook->onDonationSave($ordinary, 'after_save', array());
checkPledgePayment(count($db->payments) === 2 && count($db->entries) === 2, 'Re-saving a donation must not duplicate the entry.');

$split = makeDonation('split-donation', 'Pledge Payment', 'Split Tender');
$db->donations[$split->id] = $split;
$sourceHook->onDonationSave($split, 'after_save', array());
checkPledgePayment(count($db->payments) === 2 && count($db->entries) === 2, 'Split tender must not create an automatic payment.');
$manual = BeanFactory::newBean('crmgl_Payments');
$manual->source_module = 'fr_Donations';
$manual->source_id = $split->id;
$manual->payment_method = 'Check';
$manual->payment_date = '2026-12-11';
$manual->gross_amount = 40;
$manual->fee_amount = 0;
$manual->status = 'Completed';
$manual->save();
checkPledgePayment(empty($manual->journal_entry_id) && count($db->entries) === 2, 'Partial split tender must wait for the full amount.');
$earlyRefund = BeanFactory::newBean('crmgl_Payments');
$earlyRefund->source_module = 'fr_Donations';
$earlyRefund->source_id = $split->id;
$earlyRefund->status = 'Refunded';
$earlyRefund->gross_amount = 10;
$blocked = false;
try {
    $earlyRefund->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'until the complete combined journal') !== false;
}
checkPledgePayment($blocked, 'A partial split tender cannot be refunded before posting.');
$second = BeanFactory::newBean('crmgl_Payments');
$second->source_module = 'fr_Donations';
$second->source_id = $split->id;
$second->payment_method = 'Credit Card';
$second->payment_date = '2026-12-12';
$second->gross_amount = 60;
$second->fee_amount = 2;
$second->status = 'Completed';
$second->save();
$manualLines = entryLines($second->journal_entry_id);
checkPledgePayment(count($db->entries) === 3 && $db->payments[$manual->id]->journal_entry_id === $second->journal_entry_id
    && $db->entries[$second->journal_entry_id]->posting_date === '2026-12-12'
    && count($manualLines) === 4 && $manualLines[0]->gl_account_id === '1015' && $manualLines[0]->debit_amount === 40.0
    && $manualLines[1]->gl_account_id === '1020' && $manualLines[1]->debit_amount === 58.0
    && $manualLines[2]->gl_account_id === '5100' && $manualLines[2]->debit_amount === 2.0
    && $manualLines[3]->gl_account_id === '1150' && $manualLines[3]->credit_amount === 100.0,
    'Complete split tender must create one entry with each tender, fees, and pledge receivable.');
$blocked = false;
try {
    $manual->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'already been posted') !== false;
}
checkPledgePayment($blocked, 'A stale in-memory split payment must not overwrite its posted journal link.');

$refund = BeanFactory::newBean('crmgl_Payments');
$refund->source_module = 'fr_Donations';
$refund->source_id = $pledge->id;
$refund->payment_method = 'Credit Card';
$refund->payment_date = '2026-12-11';
$refund->gross_amount = 25;
$refund->fee_amount = 0;
$refund->status = 'Refunded';
$refund->save();
$refundLines = entryLines($refund->journal_entry_id);
checkPledgePayment($refundLines[0]->gl_account_id === '1150' && $refundLines[0]->debit_amount === 25.0
    && $refundLines[1]->gl_account_id === '1020' && $refundLines[1]->credit_amount === 25.0, 'Pledge refund must restore receivable.');

$legacy = makeDonation('legacy-donation', 'Pledge Payment');
$db->donations[$legacy->id] = $legacy;
$existing = BeanFactory::newBean('crmgl_JournalEntries');
$existing->source_module = 'fr_Donations';
$existing->source_id = $legacy->id;
$existing->event_trigger = 'on_donation_completed';
$existing->status = 'Posted';
$existing->save();
$beforePayments = count($db->payments);
$GLOBALS['log']->errors = array();
$sourceHook->onDonationSave($legacy, 'after_save', array());
checkPledgePayment(count($db->payments) === $beforePayments && count($GLOBALS['log']->errors) === 1, 'Existing donation revenue must be reconciled, not posted again.');

$commitment = (object) array(
    'id' => 'pledge',
    'name' => 'pledge',
    'status' => 'Active',
    'total_commitment' => 500,
    'start_date' => '2026-12-11',
    'fund_id' => 'fund',
);
$beforeEntries = count($db->entries);
$sourceHook->onPledgeSave($commitment, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforeEntries + 1 && count($db->payments) === $beforePayments, 'A pledge must create a journal but no payment.');
$commitmentEntry = end($db->entries);
$commitmentLines = entryLines($commitmentEntry->id);
checkPledgePayment($commitmentEntry->source_module === 'fr_Pledges'
    && $commitmentLines[0]->gl_account_id === '1150' && $commitmentLines[0]->debit_amount === 500.0
    && $commitmentLines[1]->gl_account_id === '4210' && $commitmentLines[1]->credit_amount === 500.0, 'Pledge commitment must debit receivable and credit pledge revenue.');
$sourceHook->onPledgeSave($commitment, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforeEntries + 1, 'Re-saving a pledge must not duplicate its journal.');

$direct = BeanFactory::newBean('crmgl_Payments');
$direct->source_module = 'fr_Pledges';
$blocked = false;
try {
    $direct->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'not directly to a pledge') !== false;
}
checkPledgePayment($blocked && count($db->payments) === $beforePayments, 'New payments cannot be linked directly to a pledge.');

$cases = array(
    array('ev_Registrations', 'registration', 'onRegistrationSave', '4100', array(
        'registration_status' => 'Confirmed', 'amount_paid' => 80, 'date_entered' => '2026-12-11',
        'purchased_by_contact_id' => '', 'contact_id' => 'contact',
    )),
    array('fr_Memberships', 'membership', 'onMembershipSave', '4400', array(
        'membership_status' => 'Active', 'level_id' => 'level', 'start_date' => '2026-12-11',
    )),
);
$db->levels['level'] = 80;
foreach ($cases as $case) {
    list($module, $id, $hook, $credit, $fields) = $case;
    $source = (object) array_merge(array('id' => $id, 'name' => $id, 'payment_method' => 'Cash'), $fields);
    $db->sources[$module][$id] = $source;
    $entryCount = count($db->entries);
    $sourceHook->$hook($source, 'after_save', array());
    checkPledgePayment(count($db->entries) === $entryCount + 1, "{$module} must create one journal.");
    $sourceEntry = end($db->entries);
    $sourceLines = entryLines($sourceEntry->id);
    checkPledgePayment($sourceLines[0]->gl_account_id === '1010' && $sourceLines[0]->debit_amount === 80.0
        && $sourceLines[1]->gl_account_id === $credit && $sourceLines[1]->credit_amount === 80.0,
        "{$module} must debit cash and credit its revenue account.");
}

$feeRegistration = (object) array(
    'id' => 'fee-registration',
    'name' => 'fee-registration',
    'registration_status' => 'Confirmed',
    'amount_paid' => 85,
    'checkout_fee' => 5,
    'date_entered' => '2026-12-11',
    'payment_method' => 'Cash',
);
$db->sources['ev_Registrations'][$feeRegistration->id] = $feeRegistration;
$sourceHook->onRegistrationSave($feeRegistration, 'after_save', array());
$feePayment = end($db->payments);
$feeEntry = $db->entries[$feePayment->journal_entry_id];
$feeLines = entryLines($feeEntry->id);
checkPledgePayment($feePayment->gross_amount === 85.0 && $feePayment->fee_amount === 0.0
    && count($feeLines) === 3 && $feeLines[0]->gl_account_id === '1010'
    && $feeLines[0]->debit_amount === 85.0 && $feeLines[1]->gl_account_id === '4100'
    && $feeLines[1]->credit_amount === 80.0 && $feeLines[2]->gl_account_id === '4110'
    && $feeLines[2]->credit_amount === 5.0,
    'Ticket checkout fees must be credited to fee revenue, not recorded as processing expense.');

$packageWithFee = (object) array(
    'id' => 'package-with-fee',
    'name' => 'package-with-fee',
    'subscription_status' => 'Confirmed',
    'amount_paid' => 28.75,
    'checkout_fee' => 3.75,
    'date_entered' => '2026-12-11',
    'payment_method' => 'Cash',
);
$beforePackageFeeEntries = count($db->entries);
$sourceHook->onSubscriptionSave($packageWithFee, 'after_save', array());
$packageFeeEntry = end($db->entries);
$packageFeeLines = entryLines($packageFeeEntry->id);
checkPledgePayment(count($db->entries) === $beforePackageFeeEntries + 1
    && $packageFeeEntry->source_module === 'ev_PackageSubscriptions'
    && $packageFeeLines[0]->gl_account_id === '1010' && $packageFeeLines[0]->debit_amount === 3.75
    && $packageFeeLines[1]->gl_account_id === '4110' && $packageFeeLines[1]->credit_amount === 3.75,
    'Package checkout fees must post separately from ticket registration revenue.');
$sourceHook->onSubscriptionSave($packageWithFee, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforePackageFeeEntries + 1,
    'Re-saving a package subscription must not duplicate its checkout fee entry.');

$freeTicketWithFee = (object) array(
    'id' => 'free-ticket-with-fee',
    'name' => 'free-ticket-with-fee',
    'registration_status' => 'Confirmed',
    'amount_paid' => 6.25,
    'checkout_fee' => 6.25,
    'date_entered' => '2026-12-11',
    'payment_method' => 'Cash',
);
$db->sources['ev_Registrations'][$freeTicketWithFee->id] = $freeTicketWithFee;
$sourceHook->onRegistrationSave($freeTicketWithFee, 'after_save', array());
$freeTicketPayment = end($db->payments);
$freeTicketLines = entryLines($freeTicketPayment->journal_entry_id);
checkPledgePayment(count($freeTicketLines) === 2 && $freeTicketLines[0]->debit_amount === 6.25
    && $freeTicketLines[1]->gl_account_id === '4110' && $freeTicketLines[1]->credit_amount === 6.25,
    'A fee-only free ticket must post without a zero-value ticket revenue line.');

$subscription = (object) array(
    'id' => 'subscription', 'name' => 'subscription', 'subscription_status' => 'Active',
    'amount_paid' => 80, 'date_entered' => '2026-12-11', 'payment_method' => 'Cash',
);
$db->sources['ev_PackageSubscriptions'][$subscription->id] = $subscription;
$beforePackage = count($db->entries);
$beforePackagePayments = count($db->payments);
$sourceHook->onSubscriptionSave($subscription, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforePackage && count($db->payments) === $beforePackagePayments,
    'A package subscription must not post in addition to its registrations.');
$packagePayment = BeanFactory::newBean('crmgl_Payments');
$packagePayment->source_module = 'ev_PackageSubscriptions';
$packagePayment->source_id = $subscription->id;
$packagePayment->status = 'Completed';
$packagePayment->gross_amount = 80;
$packagePayment->fee_amount = 0;
$blocked = false;
try {
    $packagePayment->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'event registrations') !== false;
}
checkPledgePayment($blocked, 'A new package payment must be recorded on an event registration.');
$packageRegistration = (object) array(
    'id' => 'package-registration', 'name' => 'package-registration', 'registration_status' => 'Confirmed',
    'package_subscription_id' => $subscription->id, 'amount_paid' => 80, 'date_entered' => '2026-12-11',
    'payment_method' => 'Cash', 'purchased_by_contact_id' => '',
);
$db->sources['ev_Registrations'][$packageRegistration->id] = $packageRegistration;
$sourceHook->onRegistrationSave($packageRegistration, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforePackage + 1
    && end($db->entries)->source_module === 'ev_Registrations', 'A package event registration must post normally.');

$oldSubscription = BeanFactory::newBean('crmgl_JournalEntries');
$oldSubscription->source_module = 'ev_PackageSubscriptions';
$oldSubscription->source_id = 'old-subscription';
$oldSubscription->event_trigger = 'on_subscription_paid';
$oldSubscription->status = 'Posted';
$oldSubscription->save();
$oldRegistration = clone $packageRegistration;
$oldRegistration->id = 'old-package-registration';
$oldRegistration->package_subscription_id = $oldSubscription->source_id;
$db->sources['ev_Registrations'][$oldRegistration->id] = $oldRegistration;
$blocked = false;
try {
    $sourceHook->onRegistrationSave($oldRegistration, 'after_save', array());
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'reconcile') !== false;
}
checkPledgePayment($blocked, 'An already-posted subscription must be reconciled before posting its registrations.');
$legacyPackagePayment = BeanFactory::newBean('crmgl_Payments');
$legacyPackagePayment->source_module = 'ev_PackageSubscriptions';
$legacyPackagePayment->source_id = $oldSubscription->source_id;
$legacyPackagePayment->status = 'Completed';
$legacyPackagePayment->payment_method = 'Cash';
$legacyPackagePayment->gross_amount = 80;
$legacyPackagePayment->fee_amount = 0;
$legacyPackagePayment->save();
checkPledgePayment(entryLines($legacyPackagePayment->journal_entry_id)[1]->gl_account_id === '1200',
    'An existing subscription accrual must retain its clearing treatment.');

$ticketRefund = BeanFactory::newBean('crmgl_Payments');
$ticketRefund->source_module = 'ev_Registrations';
$ticketRefund->source_id = $packageRegistration->id;
$ticketRefund->status = 'Refunded';
$ticketRefund->payment_method = 'Cash';
$ticketRefund->gross_amount = 10;
$ticketRefund->fee_amount = 0;
$ticketRefund->save();
$ticketRefundLines = entryLines($ticketRefund->journal_entry_id);
checkPledgePayment($ticketRefundLines[0]->gl_account_id === '4100' && $ticketRefundLines[0]->debit_amount === 10.0
    && $ticketRefundLines[1]->gl_account_id === '1010' && $ticketRefundLines[1]->credit_amount === 10.0,
    'A ticket refund must debit the original ticket revenue account.');

$custom = makeDonation('custom-donation', 'One-Time');
$db->donations[$custom->id] = $custom;
$db->fundCodes['fund'] = '4250';
$sourceHook->onDonationSave($custom, 'after_save', array());
$customEntry = end($db->entries);
checkPledgePayment(entryLines($customEntry->id)[1]->gl_account_id === '4250', 'The fund revenue override must be retained.');
$db->fundCodes['fund'] = '4260';
$custom->fund_id = 'new-fund';
$custom->status = 'Cancelled';
$customRefund = BeanFactory::newBean('crmgl_Payments');
$customRefund->source_module = 'fr_Donations';
$customRefund->source_id = $custom->id;
$customRefund->status = 'Refunded';
$customRefund->payment_method = 'Check';
$customRefund->gross_amount = 25;
$customRefund->fee_amount = 0;
$customRefund->save();
$customRefundLines = entryLines($customRefund->journal_entry_id);
checkPledgePayment($customRefundLines[0]->gl_account_id === '4250' && $customRefundLines[0]->fund_id === 'fund'
    && $customRefundLines[1]->gl_account_id === '1015', 'Refunds must use the original revenue account and fund.');

$splitDonation = makeDonation('ordinary-split', 'One-Time', 'Split Tender');
$db->donations[$splitDonation->id] = $splitDonation;
$db->fundCodes['fund'] = '';
$sourceHook->onDonationSave($splitDonation, 'after_save', array());
$partial = BeanFactory::newBean('crmgl_Payments');
$partial->source_module = 'fr_Donations';
$partial->source_id = $splitDonation->id;
$partial->payment_method = 'Cash';
$partial->gross_amount = 40;
$partial->fee_amount = 0;
$partial->status = 'Completed';
$partial->save();
$overpayment = BeanFactory::newBean('crmgl_Payments');
$overpayment->source_module = 'fr_Donations';
$overpayment->source_id = $splitDonation->id;
$overpayment->status = 'Completed';
$overpayment->gross_amount = 61;
$overpayment->fee_amount = 0;
$blocked = false;
try {
    $overpayment->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'cannot exceed') !== false;
}
checkPledgePayment($blocked && empty($partial->journal_entry_id), 'Overpayments must be rejected before posting.');
$final = BeanFactory::newBean('crmgl_Payments');
$final->source_module = 'fr_Donations';
$final->source_id = $splitDonation->id;
$final->payment_method = 'Check';
$final->gross_amount = 60;
$final->fee_amount = 0;
$final->status = 'Completed';
$final->save();
$splitLines = entryLines($final->journal_entry_id);
checkPledgePayment(count($splitLines) === 3 && $splitLines[0]->gl_account_id === '1010'
    && $splitLines[1]->gl_account_id === '1015' && $splitLines[2]->gl_account_id === '4200',
    'An ordinary split donation must credit revenue once.');

$retry = makeDonation('retry-donation', 'One-Time');
$db->donations[$retry->id] = $retry;
$db->periodStatus = 'Closed';
$failed = false;
try {
    $sourceHook->onDonationSave($retry, 'after_save', array());
} catch (RuntimeException $e) {
    $failed = strpos($e->getMessage(), 'Could not post') !== false;
}
checkPledgePayment($failed, 'A closed period must report a failed posting.');
$db->periodStatus = 'Open';
$beforeRetry = count($db->entries);
$sourceHook->onDonationSave($retry, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforeRetry + 1, 'Re-saving a source must retry a failed payment posting.');

$linkFailure = makeDonation('failed-link', 'One-Time');
$db->donations[$linkFailure->id] = $linkFailure;
$db->failNextPaymentLink = true;
$entriesBeforeFailure = count($db->entries);
$linesBeforeFailure = count($db->lines);
$failed = false;
try {
    $sourceHook->onDonationSave($linkFailure, 'after_save', array());
} catch (RuntimeException $e) {
    $failed = strpos($e->getMessage(), 'Could not link payment') !== false;
}
checkPledgePayment($failed && count($db->entries) === $entriesBeforeFailure && count($db->lines) === $linesBeforeFailure,
    'Failure to link a payment must roll back the entire journal.');
$sourceHook->onDonationSave($linkFailure, 'after_save', array());
checkPledgePayment(count($db->entries) === $entriesBeforeFailure + 1, 'A rolled-back posting must be retryable.');

$ambiguous = makeDonation('ambiguous-split', 'One-Time', 'Split Tender');
$db->donations[$ambiguous->id] = $ambiguous;
$firstPart = BeanFactory::newBean('crmgl_Payments');
$firstPart->source_module = 'fr_Donations';
$firstPart->source_id = $ambiguous->id;
$firstPart->status = 'Completed';
$firstPart->payment_method = 'Cash';
$firstPart->payment_date = '2026-12-10';
$firstPart->gross_amount = 40;
$firstPart->fee_amount = 0;
$firstPart->save();
$lastPart = BeanFactory::newBean('crmgl_Payments');
$lastPart->source_module = 'fr_Donations';
$lastPart->source_id = $ambiguous->id;
$lastPart->status = 'Completed';
$lastPart->payment_method = 'Check';
$lastPart->payment_date = '2026-12-11';
$lastPart->gross_amount = 60;
$lastPart->fee_amount = 0;
$db->periodStatus = 'Closed';
try {
    $lastPart->save();
} catch (RuntimeException $e) {
    checkPledgePayment(strpos($e->getMessage(), 'Could not post') !== false, 'The split must fail due to the closed period.');
}
$db->periodStatus = 'Open';
$db->payments[$firstPart->id]->date_modified = $db->payments[$lastPart->id]->date_modified;
$blocked = false;
try {
    $sourceHook->onDonationSave($ambiguous, 'after_save', array());
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 're-save the final payment') !== false;
}
checkPledgePayment($blocked, 'A source retry must not guess between tied payment timestamps with different dates.');
$lastPart->save();
checkPledgePayment($db->entries[$lastPart->journal_entry_id]->posting_date === '2026-12-11',
    'Re-saving the final payment must use its payment date.');

$lookupFailure = makeDonation('failed-lookup', 'One-Time');
$db->donations[$lookupFailure->id] = $lookupFailure;
$db->failNextLookup = true;
$paymentsBeforeFailure = count($db->payments);
$failed = false;
try {
    $sourceHook->onDonationSave($lookupFailure, 'after_save', array());
} catch (RuntimeException $e) {
    $failed = strpos($e->getMessage(), 'Cannot check existing payments') !== false;
}
checkPledgePayment($failed && count($db->payments) === $paymentsBeforeFailure,
    'A failed duplicate lookup must not create another payment.');

$extra = BeanFactory::newBean('crmgl_Payments');
$extra->source_module = 'fr_Donations';
$extra->source_id = $ordinary->id;
$extra->status = 'Completed';
$extra->gross_amount = 1;
$extra->fee_amount = 0;
$blocked = false;
try {
    $extra->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'already posted') !== false;
}
checkPledgePayment($blocked, 'A posted combined journal must not accept another payment.');
$db->entries[$ordinaryEntry->id]->status = 'Reversed';
$blocked = false;
try {
    $extra->save();
} catch (RuntimeException $e) {
    $blocked = strpos($e->getMessage(), 'reconcile') !== false;
}
checkPledgePayment($blocked, 'Reversed combined journals require reconciliation, not a new posting.');
$db->entries[$ordinaryEntry->id]->status = 'Posted';

$legacyOrdinary = makeDonation('legacy-ordinary', 'One-Time');
$db->donations[$legacyOrdinary->id] = $legacyOrdinary;
$legacyRevenue = BeanFactory::newBean('crmgl_JournalEntries');
$legacyRevenue->source_module = 'fr_Donations';
$legacyRevenue->source_id = $legacyOrdinary->id;
$legacyRevenue->event_trigger = 'on_donation_completed';
$legacyRevenue->status = 'Posted';
$legacyRevenue->save();
$beforeLegacy = count($db->entries);
$sourceHook->onDonationSave($legacyOrdinary, 'after_save', array());
checkPledgePayment(count($db->entries) === $beforeLegacy + 1, 'A legacy revenue entry must retain the separate payment posting.');
$legacyPayment = end($db->entries);
$legacyLines = entryLines($legacyPayment->id);
checkPledgePayment($legacyPayment->source_module === 'crmgl_Payments' && $legacyLines[1]->gl_account_id === '1200',
    'Legacy payments must continue to clear their existing revenue entry.');

$invoice = (object) array('id' => 'invoice', 'name' => 'invoice', 'status' => 'Unpaid', 'total_amount' => 80, 'invoice_date' => '2026-12-11');
$beforeInvoice = count($db->entries);
$sourceHook->onInvoiceSave($invoice, 'after_save', array());
$invoicePayment = BeanFactory::newBean('crmgl_Payments');
$invoicePayment->source_module = 'AOS_Invoices';
$invoicePayment->source_id = $invoice->id;
$invoicePayment->status = 'Completed';
$invoicePayment->payment_method = 'Check';
$invoicePayment->gross_amount = 80;
$invoicePayment->fee_amount = 0;
$invoicePayment->save();
$invoiceLines = entryLines($invoicePayment->journal_entry_id);
checkPledgePayment(count($db->entries) === $beforeInvoice + 2 && $invoiceLines[1]->gl_account_id === '1100',
    'Invoices must retain separate accrual and payment entries.');

require __DIR__ . '/../custom/Extension/modules/fr_Pledges/Ext/Layoutdefs/crmgl_subpanels.php';
checkPledgePayment(isset($layout_defs['fr_Pledges']['subpanel_setup']['crmgl_journal_entries'])
    && !isset($layout_defs['fr_Pledges']['subpanel_setup']['crmgl_payments']), 'Pledge details must show journals, not a payment subpanel.');

echo "Pledge payment tests passed.\n";
