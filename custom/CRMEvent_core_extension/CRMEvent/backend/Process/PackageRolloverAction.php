<?php

namespace App\Extension\CRMEvent\backend\Process;

class PackageRolloverAction extends PackageAction
{
    public function getProcessType(): string
    {
        return 'record-crmevent-rollover';
    }

    protected function getLegacyAction(): string
    {
        return 'Rollover';
    }
}
