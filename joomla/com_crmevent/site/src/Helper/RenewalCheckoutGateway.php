<?php

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

class RenewalCheckoutGateway extends \Omnipay\Stripe\CheckoutGateway
{
    public function purchase(array $parameters = array())
    {
        return $this->createRequest(RenewalCheckoutRequest::class, $parameters);
    }
}
