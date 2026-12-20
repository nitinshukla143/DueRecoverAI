# Phase 25 · 20 December 2026 IST

The owner requested live bank connectivity, Open Banking, automatic sync, balance checks and real-time reconciliation. Starting commit `dfaa7a1`. Implementation, tests and operating guide `745c1fb`.

Codex used GPT-6 in the existing project session to retain the statement matching and ledger conventions. No effort setting was visible. Codex checked TrueLayer Data API documentation, implemented read-only authorization, encrypted token storage, queued synchronization and recovery polling, and added responsive Blade screens and a fictional demo.

TrueLayer was selected for supported bank connections and asynchronous result notifications. A callback only triggers authenticated retrieval of a known task. Stable transaction IDs prevent duplicate entries. The opening balance is supplied by the owner. A difference never adds a balancing receipt. Expired refresh grants and local disconnects erase the local credentials.

## Verification

- 18 focused feed and statement tests passed with 190 assertions. Checks included consent state binding and expiry, grant revocation, token rotation, callback replay, missing callbacks, isolated workspaces, conflicting entries and reserved account aliases.
- Full PHPUnit runs passed on SQLite and disposable MySQL with 195 tests and 2,116 assertions each. Pint, whitespace, Vite and isolated cached production configuration checks passed.
- Local MySQL and demo migrations succeeded. Both connection pages required authentication. The scheduler listed the five-minute bank queue check and hourly reconciliation.
- Isolated Chrome simulated USD 1,000 opening plus a USD 650 deposit. A refresh preserved one automatic match. [Desktop](feeds-1440.png) and [mobile](feeds-390.png) passed overflow checks.

No production bank or hosted sandbox was contacted. Laravel HTTP fakes covered provider interactions. The demo is simulated. The [operating guide](../docs/bank-feeds.md) lists provider registration, public HTTPS, worker, scheduler and consent requirements. Webhook processing follows requested fetch completion. Continuous transaction streaming and production operation were not verified.
