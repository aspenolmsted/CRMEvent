<?php

namespace ApiPlatform\Exception {
    class InvalidArgumentException extends \InvalidArgumentException {}
}

namespace App\Module\Service {
    interface ModuleNameMapperInterface
    {
        public function toLegacy(string $module): string;
    }
}

namespace App\Process\Entity {
    class Process
    {
        public $options;
        public $id;
        public $async;
        public $status;
        public $messages;
        public $data;

        public function __construct(array $options) { $this->options = $options; }
        public function getOptions() { return $this->options; }
        public function setId($id) { $this->id = $id; }
        public function setAsync($async) { $this->async = $async; }
        public function setStatus($status) { $this->status = $status; }
        public function setMessages($messages) { $this->messages = $messages; }
        public function setData($data) { $this->data = $data; }
    }
}

namespace App\Process\Service {
    interface ProcessHandlerInterface
    {
        public function getProcessType(): string;
        public function requiredAuthRole(): string;
        public function getRequiredACLs(\App\Process\Entity\Process $process): array;
        public function configure(\App\Process\Entity\Process $process): void;
        public function validate(\App\Process\Entity\Process $process): void;
        public function run(\App\Process\Entity\Process $process);
    }
}

namespace {
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/Process/PackageAction.php';
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/Process/PackageRolloverAction.php';
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/Process/PackageReleaseUnrenewedAction.php';
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/Process/TicketTypeConfigurePricesAction.php';
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/Process/StaffReturnAction.php';
    require __DIR__ . '/../modules/ev_Packages/metadata/detailviewdefs.php';
    require __DIR__ . '/../modules/ev_TicketTypes/metadata/detailviewdefs.php';
    require __DIR__ . '/../modules/ev_Registrations/metadata/detailviewdefs.php';
    require __DIR__ . '/../modules/ev_PackageSubscriptions/metadata/detailviewdefs.php';
    require __DIR__ . '/../manifest.php';

    foreach ($installdefs['copy'] as $copy) {
        if (preg_match('~(^|/)\.\.(/|$)~', str_replace('\\', '/', $copy['to']))) {
            throw new \RuntimeException('A regular installer copy leaves the legacy root.');
        }
    }
    $coreCopies = $installdefs['copy_core_extensions'] ?? [];
    if (count($coreCopies) !== 1 || $coreCopies[0]['to'] !== 'CRMEvent'
        || $coreCopies[0]['from'] !== '<basepath>/custom/CRMEvent_core_extension/CRMEvent'
        || !is_dir(str_replace('<basepath>', dirname(__DIR__), $coreCopies[0]['from']))) {
        throw new \RuntimeException('SuiteCRM 8 native integration is not configured for the core extension installer.');
    }

