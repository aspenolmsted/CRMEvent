# CRMEvent — Event Ticketing, Registration & Interactive Venue Seating for SuiteCRM & Joomla / WordPress

**Version:** 2.2.18 (Joomla component) / 2.2.16 (WordPress plugin) / 1.0.63 (SuiteCRM package)
**Author:** Aspen Olmsted ([alliance.biz](https://alliance.biz))  
**Compatibility:** SuiteCRM 7.x / 8.x (SugarCRM 6.5 – 8.x CE) & Joomla 4.x / 5.x  

## Overview

**CRMEvent** is an end-to-end event ticketing, registration, and interactive SVG venue seating solution combining a SuiteCRM module package with a native Joomla 4/5 site component (`com_crmevent`). SuiteCRM manages venues, floor-plan layouts, seat templates, ticket tiers, and registrations, while Joomla provides the public event listing, interactive seat-selection map, and multi-seat registration checkout.

### SuiteCRM Store license

CRMEvent supports SuiteCRM Store per-user license validation in **status-only** mode: an absent, invalid, expired, or over-limit license does not block CRMEvent functions or access to existing records. In SuiteCRM, open **Admin → CRMEvent Settings → License**, enter the customer license key, and select **Save and validate**. The key is stored in SuiteCRM administration settings and is not displayed again or deliberately included in CRMEvent logs. Restrict access to the settings database, SuiteCRM caches, backups, and diagnostic logs; SQL or proxy debugging may record sensitive values. If the key is valid but the installation exceeds its licensed user count, the page displays the over-limit status; adjust the purchase through the SuiteCRM Store.

The supported Store plans, including the one-year plan, must each have **Require a License Key** and **Require User Count Verification** enabled. The Store manages the duration and expiration for each plan. Validation counts active users excluding portal-only and group users. It sends the customer key, supported Store plan public keys, count, SuiteCRM site URL (without credentials or query string), SuiteCRM version, and CRMEvent version to `https://store.suitecrm.com/api/v1/key/validate`. The Store API uses a GET request, so protect any outbound proxy logs that may record query strings. PHP cURL, valid TLS certificates, and outbound HTTPS access are required; the SuiteCRM proxy configuration is respected.

After installation, run **Quick Repair and Rebuild**, then create an active SuiteCRM scheduler for **CRMEvent license validation**, set it to run daily, and ensure the SuiteCRM cron/worker is running. The job reports status but never disables features. When the Store is unreachable, the last valid result remains in grace for up to seven days after that successful check; an explicit invalid or over-limit response does not receive grace. A stale success is shown as verification due. The license page can also validate manually.

On SuiteCRM 8, the Module Loader uses its `copy_core_extensions` action to install CRMEvent's native integration into the SuiteCRM `extensions/CRMEvent` directory. After installation, run `php bin/console cache:clear` from the SuiteCRM root to load the native actions. SuiteCRM 7 ignores this SuiteCRM 8-specific action and uses the legacy integration.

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

### Ticket PKI and Wallet Passes

CRMEvent signs every ticket QR code with an Ed25519 key and signs ticket PDFs with a local X.509 certificate, so forged tickets are detectable at the door — offline, with no per-ticket fees.

- **Key management is automatic.** On first use, SuiteCRM generates an Ed25519 keypair and a self-signed X.509 certificate into `custom/crmevent_keys/` (override with `$sugar_config['crmevent_key_dir']`). The directory is protected by `.htaccess`; on nginx, deny access to it in your server config. Keys are stored as PHP files that execute rather than display. Delete `keys.php`/`cert.pem`/`key.pem` to rotate — note that rotation invalidates previously issued QR signatures.
- **Signed QR payloads.** Ticket PDFs now encode `EVT2.<keyId>.<payload>.<signature>` instead of the bare ticket ID. The payload carries the ticket ID, registration, event, seat, and ticket type; the signature proves SuiteCRM issued it. `crmevent_scan_ticket` verifies the signature server-side and returns `signature: "valid" | "unsigned" | "invalid"`; invalid signatures are rejected. Legacy unsigned `EV-…` codes still scan.
- **Signed PDFs.** Ticket PDFs generated through the TCPDF engine carry an X.509 signature (visible in Preview/Acrobat signature panels). Requires the PHP OpenSSL extension; non-TCPDF PDF engines produce unsigned output.
- **Public key for scanners.** `index.php?entryPoint=crmevent_pki` returns `{algorithm, key_id, public_key}` (public material only, `auth=false`). The Dart scanner fetches it from **Settings → Fetch Key** and verifies signatures fully offline; check-in still posts to `crmevent_scan_ticket` to record the scan.
- **Requirements:** PHP libsodium (`sodium_crypto_sign_*`, bundled since PHP 7.2), OpenSSL, and ZipArchive for Apple Wallet.
- **Disabling:** set `$sugar_config['crmevent_pdf_signing'] = false;` and/or `$sugar_config['crmevent_qr_signing'] = false;` in `config.php`/`config_override.php` to turn off PDF or QR signing independently (unsigned tickets still scan).

**Wallet passes** are served by `index.php?entryPoint=crmevent_wallet&action=apple|google&r=<registrationId>&t=<ticketIndex>&token=<hmac>`. The HMAC token is derived from `unique_key` (override with `$sugar_config['crmevent_wallet_secret']`); `CRMEventWallet::linksForRegistration()` builds the URLs — e.g. to add "Save to Apple/Google Wallet" links to ticket emails or the registration detail view.

- **Google Wallet** needs a Google Cloud service account with the Wallet API enabled. Save the service account JSON key as `custom/crmevent_keys/google_wallet_sa.json` (or set `$sugar_config['crmevent_google_wallet_sa']` to its path). Passes are created on the fly via a signed Save-to-Google-Wallet JWT — no issuer account objects need pre-provisioning.
- **Apple Wallet** needs a paid Apple Developer account: create a **Pass Type ID** certificate for your team, download the **WWDR G4** intermediate, and place them in `custom/crmevent_keys/apple/` as `pass_cert.pem` (certificate PEM, chain may be appended), `pass_key.pem` (private key PEM), and `wwdr.pem`. Set `$sugar_config['crmevent_apple_team_id']` and `crmevent_apple_pass_type_id` in `config.php`/`config_override.php`. Ship proper `icon.png`/`logo.png` art in `modules/ev_Registrations/wallet_assets/` (the bundled files are placeholders copied from the project logo). The pass QR barcode carries the same signed `EVT2` token, so wallet tickets verify identically to printed ones.
- If a wallet isn't configured, its endpoint returns `503` with instructions; ticket PDFs and scanning are unaffected.

### Pricing by Seat Type

Each SuiteCRM Ticket Type can have prices for multiple seat types, shared by every event using it. Create a ticket type first, then open an event and use its **Ticket Types** subpanel to add an assignment for that type. Alternatively, add events from a ticket type's **Events and Inventory** subpanel. Each assignment has its own **Quantity Available** and **Quantity Sold**; zero available means unlimited. Pending and confirmed tickets consume the event's limit, and cancellation, return, or exchange releases it. Availability is checked again when a registration is saved. The limits require MySQL or MariaDB named-lock support.

For several events at once, open the Ticket Type and choose **Assign to Events** in **Events and Inventory**. Search by event or program name, filter by program and start-date range in your SuiteCRM timezone, and select individual events or all matching events. Selections remain checked when filters change. Enter a starting quantity per event and submit; existing assignments are skipped without changing their quantities. Edit individual assignments in **Events and Inventory** afterward.

Existing event-to-ticket assignments and their quantities are migrated when the SuiteCRM package is installed. Back up the database before upgrading, then run **Quick Repair and Rebuild** and review and apply the necessary database changes. Existing ticket types remain separate records; to share one, assign that same record to another event. Create a separate type if an event needs a different price or sales dates.

Open a saved Ticket Type and choose **Configure Seat Type Prices** above its details. Select the permitted seat types and enter their prices; save the configuration. The **Seat Type Prices (JSON)** field may be left blank to use the single seat type and price. Existing records keep their original single seat type and price until explicitly changed. During enrollment or checkout, choose a ticket type and then select its seats; switch types to add seats at other prices. Previously selected seats retain their ticket type, and incompatible seats cannot be added. General admission supports quantities of multiple ticket types. Package seat copying carries the chosen ticket type to matching events only when it is valid there; conflicts are reported. Ticket prices are saved per seat on the registration.

**Package events and enrollment:** on a Package, use **Add Events** above the Package Events subpanel to pick several events at once (search, program and date filters, a Required checkbox; events already in the package are skipped). On **Enroll Subscriber**, seats are no longer all listed: choose a section or search for a seat, tick the seats to add, and they move to the Selected list. The seat map and **Copy selected seats to other events** work as before.

Before configuring multiple seat-type prices, back up the database, install SuiteCRM package 1.0.58 or later and the matching Joomla 2.2.22 and/or WordPress 2.2.17 update, then run **Quick Repair and Rebuild** and apply its database changes. In SuiteCRM 8, also run `php bin/console cache:clear` from the SuiteCRM root to register the detail action. Upgrade all active sales channels together; older clients do not understand per-seat ticket selections or per-seat-type pricing.

Ticket types with registrations cannot be deleted; set them to **Inactive** to preserve ticket history. Deleting an unused ticket type removes its event assignments. When deleting multiple ticket types, any processed before a blocked type may already have been deleted.

In the Venue Seating Map Designer, click a stage, table, or seating section to edit its label and applicable layout settings; drag it to change its position. Save the map to persist the layout and regenerate the venue's seat templates.

Row sections and banquet tables support a configurable starting seat number and seat increment. The increment can be negative (for example, starting at 8 with an increment of -2 generates 8, 6, 4, 2).

For larger venues, add an overview floorplan in **Area Maps**, draw polygons for the venue areas, and assign each seating section to its area. Select **Edit Area Seating Layout** to work on only that area's sections and optional detail image. The Joomla seat map presents the overview and lets attendees drill down into each configured area.

After installing an update that adds pricing fields, run SuiteCRM **Quick Repair and Rebuild** so the `ev_ticket_types` and `ev_registrations` tables are updated.

### Timed general-admission tickets

On a general-admission event, enable **Timeslots** and use SuiteCRM's time controls for the daily start and end, then enter an interval in minutes and the capacity for each slot. The time controls follow the user's time format and normally offer 15-minute increments; existing non-quarter-hour minutes are retained. Set the shared timeslot timezone under **Admin → CRMEvent Settings → Timeslot Events**; until set, the server timezone is used. Slots are generated for every date from the event's start through its end in this timezone; the end time is exclusive, and midnight means the end of the day. Changing the timezone changes slot instants for all users; existing registrations retain their original instants and may not match the new schedule, so review them before changing it. Timeslot availability counts tickets in pending as well as confirmed registrations; cancelling, returning, or exchanging tickets releases their capacity. Pending registrations hold capacity until they are cancelled.

In the Events list, select events and choose **Mass Update** to change their Venue or timeslot settings. Leave a field blank to preserve its existing value. In SuiteCRM 8's native interface, enter daily times as 24-hour `HH:MM` values; midnight as an end time means the end of the day. Changing a venue does not replace event seats that already exist.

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

### Staff ticket and package returns

After installing SuiteCRM package 1.0.59, run **Quick Repair and Rebuild** and apply its database changes, including `ev_package_subscriptions.return_history`. In SuiteCRM 8, also run `php bin/console cache:clear` from the SuiteCRM root to register the detail actions. The return workflow requires MySQL or MariaDB named locks and transactional InnoDB tables.

Open a Registration and choose **Return Tickets** to select individual tickets, including tickets in a package. Open a Package Subscription and choose **Return Package** to return all its remaining tickets. Staff need Edit access to the subscription, when applicable, and each affected registration. The screen shows purchase-time values, lets staff choose whether to include the remaining checkout fee, and requires review and confirmation. A fee can be included only once; if the last tickets are returned without it, the fee remains retained. Checked-in tickets and events that have started require an explicit override. Released tickets cannot be reactivated; make a new registration for a new purchase.

Choose **Donate to CRMFund** to create a completed in-kind Donation, including any selected fee. An administrator must first set **Admin → CRMEvent Settings → Return Donations → CRMFund Fund ID**. This SuiteCRM setting is separate from the Joomla component setting. The Fund must be active and use the same SuiteCRM currency as the tickets. Staff need View access to the donor Contact and Fund and Create/Edit access to CRMFund Donations.

Choose **Refund already completed outside CRMEvent** only when an authorized staff member has completed the refund externally. The optional refund reference is stored in the return history. **CRMEvent does not send money or issue a card refund.** Review the amount before processing the external refund; if the return changes before confirmation or its outcome cannot be verified, do not repeat the refund. Reconcile the payment, reservation, return history, and any CRMFund donation first.

The original checkout total and fee remain on the record; amount paid is reduced by the recorded ticket and fee amounts. Staff returns appear in the registration history and, for package tickets, the subscription return history. Returned package subscriptions cannot be edited through staff enrollment; reconcile later accounting changes manually. In-progress renewals, active exchanges, inconsistent package totals, missing price snapshots, and nontransactional tables must be reconciled before returning tickets.

### Event Packages and Subscriptions

Create shared entries in **Programs**, then assign the Program field to each event. Programs let related or recurring events be grouped independently of venues and dates. The Program field is shown on the Event edit form. To create an event from a Program, select **Create Event** in its Events subpanel, enter the start date and start and end times, and select **Continue to Event** to open the Event form directly. The Program, start, and end are prefilled, with the end date initially matching the start date. Change the end date on the Event form for an overnight event. The editable name defaults to the program name followed by the date. If you later change the date, update the name yourself.

On a Program's **Events** subpanel, select **Create Event Series** to create one event for each date in an inclusive date range. Each event uses the same start and end times in your SuiteCRM timezone and is named using the program name and date. The end time must be later on the same day. Set other event details, such as venue and ticket types, on the resulting events. In SuiteCRM 8, install the package with Module Loader and run **Quick Repair and Rebuild** to refresh the native subpanel action and language caches.

Create a package in SuiteCRM **Event Packages**, then add event rows in its **Package Events** subpanel and mark each event required or optional. A package must have at least one required event. Set **Minimum Distinct Programs** to `0` to disable the program rule, or to a positive number to require that many different programs. When enabled, every required or optional event selected by a subscriber must have a program and only one event from each program may be selected. The rule is enforced in Joomla and in SuiteCRM staff enrollment. The Joomla **Event Packages** view lists active packages; patrons select seats for every required event and may skip optional events. They choose the same number of seats for each selected event, while seat locations can differ. The package price is the sum of the selected event ticket prices.

For new sales, enable **Prorate After Events Start** on a package to exclude events once their start time is reached. The sale is marked **Prorated** and charges the selected remaining events' ticket prices, plus applicable fees; existing subscriptions retain their past events. If necessary, the minimum program count is reduced to the number of remaining distinct programs. In SuiteCRM staff enrollment, select an existing Contact. Use **Copy selected seats to other events** to add matching section and seat names to the other seated events; unavailable or ambiguous seats are reported and existing selections are kept.

Install the matching SuiteCRM, Joomla, and WordPress updates and run **Quick Repair and Rebuild**, applying the database changes, before enabling package proration.

Package checkout creates an `ev_PackageSubscriptions` record and one standard `ev_Registrations` record for each selected event. Each child registration retains the existing per-event seat reservation, check-in, exchange, and ticket-donation behavior. A package map overlays event availability when the events share the same venue and layout; otherwise patrons can switch between individual event maps. Logged-in patrons can open their subscription maps from **My Tickets** using the Joomla account email associated with the SuiteCRM Contact.

Staff can find subscriptions under **Package Subscriptions** in SuiteCRM navigation. If it is hidden on an existing installation, enable the module in the administrator's **Display Modules and Subpanels** settings and ensure staff have the appropriate module access.

When enrolling a subscriber, select seats for one event and use **Copy selected seats to other events**. Matching available seats are added to the other seated events; any seats that cannot be matched are reported beside the button.

#### Joomla My Subscriptions and renewals

Install or upgrade the existing `com_crmevent` component using `joomla/com_crmevent/crmevent.zip` in Joomla's Extensions installer. Create a menu item with menu item type **CRMEvent → My Subscriptions** (`view=subscriptions`). Joomla users must log in with the email linked to their SuiteCRM Contact; all matching Contacts are included. Ensure account email ownership is verified by your Joomla registration policy. No separate Joomla component is required.

To troubleshoot slow SuiteCRM calls, temporarily enable **Log SuiteCRM call timings** under **CRMEvent → Options → SuiteCRM Connection Settings**. Joomla writes each CRMEvent SuiteCRM operation, module, elapsed milliseconds, and success or failure to `com_crmevent.suitecrm-timing.php` in Joomla's configured log directory. Times cover the HTTP request and initial response validation, not later processing or page rendering; success does not guarantee that the operation was completed by the caller. Request and response contents, credentials, email addresses, record IDs, and client IP addresses are not included in this file. Other Joomla log handlers may have their own formats and policies. Protect the log directory, disable the setting after testing, and remove old diagnostic logs according to the site's retention policy. This does not log calls made by separate modules such as CRMFund.

Online renewal is disabled by default. Before enabling **Enable online subscription renewals** in the Joomla component payment options, install the matching SuiteCRM update with the `crmeventRenewal` entry point and shared renewal/release claim, run **Quick Repair and Rebuild** and apply its database changes, and configure the CRMPayments library and matching Stripe test or live secret key. Configure an HTTPS SuiteCRM URL and set **Renewal return site URL** to the canonical HTTPS Joomla site root, including any Joomla subdirectory, without a query string. For SuiteCRM 7, use its base URL with **Use SuiteCRM 8 legacy endpoints** disabled. For SuiteCRM 8, use its public base URL and enable that option; Joomla appends `/legacy` to reach both the v4.1 REST API and renewal entry point. Existing SuiteCRM 8 configurations already ending in `/legacy` continue to work without duplicating the suffix. Reverse-proxy deployments must expose those legacy paths. The API user requires List/View access to Contacts and Package Subscriptions and edit access to Package Subscriptions and Registrations, including the renewal fields. Test in Stripe test mode before going live. The Joomla renewal integration supports USD, CAD, EUR, GBP, AUD and NZD only. Zero-total renewals require staff assistance.

Joomla renewals use the shared CRM Payments Stripe Payment Intents gateway and the embedded Stripe card form used for other purchases. Renewal requests pin Stripe API version `2026-09-30.endive`; this does not change the Stripe account's default API version or other checkout integrations.

Eligible pending rolled-over subscriptions offer an embedded Stripe card form showing the calculated total and fees. SuiteCRM recalculates the total and atomically claims the subscription against release, persisting the configured currency with the attempt. Stripe Elements handles card details. Joomla binds the PaymentIntent to the subscription, attempt and card payment method and uses an idempotency key. For card authentication it verifies the intent before reconfirming it; successful payments must match the attempt, amount, currency, mode and captured amount before SuiteCRM confirms the subscription and registrations. A browser redirect alone is not proof of payment. Previously started hosted Checkout sessions retain their original completion route.

An interrupted, abandoned, or ambiguous checkout stays claimed as `RenewalProcessing`, including when the customer paid but CRM confirmation failed. Do not retry a charge or release a potentially paid reservation. Staff must reconcile manually using the SuiteCRM renewal attempt ID and subscription ID in Stripe PaymentIntent metadata (or Checkout session metadata for older attempts), the payment status, amount, currency and customer details. Verify the final captured status with Stripe; cancel or expire any still-payable session or intent before considering an unlock. If payment succeeded but CRM updates failed, preserve the existing records and seats and have authorized staff complete or repair the same attempt and transaction under audited procedures. If the outcome cannot be established, leave it locked and contact Stripe. Do not treat zero `amount_paid` as proof that no charge occurred.

Renewal failures are recorded in `com_crmevent.renewal.php` in Joomla's configured log directory (or the PHP error log if the Joomla logger fails). Entries identify the failing stage, exception class and source location; only explicitly approved error messages are included. They do not automatically resolve an existing claim. Do not share logs without reviewing them for sensitive information.

There is no automatic unlock for abandoned checkout attempts. The `crmeventRenewal` entry point is for trusted Joomla server-to-server use: its `complete` operation relies on the caller to verify Stripe. Protect the SuiteCRM API account and session credentials. If a release fails after it claims a subscription, its `RenewalReleasing` status also requires staff investigation before its seats are reused.

To renew a season, open the destination package and select **Roll Over Subscriptions**. Choose an event from the previous package as the seating source; confirmed subscriptions are copied as pending and matching seats are held. Review any skipped or failed subscriptions. Once renewals are complete, **Release Unrenewed Packages** cancels the remaining pending rollovers and frees their seats. Confirmed subscriptions are not released. These actions require appropriate edit permissions.

Rollover reads source event programs through SuiteCRM's event records, without requiring an `fp_events_cstm` table. The user running rollover needs view access to the source events.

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
4. In **Settings**, tap **Fetch Key** to download the organization's Ed25519 public key from `crmevent_pki`. Signed `EVT2` tickets are then verified offline before check-in; the result dialog shows a signature badge (`Signature verified`, `Unsigned legacy ticket`). Without a key, signed tickets still check in — the server verifies the signature instead.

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