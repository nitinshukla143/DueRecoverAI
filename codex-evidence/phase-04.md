# 2026-12-18 · Phase 4

**Request and implementation.** Add OpenAI integration, multilingual reminders, reply analysis, payment promises and dispute tracking. Implementation 936a588 follows 943b20f.

**Codex use.** GPT-6 was the session model. The reasoning effort setting was unavailable and no manual model comparison took place. Codex inspected ledger locking and owner boundaries, checked OpenAI documentation, implemented the integration and Blade forms, wrote tests and ran browser and MySQL checks. The configured application model is separate from Codex. GPT-4.1 mini was chosen for short structured text tasks. No live OpenAI credential was configured, so no claims about production model quality, costs or latency are made.

**Decisions.** Keep financial arithmetic in Laravel. Ask for placeholder-based wording and structured suggestions. Require human review. Block draft generation and approval for pending dispute flags, and reject approvals after the balance changes. Support a runnable local demo without customer delivery. See [the recovery guide](../docs/recovery.md).

| Check | Observed result |
| --- | --- |
| php artisan test --compact | 23 tests and 223 assertions passed on SQLite |
| RecoveryTest | Eight tests cover multilingual templates, dispute holds, promises, stale drafts, access boundaries, provider errors and invalid suggestions |
| API boundary | Laravel HTTP fakes exercised structured replies, token counts, invalid amounts and HTTP 429. No live API call |
| MySQL | Six migrations applied. In a rolled-back test a USD 30 receipt cleared one missed balance while one dispute stayed open |
| Chrome | Local flow passed at 390 and 1440 px with isolated SQLite data and no observed JS errors or horizontal overflow |
| Pint, Vite and Git whitespace checks | Passed after formatting |

The temporary browser script first matched both the dispute badge and explanatory text. An exact badge selector resolved the ambiguity. The repeat run approved a Spanish draft, recorded a GBP 500 promise, displayed the missed date, paused reminders for a dispute and restored drafting after closure. Screenshots use fictional data.

[Desktop](recovery-1440.png) · [Mobile](recovery-390.png) · [Committed feature tests](../tests/Feature/RecoveryTest.php)

Remaining checks include live provider access, language quality and concurrent workload tests. No customer messages, deployment or public submission took place.
