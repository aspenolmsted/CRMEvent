<?php

namespace App\Extension\CRMEvent\backend\Process;

use ApiPlatform\Exception\InvalidArgumentException;
use App\Module\Service\ModuleNameMapperInterface;
use App\Process\Entity\Process;
use App\Process\Service\ProcessHandlerInterface;

abstract class PackageAction implements ProcessHandlerInterface
{
    private $moduleNameMapper;

    public function __construct(ModuleNameMapperInterface $moduleNameMapper)
    {
        $this->moduleNameMapper = $moduleNameMapper;
    }

    abstract protected function getLegacyAction(): string;

    public function requiredAuthRole(): string
    {
        return 'ROLE_USER';
    }

    public function getRequiredACLs(Process $process): array
    {
        $options = $process->getOptions();
        return [
            'ev_Packages' => [['action' => 'edit', 'record' => $options['id'] ?? '']],
        ];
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
            || $this->moduleNameMapper->toLegacy($options['module']) !== 'ev_Packages'
            || empty($options['id']) || !is_string($options['id'])
            || ($options['action'] ?? '') !== $this->getProcessType()) {
            throw new InvalidArgumentException('Invalid package action options');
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
                'route' => $options['module'] . '/' . $this->getLegacyAction() . '/' . rawurlencode($options['id']),
                'queryParams' => [],
            ],
        ]);
    }
}
