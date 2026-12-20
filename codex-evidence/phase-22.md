# Phase 22 · 20 December 2026 IST

The owner requested recurring payments, mandates, retries, payout reconciliation and real-time webhooks. Work began at `c422054`. Implementation, tests and documentation are in `2102a2e`.

Codex used GPT-6 in the existing session. No effort setting was visible. The same session retained the prior billing and receipt conventions. Codex reviewed the agency ledger, added consent and charge records, wired provider callbacks and scheduler jobs, built Blade controls and updated the [operating guide](../docs/recurring-payments.md).

The implementation uses Stripe-hosted setup to keep card details outside the app. Redirects cannot establish consent. Uncertain debits stay on hold to prevent double collection. Confirmed insufficient funds allow two retries. The owner retains control over activation and deployment.

## Verification

- 11 focused feature tests passed with 191 assertions. Coverage includes signed callbacks, replay, revocation, retry timing, isolation and payout reconciliation.
- Full PHPUnit runs passed on SQLite and disposable MySQL, each with 169 tests and 1,848 assertions. Pint, whitespace checks, Vite build and isolated production configuration checks passed.
- Local MySQL and demo migrations succeeded. Both owner URLs redirected signed-out visitors to login. Scheduler registration was checked without running collection against existing accounts.
- Isolated Chrome sessions used fictional data for [mobile customer consent](mandate-390.png) and [desktop owner management](recurring-1440.png). Authorization and revocation passed.

Provider responses were simulated. No live funds moved, public endpoints were not deployed and continuous scheduler operation was not verified. Sandbox delivery, production credentials and regional approval remain operator tasks.
