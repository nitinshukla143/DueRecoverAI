# Phase 35 · 22 December 2026 IST

Requested launch-facing UI improvements and proper public pages. Codex (GPT-6, reasoning effort unavailable) reused the existing Laravel, Bootstrap and Blade design, the fictional Phase 33 recording and the guarded billing catalog. Base 67115ab, implementation 009fa73.

Updated navigation, homepage, account and plan screens. Added Features, Product tour, Help, Contact, Privacy and Terms. The public support address is configurable. No provider called and no customer data used in the demonstrations.

- Chrome exposed a failed seek on the local static video. A fixed media route now supports byte ranges. A 1,024-byte request returned HTTP 206. A Bootstrap row margin also blocked the tablet menu. Switched to row gaps and reran the walkthrough.
- Verified 11 pages at 320, 390, 768 and 1440 pixels, including dark mode, the sample payment toggle, menu open and Escape, FAQ expansion, chapter playback and pricing to registration. The local website returned HTTP 200 for the public and account pages checked.
- Full SQLite and disposable MySQL runs passed 249 tests and 3,002 assertions each. The SQLite run was repeated after final styling. Pint, Vite build, diff checks and isolated production preflight passed.
- The operator name and support email are unset. Confirm business policies and contact information before public use. No public deployment or GitHub release update in this session.

[Desktop](site-1440.png) · [Mobile](site-390.png) · [Tour](tour-1440.png) · [Checklist](../docs/launch-readiness.md#public-website)
