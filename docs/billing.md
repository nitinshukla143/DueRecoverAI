# Subscription and administrator guide

## Public plan finder

The public pricing page estimates monthly cost from the configured plan catalog. Enter saved customer count, monthly invoices and AI requests for the busiest workspace, plus the number of businesses. For two businesses it compares identical individual plans against one shared portfolio subscription. More than two businesses require portfolio coverage. The estimate selects the lowest eligible USD total and displays its INR equivalent from the same configured tier. It does not account for mixed plans, trials, promotions or communication credits. Checkout availability depends on configured providers. The estimator does not contact providers or create a subscription. No billing rates or provider price IDs changed.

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
2. Create matching fixed monthly products for the five paid tiers. Only a provider with the tier ID, API credentials and webhook signing secret configured is selectable. Before redirecting, the app checks the actual catalog price, currency and selected interval. A mismatch stops checkout.
3. Configure the provider-specific variables below. Run `php artisan config:clear` locally or rebuild the configuration cache during deployment. Keep test and live credentials, databases and webhook endpoints separate.
4. Visit /billing. Test one provider at a time in its test environment. Verify the hosted price, complete a test payment and wait for a signed charge event. Refresh Billing and check the payment reference, paid-through date and limits. Replay the same event in the provider console and confirm that only one charge appears.
5. Exercise a failed renewal, subsequent successful payment, cancellation and expiry. Compare provider records and gross totals. Only enable production credentials after verifying these flows.

### Stripe

Set STRIPE_SECRET, STRIPE_WEBHOOK_SECRET and STRIPE_STARTER_PRICE, STRIPE_PROFESSIONAL_PRICE and STRIPE_BUSINESS_PRICE. Use monthly recurring USD Price IDs. The app creates a one-item Checkout Session with a unique client reference, subscription metadata and a one-hour checkout window.

Register POST /webhooks/billing/stripe for checkout.session.completed, invoice.paid, invoice.payment_failed and customer.subscription.deleted. Preserve the raw request body and Stripe-Signature header. Keep the server clock synchronized. The handler requires a matching HMAC and a timestamp within five minutes. It supports subscription details in the invoice parent or legacy subscription fields. The first invoice line must match the configured price. Avoid mixed-item invoices, trials, proration and promotions with this implementation.

