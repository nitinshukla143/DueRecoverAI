# 2026-12-18 · Phase 1

**Request.** Start DueRecover AI in the existing Laravel application with MySQL, Bootstrap, plain Blade and evidence from day one. Global scope and stack came from the user.

**Codex session.** GPT-6, session default. The reasoning effort setting was unavailable. No model comparison or manual effort selection was recorded. Codex inspected dependencies, edited files, ran migrations and tests, and reviewed failures. No external AI inference was needed for deterministic sample states.

**Baseline.** c7e3731 used SQLite and a Tailwind starter. MySQL already had the three Laravel migrations. The original SQLite file was preserved. No data was copied.

**Changes.** a16e21f installed Boost 2.11.2, generated agent guidance, changed the database defaults and created the workspace schema. 6054549 added the Bootstrap 5.3.9 preview and tests. The sample distinguishes a GBP 1,000 promise from a verified receipt against GBP 3,000.

**Failures and corrections.** Sandbox network restrictions required approved registry and local database access. The first Vite build still imported Tailwind. Removing stale plugin imports fixed it. Composer initially reported 28 advisories across seven packages. Patch updates left one Guzzle advisory. Resolving Guzzle 8.8.1 with PSR-7 3.7.0 cleared it. PHPUnit rejected the shorthand -n passed through Artisan, so the suite ran without it.

| Check | Observed result |
| --- | --- |
| php artisan migrate and migrate:status | Workspace migration ran in batch 2, all four applied on MySQL |
| npm install and npm run build | Zero npm vulnerabilities reported, CSS and JS bundled |
| composer validate --no-check-publish | Valid |
| Composer update advisory check | Zero remaining advisories reported |
| vendor/bin/pint --dirty --format agent | Passed |
| php artisan test --compact | 4 tests, 7 assertions passed on in-memory SQLite |
| Laravel HTTP kernel GET / with local MySQL | HTTP 200 and built asset references |

**Limits.** No browser interaction test, production deployment, customer validation or tenant authorization yet. Next verify both scenario buttons on mobile and desktop and test authenticated workspace isolation when routes exist.
