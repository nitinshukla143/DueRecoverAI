# Customer portal and invoice payments

## My invoices

Apply migrations before serving the application. Set up SMTP and the canonical HTTPS application URL for signed email verification. No additional queue, scheduled task or environment variable is required.

1. From Contact choose **create a customer account** or sign in to **My invoices** at /my-invoices. Customer registration skips business setup. Use the exact billing email address, including capitalization. Verify in the same browser. Existing verified users can use their current credentials.
2. Paste each complete private invoice link and choose **Add invoice**. The app stores a fingerprint and associations with the account, customer and invoice. Matching an email alone does not grant invoice access.
3. Review outstanding balances by currency and confirmed receipts. Download the PDF statement for all currently linked active invoices across businesses. Credits appear separately. Promises and proposed installments do not count as receipts. Download and store records securely before links expire.
4. Open a saved invoice to pay where enabled, request installments, respond to an offer, submit a dispute or stop email, WhatsApp or voice reminders for that business. A pending dispute awaits business review. To resume a stopped channel, contact the business.
5. Remove a saved invoice to unlink it from the account. This does not revoke the private link. The business can revoke it immediately. Expiry, replacement and loss of a matching verified address also block saved access. Ask for a new link after expiry or replacement. Inaccessible saved associations can remain until replaced or their related records are deleted.

## Try the customer flow

