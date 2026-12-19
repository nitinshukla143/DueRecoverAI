# 2026-12-19 · Phase 10

The user requested a customer portal, Stripe and Razorpay invoice checkout, partial payments, automatic reconciliation and continued challenge documentation. Implementation `4031fc3` follows `dbe274d`. The owner previously chose local review and deferred publishing. No push, public hosting, live transaction or challenge submission took place.

## Codex work and decisions

GPT-6 was the active session model. No manual switch or visible reasoning-effort setting was recorded. Keeping the same session preserved the existing receipt, subscription and reminder rules. Codex inspected Ledger, BillingGateway, recovery and webhook handling. It reviewed the provider documentation linked in the [merchant guide](../docs/invoice-payments.md), built the Laravel controllers, migration, Bootstrap Blade screens and PHPUnit fixtures, then exercised a disposable browser session.

A shared merchant account for all businesses would risk routing collections to the wrong owner. One explicit workspace binding currently controls online checkout. The portal works for other workspaces with online payments disabled. The customer chooses a partial amount before entering the hosted checkout. A redirect only supplies instructions. Signed paid events drive real gateway receipts. The simulation is limited to the disposable demo database.

## Verification

| Check | Observed result |
| --- | --- |
| Portal tests | 10 cases covering owner scope, guest PDFs and receipt isolation, revocation and expiry, invoice edits, partial and final Stripe receipts, Razorpay capture, duplicate events, signature and mode failures, stale balances, timeouts, untrusted URLs, amount validation and customer replies. |
| SQLite and MySQL | 64 tests with 639 assertions passed independently in memory and on a temporary socket-only MySQL server. Production caches and all seven preflight checks passed with temporary production settings. |
| Local schemas | Applied only the additive portal migration to the local project MySQL database and the running fictional SQLite demo. No persistent workspace was seeded. |
| Chrome | Used an isolated local demo and a second browser context. Verified a guest could see DR-105 without internal receipt references. Recorded a simulated USD 250 payment against USD 750, checked USD 500 remaining, submitted a promise, checked owner review and confirmed a revoked URL returned 404. |
| Visual review | Checked 1366px and 390px portal captures and mobile width. The screenshots contain fictional records and omit the private link. |
| Build and quality | Vite production build, Laravel Pint and Git whitespace checks passed. |

An initial route inspection found the new invokable webhook controller was still an empty stub. Implementing its entry point fixed route loading. The first cross-owner test hit a session redirect because both users shared a password session. Isolating their sessions let the test verify the expected 404. Gateway acceptance is still unverified outside the HTTP fakes. No customer card details or production credentials were used.

[Desktop invoice portal](portal-1366.png) · [Mobile payment and promise](portal-390.png) · [Reproduction and operational limits](../docs/invoice-payments.md)
