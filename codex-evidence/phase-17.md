# Phase 17 · 2026-12-19 IST

The owner requested localization, GST/VAT, currency conversion, consent and privacy controls using the existing MySQL, Blade and Bootstrap stack. Publication remains deferred. Codex ran with GPT-6 in the existing session for cross-layer implementation and verification. No effort selector was visible. Starting revision `b25cf9e`, implementation and documentation `2b178f5`. This log and screenshots follow in the evidence commit.

Codex traced invoice totals through the ledger, PDF and customer portal, added seven translation catalogs and built owner controls. Manual dated rates avoid an external dependency. Reports estimate foreign balances without booking exchange differences. Configurable tax avoids guessing the jurisdiction. Confirmed receipts remain distinct from promises and settlement credits. Consent events capture references without duplicating raw destinations in the event digest.

## Checks

- PHPUnit passed 118 tests and 1,245 assertions on SQLite and disposable socket-only MySQL. Seven regional tests cover invoice math, dates and FX, localized output, workspace boundaries, provider blocks, token-scoped withdrawal, local processing, strict email and retention. SQLite was rerun after extending the rollback guard.
- Regression checks caught a changed reminder status on revocation and a missing-key AI button. Both were corrected. Cross-owner tests clear the prior authenticated session to exercise workspace isolation.
- Pint, Git whitespace check, Vite build, isolated framework cache build and production preflight passed. The targeted migration ran on local MySQL and the existing SQLite demo. Both local regional endpoints redirected guests to login.
- Headless Chrome used only fictional demo data. Spanish navigation, a EUR 1,250 invoice plus 20% VAT and a manual 1.09 quote produced EUR 1,500 and estimated USD 1,635. Initial screenshots revealed untranslated alerts and instructions. Updated captures passed horizontal overflow checks at [1440 pixels](regional-1440.png) and [390 pixels in dark mode](regional-390.png).

## Limits

Core labels only. Translation quality and regional tax rules require human review. English remains in advanced screens and PDFs. No live FX feed or jurisdiction engine. Retention is manual and partial. No live provider calls, hosted deployment or challenge submission were verified in this phase. See the [operator guide](../docs/regional.md).
