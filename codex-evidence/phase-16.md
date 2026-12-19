# Phase 16 · 2026-12-19 · Payment negotiation

**Session** Codex running GPT-6. Reasoning effort unavailable. Starting revision `ab583c7`. Implementation, documentation and tests in `4041651`. This follow-up records checks from the same session.

**Request** AI-assisted negotiation, installments, settlement policy, owner approvals and missed installment tracking.

**Decisions** Constrained AI to eligible schedule choices with no discount. Used local calculations for amounts and dates. Added explicit approval and portal acceptance. Kept permanent settlement credits distinct from cash and retained original invoice totals. Scheduled reminders are cancelled on acceptance. Active dates feed the forecast and outstanding missed payments appear on the dashboard.

**Review** Verified a January 31 schedule across February and March, remainder allocation, private drafts, stale decisions, changing policy and separate customer access. Improved approval button contrast after visual review.

| Check | Outcome |
| --- | --- |
| Eight payment negotiation feature tests | 125 assertions passed, including invalid AI output, tenant access, disputes, acceptance, missed amounts, credit limits, reminders and forecast dates |
| Complete SQLite and disposable MySQL suites | Each passed 111 tests and 1,192 assertions |
| Pint, whitespace checks, npm build, production caches and isolated preflight | Passed |
| Two isolated Chrome sessions | [Owner draft](negotiation-1440.png) and [customer payment](negotiation-390.png). A fictional $750 balance received a $75 credit and one $225 simulated receipt, leaving $450 |
| Existing local app and demo | Applied the new migration only. Both negotiation routes redirected anonymous visitors to login |

**Limits** Mocked OpenAI responses and fictional payment simulation. No external messages, real payments, public deployment or submission. Portal acceptance relies on possession of the private invoice link. No auto-debit or credit reversal. See [operation and limitations](../docs/negotiations.md).
