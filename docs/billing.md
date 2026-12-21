# Subscription and administrator guide

## Plan defaults

The following prices and quotas are configurable product assumptions. Stripe uses USD and Razorpay uses INR. Prices are independent monthly amounts. Edit config/billing.php and the provider catalog together. Never reuse a catalog ID for a different tier.

| Tier | USD | INR | Customers | Invoices per month | AI attempts per month |
| --- | ---: | ---: | ---: | ---: | ---: |
| Free | 0 | 0 | 5 | 10 | 10 |
| Starter | 9 | 799 | 50 | 100 | 100 |
| Professional | 29 | 2,499 | 250 | 500 | 500 |
| Business | 79 | 6,499 | 1,000 | 2,000 | 2,000 |
| Reseller | 149 | 11,999 | 250 | 500 | 500 |
| Enterprise | 399 | 32,999 | 1,000 | 2,000 | 2,000 |

Reseller includes up to ten workspaces. Enterprise includes up to fifty. Shown usage limits apply per covered business. Configure STRIPE_RESELLER_PRICE, STRIPE_ENTERPRISE_PRICE, RAZORPAY_RESELLER_PLAN and RAZORPAY_ENTERPRISE_PLAN for the relevant provider. See [agency coverage and expiry](agency.md).

A workspace defaults to Free unless covered by the billing home or its own active subscription. Customer slots count existing customers. Monthly limits use the workspace calendar, from local midnight on the first day through the start of the next month. Invoices count by creation time, including imports. Changing the issue date does not change usage. AI attempts count from this migration forward, including failures. Existing customers and invoices still count. A downgrade preserves records and blocks new usage above the limit. Payments, edits permitted by the ledger and manual review remain available.

## Initial setup

1. Run `php artisan migrate`. Set APP_URL to the application origin. Use a separate test deployment and HTTPS endpoint for provider sandbox checks. Store credentials in the private environment only.
2. Create matching fixed monthly products for the five paid tiers. Only a provider with the tier ID, API credentials and webhook signing secret configured is selectable. Before redirecting, the app checks the actual catalog price, currency and monthly interval. A mismatch stops checkout.
3. Configure the provider-specific variables below. Run `php artisan config:clear` locally or rebuild the configuration cache during deployment. Keep test and live credentials, databases and webhook endpoints separate.
4. Visit /billing. Test one provider at a time in its test environment. Verify the hosted price, complete a test payment and wait for a signed charge event. Refresh Billing and check the payment reference, paid-through date and limits. Replay the same event in the provider console and confirm that only one charge appears.
5. Exercise a failed renewal, subsequent successful payment, cancellation and expiry. Compare provider records and gross totals. Only enable production credentials after verifying these flows.

### Stripe

Set STRIPE_SECRET, STRIPE_WEBHOOK_SECRET and STRIPE_STARTER_PRICE, STRIPE_PROFESSIONAL_PRICE and STRIPE_BUSINESS_PRICE. Use monthly recurring USD Price IDs. The app creates a one-item Checkout Session with a unique client reference, subscription metadata and a one-hour checkout window.

Register POST /webhooks/billing/stripe for checkout.session.completed, invoice.paid, invoice.payment_failed and customer.subscription.deleted. Preserve the raw request body and Stripe-Signature header. Keep the server clock synchronized. The handler requires a matching HMAC and a timestamp within five minutes. It supports subscription details in the invoice parent or legacy subscription fields. The first invoice line must match the configured price. Avoid mixed-item invoices, trials, proration and promotions with this implementation.

References include [Stripe Checkout](https://docs.stripe.com/api/checkout/sessions/create), [Price lookup](https://docs.stripe.com/api/prices/retrieve), [subscription events](https://docs.stripe.com/billing/subscriptions/webhooks) and [signature checks](https://docs.stripe.com/webhooks/signature).

### Razorpay

Set RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET, RAZORPAY_WEBHOOK_SECRET, RAZORPAY_STARTER_PLAN, RAZORPAY_PROFESSIONAL_PLAN and RAZORPAY_BUSINESS_PLAN. Configure monthly INR plans. Checkout opens the hosted subscription link. This version requests up to 120 monthly cycles and sets a one-hour authorization window.

Register POST /webhooks/billing/razorpay for subscription.authenticated, subscription.activated, subscription.charged, subscription.pending, subscription.halted, subscription.cancelled, subscription.completed and subscription.expired. Use the separate webhook secret to verify X-Razorpay-Signature. The app checks the captured payment, plan, currency and current period end. Provider event bodies are deduplicated by digest, and payment IDs prevent counting a charge twice.

See [plan lookup](https://razorpay.com/docs/api/payments/subscriptions/fetch-a-plan), [subscription creation](https://razorpay.com/docs/api/payments/subscriptions/create-subscription/), [event payloads](https://razorpay.com/docs/webhooks/payloads/subscriptions/) and [signature verification](https://razorpay.com/docs/webhooks/validate-test/).

## Renewal and incident handling

- A checkout redirect or authorization alone never enables a paid tier. Only a matching signed payment extends access. Provider notifications can arrive out of order. Earlier paid periods cannot shorten a later one.
- Under Manage renewal, confirm cancellation at period end. Wait for the terminal provider event before starting a replacement plan. There is no immediate switching or prorated upgrade.
- A failed renewal does not extend the existing paid period. At expiry the workspace falls back to Free. A still-open provider agreement blocks a second checkout. If the expected event is missing, check the provider dashboard, verify webhook configuration and replay the event before attempting another subscription.
- If checkout creation times out, the one-hour reservation limits duplicate attempts. Confirm remote status before retrying. Never use local deletion to cancel remote billing.
- History records verified subscription events. Admin gross payments include successful charges before refunds, fees or taxes. Refund processing, chargeback reconciliation, provider invoice downloads and automatic tax handling are outside this phase.

## Super admin

Access is read-only. An operator must verify the intended existing user's identity and database ID. Set SUPER_ADMIN_IDS in the server environment to those numeric IDs separated by commas, then refresh configuration. Never grant by registration order or reuse IDs across environments. Clear the setting to revoke all platform access. Confirm that a different account receives HTTP 403 on /admin.

The dashboard displays workspace counts, plan status, owner emails, customer and invoice counts, failed payment events and gross subscription payments grouped by currency. Treat screenshots as sensitive unless they use fictional test accounts.

## Customer invoice payments

See [the customer portal guide](invoice-payments.md) for separate merchant credentials, signed callbacks, partial receipts and review exceptions. Invoice checkout history locks edits. Keep customer receipts separate from SaaS subscription payments.

Agency client invoices, commissions and optional RazorpayX transfers are independent of subscription billing. See [agency revenue](agency-revenue.md).

## Phase 32 · Commercial readiness

The public /plans page reads the configured catalog. Only the existing authenticated Billing flow can start a subscription. Review the [offline checks and optional metadata verification](launch-readiness.md) before selling a plan.
