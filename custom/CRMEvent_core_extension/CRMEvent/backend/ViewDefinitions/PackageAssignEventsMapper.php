<?php

namespace App\Extension\CRMEvent\backend\ViewDefinitions;

use App\FieldDefinitions\Entity\FieldDefinition;
use App\ViewDefinitions\Entity\ViewDefinition;
use App\ViewDefinitions\LegacyHandler\ViewDefinitionMapperInterface;

class PackageAssignEventsMapper implements ViewDefinitionMapperInterface
{
    public function getKey(): string
    {
        return 'crmevent-package-assign-events';
    }

    public function getModule(): string
    {
        return 'ev_Packages';
    }

    public function map(ViewDefinition $definition, FieldDefinition $fieldDefinition): void
    {
        $subpanels = $definition->getSubPanel() ?? [];
        if (empty($subpanels['ev_package_events']['top_buttons'])) {
            return;
        }
        foreach ($subpanels['ev_package_events']['top_buttons'] as &$button) {
            if (($button['widget_class'] ?? '') === 'SubPanelTopAssignPackageEvents') {
                $button['labelKey'] = 'LBL_ASSIGN_EVENTS';
                $button['module'] = 'ev_Packages';
                $button['moduleAction'] = 'AssignEvents';
            }
        }
        unset($button);
        $definition->setSubPanel($subpanels);
    }
}
