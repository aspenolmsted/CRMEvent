<?php

namespace App\Extension\CRMEvent\backend\ViewDefinitions;

use App\ViewDefinitions\Service\MassUpdateDefinitionMapperInterface;
use App\Module\Service\ModuleNameMapperInterface;

class EventMassUpdateMapper implements MassUpdateDefinitionMapperInterface
{
    private $moduleNameMapper;

    public function __construct(ModuleNameMapperInterface $moduleNameMapper)
    {
        $this->moduleNameMapper = $moduleNameMapper;
    }

    public function getKey(): string
    {
        return 'crmevent-event-mass-update-times';
    }

    public function getModule(): string
    {
        return 'default';
    }

    public function map(string $module, array &$fields, array $vardefs): void
    {
        if ($this->moduleNameMapper->toLegacy($module) !== 'FP_events') {
            return;
        }
        foreach (array('timeslot_start_c', 'timeslot_end_c') as $name) {
            if (empty($vardefs[$name])) {
                continue;
            }
            $definition = $vardefs[$name];
            $definition['type'] = 'varchar';
            unset($definition['custom_type']);
            $fields[] = array(
                'name' => $name,
                'label' => $definition['vname'] ?? '',
                'type' => 'varchar',
                'fieldDefinition' => $definition,
            );
        }
    }
}
