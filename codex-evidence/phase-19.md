# Phase 19 · 2026-12-20 IST

The owner requested natural-language financial queries, collection strategies, revenue risk alerts, AI-generated executive reports and challenge records. Codex used GPT-6 in the existing development session for implementation and verification. No effort setting was visible. The starting revision was `0eccc4d`. The implementation, guide and tests are in `d73496f`. This record and the fictional walkthrough artifacts follow in the evidence commit. Publication remains deferred.

## Implementation decisions

Codex traced current balances, forecasts, holds and AI quotas. Laravel computes money from the owner ledger. The model can select a predefined question type or write qualitative executive commentary. Arbitrary generated database queries and direct collection actions were excluded to keep the assistant read-only. AI reporting receives aggregates. External requests require consent and workspace permission. Exact customer lookups stay local. The owner specified the product goals and existing stack. Codex chose the thresholds and fixed 30-day horizon documented in the [guide](../docs/copilot.md).

## Verification and review

- Nine focused tests passed with 85 assertions. Full SQLite and isolated MySQL runs each passed 139 tests and 1,431 assertions. Tests cover question mappings, customer ambiguity, tenant and currency isolation, exposure, holds, payment promises, consent, provider payloads, quota recording, PDF output and rejection of invented numeric commentary.
- Review found that a generic question matcher could return the workspace balance for a named customer. An exact local lookup and missing or ambiguous name handling now cover that case.
- Pint, Git whitespace checks, Vite build, framework cache build and isolated production preflight passed. Signed-out requests to both local copilot pages redirected to login.
- Chrome checked an [overdue question at 1440 pixels](copilot-1440.png), a [customer lookup at 390 pixels](copilot-390.png) and a [one-page local PDF](copilot-summary.pdf). Both layouts passed horizontal overflow checks. The fictional PDF showed USD 6,600 outstanding, USD 3,425 overdue and USD 4,450 forecast, including USD 1,275 in commitments. The demo workspace used UTC on December 19 while this evidence log uses local IST.

## Limits

The demo used local mode. OpenAI classification and commentary used simulated HTTP responses. No provider quality, real customer data, live deployment or challenge submission was tested. Questions are limited to supported metrics. Alerts can overlap and appear on demand. The commentary requires human verification.
