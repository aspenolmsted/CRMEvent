<?php

$manifest = array(
    'acceptable_sugar_versions' => array(
        'regex_matches' => array(
            '^6\.5\.[0-9]+$',
            '^7\.[0-9]+\.[0-9]+$', '^8\.[0-9]+\.[0-9]+$',
        ),
    ),
    'acceptable_sugar_flavors' => array(
        'CE',
        'PRO',
        'ENT',
    ),
    'readme' => 'README.md',
    'key' => 'ev_events',
    'author' => 'Aspen Olmsted',
    'description' => 'Event ticketing, packages, subscriptions, registration, seat maps, ticket returns and exchanges, donation tracking, and Joomla integration for SuiteCRM.',
    'icon' => '',
    'is_uninstallable' => true,
    'name' => 'CRMEvent',
    'published_date' => '2026-12-13 11:43:43',
    'type' => 'module',
    'version' => '1.0.62',
    'remove_tables' => 'prompt',
);

$installdefs = array(
    'id' => 'ev_events',

    // 1. Register Custom Beans & Modules
    'beans' => array(
        array(
            'module' => 'ev_Venues',
            'class' => 'ev_Venues',
            'path' => 'modules/ev_Venues/ev_Venues.php',
            'tab' => true,
        ),
        array(
            'module' => 'ev_Programs',
            'class' => 'ev_Programs',
            'path' => 'modules/ev_Programs/ev_Programs.php',
            'tab' => true,
        ),
        array(
            'module' => 'ev_VenueSeats',
            'class' => 'ev_VenueSeats',
            'path' => 'modules/ev_VenueSeats/ev_VenueSeats.php',
            'tab' => false,
        ),
        array(
            'module' => 'ev_EventSeats',
            'class' => 'ev_EventSeats',
            'path' => 'modules/ev_EventSeats/ev_EventSeats.php',
            'tab' => true,
        ),
        array(
            'module' => 'ev_TicketTypes',
            'class' => 'ev_TicketTypes',
            'path' => 'modules/ev_TicketTypes/ev_TicketTypes.php',
            'tab' => true,
        ),
        array(
            'module' => 'ev_EventTicketTypes',
            'class' => 'ev_EventTicketTypes',
            'path' => 'modules/ev_EventTicketTypes/ev_EventTicketTypes.php',
            'tab' => false,
        ),
        array(
            'module' => 'ev_Registrations',
            'class' => 'ev_Registrations',
            'path' => 'modules/ev_Registrations/ev_Registrations.php',
            'tab' => true,
        ),
        array(
            'module' => 'ev_Packages',
            'class' => 'ev_Packages',
            'path' => 'modules/ev_Packages/ev_Packages.php',
            'tab' => true,
        ),
        array(
            'module' => 'ev_PackageEvents',
            'class' => 'ev_PackageEvents',
            'path' => 'modules/ev_PackageEvents/ev_PackageEvents.php',
            'tab' => false,
        ),
        array(
            'module' => 'ev_PackageSubscriptions',
            'class' => 'ev_PackageSubscriptions',
            'path' => 'modules/ev_PackageSubscriptions/ev_PackageSubscriptions.php',
            'tab' => true,
        ),
    ),

    // 2. Copy Module Directories & Custom Extensions
    'copy' => array(
        array(
            'from' => '<basepath>/modules/ev_Venues',
            'to' => 'modules/ev_Venues',
        ),
        array(
            'from' => '<basepath>/modules/ev_Programs',
            'to' => 'modules/ev_Programs',
        ),
        array(
            'from' => '<basepath>/custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopCreateEventSeries.php',
            'to' => 'custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopCreateEventSeries.php',
        ),
        array(
            'from' => '<basepath>/custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopCreateProgramEvent.php',
            'to' => 'custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopCreateProgramEvent.php',
        ),
        array(
            'from' => '<basepath>/custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopAssignTicketEvents.php',
            'to' => 'custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopAssignTicketEvents.php',
        ),
        array(
            'from' => '<basepath>/custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopAssignPackageEvents.php',
            'to' => 'custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopAssignPackageEvents.php',
        ),
        array(
            'from' => '<basepath>/modules/ev_VenueSeats',
            'to' => 'modules/ev_VenueSeats',
        ),
        array(
            'from' => '<basepath>/modules/ev_EventSeats',
            'to' => 'modules/ev_EventSeats',
        ),
        array(
            'from' => '<basepath>/modules/ev_TicketTypes',
            'to' => 'modules/ev_TicketTypes',
        ),
        array(
            'from' => '<basepath>/modules/ev_EventTicketTypes',
            'to' => 'modules/ev_EventTicketTypes',
        ),
        array(
            'from' => '<basepath>/modules/ev_Registrations',
            'to' => 'modules/ev_Registrations',
        ),
        array(
            'from' => '<basepath>/modules/ev_Packages',
            'to' => 'modules/ev_Packages',
        ),
        array(
            'from' => '<basepath>/modules/ev_PackageEvents',
            'to' => 'modules/ev_PackageEvents',
        ),
        array(
            'from' => '<basepath>/modules/ev_PackageSubscriptions',
            'to' => 'modules/ev_PackageSubscriptions',
        ),
        array(
            'from' => '<basepath>/custom/Extension/application/Ext/EntryPointRegistry',
            'to' => 'custom/Extension/application/Ext/EntryPointRegistry',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Contacts',
            'to' => 'custom/Extension/modules/Contacts',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/FP_events',
            'to' => 'custom/Extension/modules/FP_events',
        ),
        array(
            'from' => '<basepath>/custom/include/SugarFields/Fields/Crmeventtime',
            'to' => 'custom/include/SugarFields/Fields/Crmeventtime',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration/Ext/Administration/crmevent_fees.php',
            'to' => 'custom/Extension/modules/Administration/Ext/Administration/crmevent_fees.php',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration/Ext/Administration/crmevent_timeslots.php',
            'to' => 'custom/Extension/modules/Administration/Ext/Administration/crmevent_timeslots.php',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Schedulers/Ext/ScheduledTasks/crmevent_license.php',
            'to' => 'custom/Extension/modules/Schedulers/Ext/ScheduledTasks/crmevent_license.php',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Schedulers/Ext/Language/en_us.crmevent_license.php',
            'to' => 'custom/Extension/modules/Schedulers/Ext/Language/en_us.crmevent_license.php',
        ),
        array(
            'from' => '<basepath>/custom/themes/default/images/crmevent-timeslots.png',
            'to' => 'custom/themes/default/images/crmevent-timeslots.png',
        ),
        array(
            'from' => '<basepath>/modules/AOS_PDF_Templates/samples/smpl_Order_Confirmation.php',
            'to' => 'modules/AOS_PDF_Templates/samples/smpl_Order_Confirmation.php',
        ),
        array(
            'from' => '<basepath>/modules/AOS_PDF_Templates/samples/smpl_Ticket.php',
            'to' => 'modules/AOS_PDF_Templates/samples/smpl_Ticket.php',
        ),
    ),

    // SuiteCRM 8 installs these paths relative to its extensions directory.
    'copy_core_extensions' => array(
        array(
            'from' => '<basepath>/custom/CRMEvent_core_extension/CRMEvent',
            'to' => 'CRMEvent',
        ),
    ),

    // 3. Language Strings & Dropdown Lists
    'language' => array(
        array(
            'from' => '<basepath>/custom/Extension/modules/Administration/Ext/Language/en_us.crmevent_fees.php',
            'to_module' => 'Administration',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/application/Ext/Language/en_us.ev_events.php',
            'to_module' => 'application',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/Contacts/Ext/Language/en_us.ev_events.php',
            'to_module' => 'Contacts',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/FP_events/Ext/Language/en_us.ev_events.php',
            'to_module' => 'FP_events',
            'language' => 'en_us',
        ),
        array(
            'from' => '<basepath>/custom/Extension/modules/AOS_PDF_Templates/Ext/Language/en_us.ev_events.php',
            'to_module' => 'AOS_PDF_Templates',
            'language' => 'en_us',
        ),
    ),

    // 4. Logic Hooks (Venue Seat Cloning, QR Codes, Seat Reservation & Capacity Rollups)
    'logic_hooks' => array(
        array(
            'module' => 'ev_Registrations',
            'hook' => 'after_retrieve',
            'order' => 10,
            'description' => 'Build one-page-per-seat PDF ticket content for registration templates',
            'file' => 'modules/ev_Registrations/ev_RegistrationsHooks.php',
            'class' => 'ev_RegistrationsHooks',
            'function' => 'afterRetrieveRegistration',
        ),
        array(
            'module' => 'FP_events',
            'hook' => 'after_save',
            'order' => 10,
            'description' => 'Clone venue seats to event seats when a venue is assigned to an event',
            'file' => 'modules/ev_Venues/ev_EventVenueHooks.php',
            'class' => 'ev_EventVenueHooks',
            'function' => 'syncVenueSeatsToEvent',
        ),
        array(
            'module' => 'ev_Registrations',
            'hook' => 'before_save',
            'order' => 10,
            'description' => 'Generate confirmation code and QR check-in token before saving registration',
            'file' => 'modules/ev_Registrations/ev_RegistrationsHooks.php',
            'class' => 'ev_RegistrationsHooks',
            'function' => 'beforeSaveRegistration',
        ),
        array(
            'module' => 'ev_Registrations',
            'hook' => 'after_save',
            'order' => 10,
            'description' => 'Update seat reservation status, ticket counts, and remaining capacity on registration save',
            'file' => 'modules/ev_Registrations/ev_RegistrationsHooks.php',
            'class' => 'ev_RegistrationsHooks',
            'function' => 'afterSaveRegistration',
        ),
        array(
            'module' => 'ev_Registrations',
            'hook' => 'after_delete',
            'order' => 10,
            'description' => 'Release seats and recalculate ticket counts and remaining capacity on registration delete',
            'file' => 'modules/ev_Registrations/ev_RegistrationsHooks.php',
            'class' => 'ev_RegistrationsHooks',
            'function' => 'afterDeleteRegistration',
        ),
    ),
    'post_execute' => array(
        '<basepath>/scripts/post_install.php',
    ),
);