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

    $normal = ['widget_class' => 'SubPanelTopCreateButton', 'labelKey' => 'LBL_QUICK_CREATE', 'action' => 'create'];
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
        || $result['fp_events']['top_buttons'][0] !== $normal
        || $result['other'] !== $other
        || $result['fp_events']['top_buttons'][1]['labelKey'] !== 'LBL_CREATE_EVENT_SERIES'
        || $result['fp_events']['top_buttons'][1]['module'] !== 'ev_Programs'
        || $result['fp_events']['top_buttons'][1]['moduleAction'] !== 'CreateEventSeries'
        || $result['fp_events']['top_buttons'][1]['action'] !== 'create') {
        throw new \RuntimeException('SuiteCRM 8 series button was not mapped correctly');
    }

    echo "SuiteCRM 8 series button tests passed\n";
}
