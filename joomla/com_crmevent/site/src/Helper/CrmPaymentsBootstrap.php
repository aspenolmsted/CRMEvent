<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

// CRM Payments ships as a Joomla library extension whose composer autoloader
// only covers the vendored Omnipay deps; register its own src/ namespace so
// PaymentGatewayService / PaymentResult resolve. Idempotent per request.
if (!class_exists(\Alliance\Library\CrmPayments\PaymentGatewayService::class)
    && empty($GLOBALS['crmevent_crmpayments_autoloaded'])) {
    $GLOBALS['crmevent_crmpayments_autoloaded'] = true;

    $crmpaymentsSrc = JPATH_LIBRARIES . '/crmpayments/src';
    if (is_dir($crmpaymentsSrc)) {
        \JLoader::registerNamespace('Alliance\\Library\\CrmPayments', $crmpaymentsSrc);
    }
}
