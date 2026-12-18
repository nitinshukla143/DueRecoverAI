# 2026-12-18 · Phase 8

The user requested production hardening, security review, performance improvements, automated tests, GitHub Actions CI/CD, demo data and challenge records. Implementation `2d070e8` follows `7c3199b`. GPT-6 was the active Codex model. No manual model change or visible effort selection was recorded. The same session carried the Laravel workspace and billing rules into the review.

Codex traced quota checks, measured a CSV import, refactored the shared invoice validation and added a query budget. It reviewed browser responses, database test isolation and release credentials, implemented the [release workflow](../.github/workflows/release.yml), wrote the [operations guide](../docs/production.md) and exercised the demo through Chrome. The local demo uses disposable credentials and a separate database to avoid mixing challenge fixtures with real invoices. Manual deployment and a Linux SSH target are implementation choices. No hosting choice or production release was approved.

| Local check | Observed result |
| --- | --- |
| 100 valid CSV invoices for one new customer, SQLite query log around POST /imports | 705 statements before batching, 12 after. A temporary zero threshold exposed the measurement. The committed test caps this at 20 and verifies row counts. |
| php artisan test --compact | 54 tests and 499 assertions passed separately on in-memory SQLite and isolated MySQL 9.7.4. Includes a quota rejection with no new rows, demo reseed rejection, headers and failed non-production preflight. |
| File-backed SQLite override | Test bootstrap refused the database before reset. |
| Temporary MySQL | The first initialization failed because its log occupied the data directory. Moving the log outside that directory allowed socket-only testing. Production cache compilation and all seven preflight checks passed with temporary settings. |
| Project MySQL | Only the reporting index migration ran in batch 7. No demo rows were seeded there. |
| Dependency and build checks | Composer strict validation, Composer locked audit, npm audit, npm run build, Pint and git diff checks passed. Audits reported no known advisories at check time. |
| Demo in Chrome | Corrected whitespace handling in the temporary browser harness, signed in, inspected the 1440px dashboard and verified a visible analytics canvas without page overflow at 390px. |
| Release preparation | Ruby parsed both workflow jobs, Bash syntax checks passed and a local git archive plus built assets included the migration, theme and manifest. |

![Fictional Harbor Design Studio dashboard](demo-1440.png)

Reproduce the demo and review the remaining controls in the [runbook](../docs/production.md). GitHub-hosted jobs, MySQL 8.4 CI, remote deployment, provider transactions, independent security testing and backup restoration remain unverified. The measured SQL reduction does not establish a production latency improvement. No push, live delivery or public release occurred.
