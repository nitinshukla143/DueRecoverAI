# 2026-12-18 · Phase 9

The user requested UI improvements, deployment, challenge preparation, a demo video and a business presentation. The user subsequently chose to review the full application locally first, keep commits local and leave the workshop date open. Implementation `2ec796d` follows `30f3cc6`. Hosting, public history updates and submission are deferred.

## Codex use and decisions

GPT-6 was the active session model. No visible reasoning effort selection or manual model change was recorded. Continuing in the same session kept the ledger rules and earlier test results available. Codex used the shell to inspect Laravel and Bootstrap, edited Blade and JavaScript, ran PHPUnit, and exercised a temporary demo through Playwright and Chrome. It used a temporary FFmpeg encoder outside the repository to assemble eleven captioned browser captures. No new application dependency was needed. A separate six-slide Spaces presentation uses the product logo, fictional ledger screenshots, configured monthly prices and a proposed pilot. The pilot has no reported results.

Codex checked the [challenge brief](https://www.geeksforgeeks.org/build-with-codex-access-code) and prepared a [submission draft and reproduction guide](../docs/submission.md). The form required further browser access, so its exact questions remain unverified. The runnable ZIP contains the tracked app, compiled assets and evidence. Git history remains in the repository. The public repository does not yet contain this local work.

## Verification

| Check | Result |
| --- | --- |
| npm run build, Pint and Laravel tests | Assets compiled, formatting applied, 54 SQLite tests passed with 502 assertions. Assertions include the active workspace link, singular dispute flag and 51.9% overdue share. |
| Full local app | Port 8000 was occupied by another project. Started on loopback port 8190 with MySQL migrations current. Home, registration, login and health returned 200. Dashboard redirected guests. No persistent customer data was seeded. |
| Browser walkthrough | Switched the GBP example both ways. In the temporary USD workspace, recorded $250 on DR-105 and drafted a Spanish reminder locally. Final invoice balance was $500 and overdue total was $3,175. No reminder went out. |
| Responsive review | Chrome checked the dashboard, invoice, recovery, analytics and home pages at 390px in dark mode for horizontal overflow and opened the mobile menu. |
| Video | The first crop hid the Spanish draft. Recaptured it lower on the page and verified the text. The 1440 × 810 MP4 uses five seconds per screen with captions and no audio. |
| Release rehearsal | Built the ZIP from a clean commit. Extracted it outside the project, verified its compiled manifest and absence of local .env and unrelated archive, installed Composer dependencies and passed Chrome login, dashboard and mobile analytics checks. |
| Presentation | The first content edit timed out. Checked saved slide state before retrying. Rendered and reviewed all six slides. |

[Desktop overview](phase-09-dashboard.png) · [Mobile dark mode](phase-09-mobile.png) · [Demo video](duerecover-demo.mp4)

The web server runs separately from queue workers and the scheduler. Paid services, live delivery and remote deployment were outside this local rehearsal. See the [operations guide](../docs/production.md) before choosing hosting.

## Local retry

The original web process stopped when the tool session reset. A standalone macOS Terminal launcher now keeps the app available independently of the editing session. Confirmed the listener on 127.0.0.1:8190 and repeated the HTTP and MySQL checks. A visual inspection caught low contrast even though the mobile width test passed. Corrected Bootstrap body text variables and reran the five-page Chrome check with a computed foreground color assertion. The new mobile capture shows the fictional balance after recording the receipt. Separate launchers keep the MySQL workspace and disposable demo isolated.
