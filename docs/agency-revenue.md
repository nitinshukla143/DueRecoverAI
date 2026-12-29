# Phase 21 · Agency revenue

## Enable monthly invoicing

Back up the database, run `php artisan migrate --no-interaction`, rebuild cached configuration, routes and views, and restart long-running workers. Keep the Laravel scheduler running every minute. The migration creates four tables and refuses rollback when agreements or brand records exist. No fee is automatically enrolled.

1. Set the managed business's monthly fee under **Agency & workspaces**. Switch to the oldest owned business, labeled **Billing home**. Add the paying party to that business's Customers directory.
2. Open **Agency & workspaces → Agency revenue → Set monthly terms**. Verify the customer, fee and currency. Enter the first billing date, 0–90 days to pay, a stable reseller code and a percentage from 0 to 100 with at most two decimals. For direct clients use DIRECT and zero percent. Confirm authorization. There is one agreement per managed business, including the billing home if desired.
3. The hourly `agency:rebill` command issues at most one due period per agreement per pass. **Issue due invoice** uses the same logic immediately. The billing home timezone sets the issue date. The original day repeats monthly, falling back to the last day of shorter months. After downtime, overdue periods are billed oldest first, one per run. Due dates count from actual issuance. Check pending periods before restarting a stopped scheduler.
4. Open the invoice number to view or download the invoice, create an existing payment portal link, or record a verified receipt. Rebilling creates a standard locked invoice for the agreed total with no separate GST/VAT breakdown. It does not email invoices. [Automatic payments](recurring-payments.md) require separate customer authorization. Existing contact permissions, invoice quotas and payment provider settings still apply. Review applicable tax and invoicing requirements before enabling.
5. Pause future billing before changing terms. Select a new start date in an unbilled month. A fee or currency change to the saved fee, or an edit to the billing customer's name or email, pauses affected agreements. Existing cycles keep their reseller and rate. Review any issue message after a failed run. The scheduler retries active agreements on later passes. Never manually recreate a missing cycle without checking the ledger.

For partners referring new DueRecover subscribers, use the [affiliate program](billing.md#affiliate-partners). The reseller ledger below covers agency service invoices only.

## Revenue and commissions

The dashboard separates currencies. Monthly contracted fees include enabled agreements. Collected cash reflects receipts on generated service invoices less confirmed [refunds and lost disputes](payment-review.md). Open payment cases hold commissions. Outstanding deducts accepted settlement credits. Commission is the cumulative collected amount multiplied by the cycle's percentage and rounded half up once to the currency minor unit. Promises and credits do not earn commission. Net equals collected less earned commission, before other costs. It is not accounting profit. Trends group by the latest six billed service months, so a late receipt updates the original period. Use the reseller breakdown for lifetime earned, reserved, paid and available amounts.

For example, a USD 1,250 invoice with a USD 800 receipt and a 12.5% rate earns USD 100. Outstanding is USD 450 and net collected after commission is USD 700. Payouts never reduce customer balances.

## Payout operations

Only the billing-home owner can manage these actions. The same owner can approve and settle. There is no second-person approval policy. Each reservation locks one cycle and verifies the displayed available amount. A new receipt can create an additional available balance. Before dispatch, cancellation releases the reservation.

- **External payment** works in any supported currency. Pay through your approved external process. Record the unique transfer reference only after verification. The manual action records an attestation and does not transfer funds.
- **RazorpayX** is optional, INR only and disabled in the demo. Set AGENCY_PAYOUT_WORKSPACE_ID to the authorized billing home, RAZORPAYX_KEY_ID, RAZORPAYX_KEY_SECRET, RAZORPAYX_ACCOUNT_NUMBER and RAZORPAYX_RESELLER_FUNDS in protected deployment configuration. The last value is a comma-separated mapping such as PARTNER_A:fa_exampleA,PARTNER_B:fa_exampleB. Codes are case sensitive. Use only verified fund accounts. Retain old mappings through reconciliation. Rebuild configuration after changes.
- Check account access, network restrictions and fund account eligibility with the provider. See [bank payouts](https://razorpay.com/docs/api/x/payouts/create/bank-account/), [idempotency](https://razorpay.com/docs/api/x/payout-idempotency/) and [status lookup](https://razorpay.com/docs/api/x/payouts/fetch-with-id/). Test against a controlled provider environment before enabling real transfers.
- Select RazorpayX during approval. Check the displayed destination and amount before the separate **Send via RazorpayX** confirmation. This action can move real money. The request uses NEFT with a unique payout reference and idempotency key. Processing and unknown amounts remain reserved. No automatic resend occurs.
- Use **Check provider status** to poll by ID. For an unknown outcome, find the matching payout in the provider dashboard by reference and enter its provider ID. Amount, destination, INR currency, reference and ID must reconcile. Only processed payouts count as paid. A verified failure or reversal releases the reservation. Check paid records for subsequent reversals. If there is no provider ID, keep the reservation and resolve the outcome with the provider before any further action. Signed payout callbacks and scheduled checks support reconciliation. Ambiguous transfers stay reserved.

## Portal branding

Under Agency settings upload a PNG or JPEG up to 256 KB, 1200 × 600 pixels. Remove metadata before upload. The original image is stored as an embedded data URL. Add a plain-text tagline and footer. The client and payment portals use these settings. Clearing the logo restores the accent mark. Branding is separate per workspace. Owner screens, PDF identity, provider checkout pages and outbound messages retain their previous presentation.

## Verification

Run `vendor/bin/phpunit --filter AgencyRevenueTest`. Provider tests use HTTP fakes. The offline demonstration uses fictional receipts and manual transfer references only.
