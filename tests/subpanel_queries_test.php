<?php

define('sugarEntry', true);

class DBManagerFactory
{
    public static function getInstance()
    {
        return new class {
            public function quote($value)
            {
                return str_replace("'", "''", $value);
            }
        };
    }
}

require __DIR__ . '/../modules/crmgl_Payments/crmgl_SubpanelHelper.php';

function checkQuery($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$GLOBALS['app'] = (object) array(
    'controller' => (object) array(
        'bean' => (object) array('module_dir' => 'fr_Donations', 'id' => "donation'1"),
    ),
);
$payments = getPaymentsSql(array());
$journals = getJournalEntriesSql(array());
checkQuery(strpos($payments, 'SELECT crmgl_payments.* FROM crmgl_payments') !== false, 'Payment subpanel must return display fields.');
checkQuery(strpos($journals, 'SELECT crmgl_journal_entries.* FROM crmgl_journal_entries') !== false, 'Journal subpanel must return display fields.');
checkQuery(strpos($payments, "source_id = 'donation''1'") !== false, 'Payment query must escape the source ID.');
checkQuery(strpos($journals, "source_id = 'donation''1'") !== false, 'Journal query must escape the source ID.');
checkQuery(strpos($journals, 'SELECT id FROM crmgl_payments') !== false, 'Journal query must include payment entries.');

unset($GLOBALS['app']->controller->bean);
checkQuery(strpos(getPaymentsSql(array()), 'WHERE 1 = 0') !== false, 'Missing focus must not list payments.');
checkQuery(strpos(getJournalEntriesSql(array()), 'WHERE 1 = 0') !== false, 'Missing focus must not list journal entries.');

echo "Subpanel query tests passed.\n";
