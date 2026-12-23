# CRMPayments & GL for SuiteCRM

Lightweight Payments (`crmgl_Payments`) and Double-Entry General Ledger (`crmgl_Accounts`, `crmgl_FiscalPeriods`, `crmgl_JournalEntries`, `crmgl_JournalLines`) extension designed to integrate natively with:

- **SuiteCRM Invoices** (`AOS_Invoices`)
- **CRMEvent** (`ev_Registrations` for Tickets, `ev_PackageSubscriptions` for Subscriptions)
- **CRMFund** (`fr_Donations`, `fr_Pledges`, `fr_Memberships`, `fr_Funds`)

## Journal entries at a glance

For new transactions, when the relevant records qualify and posting succeeds:

| Transaction | Journal entries |
| --- | --- |
| Ordinary donation, ticket registration, or standalone membership | One combined payment and revenue entry |
| Package subscription | One combined entry per event registration, plus a separate checkout-fee entry when applicable |
| Invoice | One when issued, plus one per payment |
| Pledge | One for the commitment, plus one per pledge-payment donation |
| Refund | One additional entry |

For example, a $100 donation paid by credit card with a $3 processing fee produces one entry: debit Gateway Clearing (`1020`) $97, debit Merchant Fees (`5100`) $3, and credit Donation Revenue (`4200`) $100. A fund's configured revenue account overrides `4200` when available.

CRMEvent buyer-paid checkout fees are credited separately to Event Checkout Fee Revenue (`4110`); gateway processing costs remain debited to Merchant Fees (`5100`).

Split tenders are combined into one entry **per source record**, but only after its completed payments total the source amount. Existing posted journals are not automatically consolidated and may continue using the previous two-step treatment.

## Architecture Overview

1. **Payment and Revenue Accounting:**
   - Ordinary donations, tickets, and memberships post one journal debiting the payment tender account and any processing fees (`5100`) and crediting the appropriate revenue account (`4100`, `4200`, `4400`, or the fund's custom `gl_account_number`). CRMEvent buyer-paid checkout fees are credited to `4110`, separately from ticket revenue and processing costs. Package ticket revenue posts through its registrations; a paid package subscription posts its checkout fee once.
   - Split tenders are entered as separate payments. The combined journal posts only when completed payments exactly equal the source amount, using the final payment's date; until then no journal is posted and refunds are blocked. Excess payments are rejected. Each tender and fee has its own debit line.
   - Invoices and pledge commitments retain separate accrual journals and payment settlement. Pledge-payment donations do not recognize revenue again: their combined payment journal credits Pledges Receivable (`1150`), and refunds debit that account.
   - Refunds of combined payments post a separate journal debiting the original revenue or receivable account and crediting the tender account. Existing journals are not rewritten; sources with legacy revenue or payment journals continue using their prior clearing treatment. Reversed combined journals require manual reconciliation, as do unposted registrations whose subscription already has a journal.
   - Payments record the actual tender (`Cash`, `Check`, `Credit Card`, `ACH`, `Wire`, `DAF`, `Stock`, `Comp/Waived`), gross, fee, net, and reference. Tender accounts include Undeposited Cash (`1010`), Undeposited Checks (`1015`), Gateway Clearing (`1020`), and Discounts / Comps / Waivers (`5200`).
2. **Audit-Proof Guardrails:**
   - Posted journal entries and their lines are immutable (`before_save` blocks edits/deletes). Use the **Reverse Entry** button on any Posted `crmgl_JournalEntries` detail view to post an equal-and-opposite reversal in the current open fiscal period.
   - Posting validates `SUM(debit_amount) == SUM(credit_amount)` (minimum 2 lines) and requires an `Open` `crmgl_FiscalPeriods` record covering `posting_date`.
   - Idempotency keys (`source_module`, `source_id`, `event_trigger`) prevent duplicate postings on record re-saves.
3. **Seeded Data (`post_install.php`):**
   - Seeds the default Chart of Accounts, including Event Checkout Fee Revenue (`4110`), and opens the current calendar month's Fiscal Period automatically on install.
   - Adds a **CRMPayments** module filter for GL Accounts, Fiscal Periods, Payments, and Journal Entries; Journal Lines remain available through their parent entries.
   - When CRMBI is installed, adds Payment Activity, Journal Detail, and Trial Balance reports. Existing custom CRMBI reports are left unchanged.

After installing or updating the extension, run **Admin → Repair → Quick Repair and Rebuild** to refresh the relationship metadata. If a combined journal failed to post, check the GL log and existing payments before re-saving the source; an open fiscal period covering the final payment date is required. If the final payment date cannot be determined, re-save the final payment instead. Previously posted journals are not consolidated automatically.

## Shared payment gateway library (Stripe and PayPal Express) used by CRMEvent and CRMFund.

Editions
Platform	Folder	Implementation
Joomla 4/5	joomla/lib_crmpayments	Omnipay-based library (run Composer install before packaging)
WordPress	wordpress/crmpayments	Dependency-free plugin: Stripe PaymentIntents via REST, PayPal Express via NVP
Both expose Alliance\Library\CrmPayments\PaymentGatewayService (purchase / completePurchase) returning a PaymentResult.

WordPress plugin
Zip it from the wordpress folder: tar -a -c -f crmpayments.zip crmpayments.
Upload via Plugins → Add New → Upload Plugin and activate it before CRMEvent and CRMFund Donate.
There are no settings here; gateway keys are entered in the CRMEvent and CRMFund Donate settings.
See wordpress/README.md.

