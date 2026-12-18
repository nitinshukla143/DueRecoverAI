# 2026-12-18 · Phase 3

**Goal.** Implement customer management, invoices, PDF downloads, CSV and Excel import, partial payments and real dashboard figures in the existing Laravel application. Commit d51c81d follows 260afea.

**Codex.** GPT-6 was the active session model. No reasoning effort setting was visible or manually selected. The same session connected schema inspection, code generation, test failures, browser checks and PDF review. Monetary operations use deterministic integer arithmetic. No inference API was called.

**Design and review.** The first migration stopped because an unrelated organization schema occupied the intended table names. Revised the migration to create three workspace-prefixed tables. No legacy records were converted. SQLite tests then caught a stale customer join, which was corrected before the MySQL check. The first dependency download needed registry access. Composer installed Dompdf 3.1.6 and PhpSpreadsheet 5.13.0 with no advisories reported at install time.

| Check | Result |
| --- | --- |
| php artisan test --compact | 15 passed, 143 assertions on SQLite |
| LedgerTest | Cross-owner access, edit restrictions, settlement, duplicates, overpayment, exact amounts, ageing boundaries, currency separation, PDF response, CSV rollback and XLSX formula rejection |
| MySQL | Five migrations applied. Rolled-back USD test recorded 234.55 against 1,234.56 and returned 1,000.01 outstanding in the oldest bucket |
| npm run build, composer validate, Pint and Git whitespace checks | Passed after formatting |
| Chrome at 390 and 1440 px | Created a contact and invoice, entered a receipt, downloaded PDF, uploaded CSV, checked totals and expanded ageing. No JavaScript errors or horizontal overflow detected |

The temporary Chrome harness used separate SQLite data. A GBP 4,200.20 invoice less 1,200.10 received left 3,000.10. Importing 2,300 overdue and 1,600 current produced 6,900.10 outstanding and 5,300.10 overdue. The downloaded PDF was rendered and visually inspected. All example records are fictional.

[Desktop](ledger-1440.png) · [Mobile](ledger-390.png) · [Invoice PDF](phase-03-invoice.pdf) · [Import rules](../docs/receivables.md)

Concurrency was not load-tested. No external mail, payment gateway, customer pilot or deployment was involved. The browser harness was temporary. The feature tests are committed.
