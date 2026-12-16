<?php

namespace App\Extension\CRMEvent\backend\Process;

class PackageReleaseUnrenewedAction extends PackageAction
{
    public function getProcessType(): string
    {
        return 'record-crmevent-release-unrenewed';
    }

    protected function getLegacyAction(): string
    {
        return 'ReleaseUnrenewed';
    }
}
