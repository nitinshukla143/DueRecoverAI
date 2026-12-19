# Phase 12 · 2026-12-19 · Unified inbox

**Session** Codex, GPT-6. The reasoning effort setting was unavailable. Starting revision `36f8ce8`. Local implementation `8f78f6e`. This follow-up evidence commit includes the [desktop](inbox-1440.png) and [mobile](inbox-390.png) Chrome captures from the disposable fictional demo.

**Request** Bring WhatsApp and email into one workspace with automatic invoice matching, AI classification, delivery updates and opt-outs. Maintain challenge records.

**Decisions** Reused pending Recovery entries and the approved reminder workflow. Kept receipts independent. Added a dedicated Postmark API option to correlate provider IDs while retaining SMTP. Local classification runs first. AI requires owner action and plan usage. Uncertain references need review. Stored suppression by workspace, destination and channel.

**Review** Initial feature tests exposed integer regular expression results in strict boolean matching. Explicit conversion restored keyword labels. Added coverage for a known invoice alongside an unknown reference and aligned the Postmark example key with Laravel configuration.

| Check | Result |
| --- | --- |
| PHPUnit on SQLite and isolated socket-only MySQL | Each passed 82 tests and 801 assertions |
| Six inbox feature tests | Verified callback authentication, replay, contact and invoice matching, owner isolation, AI dispute flag, unchanged payments, status ordering and suppression |
| Pint, Git whitespace check and npm build | Passed |
| Isolated production caches and application preflight | Passed including MySQL connectivity |
| Chrome at 1440 and 390 pixels | Recorded a payment claim, verified label, filtered WhatsApp and checked horizontal overflow in light and dark layouts |
| Existing local MySQL app and SQLite demo | Applied only the inbox migration. Both inbox routes redirected anonymous requests to login |

**Limits** Simulated provider responses and signed fixtures only. No live messaging, external AI call, public deployment or submission. One configured provider workspace per installation. Existing demo data was preserved. Start a new disposable demo for sample replies. See [setup, retention and release checks](../docs/inbox.md).
