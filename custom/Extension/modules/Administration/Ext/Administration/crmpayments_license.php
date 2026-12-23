<?php

$crmpaymentsAdminOptions = array();
$crmpaymentsAdminOptions['Administration']['crmpayments_license'] = array(
    'Administration',
    'LBL_CRMPAYMENTS_LICENSE_TITLE',
    'LBL_CRMPAYMENTS_LICENSE_DESCRIPTION',
    './index.php?module=crmgl_Payments&action=LicenseSettings',
    'crmpayments-license',
);
$admin_group_header[] = array(
    'LBL_CRMPAYMENTS_ADMIN_TITLE',
    '',
    false,
    $crmpaymentsAdminOptions,
    'LBL_CRMPAYMENTS_ADMIN_DESCRIPTION',
);

if (!empty($GLOBALS['app']->headerDisplayed)) {
    $crmpaymentsIconPath = 'modules/crmgl_Payments/images/license.svg';
    $crmpaymentsIconData = @file_get_contents($crmpaymentsIconPath);
    if ($crmpaymentsIconData === false) {
        if (isset($GLOBALS['log']) && is_object($GLOBALS['log'])) {
            $GLOBALS['log']->error('Unable to load the CRMPayments administration icon: ' . $crmpaymentsIconPath);
        }
    } else {
        echo '<style>.admin-panel .suitepicon-admin-crmpayments-license{display:inline-block;width:30px;height:30px;vertical-align:middle;background:url(data:image/svg+xml;base64,'
            . base64_encode($crmpaymentsIconData)
            . ') center/contain no-repeat}.admin-panel .suitepicon-admin-crmpayments-license::before{content:none}</style>';
    }
    unset($crmpaymentsIconPath, $crmpaymentsIconData);
}
