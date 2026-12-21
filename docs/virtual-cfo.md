# Phase 29 · Virtual CFO

Run `php artisan migrate --no-interaction`. Owners open **Virtual CFO** at `/cfo` and select a reporting currency. The page uses the workspace time zone and one currency at a time. Keep the application encryption key backed up securely. Rollback refuses to drop populated goal or reporting tables.

## Prepare the figures

1. [Import bank activity](bank-reconciliation.md) or refresh a connected account. Check for overlapping statements and [review categories](global-banking.md), particularly Sales and Transfer.
2. [Confirm current cash and commitments](cash-plan.md). Select the same currency in both views.
3. Review profitability for the 30 calendar days through today against the preceding 30. Cash profit equals positive Sales entries less all posted debits except Transfer. Other positive credits appear separately. Internal transfers are excluded. Margin is cash profit divided by Sales, withheld when sales are zero. The expense breakdown includes unmatched entries. Debt payments, capital purchases, refunds and category errors can materially affect this proxy. It does not implement accrual accounting, tax reporting or a statutory profit and loss statement.
4. Review runway alongside the weekly closes. The local regression model from Phase 27 uses posted bank activity and protected commitments. Weekly burn averages the next five weeks of outflows minus inflows. Negative burn represents projected net inflow. Runway identifies the first weekly close at or below zero. “Beyond 5 weeks” only means no depletion was projected within this horizon. A reserve breach can occur earlier. The dashboard requests more history or an updated balance when needed. Intraweek shortfalls may be missed.

## Goals and guidance

Set a positive sales target, cash profit target or spending ceiling with inclusive start and deadline dates. The tracker recalculates from posted entries through today or the deadline, whichever is earlier. A ceiling measures the share used. Pace extrapolates the average per elapsed calendar day across the entire goal window. It is a simple planning indicator that may be misleading early in a period. A period without operating activity shows No activity. Archiving removes the goal from the dashboard and future snapshots. Saved reports retain their original figures.

Local priorities combine forecast risks, category totals and goal progress. The optional commentary button requires the existing OpenAI configuration, available plan quota, private AI mode off and explicit consent per request. It sends only currency, period length, current sales, expenses and profit, prior profit, projected weekly burn, runway status and the count of at-risk goals. Review drafts before use. Scheduled reports use local calculations only. The isolated demo disables external commentary.

## Executive reports

Use **Save snapshot** for one manual snapshot per currency per local day. After that, use **Download PDF** to render that frozen data. Weekly scheduling uses Mondays. Monthly scheduling uses the first of the month. Both capture the rolling 30-day comparison, five-week outlook, priorities and active goals. Select Off to stop.

Run Laravel's scheduler every minute. The `cfo:reports` command checks every 15 minutes and can catch up later on the same scheduled day. It skips missed days. The unique workspace, currency, day and frequency key prevents duplicate reports. Snapshots are encrypted in the database. PDFs are generated on demand and should be handled as private files. No email or WhatsApp messages are sent. The [Phase 28 digests](financial-scenarios.md) remain separate.

## Verification

Run `vendor/bin/phpunit tests/Feature/VirtualCfoTest.php tests/Feature/CopilotTest.php`. The full suite uses a 256 MB PHPUnit memory limit for spreadsheet and PDF tests. This setting only applies to tests.
