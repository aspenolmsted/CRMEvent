=== CRMEvent ===
Contributors: aspenolmsted
Tags: events, ticketing, suitecrm, registration, subscriptions
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.2.21
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SuiteCRM-backed event registration, ticketing, seat maps, and package subscriptions.

== Description ==

CRMEvent connects WordPress event pages to SuiteCRM. Use the [crmevent] shortcode to display events and manage registration, timed general-admission tickets, seat maps, package subscriptions, and My Subscriptions.

Online payments require the CRMPayments plugin.

== External services ==

This plugin connects to a SuiteCRM installation configured by the site administrator. It sends
registrant and purchaser details, selected events, timeslots and seats, ticket and package selections, and
payment status/transaction references when a visitor registers, purchases a package, views or
manages their tickets or package subscriptions, renews an eligible package subscription, or
completes a ticket exchange. The destination is the SuiteCRM URL entered
in the plugin settings; that installation may be operated by the site owner or by a separate
hosting provider. Review the terms and privacy policy of that SuiteCRM operator before publishing
the form. SuiteCRM's own service policies are available at
[terms and conditions](https://suitecrm.com/terms-and-conditions/) and
[privacy policy](https://suitecrm.com/privacy-policy/).

When Stripe is configured as the payment gateway, the visitor's browser loads Stripe.js from
`https://js.stripe.com`. Stripe receives card and billing information when a visitor submits a card
payment, including an eligible package renewal. Stripe returns a payment-method token to WordPress;
raw card details are not sent to CRMEvent. Stripe provides the checkout service under its
[services agreement](https://stripe.com/legal/ssa) and
[privacy policy](https://stripe.com/privacy).

When PayPal is configured as the payment gateway, a visitor is redirected to PayPal to authorize
payment. PayPal receives the amount, currency, checkout description, and payer/payment information
needed to process the transaction, and returns the visitor with the payment authorization details.
PayPal's [user agreement](https://www.paypal.com/us/legalhub/paypal/useragreement-full?locale=en_US) and
[privacy statement](https://www.paypal.com/privacy) apply.

== Installation ==

1. Install and activate CRM Payments if you plan to accept online payments.
2. Upload the `crmevent` folder to `/wp-content/plugins/`.
3. Activate CRMEvent through the Plugins menu.
4. Configure SuiteCRM and payment settings under Settings > CRMEvent.

An Events page with the `[crmevent]` shortcode is created on activation. You may place additional
dedicated `[crmevent]` shortcodes on separate pages, such as `[crmevent view="subscriptions"]`.
CRMEvent links and payment returns stay on the page containing the shortcode; the configured Events
Page is used as the fallback when no CRMEvent shortcode page is active. Log in before using My Tickets
or My Subscriptions so CRMEvent can match account records to the authenticated WordPress email.
To offer renewals, select Stripe as the payment processor and enable Online package renewals in
Settings > CRMEvent. Renewal payments require an HTTPS SuiteCRM connection.

== Frequently Asked Questions ==

= How do I show a specific CRMEvent page? =

Use `[crmevent]` for the event list. Dedicated views can be shown with
`[crmevent view="tickets"]`, `[crmevent view="subscriptions"]`, or
`[crmevent view="packages"]`.

= How do I show a customer's package subscriptions? =

Add `[crmevent view="subscriptions"]` to a page and require users to log in. This can be a separate
page from the event listing. CRMEvent uses the authenticated WordPress account email to find
matching SuiteCRM Contacts and displays only their package subscriptions. Each subscription links
to the package seating maps for that subscription.

= Why can't a customer renew a subscription? =

Enable **Online package renewals** under Settings > CRMEvent and select Stripe as the payment
processor. The renewal option is shown only for an unpaid, Pending rollover subscription linked to
its previous subscription. Stripe credentials must match the selected test/live mode, and the
SuiteCRM URL must use HTTPS. Renewal availability and the final amount are verified by SuiteCRM
when the customer opens and submits the payment form.

= Why does My Subscriptions say it cannot load subscriptions? =

Sign in to WordPress as an administrator to see the SuiteCRM API diagnostic on the subscriptions
page. Confirm the SuiteCRM URL and API credentials in Settings > CRMEvent, and ensure the API user
has List and View access to Contacts and Package Subscriptions (`ev_PackageSubscriptions`). In
SuiteCRM, `disable_v4_api_query_where` must be `false` for the filtered contact-email lookup to
work. After installing SuiteCRM field updates, run Quick Repair and Rebuild and apply its changes.

= Are online payments required? =

No. Payments are optional. To accept online payments, activate CRMPayments and configure a supported payment gateway.

== Changelog ==

= 2.2.21 =
* Kept subscriptions available when optional renewal fields are missing in SuiteCRM.
* Added administrator-only diagnostics for SuiteCRM subscription lookup failures.

= 2.2.20 =
* Added secure Stripe renewal payments for eligible rolled-over package subscriptions.
* Added an opt-in renewal setting and server-side payment verification.

= 2.2.19 =
* Fixed seatmap and package JavaScript asset placement in the WordPress plugin package.
* Ensured event seatmaps and package venue maps load from the plugin's bundled assets.

= 2.2.18 =
* Added a My Subscriptions view for logged-in users.
* Added account-email and contact-scoped SuiteCRM package-subscription lookup.
* Linked subscriptions to their owned package seating maps.
* Updated plugin settings help and WordPress readme documentation.

= 2.2.17 =
* Added per-seat ticket-type pricing and general-admission ticket-type selection.
* Added package ticket assignments and checkout fee validation.
* Updated SuiteCRM compatibility for WordPress package checkout.

= 2.2.13 =
* Moved page JavaScript into enqueued assets.
* Added protected, one-time payment callback tokens and pending-only cancellation checks.
* Documented SuiteCRM, Stripe, and PayPal data use.

= 2.2.12 =
* Added WordPress plugin readme metadata.