    $mapper = new class implements \App\Module\Service\ModuleNameMapperInterface {
        public function toLegacy(string $module): string
        {
            return ['ev-packages' => 'ev_Packages', 'ev-ticket-types' => 'ev_TicketTypes',
                'ev-registrations' => 'ev_Registrations', 'ev-package-subscriptions' => 'ev_PackageSubscriptions'][$module] ?? $module;
        }
    };
    $cases = [
        ['crmevent-rollover', 'LBL_ROLLOVER', 'Rollover', new \App\Extension\CRMEvent\backend\Process\PackageRolloverAction($mapper)],
        ['crmevent-release-unrenewed', 'LBL_RELEASE_UNRENEWED', 'ReleaseUnrenewed', new \App\Extension\CRMEvent\backend\Process\PackageReleaseUnrenewedAction($mapper)],
    ];
    foreach ($cases as [$key, $label, $action, $handler]) {
        $definition = $viewdefs['ev_Packages']['DetailView']['recordActions']['actions'][$key] ?? null;
        if (!$definition || $definition['key'] !== $key || $definition['labelKey'] !== $label
            || $definition['asyncProcess'] !== true || $definition['modes'] !== ['detail']
            || $definition['acl'] !== ['edit'] || $handler->getProcessType() !== 'record-' . $key) {
            throw new \RuntimeException('Invalid SuiteCRM 8 action definition: ' . $key);
        }
        $options = ['module' => 'ev-packages', 'id' => 'package-123', 'action' => $handler->getProcessType()];
        $process = new \App\Process\Entity\Process($options);
        $handler->configure($process);
        $handler->validate($process);
        $handler->run($process);
        if ($handler->requiredAuthRole() !== 'ROLE_USER'
            || $handler->getRequiredACLs($process) !== ['ev_Packages' => [['action' => 'edit', 'record' => 'package-123']]]
            || $process->id !== $handler->getProcessType() || $process->async !== false
            || $process->status !== 'success' || $process->data['handler'] !== 'redirect'
            || $process->data['params']['route'] !== 'ev-packages/' . $action . '/package-123') {
            throw new \RuntimeException('Invalid SuiteCRM 8 package redirect: ' . $key);
        }
        foreach ([
            array_merge($options, ['module' => 'accounts']),
            array_merge($options, ['id' => '']),
            array_merge($options, ['action' => 'record-other']),
        ] as $invalidOptions) {
            try {
                $handler->validate(new \App\Process\Entity\Process($invalidOptions));
                throw new \RuntimeException('Invalid options were accepted: ' . $key);
            } catch (\ApiPlatform\Exception\InvalidArgumentException $expected) {
            }
            $handler = new \App\Extension\CRMEvent\backend\Process\StaffReturnAction($mapper);
            foreach (['ev-registrations' => 'ev_Registrations', 'ev-package-subscriptions' => 'ev_PackageSubscriptions'] as $route => $legacy) {
                $definition = $viewdefs[$legacy]['DetailView']['recordActions']['actions']['crmevent-return-tickets'] ?? null;
                if (!$definition || $definition['acl'] !== ['edit'] || $definition['labelKey'] !== 'LBL_RETURN_TICKETS') {
                    throw new \RuntimeException('Staff return action missing for ' . $legacy);
                }
                $options = ['module' => $route, 'id' => 'record-123', 'action' => $handler->getProcessType()];
                $process = new \App\Process\Entity\Process($options);
                $handler->validate($process);
                $handler->configure($process);
                $handler->run($process);
                if ($handler->getRequiredACLs($process) !== [$legacy => [['action' => 'edit', 'record' => 'record-123']]]
                    || $process->data['params']['route'] !== $route . '/ReturnTickets/record-123') {
                    throw new \RuntimeException('Invalid SuiteCRM 8 staff return redirect');
                }
            }
            try {
                $handler->validate(new \App\Process\Entity\Process(['module' => 'accounts', 'id' => 'record-123', 'action' => $handler->getProcessType()]));
                throw new \RuntimeException('Invalid staff return module was accepted');
            } catch (\ApiPlatform\Exception\InvalidArgumentException $expected) {
            }
        }
    }
    $handler = new \App\Extension\CRMEvent\backend\Process\TicketTypeConfigurePricesAction($mapper);
    $definition = $viewdefs['ev_TicketTypes']['DetailView']['recordActions']['actions']['crmevent-configure-prices'] ?? null;
    if (!$definition || $definition['key'] !== 'crmevent-configure-prices'
        || $definition['labelKey'] !== 'LBL_CONFIGURE_PRICES'
        || $definition['asyncProcess'] !== true || $definition['modes'] !== ['detail']
        || $definition['acl'] !== ['edit'] || $definition['params']['expanded'] !== true) {
        throw new \RuntimeException('Invalid SuiteCRM 8 ticket price action definition');
    }
    $options = ['module' => 'ev-ticket-types', 'id' => 'type-123', 'action' => $handler->getProcessType()];
    $process = new \App\Process\Entity\Process($options);
    $handler->validate($process);
    $handler->configure($process);
    $handler->run($process);
    if ($handler->getProcessType() !== 'record-crmevent-configure-prices'
        || $handler->requiredAuthRole() !== 'ROLE_USER'
        || $handler->getRequiredACLs($process) !== ['ev_TicketTypes' => [['action' => 'edit', 'record' => 'type-123']]]
        || $process->id !== $handler->getProcessType() || $process->async !== false
        || $process->status !== 'success' || $process->data['handler'] !== 'redirect'
        || $process->data['params']['route'] !== 'ev-ticket-types/ConfigurePrices/type-123') {
        throw new \RuntimeException('Invalid SuiteCRM 8 ticket price redirect');
    }
    foreach ([
        array_merge($options, ['module' => 'accounts']),
        array_merge($options, ['id' => '']),
        array_merge($options, ['action' => 'record-other']),
    ] as $invalidOptions) {
        try {
            $handler->validate(new \App\Process\Entity\Process($invalidOptions));
            throw new \RuntimeException('Invalid ticket price action options were accepted');
        } catch (\ApiPlatform\Exception\InvalidArgumentException $expected) {
        }
    }
    echo "SuiteCRM 8 package action tests passed\n";
}
