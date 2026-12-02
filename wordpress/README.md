# CRM Payments for WordPress

Shared payment library used by CRMEvent and CRMFund Donate. Replaces the Joomla Omnipay-based library with a dependency-free implementation (namespace `Alliance\Library\CrmPayments`).

- **Stripe**: PaymentIntents via REST (card `payment_method` token, 3-D Secure return).
- **PayPal Express**: NVP API (SetExpressCheckout / DoExpressCheckoutPayment).

Install by copying `wordpress/crmpayments` to `wp-content/plugins/` and activating. Gateway keys are configured in the consuming plugins; this plugin has no settings.
