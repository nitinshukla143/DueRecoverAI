# Phase 28 · Scenarios and owner alerts

Run `php artisan migrate --no-interaction`. Open **Cash plan → Scenarios & alerts** at `/cash-plan/scenarios`. Choose the currency on the cash plan first. There are no new dependencies. Back up before migration. Rollback prevents removal of populated scenario or alert tables.

## Simulate a change

The baseline uses the [five-week local regression forecast](cash-plan.md). Confirm cash, the reserve and upcoming expenses. The model needs four active weeks in the last eight. Without sufficient data the projection uses commitments only. Missing cash prevents balance and reserve comparisons.

- **Inflow change** applies −100% through +100% to estimated inflows. **Delay** shifts these by zero to four weeks. Deferred receipts outside the five-week window appear in the recommendations. No additional receipts are assumed in the initial gap.
- **Flexible costs** are positive differences between predicted and planned category spending each week. Reduce one of Software, Facilities, Travel, Fees or Other by 0–100%. Review actual contracts before treating a forecast amount as flexible. Planned bills remain protected.
- **One-time cash change** applies a signed amount to the chosen week. Enter a negative number for a cost. Simulate to compare closing balances. A named save stores assumptions, and saving the same name in that workspace and currency replaces them. Opening a saved scenario recomputes it from the latest baseline. A simulation never posts a receipt, changes a bill or triggers a notification.
- **Recommended checks** rank remaining flexible categories by potential savings and flag baseline budget pressure. For a forecast reserve breach, the planner tries whole percentage reductions from 1 to 100 across remaining flexible spending. It checks every weekly close and reports the smallest sufficient rate or the peak gap left after removing all eligible costs. An existing shortfall today cannot be repaired by future cuts alone.

The local model supplies the forecasts. Explicit arithmetic and rules provide the estimates and suggestions. There is no external AI call. Results are illustrative. Week-end figures can miss intraday shortfalls and the forecast has no real-world accuracy benchmark.

## Activate daily digests

Alert delivery is off by default. Owners select channels and an hour per currency. Clear both checkboxes and save to opt out. The selected hour follows the workspace time zone. Messages contain the currency and count of active baseline alerts. Sign in to review the details. There are no transaction descriptions or balances in the message.

1. Start with simulation. Run the Laravel scheduler every minute and supervise a queue worker using `php artisan queue:work --no-interaction`. The scheduled `plans:notify` command checks every five minutes during the selected hour. Simulation records a status and makes no provider call. A missed hour is skipped.
2. For production email, configure SMTP with `MAIL_MAILER=smtp` and the existing mail credentials. Set `PLAN_EMAIL_LIVE=true`. The recipient is the account owner's email.
3. For production WhatsApp, use the existing `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_ID` and `WHATSAPP_VERSION`. Set `PLAN_WHATSAPP_WORKSPACE_ID`, `PLAN_WHATSAPP_OWNER_ID`, `PLAN_WHATSAPP_NUMBER` (verified E.164 number including +), and `PLAN_WHATSAPP_TEMPLATE`. Use an approved en_US template with two text body parameters in order, currency code then alert count. Set `PLAN_WHATSAPP_LIVE=true` only for a consenting owner. This deployment mapping supports one WhatsApp destination. Invoice reminder switches are independent.
4. Refresh configuration and restart workers. Verify the mode on screen and save preferences again after a change of owner, destination or live mode. The demo always simulates. No live delivery was exercised in this implementation.

Each subscription allows one attempt per channel and local date. A preference change, resolved alert, changed destination or expired hour cancels pending delivery. A cancelled or simulated attempt still consumes that day's slot. Accepted means the transport acknowledged submission. Check provider logs for failed, unconfirmed or unknown results. Ambiguous attempts are never automatically repeated. Check the latest eight statuses on the scenario page. Avoid changing settings while a request is in flight.

## Demo

Follow the [cash planning walkthrough](cash-plan.md), optionally adding a weekly software debit. Try a 10% inflow decline, a 25% Software reduction and a one-time cost of 500 in week one. Save and reopen the scenario. Compare reserve gaps and review the unaffected baseline. Use simulated channels only for the challenge.
