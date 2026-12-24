<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

class RenewalCheckoutRequest extends \Omnipay\Stripe\Message\Checkout\PurchaseRequest
{
    public function getData()
    {
        $data = parent::getData();
        $data['allowed_payment_method_types'] = $data['payment_method_types'];
        unset($data['payment_method_types']);
        $data['metadata'] = $this->getMetadata();
        $data['client_reference_id'] = $this->getClientReferenceId();
        return $data;
    }
}
