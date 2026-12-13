=== CRM Payments ===
Tags: payments, stripe, paypal
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shared Stripe and PayPal Express payment gateway library for CRM plugins.

== Description ==

CRM Payments provides payment gateway services to compatible plugins, including
CRMEvent and CRMFund. Gateway credentials and payment settings are configured
in the consuming plugin.

The plugin sends payment details to the configured external payment provider
to initiate and complete transactions. The provider has its own terms and
privacy policy:

* Stripe: https://stripe.com/legal and https://stripe.com/privacy
* PayPal: https://www.paypal.com/legalhub/ and https://www.paypal.com/privacy/

== Installation ==

1. Install and activate CRM Payments.
2. Configure the payment gateway in a compatible plugin, such as CRMEvent or CRMFund.

== Changelog ==

= 1.0.0 =
* Stripe PaymentIntents and PayPal Express support.
