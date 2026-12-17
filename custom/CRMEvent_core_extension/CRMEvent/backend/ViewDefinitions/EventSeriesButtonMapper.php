<?php

namespace App\Extension\CRMEvent\backend\ViewDefinitions;

use App\FieldDefinitions\Entity\FieldDefinition;
use App\ViewDefinitions\Entity\ViewDefinition;
use App\ViewDefinitions\LegacyHandler\ViewDefinitionMapperInterface;

class EventSeriesButtonMapper implements ViewDefinitionMapperInterface
{
    public function getKey(): string
    {
        return 'crmevent-event-series-button';
    }

    public function getModule(): string
    {
        return 'ev_Programs';
    }

    public function map(ViewDefinition $definition, FieldDefinition $fieldDefinition): void
    {
        $subpanels = $definition->getSubPanel() ?? [];
        if (empty($subpanels['fp_events']['top_buttons'])) {
            return;
        }
        foreach ($subpanels['fp_events']['top_buttons'] as &$button) {
            if (($button['widget_class'] ?? '') === 'SubPanelTopCreateProgramEvent') {
                $button['labelKey'] = 'LBL_CREATE_PROGRAM_EVENT';
                $button['module'] = 'ev_Programs';
                $button['moduleAction'] = 'CreateProgramEvent';
                $button['extraParams']['crmevent_native'] = '1';
            }
            if (($button['widget_class'] ?? '') === 'SubPanelTopCreateEventSeries') {
                $button['labelKey'] = 'LBL_CREATE_EVENT_SERIES';
                $button['module'] = 'ev_Programs';
                $button['moduleAction'] = 'CreateEventSeries';
            }
        }
        unset($button);
        $definition->setSubPanel($subpanels);
    }
}
