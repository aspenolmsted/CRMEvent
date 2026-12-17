<?php

namespace App\Extension\CRMEvent\backend\Process;

use ApiPlatform\Exception\InvalidArgumentException;
use App\Module\Service\ModuleNameMapperInterface;
use App\Process\Entity\Process;
use App\Process\Service\ProcessHandlerInterface;

class TicketTypeConfigurePricesAction implements ProcessHandlerInterface
{
    private $moduleNameMapper;

    public function __construct(ModuleNameMapperInterface $moduleNameMapper)
    {
        $this->moduleNameMapper = $moduleNameMapper;
    }

    public function getProcessType(): string
    {
        return 'record-crmevent-configure-prices';
    }

    public function requiredAuthRole(): string
    {
        return 'ROLE_USER';
    }

    public function getRequiredACLs(Process $process): array
    {
        $options = $process->getOptions();
        return ['ev_TicketTypes' => [['action' => 'edit', 'record' => $options['id'] ?? '']]];
    }

    public function configure(Process $process): void
    {
        $process->setId($this->getProcessType());
        $process->setAsync(false);
    }

    public function validate(Process $process): void
    {
        $options = $process->getOptions();
        if (empty($options['module']) || !is_string($options['module'])
            || $this->moduleNameMapper->toLegacy($options['module']) !== 'ev_TicketTypes'
            || empty($options['id']) || !is_string($options['id'])
            || ($options['action'] ?? '') !== $this->getProcessType()) {
            throw new InvalidArgumentException('Invalid ticket type action options');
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
                'route' => $options['module'] . '/ConfigurePrices/' . rawurlencode($options['id']),
                'queryParams' => [],
            ],
        ]);
    }
}
