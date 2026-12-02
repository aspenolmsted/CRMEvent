# CRMEvent for WordPress

WordPress port of the `com_crmevent` Joomla component (SuiteCRM-backed event ticketing).

## Install
1. Install and activate **CRM Payments** (`CRMPayments/wordpress/crmpayments`) if you take online payments.
2. Copy `wordpress/crmevent` to `wp-content/plugins/` and activate it. An "Events" page containing `[crmevent]` is created on activation.
3. Configure **Settings → CRMEvent** (SuiteCRM URL/API user, payment gateway, optional CRMFund donation on tickets).

## Shortcode
`[crmevent]` shows the events list and handles the whole flow. Dedicated pages: `[crmevent view="tickets"]`, `[crmevent view="packages"]`.

## SuiteCRM requirements
Same as the Joomla edition (see the repository README): the API user needs List/View on Contacts, ev_Registrations, FP_events, ev_EventSeats, ev_TicketTypes, ev_Programs, ev_Packages, ev_PackageEvents, ev_PackageSubscriptions, and Create/Edit on Contacts, ev_Registrations and ev_PackageSubscriptions (plus fr_Donations / fr_Funds for donations). `disable_v4_api_query_where` must be false.

The plugin reuses the Joomla PHP and templates through the thin shim classes in `includes/Compat`.
