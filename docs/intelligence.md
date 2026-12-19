# Collection priorities

Open **Collection priorities** from Overview or the workspace menu. The owner sees open invoices from one workspace and one currency. Select a currency and apply it. The seven-day figures always cover all open invoices in that currency. Selecting a group narrows the list below. Each page shows up to ten invoices.

## Decide what to do today

| Group | Recommendation |
| --- | --- |
| Follow up | Start with uncovered missed promises, then overdue invoices, then invoices due today. Within each priority, older due dates come first, then larger balances, then invoice ID. The action opens the recovery assistant for human review. |
| Review first | Investigate disputes, uncertain collections or delivery, pending drafts and replies, or a promise already covered by receipts. Follow the link to the invoice, recovery record or communications. |
| Wait | Respect a promise through its promised day. Allow an open checkout, planned message or in-flight delivery to finish. Wait 48 hours after provider acceptance before considering more outreach. Check future invoices on their due date. |

A review or wait condition takes precedence over an outreach recommendation. When several apply, the page shows the first applicable reason. Refresh after resolving it. A provider accepting a message does not prove the customer read it. The 48-hour interval is a recommendation on this page. It does not cancel existing schedules or change the delivery worker. The queue never sends, schedules, records payments or approves terms.

## Interpret the forecast

Today through six days ahead uses the workspace calendar. There is no currency conversion. The two amounts are separate.

- **Confirmed promises** include the unpaid part of an open, confirmed commitment dated within the window. Receipts since confirmation reduce the promised amount first. A missed promise stays outside the window until revised or resolved.
- **Estimated from payment history** uses the customer’s median delay for fully paid invoices in the same currency. Measure from due date to final receipt, floor early payments at zero and round the median to a whole day. At least three eligible settlements are required. Add that delay to the due date. Only the balance outside the promise can enter this estimate. Dates already in the past do not move forward automatically.

Unresolved disputes, payments under review, uncertain payment attempts and active hosted checkouts hold the affected balance out of both amounts. Historical invoices with unresolved disputes or uncertain payments are excluded from the delay calculation. Delivery reminders alone do not change expected payment amounts. The longer [Analytics forecast](analytics.md) uses the contractual due date as a fallback when history is sparse and has different payment holds. The two views can therefore differ.

The estimator uses past behavior. It has no calibrated probability, seasonal adjustment or guaranteed accuracy. Compare estimates with later receipts before using them in planning. All calculations run on demand. Page size limits rendering, while the selected currency's invoice history is still processed in memory.

## Optional AI strategy

Local ranking and dates work without an API key. With the existing [OpenAI integration](recovery.md) configured, an eligible follow-up offers **Ask AI**. One attempt counts against the business's monthly AI allowance, including provider failures. No AI call runs during page load.

OpenAI receives days overdue, whether the invoice is partially paid, missed-promise status, settlement count, median delay, whether the usual payment date passed and the permitted tactic descriptions. The request excludes customer identity, contact details, invoice numbers, amounts and message contents. The application requests two distinct choices and displays only approved text. Available options depend on the invoice. For example, acknowledging a partial payment requires a receipt. An instalment discussion is available after 30 overdue days or a missed promise. No suggestion grants payment terms.

The server recomputes eligibility before reserving quota. It compares the current invoice and decision with the submitted snapshot. After the response, a changed snapshot hides the suggestion. Results appear on the next page load only. The local advice remains available on provider error or an invalid response. Review the invoice before acting.

## Rehearse with fictional records

Start a fresh disposable demo. An already running demo keeps its original data until restarted. In USD, DR-105 has USD 750 left and needs follow-up. DR-107 has an open dispute. DR-106 contributes a USD 1,275 promise. DR-108 has a two-day median delay across three settled invoices and contributes a USD 1,525 estimate on the last day of the seven-day window. DR-109 has too little history for an estimate. The demo disables external AI.

The copilot summarizes these priorities and adds a review hold for otherwise eligible invoices with live voice activity awaiting completion or review. See [Financial copilot](copilot.md).
