# Financial Command Center

Run `php artisan migrate --no-interaction` and sign in as the workspace owner. Open **Command Center** at `/command-center`. Choose a reporting currency. Changing currencies switches the ledger, recommendations, chat history and task list. No FX conversion or cross-workspace totals are applied.

## Read the numbers

- Cash profit uses the [Virtual CFO](virtual-cfo.md) definition. Posted Sales credits less non-transfer spending are a cash estimate. Check bank coverage and categories before acting.
- Runway uses the existing five-week forecast and its history and freshness checks. Outstanding includes overdue amounts. Pending promises remain separate from confirmed receipts.
- The anomaly panel compares the 30 local calendar days ending today against the immediately preceding 30. A drop in sales receipts or rise in spending of at least 25% flags a review. Each comparison needs a positive prior total. A missing feed may look like a sales decline. The threshold is a review heuristic and cannot establish fraud or cause.
- A projected shortfall or exhausted cash buffer takes priority, followed by threshold flags, overdue concentration of at least half of outstanding balances, then CFO guidance. The panel shows the first three suggestions on each visit. The separate [daily assistant](finance-assistant.md) can send opt-in summaries.

## Ask and act

Ask “How profitable are we?”, “What looks unusual?” or “How much is overdue?” Follow a supported topic with “Why?” or “What next?”. Local matching supports the example topics and common variants. Arbitrary date filters are unsupported. The last five questions and answers per workspace and currency remain in the session until cleared or expired. Earlier answers do not update with the ledger.

Optional **Ask with AI** uses the existing OpenAI configuration, explicit per-question consent and plan quota. It sends question text and the list of example intents including the prior topic for contextual questions. Keep personal data out of questions. AI selects a supported topic and the application computes the answer locally. Private AI mode and demo mode disable external interpretation.

Choose **Track today** or enter a title and a date from today onward. Open actions appear first by due date. Complete or reopen them as needed. The workspace date controls overdue status. Actions persist independently of changing signals. They never modify invoices, move funds or contact customers. Preserve populated executive_actions before rollback.
