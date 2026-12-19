# Payment negotiation and installments

Run `php artisan migrate --no-interaction` after reviewing the migration. No new dependencies or scheduled tasks are required. Owners manage terms under **Payment plans**. Customers use the existing invoice portal.

## Rehearse an agreement

1. Use a fresh disposable demo. Open **Payment plans → Settlement rules** and set the maximum credit to 10%. This exercise uses fictional data.
2. Open DR-105, create a private 14-day portal link and open it in a separate signed-out browser. Request three weekly installments. No money moves.
3. As owner, open **Payment plans → Requested**, select DR-105 and choose **Suggest locally**. Review the replacement schedule. Enter 10% and save a private draft. The $750 outstanding balance yields a $75 credit and three $225 payments. Approve the offer.
4. Refresh the guest portal, verify the terms and accept. The original total stays $1,150, received stays $400 and the new amount due is $675. Simulate $225. The first installment is covered and $450 remains.
5. The owner can inspect the schedule, earlier proposals, approval and acceptance times. Use **Missed** for past-due shortfalls. A later receipt can clear a missed payment.

## Authority and policy

- The business owner controls the maximum number of payments (1–12), final due window (7–365 days) and discount cap (0–50 whole percent). Defaults are six, 180 days and 0%. Limits are checked on draft, approval and acceptance. Changes leave accepted agreements intact.
- Customers may request full-balance terms, decline an offer or replace an offer with a full-balance counterproposal. A new request requires fresh approval. Owners can replace or withdraw unaccepted terms. Only one proposal or active plan is current per invoice.
- Approval publishes the terms in the invoice portal. It sends no message. Keep the portal URL private. Anyone with a valid link can act on the invoice. The signed-in owner's preview cannot accept. The link provides bearer access without separate customer identity verification or electronic signature. Rotate compromised links. Renew expired links for long plans. Link expiry does not end a plan.
- Acceptance is allowed through the first due date in the workspace timezone. Existing receipts invalidate pending terms. Approval and acceptance check the balance and reject open disputes, confirmed promises and unresolved checkouts. Discounts are disabled on source-linked accounting invoices. Apply credits there through the accounting provider.
- Acceptance immediately and permanently reduces the amount due by the approved credit. The original invoice total and cash receipts remain distinct. Credits are rounded down in minor units. A discount below one minor unit is rejected. There is no automatic clawback on missed payments, further renegotiation after acceptance or one-click reversal. Do not offer a credit unless the business intends to honor it.

## AI and calculation boundaries

With OPENAI_API_KEY configured, **Suggest with AI** uses the existing Responses integration and reserves one plan request. The model selects an allowed frequency and count from local options based on overdue and partial-payment flags and existing proposed timing. No customer name, invoice number, free-form correspondence or balance is sent by this action. An invalid choice is rejected. The stored suggestion is a private draft with zero discount. The owner can revise it. Without a key the local suggestion chooses up to three weekly payments. Both suggestion paths start in seven days.

Schedules use weekly, fortnightly or monthly intervals from the first due date. A month without that day uses its last day. Integer division distributes remainder units to the earliest installments. Confirmed receipts since acceptance cover the earliest outstanding amounts first. No cards are charged automatically. The customer can pay early or partially through enabled gateways.

## Monitoring

Dates are evaluated on each view in the business timezone. The due day is included. After it, an unpaid remainder appears on the dashboard and in the Missed filter. These show current arrears without a historical late-payment register. The forecast uses remaining installments in the promised series. Invoice aging still follows the original due date.

Acceptance cancels scheduled invoice reminders and blocks standard follow-ups while active. Already in-flight messages cannot be recalled. Regular overdue workflows skip active plans. Dispute review remains available. There is no automatic penalty, escalation or notification for missing a payment. Owners review the case manually.

Back up plan history and credits before deployment. The migration refuses rollback while any proposal records exist. An old application version that ignores credits can overstate balances. Rehearse restoration on isolated data.
