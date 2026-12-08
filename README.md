# CRMEvent — Event Ticketing, Registration & Interactive Venue Seating for SuiteCRM & Joomla / WordPress

**Version:** 2.2.12 (Joomla component) / 1.0.16 (SuiteCRM package)
**Author:** Aspen Olmsted ([alliance.biz](https://alliance.biz))  
**Compatibility:** SuiteCRM 7.x / 8.x (SugarCRM 6.5 – 8.x CE) & Joomla 4.x / 5.x  

## Overview

**CRMEvent** is an end-to-end event ticketing, registration, and interactive SVG venue seating solution combining a SuiteCRM module package with a native Joomla 4/5 site component (`com_crmevent`). SuiteCRM manages venues, floor-plan layouts, seat templates, ticket tiers, and registrations, while Joomla provides the public event listing, interactive seat-selection map, and multi-seat registration checkout.

### Pricing by Seat Type

Each SuiteCRM Ticket Type has a **Seat Type**, **Ticket Price**, and **Event**. Open an event and use its **Ticket Types** subpanel to create or edit the event's ticket tiers; the subpanel shows each tier's seat type and price. Create ticket types for each event and seat type (for example, a VIP tier and a Standard tier). Existing ticket types default to Standard; update them or create additional types for other seat types. In Joomla, customers can choose a tier for each seat type, select seats across multiple types, and are charged the sum of the matching ticket prices. The chosen tier is recorded on each event seat and the registration keeps a seat-to-tier map.

In the Venue Seating Map Designer, click a stage, table, or seating section to edit its label and applicable layout settings; drag it to change its position. Save the map to persist the layout and regenerate the venue's seat templates.

Row sections and banquet tables support a configurable starting seat number and seat increment. The increment can be negative (for example, starting at 8 with an increment of -2 generates 8, 6, 4, 2).

For larger venues, add an overview floorplan in **Area Maps**, draw polygons for the venue areas, and assign each seating section to its area. Select **Edit Area Seating Layout** to work on only that area's sections and optional detail image. The Joomla seat map presents the overview and lets attendees drill down into each configured area.

After installing an update that adds pricing fields, run SuiteCRM **Quick Repair and Rebuild** so the `ev_ticket_types` and `ev_registrations` tables are updated.

### My Tickets: Returns and Exchanges

The Joomla `com_crmevent` component provides a **My Tickets** page for logged-in users. It finds SuiteCRM registrations by the authenticated Joomla account email and displays each registration's check-in QR code and active seats. A user can return or exchange an individual seat while the event has not started and the registration has not been checked in.

Returned tickets release their seats and the ticket's purchase-time value is recorded as a donation; no refund is made. Exchanges apply the original ticket value toward one available seat at another upcoming public event. A higher-priced replacement is charged only for the difference through the configured payment gateway. A lower-priced replacement records the difference as a donation, with no refund or credit.

Create a Joomla menu item for **My Tickets** (`com_crmevent`, view `tickets`) if you want a direct account-menu link; the public events view also links to it. Configure Stripe or PayPal in the component options to collect positive exchange differences. The component uses the logged-in Joomla email server-side and does not accept a client-supplied email for account access.

Under **CRMEvent → Options → Ticket Donation Settings**, choose **Registration only** to retain the existing behavior or **Create CRMFund Donation records** to additionally write a `fr_Donations` record for each returned ticket or lower-priced exchange difference. When CRMFund recording is enabled, enter the SuiteCRM `fr_Funds` record ID in **CRMFund Fund ID**. The API user must have Create/Edit access to `fr_Donations` and `fr_Funds`, in addition to the read permissions listed below.

The SuiteCRM API user configured in Joomla's CRMEvent component options must have **List** and **View** access to Contacts, Registrations (`ev_Registrations`), Events (`FP_events`), Event Seats (`ev_EventSeats`), and Ticket Types (`ev_TicketTypes`). It also needs **Create/Edit** access to Contacts and Registrations for checkout and ticket actions. These permissions are required to find and display tickets; the public seat-map endpoint does not replace them.

CRMEvent uses filtered queries through SuiteCRM's v4.1 API. In SuiteCRM's effective configuration, `disable_v4_api_query_where` must be set to `false` (for example, in `config_override.php`) or those lookups can return no records. Contact email matching uses SuiteCRM's `email_addr_bean_rel` and `email_addresses` tables because `email1` is not a physical Contacts table column.

The registration schema now stores ticket prices by seat and ticket-action history. After installing SuiteCRM package v1.0.12, run **Quick Repair and Rebuild**. New registrations get purchase-time price snapshots. Older mixed-tier registrations without snapshots cannot safely calculate a per-seat value, so their return/exchange actions will ask the customer to contact the event organizer.

### Event Packages and Subscriptions

Create shared entries in **Programs**, then assign the Program field to each event. Programs let related or recurring events be grouped independently of venues and dates.

On a Program's **Events** subpanel, select **Create Event Series** to create one event for each date in an inclusive date range. Each event uses the same start and end times in your SuiteCRM timezone and is named using the program name and date. The end time must be later on the same day. Set other event details, such as venue and ticket types, on the resulting events. In SuiteCRM 8, install the package with Module Loader and run **Quick Repair and Rebuild** to refresh the native subpanel action and language caches.

Create a package in SuiteCRM **Event Packages**, then add event rows in its **Package Events** subpanel and mark each event required or optional. A package must have at least one required event. Set **Minimum Distinct Programs** to `0` to disable the program rule, or to a positive number to require that many different programs. When enabled, every required or optional event selected by a subscriber must have a program and only one event from each program may be selected. The rule is enforced in Joomla and in SuiteCRM staff enrollment. The Joomla **Event Packages** view lists active packages; patrons select seats for every required event and may skip optional events. They choose the same number of seats for each selected event, while seat locations can differ. The package price is the sum of the selected event ticket prices.

Package checkout creates an `ev_PackageSubscriptions` record and one standard `ev_Registrations` record for each selected event. Each child registration retains the existing per-event seat reservation, check-in, exchange, and ticket-donation behavior. A package map overlays event availability when the events share the same venue and layout; otherwise patrons can switch between individual event maps. Logged-in patrons can open their subscription maps from **My Tickets** using the Joomla account email associated with the SuiteCRM Contact.

After installing SuiteCRM package v1.0.14, run **Quick Repair and Rebuild** to create the Programs module, package minimum-program field, and event Program relationship. The Joomla component is v2.2.12; add a Joomla menu item for `com_crmevent`, view `packages`, to provide a direct package-list link.

The Joomla API user needs **List/View** access to `ev_Programs`, `ev_Packages`, `ev_PackageEvents`, and `ev_PackageSubscriptions`, and **Create/Edit** access to `ev_PackageSubscriptions` and `ev_Registrations`, in addition to the event, seat, ticket type, and Contact permissions above. SuiteCRM administrators need edit access to **Programs**, **Events**, **Event Packages**, and **Package Events** to configure programs and packages.

---

## Repository Structure

```text
CRMEvent/
├── manifest.php                                # SuiteCRM Module Loader manifest (v1.0.14)
├── README.md
├── modules/                                    # SuiteCRM custom beans, hooks & public JSON endpoint
│   ├── ev_EventSeats/
│   │   ├── ev_EventSeats.php
│   │   └── publicmap.php                       # Unauthenticated JSON endpoint for Joomla seat maps
│   ├── ev_Registrations/
│   │   ├── ev_Registrations.php
│   │   └── ev_RegistrationsHooks.php           # Confirmation codes, QR tokens & inventory rollups
│   ├── ev_Packages/                            # Package definitions
│   ├── ev_Programs/                            # Shared parent grouping for events
│   ├── ev_PackageEvents/                       # Required/optional event membership
│   ├── ev_PackageSubscriptions/                # Parent subscription for per-event registrations
│   ├── ev_TicketTypes/
│   │   └── ev_TicketTypes.php
│   ├── ev_Venues/
│   │   ├── ev_Venues.php
│   │   └── ev_EventVenueHooks.php              # Clones venue seat templates onto events
│   └── ev_VenueSeats/
│       └── ev_VenueSeats.php
├── custom/                                     # SuiteCRM extensions (EntryPointRegistry, Vardefs, Subpanels)
│   └── Extension/
│       ├── application/
│       │   └── Ext/
│       │       ├── EntryPointRegistry/
│       │       │   └── crmevent_publicmap.php
│       │       └── Language/
│       │           └── en_us.ev_events.php
│       └── modules/
│           ├── Contacts/
│           │   └── Ext/
│           │       ├── Language/en_us.ev_events.php
│           │       ├── Layoutdefs/ev_contact_subpanels.php
│           │       └── Vardefs/ev_contact_registrations_rel.php
│           └── FP_events/
│               └── Ext/
│                   ├── Language/en_us.ev_events.php
│                   ├── Layoutdefs/ev_event_subpanels.php
│                   └── Vardefs/ev_event_registration_fields.php
├── joomla/com_crmevent/                        # Joomla 4/5 Site & Admin Component
    ├── com_crmevent.xml
    ├── services/
    │   └── provider.php
    └── site/
        ├── src/
        │   ├── Controller/
        │   ├── Helper/
        │   │   └── SuiteCrmClient.php          # Publicmap fetcher + REST v4.1 registration client
        │   ├── Model/
        │   └── View/
        └── tmpl/                               # Event list, SVG seat map & confirmation views
└── wordpress/crmevent/                         # WordPress plugin (same flows via thin Compat shims)
    ├── crmevent.php
    ├── includes/                               # Plugin, Admin/Settings, Compat/, Site/ (ported controllers, views, SuiteCrmClient)
    ├── tmpl/                                   # Ported templates
    └── assets/
```

## WordPress Plugin

The `wordpress/crmevent` plugin provides the same event list, seat map, package and My Tickets flows as the Joomla component. It reuses the Joomla PHP and templates through small shim classes in `includes/Compat`. Online payments require the **CRM Payments** WordPress plugin (see the CRMPayments repository).

1. Install and activate CRM Payments, then zip and upload `wordpress/crmevent` (`tar -a -c -f crmevent.zip crmevent` from the `wordpress` folder) via Plugins → Add New → Upload Plugin.
2. Configure the **CRMEvent** admin menu (SuiteCRM URL/API user, gateway, optional CRMFund donation).
3. Add `[crmevent]` to a page (one is created on activation). `[crmevent view="tickets"]` and `[crmevent view="packages"]` work for dedicated pages.

See [wordpress/README.md](wordpress/README.md) for the required SuiteCRM API permissions.

## Ticket type channels and staff enrollment

- Ticket types have **Include in Single Tickets** and **Include in Packages** checkboxes that filter the Joomla single-ticket and package screens and the staff registration form. Exchanges use the channels of the ticket's original type. Run Quick Repair and Rebuild after installing.
- **Package Subscriptions > Enroll Subscriber** lets staff enroll a contact in a package, choose seats per event (or GA quantity), and choose Confirmed or Pending. Each event gets a normal registration.