Use the [disposable demo](../README.md#phase-9-walkthrough) for a rehearsal. Open Invoices, select DR-105, click **Create 14-day link** and choose **Preview invoice**. Copy the link into a private browser window to experience the guest view. A loopback URL works on the same computer only.

1. Confirm that USD 750 remains after the fictional studio received USD 400.
2. Enter 250 and choose **Simulate payment**. Check the remaining USD 500 and download the new receipt PDF.
3. Send a promise for the remaining balance with a future date. Check the owner's Recovery assistant. A promise needs review and leaves the balance intact. An extension request leaves the due date intact. A pending dispute pauses reminders.
4. Revoke the link from the invoice. The guest page and PDFs should return 404. A new link replaces the old one. No provider credentials are needed for this rehearsal.

Simulation requires the demo environment and its SQLite file named demo.sqlite. It writes fictional receipts there. The regular MySQL application never offers simulation. Customers can still view the invoice and send messages when no gateway is set up.

## Configure a merchant

Run `php artisan migrate --no-interaction` and rebuild assets with `npm ci && npm run build`. Set APP_URL to the canonical origin and use HTTPS for hosted checkout. Verify the workspace owner and merchant account together before setting any credentials. Configure only the required providers using a private environment or secret manager.

| Setting | Purpose |
| --- | --- |
| INVOICE_WORKSPACE_ID | Numeric workspaces.id for the business receiving these funds. The workspace ID is also in the business settings URL. |
| INVOICE_STRIPE_SECRET | Stripe API secret with Checkout Sessions access |
| INVOICE_STRIPE_WEBHOOK_SECRET | Signing secret for the invoice Stripe endpoint |
| INVOICE_RAZORPAY_KEY_ID and INVOICE_RAZORPAY_KEY_SECRET | Razorpay API credentials for Payment Links |
| INVOICE_RAZORPAY_ACCOUNT_ID | Expected webhook account_id including its acc_ prefix |
| INVOICE_RAZORPAY_WEBHOOK_SECRET | Separate signing secret for the invoice Razorpay endpoint |

One workspace per installation can accept online payments with these credentials. Other workspaces have read and reply portals. Each additional merchant needs a separate verified account mapping before multi-business collection can launch. Keep SaaS subscription keys and events separate. Never change the workspace binding or remove credentials while payments are in flight. Refresh cached configuration after setup.

Production accepts live key prefixes. Other regular environments accept test prefixes. Use an isolated database for gateway testing because successful test callbacks create ledger receipts. Keep production secrets out of development and demo environments. Confirm merchant currency support and transaction limits with each provider before launch. Stripe uses hosted card checkout in the invoice currency. Razorpay is offered only for INR. The customer selects an installment amount before checkout. The gateway must collect that exact amount.

## Webhooks and acceptance testing

Use separate POST endpoints under the configured HTTPS origin. These routes verify raw request signatures independently of browser sessions.

| Provider | Endpoint | Subscribe to |
| --- | --- | --- |
| Stripe | /webhooks/invoices/stripe | checkout.session.completed and checkout.session.async_payment_succeeded |
| Razorpay | /webhooks/invoices/razorpay | payment_link.paid |

Review [Stripe Checkout creation](https://docs.stripe.com/api/checkout/sessions/create), [payment fulfillment](https://docs.stripe.com/checkout/fulfillment) and [webhook signatures](https://docs.stripe.com/webhooks/signature). For Razorpay see [Standard Payment Links](https://razorpay.com/docs/api/payments/payment-links/create-standard/), [paid event payloads](https://razorpay.com/docs/webhooks/payment-links) and [signature validation](https://razorpay.com/docs/webhooks/validate-test/).

On a dedicated staging database, bind a fictional workspace and test merchant. Use a provider-supported forwarding tool or staging HTTPS endpoint. Verify a partial and final payment, failure, abandonment, repeated delivery, and an event arriving after a manual receipt. Check the provider dashboard and the owner invoice together. Confirm each receipt amount, payment ID and date, cancelled reminders, grouped dashboard totals and unchanged subscription history. Test both providers separately. Monitor webhook errors and replay missed events from the provider after correcting configuration. The automated suite uses fakes. Provider acceptance remains pending.

## Handling exceptions

- The link is a bearer credential. Deliver it privately. Only a hash is kept in invoice_portals. The plaintext URL appears once in the owner's session. Redact /pay paths and payment return queries in web server, monitoring and analytics logs. Treat checkout URLs and database backups as sensitive.
- Editing an invoice revokes its portal. Checkout history locks invoice edits. Revocation and expiration prevent new portal access. They do not cancel an existing hosted payment. Cancel it separately at the provider if required.
- One checkout window lasts 40 minutes. A repeated request for the same amount and provider can resume the hosted page. A timeout leaves the attempt uncertain. Check the provider before trying again. Expiration of a local window does not prove a payment failed.
- A browser redirect cannot create a receipt. A signed paid event must match the local order, currency and minor-unit amount. A provider ID is checked when already known. An uncertain creation can be matched using the unique reference. The event timestamp determines the business-local receipt date. Signed duplicates are idempotent.
- A confirmed amount exceeding the current balance or an invalid accounting date puts the checkout in **Review** on the invoice. Compare the provider payment ID against existing receipts and investigate any refund with the merchant. Never manually re-enter an online payment while awaiting its callback. An unrelated manual entry cannot be matched automatically to a gateway transaction.
- [Payment review](payment-review.md) reconciles Stripe invoice refunds and disputes. Use [Bank reconciliation](bank-reconciliation.md) for imported deposits and included fees.

## Payment plans

Portal links allow installment requests and acceptance of approved offers. Treat them as private credentials. Active plans prefill the earliest remaining installment. Credits reduce the amount available for checkout. See [negotiation controls](negotiations.md).

## Invoice automation

Run `php artisan migrate --no-interaction` before serving this version. Keep APP_KEY available for archived statements. The existing Laravel scheduler runs `invoices:automate` hourly with overlap protection. This command writes invoices across enabled workspaces. The owner’s **Run due items** button runs only the active workspace. No new worker, service or environment key is required. Neither action emails customers or initiates payment.

### Start with a template

Open **Invoices → Invoice automation**. Choose an existing customer and currency, name the template, and enter a description, amount and payment terms. Templates use fixed amounts without a separate GST or VAT calculation. Continue using the standard form if a tax breakdown is required.

Manual issuance creates one invoice per template per workspace-local date. Monthly scheduling requires confirmation of the agreed terms. A January 31 anchor produces February 28 or 29 and then March 31. If runs were missed, the next run issues only the latest eligible cycle on the actual run date. It does not backfill every missed month. Check overdue schedules before restarting. The next date returns to the original anchor. Generated invoices are locked. Stop monthly issuance to switch to manual use, or create a new template with revised future terms.

### Adjustments and limits

- A fixed early credit applies when confirmed receipts sum exactly to the discounted amount by the deadline, with no open payment plan or previous settlement credit. For a 100 invoice with a 10 discount, a qualifying 90 payment produces 90 in receipts and 10 in credits. Full payments do not trigger cash refunds. A payment promise cannot earn credit.
- The one-time fixed late fee is a separate invoice due on issuance. It becomes eligible the day after the due date plus any grace days. Open disputes, active checkouts, automatic payments in flight and open plans defer issuance. Owners can permanently waive a pending fee. Existing terms survive stopping monthly billing. Confirm applicable customer agreements before enabling fees.
- A credit limit applies per customer and currency to outstanding invoice balances, including credits and confirmed receipts. It covers standard invoice creation, edits increasing exposure, combined CSV or Excel imports, template invoices and fee invoices. External accounting sync and agency rebilling remain separate flows. Saving the customer policy replaces both the credit limit and statement preference. Blank removes the limit. Lowering a limit leaves existing invoices intact.
- Blocked templates show their reason and retry on a later run. Generated invoices and fees count toward the monthly plan quota. Review pending fees when a run reports blocked items.

### Statements and reports

Enable statements per customer and currency. The first eligible run each local month captures one encrypted snapshot of all invoices in that currency, provided invoices exist. It represents the capture time, not a previous-month closing balance. Later receipts will appear on the next snapshot. The owner can download a PDF from the archive. Disabling future capture leaves existing statements intact.

The collection performance report shows all-time billed, received, credits, open and overdue totals per currency. Collection rate divides confirmed receipts by gross billed value. Currencies are never added together. Use **Report PDF** to download the current report.

## Documents and electronic signatures

1. In **Receivables → Documents**, select a customer, enter a title and optionally set a renewal date. Upload a PDF, JPEG or PNG up to 2 MiB or enter complete agreement terms to generate a PDF. For invoice-specific records start at **Invoices → Open invoice → Attachments**. Keep sensitive data out of titles.
2. Download and check the private version before sharing. The customer needs a verified account with the exact billing email. Attachments also require an active invoice link saved in that account. Select 1–30 days and share. The customer can open **My invoices → Shared documents**. No public document URL or email is generated.
3. The customer can review generated agreements, download them or enter a name, confirm their password and accept the displayed terms. The acceptance record binds the version ID, SHA-256 fingerprint of the agreement record, typed name, account ID, verified email, acceptance text and UTC time. A second signature on that version is rejected. Uploaded files are download-only.
4. **History** keeps prior versions and their signed PDFs for the owner. Saving a new version requires complete replacement content. It ends the previous share and starts a private, unsigned version. Revoking access stops future downloads through that share. Previously downloaded copies remain outside the application. Changing the customer's email blocks access while the addresses differ. Revoke the share before changing contacts.
5. The dashboard and Documents page show current versions due in the next 30 days or already overdue, using the workspace date. Record a renewal in a new version with the next date. No email reminder or automatic contract renewal is scheduled.

The typed acceptance is an application record. The PDF contains the underlying agreement fingerprint, not a certificate-based PDF signature or independent identity verification. The system has no external e-signature provider, automatic malware scanner or automatic deletion policy. Review these requirements before enabling real customer uploads.

## Inventory and purchasing

Run `php artisan migrate --no-interaction` before serving this version. No additional environment variables, workers or cron jobs are needed.

1. As the workspace owner, open **Receivables → Inventory**. Assign each item a unique SKU and a positive selling price in the workspace currency. Products start at zero. Services use a fixed unit cost that defaults to zero and have no stock. Expand **Update** in the catalog to change future prices and reorder levels.
2. Add a supplier. Create a purchase order with a unique reference, product quantities and unit costs. Use **Receive all stock** only when everything arrives. Cancelling an open order leaves quantities unchanged. Closed orders cannot be reopened. Supplier contact edits also change the contact shown on earlier orders. Nothing is sent to suppliers or posted as a cash expense.
3. Select an existing customer, invoice number, due date and up to four distinct items in the form. Quantities are whole units from 1 to 9,999 per line. Review carefully before issuing. The sale is dated today in the workspace timezone and immediately deducts products. Invalid or duplicate invoices roll back stock changes. Catalog invoices are locked. Standard invoices do not move stock. The invoice page, PDF and customer payment link show quantities and sale prices without costs.
4. Review alerts at or below reorder level on the dashboard. The catalog shows current carrying value and lifetime billed gross profit by currency. Each sale allocates the proportional share of product carrying value rounded to the nearest minor unit, leaving rounding differences in remaining stock. Gross margin divides billed sales less allocated costs by billed sales. This excludes tax adjustments, refunds, credits, overhead and cash collection timing. Payment promises are never receipts.

Only current workspace currency items can be selected for new orders or sales. This version supports one stock pool per workspace. The General ledger now handles supplier payments and returns against unpaid balances. Partial deliveries, independent stock corrections and separate tax lines on catalog invoices remain unavailable. Use a small pilot catalog because selectors load all items and sale forms submit price snapshots.

## General ledger

Apply migrations before serving the application. No new packages, keys or schedules are needed. The workspace owner can open **Finance → General ledger** and choose a calendar year and currency. The separate Accounting page still manages external accounting integrations.

- Read the profit and loss statement for the selected year and balance sheet through year end. Prior net results roll into retained earnings. The fixed chart shows net debit and credit balances. Each journal row pairs a debit and a credit for one amount.
- The ledger derives entries from issued invoices, settlement credits attributed to the invoice date, confirmed receipts, received orders, catalog costs and cash plan expenses posted against bank debits. Service costs accrue to Service costs payable. Planned expenses and payment promises have no cash effect. Refund and chargeback events do not have a separate posting feed.
- Use **Post a journal entry** for opening capital, expenses and other supported accounts. Use unique references across workspace currencies. To correct manual entries, post the opposite entry. Avoid duplicating costs already entered in the cash plan or supplier payments.
- Under **Supplier balances today**, expand a received order to record an actual payment or return available units today. Use the supplier credit note number as the return reference. Each credit reduces unpaid purchases at original unit cost. Inventory falls at weighted carrying cost and the difference posts to Purchase variance. Activity is live even when reviewing a prior year. Payments never initiate transfers. Credits cannot exceed the unpaid balance. Paid-order refunds and customer credit notes are outside this workflow.
- Invoice GST and VAT appear as output tax. Input tax requires a manual entry. These summaries do not determine eligibility, apply jurisdiction-specific adjustments or submit returns.
- Review the trial balance and source documents before confirming a completed year. Closing freezes the selected currency’s annual statement and journal and blocks new ledger postings through that year. Close years in sequence to retain each snapshot. Operational sources remain editable under their usual rules. The report compares its latest applicable snapshot with recomputed figures. A change raises a warning and blocks subsequent closes pending reconciliation. Open years use live source balances. There is no reopening control.
