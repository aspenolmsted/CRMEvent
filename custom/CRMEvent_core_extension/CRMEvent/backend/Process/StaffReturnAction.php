<?php

namespace App\Extension\CRMEvent\backend\Process;

use ApiPlatform\Exception\InvalidArgumentException;
use App\Module\Service\ModuleNameMapperInterface;
use App\Process\Entity\Process;
use App\Process\Service\ProcessHandlerInterface;

class StaffReturnAction implements ProcessHandlerInterface
{
    private $moduleNameMapper;

    public function __construct(ModuleNameMapperInterface $moduleNameMapper)
    {
        $this->moduleNameMapper = $moduleNameMapper;
    }

    public function getProcessType(): string
    {
        return 'record-crmevent-return-tickets';
    }

    public function requiredAuthRole(): string
    {
        return 'ROLE_USER';
    }

    public function getRequiredACLs(Process $process): array
    {
        $options = $process->getOptions();
        $module = is_string($options['module'] ?? null) ? $this->moduleNameMapper->toLegacy($options['module']) : '';
        if (!in_array($module, ['ev_Registrations', 'ev_PackageSubscriptions'], true)) {
            $module = 'ev_Registrations';
        }
        return [$module => [['action' => 'edit', 'record' => $options['id'] ?? '']]];
    }

    public function configure(Process $process): void
    {
        $process->setId($this->getProcessType());
        $process->setAsync(false);
    }

    public function validate(Process $process): void
    {
        $options = $process->getOptions();
        if (!is_string($options['module'] ?? null)
            || !in_array($this->moduleNameMapper->toLegacy($options['module']), ['ev_Registrations', 'ev_PackageSubscriptions'], true)
            || !is_string($options['id'] ?? null) || $options['id'] === ''
            || ($options['action'] ?? '') !== $this->getProcessType()) {
            throw new InvalidArgumentException('Invalid staff return action options');
        }
    }

    public function run(Process $process)
    {
        $options = $process->getOptions();
        $process->setStatus('success');
        $process->setMessages([]);
        $process->setData([
            'handler' => 'redirect',
            'params' => [
                'route' => $options['module'] . '/ReturnTickets/' . rawurlencode($options['id']),
                'queryParams' => [],
            ],
        ]);
    }
}
