# Phase 35 · 22 December 2026 IST

Requested launch-facing UI improvements and proper public pages. Codex (GPT-6, reasoning effort unavailable) reused the existing Laravel, Bootstrap and Blade design, the fictional Phase 33 recording and the guarded billing catalog. Base 67115ab, implementation 009fa73.

Updated navigation, homepage, account and plan screens. Added Features, Product tour, Help, Contact, Privacy and Terms. The public support address is configurable. No provider called and no customer data used in the demonstrations.

- Chrome exposed a failed seek on the local static video. A fixed media route now supports byte ranges. A 1,024-byte request returned HTTP 206. A Bootstrap row margin also blocked the tablet menu. Switched to row gaps and reran the walkthrough.
- Verified 11 pages at 320, 390, 768 and 1440 pixels, including dark mode, the sample payment toggle, menu open and Escape, FAQ expansion, chapter playback and pricing to registration. The local website returned HTTP 200 for the public and account pages checked.
- Full SQLite and disposable MySQL runs passed 249 tests and 3,002 assertions each. The SQLite run was repeated after final styling. Pint, Vite build, diff checks and isolated production preflight passed.
- The operator name and support email are unset. Confirm business policies and contact information before public use. The implementation session stopped before publication. The subsequent release is recorded below.

[Desktop](site-1440.png) · [Mobile](site-390.png) · [Tour](tour-1440.png) · [Checklist](../docs/launch-readiness.md#public-website)

## Publication and download verification

22 December 2026 IST. The owner requested public GitHub publication of Phase 35 and a new runnable release. Codex (GPT-6, reasoning effort unavailable) continued the project session to preserve the tested interface and its existing evidence. No product behavior changed during packaging.

- Published 009fa73 and beb7699 together with release documentation at [515579a](https://github.com/nitinshukla143/DueRecoverAI/commit/515579a73f1173f1ac1e49c3e048b46b285ccc0e). The [v1.0.0-rc.2 release](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.2) pins that commit. The original candidate remains available.
- [GitHub Actions](https://github.com/nitinshukla143/DueRecoverAI/actions/runs/50885140458) passed the MySQL and SQLite jobs. Deployment was skipped. Confirmed the public tag, repository instructions, Phase 35 screenshot, log, tour view and guides against Git object IDs.
- Compared the three local files with GitHub asset digests and unauthenticated downloads. ZIP integrity passed. Extracted into a fresh directory, installed locked Composer dependencies and ran the packaged frontend without a Node build. Used port 8187 instead of 8176 to avoid interrupting the existing local demo.
- Chrome checked 11 pages at widths 1440, 768, 390 and 320, including the menu, dark mode, invoice example, video seeking, FAQ and registration link. A separate fictional walkthrough verified bank import, daily review, simulated summaries, contextual chat and owner approval.

| Asset | SHA-256 |
| --- | --- |
| DueRecoverAI-v1.0.0-rc.2.zip | `94856f5a649027354637933c13d7b946fc7460644f0d3ff30858bda567c8a5dd` |
| phase-33-demo.mp4 | `db38bc4a913d41602b9c14d7927a275289b913e30e498f4679cc8add7795900b` |
| phase-33-demo.srt | `87b02fc83e966747ee1109d09dc055e29d23402d66c912602869aead52cc339b` |

The video retains the earlier header. This verification record follows the tag on main. No production hosting, live provider acceptance or challenge submission took place. The operator still needs to configure contact details and review policies before a public service launch.

## Phase 35 media release

22 December 2026 IST · Codex with GPT-6 · Reasoning effort unavailable · Base commit 28809cc

The owner requested new Phase 35 video and business presentation assets on GitHub. The earlier header note above applies to rc.2. For rc.3, Codex captured 19 Chrome screenshots of the fictional studio and public pages, added Samantha narration and open captions, and encoded a 125-second H.264/AAC tour. The [in-app video](../resources/product-tour.mp4), [English SRT](phase-35-demo.srt), poster, chapter links, transcript and [walkthrough](../docs/walkthrough.md) cover the same sequence. The payment example starts at 00:44.

The [seven-slide pitch](phase-35-pitch.pdf) uses five current screenshots from the tour. The public PDF preserves the rendered slides. The editable source remains in Spaces. The proposed studio pilot has no measured customer outcomes. No live payments, messages or provider calls were required.

Pint passed. PHPUnit passed 249 tests with 3,002 assertions. FFmpeg decoded the video without errors. Codex inspected the scene contact sheet and all seven PDF pages rendered with Poppler. Chrome checked widths of 1440, 768, 390 and 320 pixels and played the payment chapter on desktop.

### Signed-out verification of rc.3

Published [v1.0.0-rc.3](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.3) from [9520d78](https://github.com/nitinshukla143/DueRecoverAI/commit/9520d783c9d15c8b0c1015357809d1d3a72d4eb8) after the [release workflow](https://github.com/nitinshukla143/DueRecoverAI/actions/runs/50887540728) passed. Git treats the PDF as binary to preserve its internal byte offsets.

Downloaded all four assets without authentication. Each SHA-256 matched the local build and GitHub upload digest. The ZIP passed its integrity check. The bundled video and pitch matched the separate downloads byte for byte.

| Public file | SHA-256 |
| --- | --- |
| DueRecoverAI-v1.0.0-rc.3.zip | `11225049094fd5a0e9e32b40864fbce2c4f4acdac8bb88311b871608f876049d` |
| phase-35-demo.mp4 | `6b68717e79906c7bf080e006f6b4ff04e2bdd1dfe3c7b61e52fd1dfb433340fa` |
| phase-35-pitch.pdf | `25ed3d85181f410f7172ea361f987ea91b86c1d1bab60e07209d74f3f61478c3` |
| phase-35-demo.srt | `58aa7576a986a2e4521311ee2c8a4cbaabb2de5ffee572a4ae3d2b372b0905d6` |

A clean Composer installation from the downloaded ZIP passed the four-width browser checks, chapter playback and the signed-in review, simulated summaries, follow-up chat and task approval flow. This release supplies a local demo. Hosting, live provider verification and challenge submission remain separate.

### Final challenge audit · 22 December 2026 IST

The owner requested a completion check and submission preparation. Codex used GPT-6 in the existing session for repository continuity. Reasoning effort was unavailable. The [entry and audit](../docs/challenge-entry.md) maps 35 dated logs to 35 representative commits in the history of 9520d78, 32 feature test files and three delivery milestones. Public main f31ca68 differed from the release only in documentation and evidence.

The local PHPUnit rerun passed 249 tests and 3,002 assertions. Signed-out checks confirmed the public repository, AGENTS.md, evidence index, release tag and successful workflow 50887540728. The four downloaded files matched GitHub’s SHA-256 digests. The official brief permits a runnable release. The Google form returned HTTP 401 without authentication. The participant’s workshop date, eligibility and private fields remain unconfirmed. Prepared locally without submission, hosting or new provider calls.

### Challenge documentation publication · 22 December 2026 IST

The owner requested publication of the [final audit](../docs/challenge-entry.md), [submission guide](../docs/submission.md) and evidence from base f31ca68. Codex used GPT-6 in the existing session to compare the documents with the release history. Reasoning effort was unavailable. The documentation update leaves application snapshot 9520d78 and rc.3 unchanged.

Across the README, audit, submission guide, walkthrough, evidence index and this log, the pre-publication check resolved 133 distinct file targets, checked heading anchors and confirmed 36 referenced commits in the repository history. The four local development URLs require a running app. Eleven HTTPS destinations returned HTTP 200, including both release pages, the challenge brief and both workflow reports. The four rc.3 asset downloads matched the recorded digests. The official Google Form returned HTTP 401 without sign-in. No participant information was entered or submitted.

### Environment and worker audit

22 December 2026 IST · Codex with GPT-6 · Reasoning effort unavailable · Base 2c6fbcb

The owner requested variable sources, cron tasks and queue jobs. Codex used the project configuration and Laravel 13.46 scheduler listing to prepare the [setup guide](../docs/environment.md) and [inventory](../docs/environment.csv). Verified 147 template variables plus 83 extra configuration overrides, 14 schedule entries, five job classes and guide links. The scheduler listing required local MySQL cache-lock access. Values came from the example file. No private environment values were copied, no tasks or workers were started and no provider credentials were tested.

### Environment guide publication

22 December 2026 IST · Codex with GPT-6 · Reasoning effort unavailable · Base 2c6fbcb

The owner requested GitHub publication of the configuration reference. Codex compared every CSV key with the union of the example file and configuration reads. All 230 rows matched, including 83 advanced overrides. Example values matched the template and credential fields checked were empty or null. The guide covers all 14 scheduler entries and five job classes. Linked the guide from setup, operations, walkthrough and challenge documents. This documentation update leaves rc.3 unchanged. No private environment file, provider operation or worker startup was needed.

### CommonMark security update

22 December 2026 IST · Codex with GPT-6 · Reasoning effort unavailable · Base f3b2582

The owner authorized a targeted dependency fix after [the failed install and audit step](https://github.com/nitinshukla143/DueRecoverAI/actions/runs/51047918506). Composer identified PKSA-pfdn-kcbw-n4m7 in league/commonmark 2.10.12. Laravel 13.46 already permits the [patched version](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). Codex used a package-specific Composer update to preserve all other locked versions. Only league/commonmark changed, to 2.11.1. No advisory exclusions or CI changes were needed.

Strict Composer validation passed. Composer audit --locked and npm audit returned no advisories. The full PHPUnit suite passed independently on in-memory SQLite and a disposable socket-only MySQL instance, each with 249 tests and 3,002 assertions. The rc.3 files remain historical. Use rc.4 for evaluation. Hosting and live integrations remain outside this update.

#### Public release verification

[Patch fdba5dd](https://github.com/nitinshukla143/DueRecoverAI/commit/fdba5ddfe26c59dcbcc7be8bd7c45cf3e21fd88e) passed [GitHub Actions](https://github.com/nitinshukla143/DueRecoverAI/actions/runs/51049079619) on SQLite and MySQL. Deployment was skipped. After a network timeout, Codex verified the draft contents, retried the uploads and checked GitHub's asset digests before publishing [v1.0.0-rc.4](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.4).

All four signed-out downloads matched SHA-256. A clean Composer install from the published ZIP installed league/commonmark 2.11.1 and passed the full SQLite suite again with 249 tests and 3,002 assertions.

| File | SHA-256 |
| --- | --- |
| DueRecoverAI-v1.0.0-rc.4.zip | `969cf474095ee3b9d8006901467e82363b571402dc7d2f0a2d462766a2e403d9` |
| phase-35-demo.mp4 | `6b68717e79906c7bf080e006f6b4ff04e2bdd1dfe3c7b61e52fd1dfb433340fa` |
| phase-35-demo.srt | `58aa7576a986a2e4521311ee2c8a4cbaabb2de5ffee572a4ae3d2b372b0905d6` |
| phase-35-pitch.pdf | `25ed3d85181f410f7172ea361f987ea91b86c1d1bab60e07209d74f3f61478c3` |

### Final submission link check

23 December 2026 IST · Codex with GPT-6 · Reasoning effort unavailable · Base 3d151a0

The owner requested publication of the [plain-text rc.4 entry](../docs/submission-rc4.txt) and verification of its links. Codex used the existing release records to check the demo, English captions, pitch and compiled application against their SHA-256 digests. All four signed-out downloads matched. The submission references the existing release without changing its assets.

All 51 distinct URLs in the text file returned HTTP 200 without authentication, including the 35 numbered phase records. The documentation check resolved 136 distinct file targets and heading anchors and confirmed 37 referenced commits in the current history. The official challenge page linked the same Google Form as the guide. Google returned HTTP 401 without sign-in. The private fields, eligibility and workshop deadline remain for the participant to confirm. No entry was submitted.

### Evidence pack publication

23 December 2026 IST · Codex with GPT-6 · Publication session effort unavailable · Base 8e6a1b8

The owner requested a public copy of the reviewed [Codex Evidence Pack PDF](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/DueRecover-AI-Codex-Evidence-Pack-rc4.pdf). Codex inspected the PDF text, metadata and 172 GitHub annotations, then attached the original PDF to rc.4 without rebuilding the ZIP. The raw session records remain private. Earlier logs reflect the settings visible when written. The exported context identifies gpt-6.3-astra and low effort across 55 completed turns through the original submission-file publication.

A signed-out download returned HTTP 200. The 579,367-byte file matched the local original and GitHub upload digest. Parsing the download confirmed 127 pages and 383 numbered messages. The eight stage names now follow the participant’s form. No form submission or hosting change occurred.

SHA-256 `f240ab0d19d0c17b3cb883e78fb5466e4089dd2b307eb54b836791bcfe955708`
