=== CRMEvent ===
Contributors: aspenolmsted
Tags: events, ticketing, suitecrm, registration
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.2.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SuiteCRM-backed event registration, ticketing, seat maps, and package subscriptions.

== Description ==

CRMEvent connects WordPress event pages to SuiteCRM. Use the [crmevent] shortcode to display events and manage registration, ticketing, seat maps, and package subscriptions.

Online payments require the CRMPayments plugin.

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

= 2.2.12 =
* Added WordPress plugin readme metadata.
