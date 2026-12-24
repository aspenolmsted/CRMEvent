<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

class RenewalCheckoutGateway extends \Omnipay\Stripe\CheckoutGateway
{
    public function purchase(array $parameters = array())
    {
        return $this->createRequest(RenewalCheckoutRequest::class, $parameters);
    }
}
