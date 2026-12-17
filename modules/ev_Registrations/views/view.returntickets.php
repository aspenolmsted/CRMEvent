<?php

require_once 'modules/ev_Registrations/CRMEventReturnView.php';

class ev_RegistrationsViewReturntickets extends CRMEventReturnView
{
    protected function returnModule(): string
    {
        return 'ev_Registrations';
    }
}
