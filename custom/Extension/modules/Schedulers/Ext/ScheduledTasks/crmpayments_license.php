<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$job_strings[] = 'crmpaymentsLicenseValidation';

function crmpaymentsLicenseValidation()
{
    require_once 'modules/crmgl_Payments/CRMPaymentsLicense.php';
    try {
        $license = new CRMPaymentsLicense();
        $status = $license->refresh();
        if (!$license->isValid()) {
            $GLOBALS['log']->error('CRMPayments license is not currently valid.');
        }
        if (in_array($status['status'], array('grace', 'unavailable'), true)) {
            $GLOBALS['log']->error('CRMPayments license validation could not reach the SuiteCRM Store.');
            return false;
        }
        if (in_array($status['status'], array('invalid', 'over_limit'), true)) {
            $GLOBALS['log']->error('CRMPayments license requires administrator attention.');
        }
        return true;
    } catch (Throwable $e) {
        $GLOBALS['log']->error('CRMPayments license validation failed; check license configuration and PHP cURL.');
        return false;
    }
}
