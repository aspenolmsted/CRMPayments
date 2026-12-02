# CRM Payments

Shared payment gateway library (Stripe and PayPal Express) used by CRMEvent and CRMFund.

## Editions

| Platform | Folder | Implementation |
| --- | --- | --- |
| Joomla 4/5 | `joomla/lib_crmpayments` | Omnipay-based library (run Composer install before packaging) |
| WordPress | `wordpress/crmpayments` | Dependency-free plugin: Stripe PaymentIntents via REST, PayPal Express via NVP |

Both expose `Alliance\Library\CrmPayments\PaymentGatewayService` (`purchase` / `completePurchase`) returning a `PaymentResult`.

## WordPress plugin

1. Zip it from the `wordpress` folder: `tar -a -c -f crmpayments.zip crmpayments`.
2. Upload via Plugins → Add New → Upload Plugin and activate it **before** CRMEvent and CRMFund Donate.
3. There are no settings here; gateway keys are entered in the CRMEvent and CRMFund Donate settings.

See [wordpress/README.md](wordpress/README.md).
