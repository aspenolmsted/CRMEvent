<?php

namespace App\FieldDefinitions\Entity {
    class FieldDefinition
    {
    }
}

namespace App\ViewDefinitions\Entity {
    class ViewDefinition
    {
        private $subpanels;

        public function __construct(array $subpanels)
        {
            $this->subpanels = $subpanels;
        }

        public function getSubPanel()
        {
            return $this->subpanels;
        }

        public function setSubPanel($subpanels)
        {
            $this->subpanels = $subpanels;
        }
    }
}

namespace App\ViewDefinitions\LegacyHandler {
    interface ViewDefinitionMapperInterface
    {
        public function getKey(): string;
        public function getModule(): string;
        public function map(
            \App\ViewDefinitions\Entity\ViewDefinition $definition,
            \App\FieldDefinitions\Entity\FieldDefinition $fieldDefinition
        ): void;
    }
}

namespace {
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/ViewDefinitions/EventSeriesButtonMapper.php';
    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/ViewDefinitions/TicketTypeAssignEventsMapper.php';

    $normal = ['widget_class' => 'SubPanelTopCreateProgramEvent', 'labelKey' => 'LBL_QUICK_CREATE', 'action' => 'create'];
    $series = ['widget_class' => 'SubPanelTopCreateEventSeries', 'labelKey' => 'LBL_QUICK_CREATE', 'action' => 'create', 'modes' => ['list']];
    $other = ['top_buttons' => [$series]];
    $definition = new \App\ViewDefinitions\Entity\ViewDefinition([
        'fp_events' => ['top_buttons' => [$normal, $series]],
        'other' => $other,
    ]);
    $mapper = new \App\Extension\CRMEvent\backend\ViewDefinitions\EventSeriesButtonMapper();
    $mapper->map($definition, new \App\FieldDefinitions\Entity\FieldDefinition());
    $result = $definition->getSubPanel();

    if ($mapper->getModule() !== 'ev_Programs'
        || $result['fp_events']['top_buttons'][0]['labelKey'] !== 'LBL_CREATE_PROGRAM_EVENT'
        || $result['fp_events']['top_buttons'][0]['module'] !== 'ev_Programs'
        || $result['fp_events']['top_buttons'][0]['moduleAction'] !== 'CreateProgramEvent'
        || $result['fp_events']['top_buttons'][0]['extraParams']['crmevent_native'] !== '1'
        || $result['fp_events']['top_buttons'][0]['action'] !== 'create'
        || $result['other'] !== $other
        || $result['fp_events']['top_buttons'][1]['labelKey'] !== 'LBL_CREATE_EVENT_SERIES'
        || $result['fp_events']['top_buttons'][1]['module'] !== 'ev_Programs'
        || $result['fp_events']['top_buttons'][1]['moduleAction'] !== 'CreateEventSeries'
        || $result['fp_events']['top_buttons'][1]['action'] !== 'create') {
        throw new \RuntimeException('SuiteCRM 8 series button was not mapped correctly');
    }

    $definition = new \App\ViewDefinitions\Entity\ViewDefinition([
        'ev_event_ticket_types' => ['top_buttons' => [
            ['widget_class' => 'SubPanelTopAssignTicketEvents', 'action' => 'create'],
            ['widget_class' => 'SubPanelTopCreateButton', 'action' => 'create'],
        ]],
    ]);
    $assignMapper = new \App\Extension\CRMEvent\backend\ViewDefinitions\TicketTypeAssignEventsMapper();
    $assignMapper->map($definition, new \App\FieldDefinitions\Entity\FieldDefinition());
    $buttons = $definition->getSubPanel()['ev_event_ticket_types']['top_buttons'];
    if ($assignMapper->getModule() !== 'ev_TicketTypes'
        || $buttons[0]['labelKey'] !== 'LBL_ASSIGN_EVENTS'
        || $buttons[0]['module'] !== 'ev_TicketTypes'
        || $buttons[0]['moduleAction'] !== 'AssignEvents'
        || $buttons[1]['widget_class'] !== 'SubPanelTopCreateButton') {
        throw new \RuntimeException('SuiteCRM 8 ticket assignment button was not mapped correctly');
    }

    require_once __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/ViewDefinitions/PackageAssignEventsMapper.php';
    $definition = new \App\ViewDefinitions\Entity\ViewDefinition([
        'ev_package_events' => ['top_buttons' => [
            ['widget_class' => 'SubPanelTopAssignPackageEvents', 'action' => 'create'],
            ['widget_class' => 'SubPanelTopCreateButton', 'action' => 'create'],
        ]],
    ]);
    $packageMapper = new \App\Extension\CRMEvent\backend\ViewDefinitions\PackageAssignEventsMapper();
    $packageMapper->map($definition, new \App\FieldDefinitions\Entity\FieldDefinition());
    $buttons = $definition->getSubPanel()['ev_package_events']['top_buttons'];
    if ($packageMapper->getModule() !== 'ev_Packages'
        || $buttons[0]['module'] !== 'ev_Packages'
        || $buttons[0]['moduleAction'] !== 'AssignEvents'
        || $buttons[1]['widget_class'] !== 'SubPanelTopCreateButton') {
        throw new \RuntimeException('SuiteCRM 8 package assignment button was not mapped correctly');
    }

    echo "SuiteCRM 8 series button tests passed\n";
}
