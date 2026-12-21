# Phase 27 · Cash planning

Run `php artisan migrate --no-interaction` and open **Cash plan** from the overview or Cash flow. The owner can work in one currency at a time at `/cash-plan`. No new credentials, workers or external AI calls are required. Rollback protects populated planning tables.

## Build a plan

1. [Import posted bank activity](bank-reconciliation.md) or refresh an existing connection. Check category suggestions and identify internal transfers. Avoid overlapping accounts or statement periods. The planner includes posted unmatched entries and excludes Transfer rows from training and category spend.
2. Enter current cash across the workspace's accounts in the selected currency and a nonnegative minimum reserve. Cash can be negative. Entries dated after the confirmation day adjust this snapshot, including transfers. Reconfirm after same-day or backdated imports. The planning figure is independent of provider balance verification.
3. Add each upcoming bill once under **Planned expenses**. Use **Manage** to change its amount, due date or category, cancel it, or link a posted debit. Confirming a link assigns the expense category to that debit and removes the commitment from future projections. Links require an unused debit of identical amount and currency. Verify the account and transaction before linking. A link is final in this version. No payment is sent.
4. Set category limits for the current calendar month. Saving the same category updates its limit. Remove a limit with confirmation. Limits expire at month end without rollover. Budget spend comes from posted debits. Refund credits do not reduce this total. The remaining month estimate prorates weekly model spending by days in the month and uses the higher of that estimate or outstanding commitments for those dates.
5. Review alerts on the plan. The overview shows the first alert for the workspace currency. All alerts refresh when the page loads. Optional [daily owner alerts and scenario simulations](financial-scenarios.md) are available separately.

## Forecast and score

The local model fits a separate regularized linear regression to weekly inflows and each spending category. It uses up to eight consecutive seven-day periods ending today. Leading empty periods are discarded. Gaps after the first observation count as zero. At least four weeks with non-transfer activity are required. The slope uses a ridge penalty of 12 and each projection is bounded between zero and twice its historical mean. Below the threshold, only entered commitments are projected. Payment promises and expected invoice receipts are never added to bank history.

Each of the next five weeks starts after the previous one, beginning tomorrow. Due and overdue plans enter week one. For each category and week the larger of planned spending and model spending is used. A one-off expense in a category with recurring costs may therefore understate combined spending. Until a posted debit is linked, the plan remains open. Week-end projections can miss temporary shortfalls within a week.

A score requires sufficient history and cash confirmed within seven days. The lowest of current cash and five projected closing balances earns 45 points at or above reserve, 20 if nonnegative but below reserve, otherwise zero. Expected inflows divided by expected spending earn up to 35 points, with full points for zero spending. The proportion of budgets within limit earns up to 20 points. Without limits the score scales the other 80 points to 100.

These are planning estimates. Forecast accuracy has not been benchmarked on real business data. Sparse or missing statements, misclassified transfers, seasonal activity and changing costs can distort results. Use the score only for internal cash planning.

## Reproduce the fictional example

Use a fresh demo with [eight weeks of sample activity](cash-plan-demo.csv). The example ends on 20 December 2026 UTC. Shift all dates together to end on the current workspace date for a later demo. Select USD, set cash to 7500 and reserve to 6500. Add a Facilities bill of 3500 due in five days and set a Payroll limit of 5000. The original example projects USD 5,050 closing cash in week one. Monthly warnings depend on the calendar date.

[Virtual CFO](virtual-cfo.md) uses the weekly baseline to assess runway alongside goals, cash profitability and executive reports.
