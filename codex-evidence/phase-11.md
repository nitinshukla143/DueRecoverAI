# 2026-12-19 · Phase 11

The user requested AI collection intelligence, recovery priorities, recommended follow-up strategies, predictive payment insights and challenge records. Implementation `483529d` follows `0447144`. GPT-6 was the active session model. No manual model switch or visible reasoning-effort setting was recorded. Keeping the same session preserved earlier ledger, checkout and reminder decisions.

## Codex work

Codex inspected the report calculations, AI request validation, subscription quotas, payment holds and message states. It extracted shared promise and median-delay calculations, implemented the queue in Laravel and built responsive Blade views. It used PHPUnit to test decisions and simulated model responses, then exercised the fictional studio in Chrome. An early capture showed dark controls during the theme transition. Recapturing after the transition confirmed the filter text color and the final mobile layout.

The design keeps the model outside monetary calculations and priority ordering. A local rule selects eligible tactics. Optional OpenAI guidance selects two different options using timing and settlement signals. It cannot write arbitrary messages or initiate delivery. No probability or collection uplift is claimed. The three-settlement minimum follows the existing analytics method. A 48-hour advisory pause is an implementation choice to validate with owners.

## Checks

| Local check | Observation |
| --- | --- |
| IntelligenceTest | 12 cases, 102 assertions. Includes currency and tenant isolation, date boundaries, disputes, checkout holds, delivery timing, quota limits, stale suggestions, privacy and duplicate-free allocations. |
| Query budget | 21 follow-up records paginated over three pages. The first page passed a ten-query ceiling. No production latency claim. |
| Full PHPUnit suite | 76 tests and 741 assertions passed on in-memory SQLite and separately on disposable socket-only MySQL. |
| Build | Vite build, Laravel Pint, production cache compilation, temporary preflight and Git whitespace checks passed. |
| Desktop and mobile | A fresh demo showed five open invoices. One needed follow-up, one needed review and three were waiting. Chrome verified filters and recovery navigation at 1440 and 390 pixels, including dark mode. |
| Access | Both local application and demo redirected signed-out visitors from /intelligence to login. |

[Desktop queue](intelligence-1440.png) · [Mobile wait list](intelligence-390.png) · [Reproduction guide](../docs/intelligence.md)

Provider responses were simulated. No live OpenAI call, message delivery, customer contact, public deployment or submission occurred. The seven-day forecast has not been validated against real future settlements. Existing demo databases keep their original history until a fresh demo starts.
