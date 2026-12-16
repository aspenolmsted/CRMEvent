# CRMEvent — Event Ticketing, Registration & Interactive Venue Seating for SuiteCRM & Joomla / WordPress

**Version:** 2.2.14 (Joomla component) / 1.0.35 (SuiteCRM package)
**Author:** Aspen Olmsted ([alliance.biz](https://alliance.biz))  
**Compatibility:** SuiteCRM 7.x / 8.x (SugarCRM 6.5 – 8.x CE) & Joomla 4.x / 5.x  

## Overview

**CRMEvent** is an end-to-end event ticketing, registration, and interactive SVG venue seating solution combining a SuiteCRM module package with a native Joomla 4/5 site component (`com_crmevent`). SuiteCRM manages venues, floor-plan layouts, seat templates, ticket tiers, and registrations, while Joomla provides the public event listing, interactive seat-selection map, and multi-seat registration checkout.

### SuiteCRM PDF Templates

CRMEvent extends SuiteCRM's PDF Templates module with an **Event Order Confirmations and Tickets** type. Create a PDF template from **PDF Templates → Load Sample** and choose either **Event Order Confirmation** or **Event Ticket**, then save the template as active. Registration Detail Views include a **Print as PDF** action that lets staff select any active template of this type.

Both samples populate event, attendee, seat, status, payment, and confirmation fields from the registration and its related records. The ticket sample creates one PDF page for each reserved seat, or one page per ticket for general-admission registrations. Each ticket includes a QR code containing a unique ticket identifier; the ticket ID is also printed below the code for manual entry.

The ticket sample shows a preview layout in the editor. A hidden `{CRM_EVENT_TICKET_PAGES}` marker tells CRMEvent to render a separate page for every seat when a Registration PDF is generated. The template's **Insert Fields** menu exposes the per-ticket **Ticket ID**, **Ticket QR Code**, **Ticket Seat**, **Ticket Number**, and **Ticket Count** merge fields, so the QR image and its text can be moved anywhere in the layout. QR codes are generated as PNG images by TCPDF and are suitable for phone scanners. Keep the hidden marker in the template so it continues to generate one ticket per seat.

Registration Detail Views also include **Email PDF**. Choose an active Registration PDF template; CRMEvent generates it, attaches it to a draft email pre-addressed to the attendee Contact when an email address is available, and opens SuiteCRM's email composer. The email is not sent until you review and send it.

### Mobile Ticket Check-in

The SuiteCRM package provides `index.php?entryPoint=crmevent_scan_ticket` for mobile ticket scanners (including the bundled Flutter/Dart mobile app in `dart/suitecrm_ticket_scanner/`). Send a `POST` request with `Content-Type: application/json` and a body such as `{"barcode":"EV-0123456789ABCDEF01"}`. Successful scans return `valid: true`, identify the registration and ticket, and are idempotent: scanning the same barcode again returns `already_scanned: true` without changing it. A multi-ticket registration is changed to `Checked_In` after all of its barcodes have been scanned; `checked_in_at` records the first scan.

For a native mobile app, configure a random service credential in SuiteCRM's `config_override.php`:

```php
$sugar_config['crmevent_checkin_api_key'] = 'replace-with-a-long-random-value';
```

Send the same value in the `X-CRMEvent-API-Key` request header. Keep it out of source control and use HTTPS. An authenticated SuiteCRM browser session can also call the endpoint; in that case the user must have Edit access to the matched Registration. After installing or updating the package, run **Quick Repair and Rebuild** so the scanned-ticket audit field is added.

There are two separate templates involved:

1. The **PDF Template** controls the attached document. Set its type to **Event Order Confirmations and Tickets** and use **Insert Fields** to add registration and related-record values. For a one-page-per-ticket PDF, use the **Event Ticket** sample and retain its hidden `{CRM_EVENT_TICKET_PAGES}` marker.
2. The optional **Email Template** controls the email subject and message body. In the Email Templates editor, use the module and field dropdowns to insert variables from **Registrations** (and related modules as needed); don't guess or type the variable names. Useful registration fields include confirmation code, registration status, and assigned seats. In the email composer, set **Related To** to the registration before inserting the template so SuiteCRM resolves its merge fields from that registration rather than from the attendee Contact. The PDF attachment comes from the PDF template selection, not from an attachment variable in the email template.

### Pricing by Seat Type

Each SuiteCRM Ticket Type has a **Seat Type**, **Ticket Price**, and **Event**. Open an event and use its **Ticket Types** subpanel to create or edit the event's ticket tiers; the subpanel shows each tier's seat type and price. Create ticket types for each event and seat type (for example, a VIP tier and a Standard tier). Existing ticket types default to Standard; update them or create additional types for other seat types. In Joomla, customers can choose a tier for each seat type, select seats across multiple types, and are charged the sum of the matching ticket prices. The chosen tier is recorded on each event seat and the registration keeps a seat-to-tier map.

In the Venue Seating Map Designer, click a stage, table, or seating section to edit its label and applicable layout settings; drag it to change its position. Save the map to persist the layout and regenerate the venue's seat templates.

Row sections and banquet tables support a configurable starting seat number and seat increment. The increment can be negative (for example, starting at 8 with an increment of -2 generates 8, 6, 4, 2).

For larger venues, add an overview floorplan in **Area Maps**, draw polygons for the venue areas, and assign each seating section to its area. Select **Edit Area Seating Layout** to work on only that area's sections and optional detail image. The Joomla seat map presents the overview and lets attendees drill down into each configured area.

After installing an update that adds pricing fields, run SuiteCRM **Quick Repair and Rebuild** so the `ev_ticket_types` and `ev_registrations` tables are updated.

### Timed general-admission tickets

On a general-admission event, enable **Timeslots** and use SuiteCRM's time controls for the daily start and end, then enter an interval in minutes and the capacity for each slot. The time controls follow the user's time format and normally offer 15-minute increments; existing non-quarter-hour minutes are retained. Set the shared timeslot timezone under **Admin → CRMEvent Settings → Timeslot Events**; until set, the server timezone is used. Slots are generated for every date from the event's start through its end in this timezone; the end time is exclusive, and midnight means the end of the day. Changing the timezone changes slot instants for all users; existing registrations retain their original instants and may not match the new schedule, so review them before changing it. Timeslot availability counts tickets in pending as well as confirmed registrations; cancelling, returning, or exchanging tickets releases their capacity. Pending registrations hold capacity until they are cancelled.

Administrators can select and order events under **Admin → CRMEvent Settings → Timeslot Events**. **Registrations → Register by Timeslot** shows one date at a time in the shared timeslot timezone, defaulting to today; staff can choose another date. It hides full slots and slots that have ended, and hides an event when none of its slots remain available on that date. Availability is checked when the page loads and again at checkout. Staff can choose one timeslot per event, with multiple ticket types and quantities, optionally select a contact, and record a manual payment. The single-ticket transaction fee is charged once for the checkout. Joomla and WordPress customers can choose a slot for individual tickets and for each timed event in a package.

After installing the SuiteCRM update, run **Quick Repair and Rebuild** and reload the page to refresh the Administration menu and icon. If the icon is still cached in SuiteCRM 8, run `php bin/console cache:clear` from the SuiteCRM root and reload.

Install the matching SuiteCRM, Joomla, and WordPress updates and run **Quick Repair and Rebuild**, applying the generated database changes, before enabling timeslots. Capacity protection requires MySQL or MariaDB named-lock support.

### Checkout fees

In SuiteCRM, an administrator can open **Admin → CRMEvent Settings → Fees** to configure separate single-ticket and package fees, each with a per-ticket or per-package fee and a per-transaction fee. Choose a fixed amount or percentage for each and enter zero to disable it. Fixed values use the checkout currency. Percentage fees are calculated on the ticket subtotal, and each fee basis is rounded to cents before adding them. Fixed package fees apply once per package purchased, not once per event in the package. Fixed fees also apply when tickets are free. Fees do not apply to exchanges. Default fees are zero.

Existing shared fee settings apply to both purchase types until the new settings are saved separately. Existing `$sugar_config['crmevent_fees']` settings remain effective until the screen is saved. After the first save, the values stored by the screen take precedence over that legacy configuration; subsequent edits to `config_override.php` do not change the fees.

Check **Exclude Single-Ticket Fees** on an event to waive both fees for its single-ticket purchases. This does not affect packages containing the event. Check **Exclude Checkout Fees** on a package to waive both fees for that package. After installing or upgrading, run SuiteCRM Quick Repair and Rebuild and apply the generated database changes.

Joomla and WordPress display the fees before purchase and reject an out-of-date displayed total. Staff package enrollment includes the fee in its total; edits preserve its original fee. The single-registration editor shows a suggested total, but staff must enter the amount paid. Package child registrations retain their ticket values; the package subscription stores the package fee and total. Existing ticket return and exchange values exclude fees. A pending online payment uses its saved purchase total even if settings change.

Install the updated SuiteCRM package and run **Quick Repair and Rebuild**, applying any database changes, before updating both site extensions. Repair also rebuilds the administration link and entry-point registry. The API user needs access to the new event, package, registration, and subscription fields.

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

Staff can find subscriptions under **Package Subscriptions** in SuiteCRM navigation. If it is hidden on an existing installation, enable the module in the administrator's **Display Modules and Subpanels** settings and ensure staff have the appropriate module access.

To renew a season, open the destination package and select **Roll Over Subscriptions**. Choose an event from the previous package as the seating source; confirmed subscriptions are copied as pending and matching seats are held. Review any skipped or failed subscriptions. Once renewals are complete, **Release Unrenewed Packages** cancels the remaining pending rollovers and frees their seats. Confirmed subscriptions are not released. These actions require appropriate edit permissions.

After installing this update, run **Quick Repair and Rebuild** and apply its database changes for the rollover tracking field. In SuiteCRM 8, also run `php bin/console cache:clear` from the SuiteCRM root to register the actions. They are on the individual package detail view, not the package list.

Registrations and package subscriptions have a **Payment Method** dropdown with the same choices and Credit Card default as CRMFund. Staff enrollment copies the selected method to the subscription and its event registrations. The default does not establish how payment was actually made; review existing records and select the correct method, especially for free or pending orders. CRMEvent maintains its own dropdown list so CRMFund is not required.

Joomla and WordPress explicitly set **Payment Method** to **Credit Card** on new registrations, subscriptions, and exchange registrations, including free and offline orders; this value does not confirm that a card was charged.

After installing this update, run **Quick Repair and Rebuild** and apply the generated database changes to add the payment method fields.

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
├── dart/suitecrm_ticket_scanner/               # Flutter/Dart native Android & iOS QR ticket scanner
│   ├── lib/
│   │   └── main.dart                           # Camera QR scanner, manual entry, API client & settings UI
│   ├── android/                                # Android build configuration & camera/internet permissions
│   ├── ios/                                    # iOS build configuration & camera usage description
│   └── pubspec.yaml                            # Dependencies (mobile_scanner, http, shared_preferences)
├── joomla/com_crmevent/                        # Joomla 4/5 Site & Admin Component
│   ├── com_crmevent.xml
│   ├── services/
│   │   └── provider.php
│   └── site/
│       ├── src/
│       │   ├── Controller/
│       │   ├── Helper/
│       │   │   └── SuiteCrmClient.php          # Publicmap fetcher + REST v4.1 registration client
│       │   ├── Model/
│       │   └── View/
│       └── tmpl/                               # Event list, SVG seat map & confirmation views
└── wordpress/crmevent/                         # WordPress plugin (same flows via thin Compat shims)
    ├── crmevent.php
    ├── includes/                               # Plugin, Admin/Settings, Compat/, Site/ (ported controllers, views, SuiteCrmClient)
    ├── tmpl/                                   # Ported templates
    └── assets/
```

## Dart Mobile Ticket Scanner

The `dart/suitecrm_ticket_scanner` directory contains a Flutter/Dart mobile application for event staff to scan ticket QR codes and validate check-ins against SuiteCRM's `crmevent_scan_ticket` endpoint. It supports live camera scanning with flashlight control, manual barcode fallback, recent scan history, and distinct visual confirmation states for valid, already-scanned, and invalid tickets.

1. Set `$sugar_config['crmevent_checkin_api_key']` in SuiteCRM's `config_override.php` and run **Quick Repair and Rebuild** (see **Mobile Ticket Check-in** above).
2. From `dart/suitecrm_ticket_scanner`, install dependencies and build a release APK (or iOS archive):
   ```bash
   flutter pub get
   flutter build apk --release
   ```
   The compiled Android APK is written to `dart/suitecrm_ticket_scanner/build/app/outputs/flutter-apk/app-release.apk`.
3. Install the app on a staff device, open the **Settings** (gear) icon in the top bar, and enter your HTTPS SuiteCRM base URL (without `index.php`) and `X-CRMEvent-API-Key` value. Credentials are stored locally on the device rather than committed to source control.

## WordPress Plugin

The `wordpress/crmevent` plugin provides the same event list, seat map, package and My Tickets flows as the Joomla component. It reuses the Joomla PHP and templates through small shim classes in `includes/Compat`. Online payments require the **CRM Payments** WordPress plugin (see the CRMPayments repository).

1. Install and activate CRM Payments, then zip and upload `wordpress/crmevent` (`tar -a -c -f crmevent.zip crmevent` from the `wordpress` folder) via Plugins → Add New → Upload Plugin.
2. Configure the **CRMEvent** admin menu (SuiteCRM URL/API user, gateway, optional CRMFund donation).
3. Add `[crmevent]` to a page (one is created on activation). `[crmevent view="tickets"]` and `[crmevent view="packages"]` work for dedicated pages.

See [wordpress/README.md](wordpress/README.md) for the required SuiteCRM API permissions.

## Ticket type channels and staff enrollment

- Ticket types have **Include in Single Tickets** and **Include in Packages** checkboxes that filter the Joomla single-ticket and package screens and the staff registration form. Exchanges use the channels of the ticket's original type. Run Quick Repair and Rebuild after installing.
- **Package Subscriptions > Enroll Subscriber** and the subscription Edit action use the package-aware editor. Staff can select an existing Contact or create one by email, choose each seated event's seats from the visual map (or enter a GA quantity), and set Confirmed or Pending. Each event remains a normal registration, and editing a subscription updates its existing registrations rather than duplicating them.
- The installer adds a **CRMEvent** Module Menu Filter containing Programs, Events, Packages, Package Subscriptions, Registrations, Ticket Types, Venues, and Event Seats. CRMEvent modules are removed from other menu filters during installation so their navigation is consolidated under CRMEvent.
- When CRMBI is already installed, the CRMEvent installer copies the native `.lgx` reports from `modules/ev_PackageSubscriptions/crmbi_reports` into CRMBI and creates their report records. The package includes event sales with sale-date, sale-amount, and Program filters; package sales with a sale-amount range; and a combined sales dashboard. Installation is idempotent; reinstalls refresh CRMEvent-managed files but preserve reports whose `SavedBy` ownership was changed from `CRMEvent`.