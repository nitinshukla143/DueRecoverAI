# Customer portal and invoice payments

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
- Automatic reconciliation covers invoice receipts only. Refunds, chargebacks, payout matching, processor fees, bank reconciliation and automated recovery from permanently missed events require separate work. There is no in-app reversal or review clearance yet. Back up checkout history before any rollback.

## Payment plans

Portal links allow installment requests and acceptance of approved offers. Treat them as private credentials. Active plans prefill the earliest remaining installment. Credits reduce the amount available for checkout. See [negotiation controls](negotiations.md).
