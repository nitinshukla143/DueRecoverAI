# Phase 22 · Automatic agency payments

## Customer authorization

1. Run `php artisan migrate --no-interaction`. Configure [monthly agency invoices](agency-revenue.md) in the billing home. Existing agreements have no automatic payment permission.
2. Share a private payment link for a service invoice with the authorized customer. Treat the URL as a credential. The customer reviews the monthly amount, currency, billing day, due terms and retries, checks consent and completes Stripe-hosted card setup. The isolated demo offers simulation.
3. Check **Agency revenue → Automatic payments** at `/agency/recurring`. A signed successful setup activates the mandate. Returning from Checkout alone has no effect. Pending setups expire after 24 hours. The enrollment invoice remains payable separately.
4. The customer can revoke through a valid portal link or contact the owner to revoke. Issue a fresh link when needed. Revocation stops future attempts, including queued retries. It leaves invoicing enabled and cannot undo an in-flight debit. Local revocation preserves history and does not delete the Stripe customer. Obtain fresh authorization after agreement changes.

## Provider setup

Start in test mode. Keep all keys in private environment settings. Use HTTPS and separate signing secrets for each endpoint. Refresh cached configuration after changes.

- Map the billing home with `INVOICE_WORKSPACE_ID`, configure `INVOICE_STRIPE_SECRET` and `INVOICE_STRIPE_WEBHOOK_SECRET` for invoice checkout, then set `AGENCY_STRIPE_WEBHOOK_SECRET` for POST `/webhooks/agency/stripe`. Subscribe to `setup_intent.succeeded`, `payment_method.detached` and PaymentIntent events `payment_intent.succeeded`, `payment_intent.payment_failed`, `payment_intent.processing`, `payment_intent.canceled` and `payment_intent.requires_action`.
- For INR payouts configure the [RazorpayX billing home and fund accounts](agency-revenue.md). Set `RAZORPAYX_WEBHOOK_SECRET` for POST `/webhooks/agency/razorpayx` and enable payout status events including processed, failed and reversed. The application checks current provider records before changing financial state. RazorpayX covers payouts only.
- Check delivery logs and replay a signed test event in a staging workspace. Verify one receipt per successful debit and one reservation per payout. For missed setup events arrange provider redelivery within the pending window or enroll again after expiry.

## Scheduling and exceptions

Run Laravel's scheduler every minute. Hourly rebilling schedules eligible new current-period invoices for the local due date. Every five minutes `agency:collect` can debit cards. It skips stale jobs over 24 hours late and checks outstanding balances, disputes, promises, repayment plans and open checkouts. Only verified insufficient funds qualify for retries after 24 hours and then another 72 hours. Other declines or authentication requirements need manual follow-up.

Every 15 minutes `agency:collect --reconcile` checks unresolved Stripe payments older than five minutes and pending or uncertain RazorpayX payouts with provider IDs. It never initiates a new transfer. For missing IDs, mismatches or overlapping payments, compare the internal reference with the provider dashboard before taking action. Keep unknown transfers reserved. Use the payout status check for late reversals. Investigate review holds with an operator before correcting the ledger. See [Payment review](payment-review.md) for refunds, chargebacks and additional Stripe events.

Before live use verify customer authority, consent wording, regional requirements and provider eligibility. Test real sandbox callbacks and failure recovery separately. Local tests fake external APIs.

Provider references include [Stripe card setup](https://docs.stripe.com/payments/save-and-reuse?platform=web&ui=checkout), [PaymentIntent confirmation](https://docs.stripe.com/api/payment_intents/confirm) and [RazorpayX status lookup](https://razorpay.com/docs/api/x/payouts/fetch-with-id/).
