<?php

$job_strings[] = 'crmeventLicenseValidation';

function crmeventLicenseValidation()
{
    require_once 'modules/ev_PackageSubscriptions/CRMEventLicense.php';
    try {
        $license = new CRMEventLicense();
        $status = $license->refresh();
        if (!$license->isValid()) {
            $GLOBALS['log']->error('CRMEvent license is not currently valid.');
        }
        if (in_array($status['status'], array('grace', 'unavailable'), true)) {
            $GLOBALS['log']->error('CRMEvent license validation could not reach the SuiteCRM Store.');
            return false;
        }
        if (in_array($status['status'], array('invalid', 'over_limit'), true)) {
            $GLOBALS['log']->error('CRMEvent license requires administrator attention.');
        }
        return true;
    } catch (Throwable $e) {
        $GLOBALS['log']->error('CRMEvent license validation failed; check license configuration and PHP cURL.');
        return false;
    }
}
