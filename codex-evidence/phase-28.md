# Phase 28 · 21 December 2026 IST

The owner requested AI financial planning, what-if simulations, expense optimization, smart recommendations and automated email and WhatsApp alerts. Starting commit `681abf6`. Implementation, tests and documentation `c2b7713`.

Codex used GPT-6 in the existing project session to preserve prior cash planning and communication conventions. No effort setting was visible. Codex extended the local forecast, separated hypothetical and baseline cash, built editable saved assumptions and a comparison screen, and added scheduled owner digests.

The simulator protects planned expenses and tests the minimum whole percentage reduction needed to maintain weekly reserves. Recommendations use transparent calculations. Notifications use baseline conditions alone, recheck consent before delivery and omit sensitive financial amounts. Independent production switches default to simulation.

## Verification

- 18 focused planning tests passed with 146 assertions. Coverage includes delayed receipts, protected expenses, achievable and infeasible savings, tenant isolation, owner opt-out, cleared alerts, destination changes, local scheduling, deduplication and ambiguous provider outcomes.
- Full PHPUnit runs passed on SQLite and disposable MySQL with 221 tests and 2,306 assertions each. Pint, whitespace, Vite and isolated cached production checks passed.
- Local MySQL and demo migrations succeeded. Both signed-out requests redirected to login. Laravel listed the five-minute alert task.
- Isolated Chrome used fictional activity. A 10% inflow decline, a 25% software reduction and a USD 500 one-time cost were saved and reopened with both simulated channels selected. [Desktop](scenario-1440.png) and [mobile](scenario-390.png) passed page width checks.

Mail and WhatsApp provider tests used fakes. No external messages were sent. Continuous scheduling, live delivery and forecast accuracy on real businesses remain unverified. The [operating guide](../docs/financial-scenarios.md) covers assumptions, recipient mapping and opt-in.
