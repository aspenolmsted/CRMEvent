=== CRMEvent ===
Contributors: aspenolmsted
Tags: events, ticketing, suitecrm, registration
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.2.15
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
manages their tickets, or completes a ticket exchange. The destination is the SuiteCRM URL entered
in the plugin settings; that installation may be operated by the site owner or by a separate
hosting provider. Review the terms and privacy policy of that SuiteCRM operator before publishing
the form. SuiteCRM's own service policies are available at
[terms and conditions](https://suitecrm.com/terms-and-conditions/) and
[privacy policy](https://suitecrm.com/privacy-policy/).

When Stripe is configured as the payment gateway, the visitor's browser loads Stripe.js from
`https://js.stripe.com`. Stripe receives card and billing information when a visitor submits a card
payment. Stripe returns a payment-method token to WordPress; raw card details are not sent to
CRMEvent. Stripe provides the checkout service under its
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

An Events page with the `[crmevent]` shortcode is created on activation.

== Frequently Asked Questions ==

= How do I show a specific CRMEvent page? =

Use `[crmevent]` for the event list. Dedicated views can be shown with `[crmevent view="tickets"]` or `[crmevent view="packages"]`.

= Are online payments required? =

No. Payments are optional. To accept online payments, activate CRMPayments and configure a supported payment gateway.

== Changelog ==

= 2.2.13 =
* Moved page JavaScript into enqueued assets.
* Added protected, one-time payment callback tokens and pending-only cancellation checks.
* Documented SuiteCRM, Stripe, and PayPal data use.

= 2.2.12 =
* Added WordPress plugin readme metadata.