References include [Stripe Checkout](https://docs.stripe.com/api/checkout/sessions/create), [Price lookup](https://docs.stripe.com/api/prices/retrieve), [subscription events](https://docs.stripe.com/billing/subscriptions/webhooks) and [signature checks](https://docs.stripe.com/webhooks/signature).

### Razorpay

Set RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET, RAZORPAY_WEBHOOK_SECRET, RAZORPAY_STARTER_PLAN, RAZORPAY_PROFESSIONAL_PLAN and RAZORPAY_BUSINESS_PLAN. Configure monthly INR plans. Checkout opens the hosted subscription link. This version requests up to 120 monthly or 10 annual cycles and sets a one-hour authorization window.

Register POST /webhooks/billing/razorpay for subscription.authenticated, subscription.activated, subscription.charged, subscription.pending, subscription.halted, subscription.cancelled, subscription.completed and subscription.expired. Use the separate webhook secret to verify X-Razorpay-Signature. The app checks the captured payment, plan, currency and current period end. Provider event bodies are deduplicated by digest, and payment IDs prevent counting a charge twice.

See [plan lookup](https://razorpay.com/docs/api/payments/subscriptions/fetch-a-plan), [subscription creation](https://razorpay.com/docs/api/payments/subscriptions/create-subscription/), [event payloads](https://razorpay.com/docs/webhooks/payloads/subscriptions/) and [signature verification](https://razorpay.com/docs/webhooks/validate-test/).

## Renewal and incident handling

- A checkout redirect or authorization alone never enables a paid tier. Only a matching signed payment extends access. Provider notifications can arrive out of order. Earlier paid periods cannot shorten a later one.
- Under Manage renewal, confirm cancellation at period end. Wait for the terminal provider event before starting a replacement plan. There is no immediate switching or prorated upgrade.
- A failed renewal does not extend the existing paid period. At expiry the workspace falls back to Free. A still-open provider agreement blocks a second checkout. If the expected event is missing, check the provider dashboard, verify webhook configuration and replay the event before attempting another subscription.
- If checkout creation times out, the one-hour reservation limits duplicate attempts. Confirm remote status before retrying. Never use local deletion to cancel remote billing.
- History records verified subscription events. Admin gross payments include successful charges before refunds, fees or taxes. Refund processing, chargeback reconciliation, provider invoice downloads and automatic tax handling are outside this phase.

## Super admin

Revenue reporting is read-only. Administrators can also close support requests and reconcile held credits. An operator must verify the intended existing user's identity and database ID. Set SUPER_ADMIN_IDS in the server environment to those numeric IDs separated by commas, then refresh configuration. Never grant by registration order or reuse IDs across environments. Clearing this setting removes environment grants only. For database grants use the [administrator commands](team.md#platform-administrators). Confirm that a different account receives HTTP 403 on /admin.

The dashboard displays workspace counts, plan status, owner emails, customer and invoice counts, failed payment events and gross subscription payments grouped by currency. Treat screenshots as sensitive unless they use fictional test accounts.

## Customer invoice payments

See [the customer portal guide](invoice-payments.md) for separate merchant credentials, signed callbacks, partial receipts and review exceptions. Invoice checkout history locks edits. Keep customer receipts separate from SaaS subscription payments.

Agency client invoices, commissions and optional RazorpayX transfers are independent of subscription billing. See [agency revenue](agency-revenue.md).

## Phase 32 · Commercial readiness

The public /plans page reads the configured catalog. Only the existing authenticated Billing flow can start a subscription. Review the [offline checks and optional metadata verification](launch-readiness.md) before selling a plan.

## Annual billing and plan changes

Run `php artisan migrate --no-interaction` before switching releases. Existing subscriptions default to monthly. Preserve these fields across rollbacks to retain pending changes and billing history.

For each enabled annual tier, create a one-year recurring Stripe USD price or Razorpay yearly INR plan at exactly twelve times the monthly amount. Set the corresponding annual ID from [environment.csv](environment.csv). For example, Starter uses STRIPE_STARTER_ANNUAL_PRICE at USD 108 or RAZORPAY_STARTER_ANNUAL_PLAN at INR 9,588. Blank IDs leave those options disabled. Usage allowances stay monthly. Rebuild cached configuration and run the provider launch check. The optional verification flag also checks configured annual products. No additional worker or cron entry is needed.

Active owners can select another configured tier on the same provider and interval more than one hour before renewal. Review the total and confirm. [Stripe price changes](https://docs.stripe.com/billing/subscriptions/change-price) replace the existing item with proration disabled and the billing anchor unchanged. [Razorpay changes](https://razorpay.com/docs/api/payments/subscriptions/update-subscription/) request cycle-end application. DueRecover retains current limits until a matching signed paid event extends coverage. Historical events preserve the previous plan. To switch provider or interval, cancel renewal and start a new checkout after coverage ends.

Use fixed, single-item prices. Signed payments must match the configured catalog amount and currency exactly. Discounts, tax additions, credits and grandfathered price differences require separate reconciliation. Avoid changing catalog amounts while affected subscriptions remain active. On uncertain provider responses the pending selection blocks another change. Support must compare subscription IDs, provider records, effective prices and signed events before clearing a failed reservation. Status checks alone cannot confirm a paid upgrade.

Before launch, test both directions in each provider test account. Check payment-method eligibility, renewal timing, cancellation, declined changes, duplicate callbacks, old invoices and delayed webhooks. Verify no immediate charge and compare both ledgers after renewal.

## Prepaid communications

This optional feature covers live WhatsApp customer reminders and AI voice calls. Balances belong to one workspace and channel. They do not transfer across agency clients. Email, owner financial alerts, simulated messages and practice calls are excluded.

| Proposed pack | Stripe USD | Razorpay INR | Low balance at or below |
| --- | ---: | ---: | ---: |
| 100 WhatsApp reminders | 10 | 799 | 10 |
| 20 AI voice calls | 15 | 1,199 | 3 |

These are provisional prices in config/billing.php. Amounts are stored in minor units. Check country-specific delivery costs, taxes and margins before selling. Review local terms and refund policy before accepting orders.

1. Back up the database, run `php artisan migrate --no-interaction` and keep COMMUNICATION_CREDITS_ENABLED=false during setup. Preserve wallet tables and usage history during rollback.
2. Configure the correct live channel for the workspace. Keep real recipients offline during testing. The wallet checks channel configuration before offering a purchase. It cannot verify actual provider availability.
3. Use the billing merchant credentials and signing secrets. For [Stripe Checkout](https://docs.stripe.com/checkout/fulfillment), subscribe /webhooks/billing/stripe to checkout.session.completed and checkout.session.async_payment_succeeded. For [Razorpay payment links](https://razorpay.com/docs/webhooks/payloads/payment-links/), configure CREDIT_RAZORPAY_ACCOUNT_ID and payment_link.paid on /webhooks/billing/razorpay. Retain existing subscription events. Use separate test and production accounts.
4. Set COMMUNICATION_CREDITS_ENABLED=true only after reviewing pricing and notifying owners. Refresh configuration and restart queue workers. The existing reminders and voice jobs handle deductions. No new cron entry is required. Previously scheduled work remains unmetered. Turning the switch off disables purchases and deductions but preserves history and processes pending payment callbacks.
5. Test Billing → Communication credits with a provider test account. Confirm exact amount, currency, payment ID and balance after a signed event. Returning from checkout alone adds nothing. An active checkout can be reopened for the same channel and provider for up to 40 minutes. Investigate unclear orders against merchant records before retrying.
6. The job reserves one credit before dispatch. Acceptance consumes one even if unanswered or later undelivered. A definite rejection releases it. Missing funds skip a reminder or cancel a call. Top-ups do not resend skipped work. Check ambiguous results under Super admin after ten minutes, verify the provider record and mark used or released once. The reviewer ID remains on the usage record.
7. Low-balance warnings are in-app. Super admin reports gross sales by channel and currency separately from subscriptions and invoice receipts. No automatic recharge, refund reversal, chargeback adjustment, tax calculation or profit estimate is included. Reconcile those items manually before relying on the figures.

## Revenue and retention

Open /admin with a verified administrator account as described above. The report uses existing billing data and UTC boundaries. It makes no provider calls, changes no subscriptions and sends no messages. No additional environment variables, migrations or workers are required.

| Measure | Calculation |
| --- | --- |
| Monthly recurring revenue | Monthly catalog value of the latest directly paid subscription per workspace with a paid event and unexpired coverage. Excludes cancellations and completed subscriptions. Annual prices use the current 12× pricing rule. |
| Annual run rate | Twelve times MRR. This estimates future recurring value, independent of cash collection dates. |
| Renewals due | Next 30 days of scheduled charges at catalog prices, including annual amounts and confirmed target tiers. Excludes cancellations and unconfirmed changes. Failed payments can still be due. |
| Monthly value at risk | Monthly equivalent for upcoming exits, uncertain plan changes or unresolved payment failures within that window. Includes planned exits already excluded from MRR. Do not subtract this from MRR. |
| Lifetime revenue to date | Gross recorded subscription payments divided by distinct paying workspaces in each currency. Includes former customers. This measures observed revenue before refunds and costs. Future lifetime value and profit remain unknown. |
| Estimated 30-day churn | Workspaces covered 30 days ago without paid coverage today divided by workspaces covered at the start. Opening coverage uses first payment, recorded termination and paid-through dates. Missing termination events or historical payment gaps can skew the estimate. |
| Trial conversion | Owners whose primary workspace first paid during its 14-day trial divided by all owners whose trial has ended. Open trials and late conversions are excluded from the numerator. |
| Payment cohorts | Workspaces grouped by first subscription payment month for the current UTC month and five prior months. Retention divides currently covered workspaces by all workspaces in the group, including reactivations. |

A workspace paying in both currencies appears in each respective lifetime calculation. Credit sales, invoice receipts and inherited agency benefits contribute no subscription revenue. Empty denominators display an unavailable state.

Review the ten highest-priority upcoming items first. A failure more recent than the last payment or an uncertain plan change prompts a provider check. Planned exits prompt offboarding. Recently expired active subscriptions with an unresolved failure can also appear. These labels use billing rules, with no trained probability model. Verify provider records before acting. Test with fictional data before sharing screenshots.

## Retention campaigns

Run `php artisan migrate --no-interaction` before switching releases. Keep RETENTION_EMAIL_ENABLED=false during setup. Live delivery requires production mode, an HTTPS app URL, SMTP, the existing Laravel scheduler and a running default queue worker. Refresh cached settings and restart workers after configuration changes. No second cron entry is needed.

Owners with verified email addresses can subscribe separately per workspace in Billing. Enabling delivery globally does not opt anyone in. Consent is tied to the owner and email. Campaigns target owners only. Check eligible counts without writing or sending with `php artisan retention:dispatch --preview --no-interaction`.

| Hourly check | Eligibility |
| --- | --- |
| Trial | Primary workspace within the last 72 hours of its 14-day trial, without prior paid coverage |
| Failed payment | Latest payment outcome is a failure between one hour and seven days old on a continuing subscription |
| Win-back | Paid coverage ended 7–14 days ago and the workspace is on Free without a renewal in progress |

Pending checkout suppresses reminders. Each occasion is recorded once, with a three-day workspace cooldown. Workers recheck the verified address, consent and billing state, and skip notices older than one day. The Super admin report counts scheduled notices, accepted mail, explicit owner reviews and uncertain sends. Acceptance does not prove inbox delivery. Check queue logs and SMTP records before intervening on a stuck or uncertain notice. No automatic resend is attempted.

The authenticated email link opens a confirmation page. Review billing switches to that workspace and records the first review. Stop subscription emails revokes consent without switching workspaces. No tracking pixels are used. The owner can optionally select a cancellation reason. Admin sees aggregate counts.

For failed Stripe invoices recorded after migration, Billing checks the latest failure against Stripe and redirects only to a matching open [Stripe-hosted invoice](https://docs.stripe.com/invoicing/hosted-invoice-page). For Razorpay or missing invoice IDs, check provider status and request payment assistance. The application never automatically retries the card. Payment confirmation still requires a signed webhook.

### Promotional credits

Set RETENTION_COUPON_CODE to a promotional string of up to 40 characters and RETENTION_WHATSAPP_BONUS to 1–10,000. Blank code and zero units disable the offer. Share the code separately. Prepaid metering and a supported WhatsApp channel must be configured. The coupon is available to any qualifying workspace with the code, once per workspace per code. It adds WhatsApp credits after verified subscription payment at full price. It does not change the invoice amount. The checkout retains the original bonus if configuration changes. Refunds and chargebacks require manual bonus review. Test both payment providers and email delivery in an approved environment before rollout.

## Affiliate partners

Run `php artisan migrate --no-interaction` before serving the updated code or receiving subscription webhooks. Configure the existing billing webhooks, session store, owner email verification and SUPER_ADMIN_IDS. No additional environment variables, cron jobs or workers are required. The affiliate ledger is separate from agency reseller commissions.

1. A verified workspace owner applies under Manage → Affiliates. A different administrator opens Super admin → Affiliate partners, verifies identity and terms, then activates the partner with an explicit rate in basis points. For example, 1,250 means 12.5%. Changing the rate affects future registrations.
2. The partner shares the displayed registration link with a commission disclosure. A guest visit stores the latest active partner code for up to seven days in that session. Session expiry can shorten this window. Refreshing the same link does not add another visit within the window. Counts measure visits, not unique people. Registration needs both the matching session and submitted code. Existing accounts, raw campaign tags and earlier signup records are not backfilled.
3. The first verified SaaS payment that extends a referred owner's paid coverage into the future creates one held commission across their workspaces. The calculation uses the signup rate and rounds once to the nearest minor unit, half up. USD 9 at 12.5% earns USD 1.13. A full annual charge earns on the annual payment. Renewals, subsequent subscriptions, customer receipts and credit packs do not earn additional commission.
4. Partners can see aggregate visits, signups, paid conversions, percentage and currency-specific balances. Referred customer identities and provider payment IDs stay off the partner dashboard. Outstanding balances include held, requested and approved commissions. Suspension blocks new attribution and payout transitions. Existing attributed registrations retain their terms.
5. After 30 days from recording the commission, the active partner can request payout. Both accounts must have verified email. An independent administrator checks the original payment, recipient identity, self-referral risk, refunds and disputes before approving. A different account alone cannot establish that two people are independent. Resolve suspected abuse manually. Unpaid commissions can be voided with a reason.
6. Coordinate one operator per approved transfer. Confirm the original amount, currency and recipient again, pay outside DueRecover and record a unique transfer reference only after settlement. Approval and recording never send money. Reconcile uncertain transfers externally before retrying. Do not store banking credentials or private payment details in the action log. Post-payment refunds, disputes and clawbacks require manual reconciliation.

Use fictional accounts and simulated charges to rehearse the flow. Run `vendor/bin/phpunit --filter 'AffiliateTest|BillingTest'` for focused regression coverage.

## Sales pipeline

Run migrations before serving this checkout. Contact → Request a proposal opens /sales/request after sign-in. A prospect chooses a paid plan and buying timeline. One request is retained per account, including closed requests. Existing paying owners use Billing instead. Deleting the user cascades to the lead.

Super admins review /admin/sales. Filter by stage, qualify a new lead, then publish a proposal or close the lead. Publication snapshots monthly USD and INR prices. The requester can print the indicative quote from the same request page or use the browser's Save as PDF. Annual equivalents use twelve months. Checkout determines the actual price. Publishing never charges or changes access.

Conversion counts distinct requesting accounts with a first positive paid subscription event at or after the request across workspaces they own. Earlier payers are excluded. A later payment supersedes a closed status. Invoice receipts, promises and manual stage changes cannot mark a lead paid. This is a historical acquisition measure and does not subtract later refunds.

Local categorical Naive Bayes uses requested plan and timeline, empirical class frequencies and add-one smoothing for feature counts. Scores appear after 20 resolved leads with at least five paid and five closed. These scores prioritize review only. Accuracy has not been validated on production outcomes.

Leave SALES_EMAIL_ENABLED=false unless production HTTPS, SMTP, the scheduler and default queue worker are ready. Refresh cached configuration and restart workers after deployment. A verified requester can opt into one reminder due after 48 hours or withdraw from the request page. The hourly sales:follow-up command claims up to 100 due records. Preview counts with php artisan sales:follow-up --preview --no-interaction. The worker checks the original verified address, consent and open status again and skips stale requests more than a day overdue. Investigate stale queued, sending or unknown deliveries with queue and mail logs before any manual intervention. There is no automatic retry for uncertain delivery.
