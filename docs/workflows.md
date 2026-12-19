# Collection workflows

Owners can simulate and activate internal collection rules under **Workflows**. Managers and owners see escalation alerts on the team board. Agents keep their existing assignment scope. This engine uses local rules and workload counts. It requires no AI key and sends no messages.

## Try it on fictional data

Start a fresh disposable demo with `bash scripts/demo.sh`. Open Workflows, enter “Review overdue balances”, choose **Overdue balance**, 7 days, USD, no minimum and **Assign and escalate**. Select **Simulate**.

- DR-105 has USD 750 outstanding and goes to the available agent for review.
- DR-106 has an active promise. DR-107 requires a dispute rule.
- No rule, case, receipt or audit event is written during simulation.

Select **Save paused** to persist a new rule. Check its preview, then **Activate** and **Run now**. Open the team board. The demo already has one escalation, so the new alert count should be two. Start review to clear an alert. Pause the workflow to stop future runs. This does not undo existing actions.

## Rule semantics

| Trigger | Condition |
| --- | --- |
| Overdue balance | Invoice due date is at least the selected number of calendar days in the past |
| Overdue partial payment | Same age condition, with both a receipt and remaining debt |
| Missed payment promise | Confirmed, unresolved promise past the selected age, with a shortfall after later receipts |
| Unresolved dispute | Pending or confirmed dispute, regardless of age |

Dates use the business timezone. Enter 1 through 3,650 days for dated triggers. The optional minimum is inclusive in the selected invoice currency. Leave blank for any positive balance. No exchange conversion occurs. All rules exclude settled invoices and skip resolved team cases. Disputes require a dispute rule. Other rules respect the remaining promised amount through the promise date.

The engine considers oldest due dates first and breaks ties by invoice ID. Only joined agents qualify for automatic assignment. It counts each agent's outstanding invoices across currencies and updates counts as it plans assignments. Equal loads favor the lowest user ID. It preserves existing assignments. A combined rule can still escalate when no agent has joined. The assignment remains eligible for a later run.

An escalation sets a 24-hour deadline to start review. Leads see waiting and late counts on the team board, and owners also see them on Overview. Alerts update on page load. Existing escalations and reviews keep their deadlines and stages. Customer reminders, disputes, payments and promises remain separate.

## Operating the scheduler

Run `php artisan migrate --no-interaction` after reviewing the migration. Check registration using `php artisan schedule:list --no-interaction`. Production needs the existing Laravel scheduler invoked every minute. For local scheduled operation, `php artisan schedule:work --no-interaction` also runs other scheduled tasks including reminder dispatch. Keep live delivery flags off for testing. Use **Run now** for a single active rule or `php artisan workflows:run --no-interaction` for all active rules across all workspaces.

- Every 15 minutes the command processes active rules in ID order. It applies up to 100 changed cases per rule and revisits remaining work on subsequent runs. It scans workspace balances and locks invoices in the rule currency during execution. Benchmark lock duration before using large portfolios.
- Simulation evaluates one rule against current data. It shows up to 100 matches, prioritizing proposed changes. It reserves no agents or balances. The live result can differ after another rule, a receipt, reassignment or a change of day.
- Each workflow can assign and escalate a given invoice once per action. Manual unassignment does not rearm the same rule. A separate rule has its own history. To change settings, pause the old workflow, preview it, adjust the form and save a new rule.
- The team audit log identifies automation by rule ID, name and the authorizing owner. The workflow page shows recent actions and last successful run time. Failed rules roll back independently. Check application logs and the command exit status. Back up before rollback, which removes rule definitions and duplicate protection while leaving case changes in place.

## Payment plans

Active plans skip regular overdue, partial and missed-promise rules. Dispute rules can still run. Review overdue installments in Payment plans. See [negotiation controls](negotiations.md).
