# 2026-12-18 · Phase 5

**Goal.** Schedule reviewed invoice follow-ups by email and WhatsApp, process them asynchronously in the recipient’s time zone and retain workspace history. Implementation cc8e95f follows 0d1b06d.

**Codex use.** GPT-6 was the session model. The effort setting was unavailable and no model switch was recorded. Codex traced approval, payment and dispute rules, checked Meta’s template format, implemented the scheduler and worker, wrote tests and inspected UI captures. Scheduling and delivery use deterministic application code without AI inference.

**Decisions.** Keep live channels off by default. Separate approval of wording from permission to deliver. Bind the preview to the recipient and delivery mode. Preserve local wall time. Skip stale dates and require manual investigation when a provider result is uncertain.

| Verification | Result |
| --- | --- |
| php artisan test --compact | 34 tests, 287 assertions passed with isolated SQLite |
| CommunicationTest | 11 tests including DST gaps and overlaps, queue timing, replay, consent, workspace boundaries, disputes, promises and receipts |
| Provider boundaries | Laravel in-memory mail transport verified recipient and body. HTTP fakes verified WhatsApp parameters, provider reference and uncertain outcome |
| MySQL | Seven migrations applied. schedule:list showed reminders:dispatch every minute |
| Chrome | 390 and 1440 px. Approved Spanish wording, scheduled both channels and cancelled one date per workspace. No horizontal overflow or page errors observed |
| Database worker | On isolated SQLite, schedule:run and a repeat dispatch scan queued exactly four due jobs. Four simulated, two cancelled, two future scheduled, zero failed jobs |
| Formatting and build | Pint, Git whitespace checks and npm run build passed |

The initial scheduler listing could not reach the MySQL cache lock inside the sandbox. The approved local MySQL check succeeded. A partial-payment test first supplied a time that had passed after advancing its test clock. Changing the second schedule to a future time let the test verify stale-balance rejection.

[Desktop channel preview](schedule-1440.png) · [Mobile history](history-390.png) · [Feature tests](../tests/Feature/CommunicationTest.php) · [Operations](../docs/communications.md)

All browser data was fictional. The temporary harness and worker used an isolated database. No live SMTP or Meta request was sent. Production supervision, actual delivery receipts and concurrent load testing remain unverified.
