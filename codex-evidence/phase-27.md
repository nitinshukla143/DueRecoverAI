# Phase 27 · 21 December 2026 IST

The owner requested AI cash forecasting, expense management, budgets, financial health scoring and predictive alerts. Starting commit `7778c0f`. Implementation, tests and documentation `c26af35`.

Codex used GPT-6 in the existing project session to retain the previous bank categorization and receipt conventions. No effort setting was visible. Codex reviewed historical and invoice-based reports, implemented local regression over bank movements, added planning tables and owner controls and connected in-app alerts to the overview.

The implementation keeps promises out of bank observations, uses explicit debit links to close commitments and withholds scores for sparse history or stale cash. It compares estimates with commitments per category and week to limit double counting. The [operating guide](../docs/cash-plan.md) explains the trade-offs.

## Verification

- Eight feature tests passed with 73 assertions. Checks included flat and rising histories, reserve and budget warnings, sparse activity, stale snapshots, debit reuse, workspace and currency isolation, editing, cancellation and month boundaries.
- Full PHPUnit runs passed on SQLite and disposable MySQL with 211 tests and 2,233 assertions each. Pint, whitespace checks, Vite and isolated production configuration checks passed.
- Local MySQL and demo migrations succeeded. Both signed-out planning requests redirected to login.
- Isolated Chrome used [fictional transactions](../docs/cash-plan-demo.csv). The rent plan produced USD 5,050 estimated week-one cash against a USD 6,500 reserve. A separate projected Payroll overrun appeared. [Desktop](plan-1440.png) and [mobile](plan-390.png) passed horizontal page overflow checks. The expense editor opened successfully.

No live funds or external AI calls were involved. Forecast accuracy on real businesses remains unmeasured. Alerts are displayed in the app. No external notifications or publication occurred.
