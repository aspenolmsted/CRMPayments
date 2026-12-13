<?php

define('sugarEntry', true);

class VardefManager
{
    public static function createVardef($module, $object, $templates)
    {
    }
}

require __DIR__ . '/../modules/crmgl_JournalEntries/vardefs.php';

$vardef = $dictionary['crmgl_JournalEntries'];
$relationship = $vardef['relationships']['crmgl_journal_entries_reversal'];
$links = array_filter($vardef['fields'], function ($field) {
    return ($field['type'] ?? '') === 'link'
        && ($field['relationship'] ?? '') === 'crmgl_journal_entries_reversal';
});
$bySide = array();
foreach ($links as $link) {
    $bySide[$link['side'] ?? ''] = $link;
}

if (count($links) !== 2
    || ($bySide['right']['link_type'] ?? '') !== 'one'
    || ($bySide['left']['link_type'] ?? '') !== 'many'
    || ($vardef['fields']['reversed_by_name']['link'] ?? '') !== ($bySide['right']['name'] ?? '')
    || ($vardef['fields']['reversed_by_name']['id_name'] ?? '') !== ($relationship['rhs_key'] ?? '')
) {
    throw new RuntimeException('The journal reversal relationship must have both correctly directed links.');
}

echo "Journal relationship test passed.\n";
