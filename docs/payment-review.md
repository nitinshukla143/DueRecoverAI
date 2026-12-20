# Phase 23 · Payment review

Workspace owners open **Payment review** at `/payment-review`. The screen covers confirmed Stripe invoice checkouts and Stripe recurring receipts. In the isolated demo, simulate a one-time portal payment to practice refunding it. Manual payments, subscription billing and Razorpay collections are outside this workflow.

## Enable and verify

1. Back up the database and run `php artisan migrate --no-interaction`. Populated case history blocks rollback.
2. Configure the [mapped workspace and separate Stripe signing secrets](recurring-payments.md). Give the invoice API key permission to read disputes and refunds and to create refunds. Use a shared lock-capable cache across servers.
3. On the existing HTTPS endpoint `POST /webhooks/agency/stripe`, also enable `refund.created`, `refund.updated`, `refund.failed`, `charge.refunded`, `charge.dispute.created`, `charge.dispute.updated`, `charge.dispute.closed`, `charge.dispute.funds_withdrawn`, `charge.dispute.funds_reinstated` and `radar.early_fraud_warning.created`. Preserve the existing invoice checkout endpoint.
4. Run Laravel's minute scheduler. The hourly `php artisan payments:reconcile --no-interaction` refreshes known open refunds and disputes. Use **Reconcile** for an individual receipt if an initial event was missed. Monitor delivery and reconcile directly in Stripe for events without a matching posted PaymentIntent, including early warnings arriving before the receipt. Test in a sandbox before enabling live credentials.

## Refunds

Select a receipt, enter the full or partial amount in the displayed currency and confirm. The server checks Stripe and available funds, reserves a unique request and sends it automatically. A repeated form submission reuses its reference. The provider's verified outcome determines the adjustment.

An unknown request holds the payment even when the API returned an error. Compare the displayed UUID to Stripe metadata `due_request`. Reconcile again after a provider delay. If no matching object exists, escalate to an operator with access to provider request logs. Do not repeat the refund. The application has no manual override for uncertain transfers. Incomplete result sets above 100 entries or currency and identifier mismatches require investigation.

## Disputes and risk

Use **Open cases** to find evidence deadlines in UTC. Keep internal notes free of sensitive information. Notes replace the previous text. Submit evidence or accept the dispute in Stripe before the deadline, then reconcile. A note cannot change a provider decision. Won disputes release their hold. Lost disputes reduce net receipts.

A signed early fraud warning or four or more confirmed Stripe checkout receipts on one invoice within ten minutes creates a review flag. This heuristic can flag legitimate split payments. Document the investigation before clearing a flag. Flags alone never reverse funds. Open disputes, losses and flags revoke the customer's agency mandates. Clearing a case requires fresh consent to resume automatic payments.

## Financial treatment

Original receipts, invoice balances and gross collection reports stay unchanged. Payment review subtracts successful refunds and lost disputes from gross receipts. Agency revenue and commissions use this adjusted amount. Open cases hold new commission approvals and block sending or recording approved payouts. Cancel surplus reservations and resolve negative balances manually with the reseller. Already-paid transfers are never clawed back automatically. Review overlapping losses and refunds with the processor. Use [Bank reconciliation](bank-reconciliation.md) to match statement deposits, included fees and eligible reversals. Tax and accounting adjustments remain separate.

API references include [Stripe refund creation](https://docs.stripe.com/api/refunds/create), [refund lookup](https://docs.stripe.com/api/refunds/list), [dispute lookup](https://docs.stripe.com/api/disputes/list) and [early fraud warnings](https://docs.stripe.com/api/radar/early_fraud_warnings/object).
