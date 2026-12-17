<?php

namespace App\Extension\CRMEvent\backend\ViewDefinitions;

use App\FieldDefinitions\Entity\FieldDefinition;
use App\ViewDefinitions\Entity\ViewDefinition;
use App\ViewDefinitions\LegacyHandler\ViewDefinitionMapperInterface;

class TicketTypeAssignEventsMapper implements ViewDefinitionMapperInterface
{
    public function getKey(): string
    {
        return 'crmevent-ticket-type-assign-events';
    }

    public function getModule(): string
    {
        return 'ev_TicketTypes';
    }

    public function map(ViewDefinition $definition, FieldDefinition $fieldDefinition): void
    {
        $subpanels = $definition->getSubPanel() ?? [];
        if (empty($subpanels['ev_event_ticket_types']['top_buttons'])) {
            return;
        }
        foreach ($subpanels['ev_event_ticket_types']['top_buttons'] as &$button) {
            if (($button['widget_class'] ?? '') === 'SubPanelTopAssignTicketEvents') {
                $button['labelKey'] = 'LBL_ASSIGN_EVENTS';
                $button['module'] = 'ev_TicketTypes';
                $button['moduleAction'] = 'AssignEvents';
            }
        }
        unset($button);
        $definition->setSubPanel($subpanels);
    }
}
