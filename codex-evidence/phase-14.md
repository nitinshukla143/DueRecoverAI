# Phase 14 · 2026-12-19 · Workflow automation

**Session** Codex running GPT-6. Reasoning effort was unavailable. Starting revision `a2e8e39`. Local implementation `5cbaabc`. This follow-up records challenge evidence from the same session.

**Request** Implement intelligent workflows, configurable triggers, automatic agent assignments, escalation alerts and simulation.

**Design decisions** Reused receipt-based balances, promise shortfalls and team permissions. Local rules evaluate dates, disputes and workload. The same planner powers simulation and execution. Rules save paused. Live actions create transactional audit records and preserve manual assignments. In-app alerts reuse the existing review deadline. No external AI call or customer contact was needed.

**Review** A 101-invoice test verifies the next scheduled batch and the preview prioritizes actionable rows. The fictional seed leaves DR-105 available so judges can exercise assignment and escalation together.

| Check | Outcome |
| --- | --- |
| Seven workflow feature tests | 80 assertions passed, including preview isolation, holds, scheduler replay, manual release, workload, missing agents, receipts, authorization, validation and batching |
| Full SQLite and disposable MySQL suites | Each passed 94 tests and 962 assertions |
| Pint, Git whitespace, npm build, isolated production caches and preflight | Passed |
| Chrome at 1440 and 390 pixels | [Desktop](workflow-1440.png) and [mobile](workflow-390.png) simulations on fictional data. Saved paused, activated, ran manually and verified both alert locations |
| Existing local instances | Applied only the workflow migration to MySQL and demo SQLite. Both redirected signed-out visitors to login. Laravel listed the 15-minute task |

**Limits** No persistent scheduler was started, no rules were activated on existing databases and no public release or submission was made. Load testing at production scale remains outstanding. Alerts appear in the application only. See [operation and limitations](../docs/workflows.md).
