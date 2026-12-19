# Phase 18 · 2026-12-19 IST

The owner requested multilingual collection calls, transcription, payment promise extraction, scheduling, consent, escalation and challenge evidence. Codex used the existing GPT-6 session for implementation and cross-layer verification. No effort selector was visible. The starting revision was `f28c737`. Implementation, tests and operating guide are in `22b7605`. The following evidence commit contains this record and fictional screenshots. Publication remains deferred.

## Decisions and work

Codex inspected the existing Laravel 13 ledger, consent events, queue, Recovery assistant and callbacks. The owner retained MySQL, Bootstrap and Blade. Codex chose optional Twilio, four call languages, a workspace-hour guard and one speech turn. These design choices remain subject to owner review. Keypad agreement precedes speech collection. Explicit owner action precedes external AI extraction. Failed or uncertain delivery routes to human review to avoid repeated dialing. Phone edits revoke permission. Voice opt-outs are independent of WhatsApp. The setup guide links the provider references.

## Verification

- Twelve focused PHPUnit tests passed with 101 assertions. The full suite passed 130 tests and 1,346 assertions on both SQLite and isolated MySQL. Checks included signature rejection, replay, keypad and spoken withdrawal, portal opt-out, pending promises, cross-owner access, private processing, changed balances, stale calls and simulated provider failure.
- The initial test helper conflicted with a final PHPUnit method. Renaming it allowed the endpoint tests to run. Webhook middleware preserves signed form values, including empty fields and whitespace.
- Pint, whitespace checks, Vite, isolated cache build and production preflight passed. The targeted migration ran locally on MySQL and the existing SQLite demo. Both voice routes redirected guests to login. Laravel listed the minute dispatcher.
- Chrome used only an isolated fictional demo. Recorded permission, scheduled Spanish practice, simulated keypad agreement, entered a typed USD 350 promise, verified a provisional suggestion and closed the transcript. [Desktop](voice-1440.png) and [mobile dark mode](voice-390.png) passed horizontal overflow checks.

## Limitations

No real calls were placed. Twilio and OpenAI responses were simulated. Actual speech, latency, pronunciation, carrier delivery, provider configuration and costs remain unverified. Human escalation is a callback queue. The operator must check calling rules, retention and free-form opt-outs. No hosting or challenge submission occurred. [Setup and limitations](../docs/voice.md).
