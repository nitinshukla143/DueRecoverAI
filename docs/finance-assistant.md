# Autonomous finance assistant

## Enable daily monitoring

Run `php artisan migrate --no-interaction`. Open the [Command Center](command-center.md) as owner, select a currency, check Daily review, choose a workspace-local hour and save. Leave both channels unchecked for private reviews. Uncheck Daily review and save to stop future checks. Preferences are separate from scenario alerts.

Run the Laravel scheduler every minute and supervise `php artisan queue:work --no-interaction`. Web, scheduler and workers must share the database, APP_KEY, environment and configuration. Restart workers after changes. The scheduler checks every 15 minutes and catches up after the chosen hour on the same local date. Missed dates are skipped. Running `php artisan finance:monitor --no-interaction` checks **all** enabled workspaces and may queue live messages. Use an isolated demo for experiments.

## Interpret a review

The seven most recent encrypted snapshots appear in the workspace. The database retains older records. A review compares the seven complete days ending yesterday against the median of four preceding seven-day blocks. For each metric all four baseline totals must be positive. Sales credits down at least 30% or non-transfer spending up at least 30% trigger flags. Zero comparable metrics means insufficient history. Check bank coverage before acting. The Command Center’s separate 30-day comparison can show different results.

Local rules prioritize the CFO forecast’s cash shortfall, then weekly anomalies, overdue tasks and other CFO guidance. Approve the proposal on its local date to create one internal executive action due that day, or dismiss it. Unanswered proposals expire at midnight. Turning monitoring off does not remove existing reviews. Approvals never send customer messages or move funds.

Ask “How profitable are we?”, then “Why?” and “What next?”. Follow-ups use the preceding supported topic and fresh figures. Clearing chat removes context. Optional AI classifies phrasing with the current question and example intents including the prior topic when available. Recognized follow-ups run locally. Daily monitoring uses the existing local forecasting model and rules without calling OpenAI.

## Owner summaries

Email and WhatsApp are independent opt-ins. Each sends the currency, anomaly count and overdue action count even on quiet days. No account balances, transaction details or proposal text are sent.

- Start in simulation. For live production delivery follow the [existing owner channel setup](financial-scenarios.md) for SMTP, owner mapping, provider credentials and live flags. The same PLAN_EMAIL_LIVE and PLAN_WHATSAPP_LIVE switches govern both features. Changing mode or destination requires a fresh opt-in.
- Set FINANCE_SUMMARY_TEMPLATE to a separate approved en_US WhatsApp template with three body text parameters in order, currency, anomaly count and overdue action count. The existing PLAN_WHATSAPP_TEMPLATE remains for cash alerts only.
- Each channel gets one attempt per review. Disabling or changing preferences cancels outstanding jobs on recheck. A new subscription does not resend today’s review. Accepted means transport acknowledgment only. Check provider logs for failed, unconfirmed or unknown attempts. Ambiguous attempts are not retried. Workers cancel prior-day sends. A stopped worker can leave jobs queued until cleanup.
