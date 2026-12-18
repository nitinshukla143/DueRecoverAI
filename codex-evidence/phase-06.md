# 2026-12-18 · Phase 6

**Goal.** Add interactive analytics, cash inflow estimates, customer scoring and PDF and Excel exports to the existing owner-scoped Laravel application. Implementation defe958 follows 2dd73ab.

**Codex use.** GPT-6 was the session model. Reasoning effort was not visible and no model switch was recorded. Codex inspected the existing ledger and promise semantics, implemented shared calculations, ran tests, inspected screenshots, rendered PDF pages and read back the spreadsheet. No product AI inference was used. The [calculation guide](../docs/analytics.md) records assumptions and examples.

**Decisions.** Use a single currency per report. Allocate promises before estimated residuals. Show past expected dates and dispute holds separately. Include the score denominator. Keep the same calculations across the UI and downloads. Chart.js 4.6.3 loads only on the analytics screen.

| Verification | Observed result |
| --- | --- |
| php artisan test --compact | 39 tests passed, 351 assertions on isolated SQLite |
| AnalyticsTest | Local month boundary, partial receipts, disputes, expired promises, horizon boundaries, median delays, scoring, JPY isolation, access, input validation and literal Excel names |
| MySQL rollback | USD 100.50 less USD 30 left USD 70.50 outstanding. A USD 40 commitment contributed only USD 10 to the forecast. The other USD 60.50 remained past its expected date. |
| Chrome | 390 and 1440 px. Verified three painted canvases, changed theme and filters, downloaded both formats and checked the revised mobile score label. No page errors or horizontal page overflow detected. |
| Reports | Inspected all three PDF pages with Poppler. Reopened five Excel sheets with PhpSpreadsheet. Browser and exports agreed on GBP 23,100.10 outstanding, GBP 10,800.10 overdue and GBP 14,800 forecast. Four on-time invoices out of six scored 67. |
| Build | Vite production build, Pint and Git whitespace checks passed |

The first mobile screenshot showed a horizontally scrolling customer table. The revised phone layout stacks metrics per customer. A temporary approval quota blocked one Chrome rerun. The later approved run completed. The npm registry also required approved network access.

The screenshots show six months and 30 days. The downloads use 12 months and 90 days to demonstrate filter changes. All forecastable sample receipts fell within the first 30 days. Browser fixtures were fictional and the temporary server was stopped. Native Excel rendering, production volume and predictive accuracy were not tested.

[Desktop dashboard](analytics-1440.png) · [Mobile dashboard](analytics-390.png) · [PDF sample](phase-06-report.pdf) · [Excel sample](phase-06-report.xlsx) · [Feature tests](../tests/Feature/AnalyticsTest.php)
