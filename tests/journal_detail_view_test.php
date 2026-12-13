<?php

require __DIR__ . '/../modules/crmgl_JournalEntries/metadata/detailviewdefs.php';

$buttons = $viewdefs['crmgl_JournalEntries']['DetailView']['templateMeta']['form']['buttons'];
$customButtons = array_filter($buttons, function ($button) {
    return is_array($button) && isset($button['customCode']);
});
$button = reset($customButtons);
$html = $button['customCode'] ?? '';

if (strpos($html, '{$MOD.LBL_REVERSE_ENTRY}') === false
    || !preg_match('/onclick="([^"]+)"/', $html, $match)
    || strpos($match[1], 'confirm(') === false
    || strpos(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), 'module=crmgl_JournalEntries&action=reverse&record={$fields.id.value}') === false
) {
    throw new RuntimeException('The journal detail view must provide a confirmation and reversal action for the current entry.');
}

echo "Journal detail view test passed.\n";
