<?php

namespace App\ViewDefinitions\Service {
    interface MassUpdateDefinitionMapperInterface
    {
        public function getKey(): string;
        public function getModule(): string;
        public function map(string $module, array &$fields, array $vardefs): void;
    }
}

namespace App\Module\Service {
    interface ModuleNameMapperInterface
    {
        public function toLegacy(string $module): string;
    }
}

namespace {
    set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());
    require __DIR__ . '/../custom/include/SugarFields/Fields/Crmeventtime/SugarFieldCrmeventtime.php';
    require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php';
    require __DIR__ . '/../custom/CRMEvent_core_extension/CRMEvent/backend/ViewDefinitions/EventMassUpdateMapper.php';

    $handler = new \SugarFieldCrmeventtime();
    $hooks = new \CRMEventEventTimeHooks();
    foreach (['true', true] as $massUpdate) {
        $event = (object) [
            'timeslot_start_c' => '13:17:30',
            'timeslot_end_c' => '24:00',
            'fetched_row' => ['timeslot_start_c' => '13:17:30', 'timeslot_end_c' => '24:00'],
        ];
        $params = ['massupdate' => $massUpdate, 'timeslot_start_c' => '09:45'];
        $handler->save($event, $params, 'timeslot_start_c', []);
        $handler->save($event, $params, 'timeslot_end_c', []);
        $_POST = $params;
        $hooks->beforeSave($event);
        if ($event->timeslot_start_c !== '09:45:00' || $event->timeslot_end_c !== '24:00') {
            throw new \RuntimeException('Mass update changed an omitted time or ignored a selected time.');
        }
        $handler->save($event, ['massupdate' => $massUpdate, 'timeslot_end_c' => '00:00'], 'timeslot_end_c', []);
        $hooks->beforeSave($event);
        if ($event->timeslot_end_c !== '24:00') {
            throw new \RuntimeException('Equivalent midnight representation was not preserved.');
        }
    }
    $event = (object) ['timeslot_start_c' => '13:17:30'];
    $handler->save($event, ['massupdate' => true], 'timeslot_start_c', []);
    if ($event->timeslot_start_c !== '13:17:30') {
        throw new \RuntimeException('Unselected time lost its seconds.');
    }
    try {
        $handler->save($event, ['massupdate' => true, 'timeslot_start_c' => '25:30'], 'timeslot_start_c', []);
        throw new \RuntimeException('Invalid timeslot time was accepted.');
    } catch (\InvalidArgumentException $expected) {
    }
    $handler->save($event, ['timeslot_start_c' => '12:00'], 'timeslot_start_c', []);
    if ($event->timeslot_start_c !== '12:00') {
        throw new \RuntimeException('Normal edits did not use the standard time handler.');
    }

    $dictionary = ['FP_events' => ['fields' => []]];
    require __DIR__ . '/../custom/Extension/modules/FP_events/Ext/Vardefs/ev_event_registration_fields.php';
    $definitions = $dictionary['FP_events']['fields'];
    foreach (['venue_name_c', 'timeslot_enabled_c', 'timeslot_interval_c', 'timeslot_capacity_c'] as $name) {
        if (empty($definitions[$name]['massupdate'])) {
            throw new \RuntimeException('Missing mass-update field ' . $name);
        }
    }
    if ($definitions['venue_name_c']['id_name'] !== 'venue_id_c') {
        throw new \RuntimeException('Venue selector is not linked to its ID.');
    }
    $moduleMapper = new class implements \App\Module\Service\ModuleNameMapperInterface {
        public function toLegacy(string $module): string
        {
            return $module === 'events' ? 'FP_events' : $module;
        }
    };
    $mapper = new \App\Extension\CRMEvent\backend\ViewDefinitions\EventMassUpdateMapper($moduleMapper);
    $fields = [];
    $mapper->map('events', $fields, $definitions);
    if (array_column($fields, 'name') !== ['timeslot_start_c', 'timeslot_end_c']
        || $fields[0]['type'] !== 'varchar' || $fields[0]['fieldDefinition']['type'] !== 'varchar') {
        throw new \RuntimeException('Native mass-update time definitions are invalid.');
    }
    $mapper->map('Contacts', $fields, $definitions);
    if (count($fields) !== 2) {
        throw new \RuntimeException('Event time fields leaked into another module.');
    }
    echo "Event mass update tests passed\n";
}
