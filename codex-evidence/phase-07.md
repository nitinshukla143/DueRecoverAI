# 2026-12-18 · Phase 7

**Request.** Add SaaS plans, Stripe and Razorpay integration, usage limits, billing history and an administrator dashboard. Implementation de898c8 follows 2dd73ab.

**Codex use.** GPT-6 was the active session model. No manual model switch or visible effort setting was recorded. Codex inspected the existing ledger, spreadsheet imports and AI calls, checked the provider documentation linked in the [billing guide](../docs/billing.md), implemented subscription gates, exercised signed fixtures and inspected the responsive pages. Billing decisions use deterministic application code.

**Decisions.** Use one effective subscription per workspace, independent USD and INR prices, hosted checkout and separate signing secrets. Check provider prices before opening checkout. Keep provider references and normalized events instead of raw webhook payloads. Use explicit server-side user IDs for read-only platform access. Preserve all existing records on downgrade.

| Check | Observed result |
| --- | --- |
| Full PHPUnit run | 49 tests and 469 assertions passed |
| [Billing tests](../tests/Feature/BillingTest.php) | 10 tests and 118 assertions. Includes tampered and stale signatures, mode and catalog mismatch, duplicate charges, renewal ordering, expiry, cancellation, workspace isolation, quota resets and atomic imports |
| MySQL | Eight migrations applied. A rolled-back fictional account returned Starter, one AI attempt and one billing event. The admin query located the synthetic workspace. |
| Chrome | 390 and 1440 px. Created fictional users in isolated SQLite, checked billing counters, disabled unconfigured payment buttons and opened the admin directory. No page errors or horizontal overflow observed. |
| Build and formatting | Vite production build, Pint and Git whitespace checks passed |

Review identified two failure modes. Duplicate or delayed notifications can otherwise double-count a charge or revive cancelled access. Signed replay tests verify both protections. A wrong catalog ID could display a different price at checkout. The mismatch test verifies that the application stops after the price lookup.

[Billing desktop](billing-1440.png) · [Billing mobile](billing-390.png) · [Administrator dashboard](admin-1440.png)

No live credentials were available. HTTP requests used Laravel fakes and webhook payloads used local test signatures. No charge, real provider subscription, remote cancellation or administrator grant in the user's database occurred. Provider sandboxes, webhook delivery over public HTTPS, concurrent load and production operations remain unverified.
