# Phase 8 operations and security review

[Deploy rc.5 to private staging](staging-rc5.md) · [Nine test logins](staging-rc5.md#6-create-the-nine-role-accounts) · [Cron and worker setup](staging-rc5.md#8-install-the-queue-worker)

## Staging package rc.5

Use the compiled ZIP and compare its SHA-256 digest with the release checksums before extracting into a clean directory. Follow the [demo instructions](walkthrough.md#start-a-clean-demo) for temporary SQLite data. For persistent testing, install the locked Composer dependencies, configure an isolated MySQL database and a staging-only application key, apply pending migrations and point the web root at `public/`. Keep real providers disabled. Follow the [staging checklist](launch-readiness.md#private-staging-decision) and [worker setup](environment.md). A push to main runs verification. Production deployment requires a separate manual dispatch.

## CommonMark security update

The v1.0.0-rc.4 lockfile upgrades league/commonmark from 2.10.12 to 2.11.1 to address [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). The later local security update is separate from rc.4.

On 29 December 2026 the local lockfile moved to egulias/email-validator 4.0.7, league/commonmark 2.12.0, masterminds/html5 2.15.1 and nette/utils 4.1.7. Composer reported no known advisories after those updates. Previously published archives remain unchanged.

Deploy the updated composer.lock with the application. Run `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader` for production, then `composer audit --locked` and `composer show league/commonmark`. Confirm the installed patch, restart long-running workers and reload persistent PHP processes through your deployment manager. This dependency change requires no schema or environment edits.

## Run a disposable demo

From a local checkout with dependencies installed and an application environment configured, stop the Vite server, run `npm run build`, then run `bash scripts/demo.sh`. Open [the demo](http://127.0.0.1:8176) and use the credentials printed in that terminal. Keep the terminal out of recordings. Ctrl+C ends the demo. The launcher attempts to unlink its temporary SQLite database on exit. An abrupt process kill can leave temporary files.

Open DR-105 for a partial payment, DR-106 for a promise and DR-107 for a dispute. Compare outstanding USD 6,600 with overdue USD 3,425. Only receipts count as paid. The sample uses relative dates, four fictional customers and the free plan. Mail goes to memory, payment and AI keys are blank, live reminder flags are off, and there is no administrator. Use the launcher on a development machine only. Never point a demo or test at shared data.

## Review scope

| Area | Control and remaining check |
| --- | --- |
| Browser | Production forces debug off, encrypted sessions and secure HTTP-only cookies. Expect existing sessions to expire when switching. App responses restrict framing, referrers, MIME sniffing, caching, permissions and script sources. HSTS applies on secure production requests. Serve static files with equivalent edge protections. CSS still permits inline styles. Verify both hosted checkout redirects in sandbox. |
| Host and access | Configure APP_URL with the exact HTTPS origin. Laravel checks trusted hosts outside local and testing. Restrict ingress at the web server. Ensure HTTPS is recognized at PHP and trust only actual proxy addresses. Check owner scoping, route throttles, CSRF and the super-admin allowlist before launch. |
| Provider traffic | Signed webhooks remain separate from session routes. Keep provider credentials in the server environment and rotate on exposure. Review [billing](billing.md), [communications](communications.md) and [AI recovery](recovery.md) before enabling any live integration. Redact reset tokens, bodies, credentials and customer data in access and error logs. |
| Data | Laravel destructive database commands are prohibited in production. This cannot prevent arbitrary SQL. Restrict database privileges, encrypt backups, retain keys separately and rehearse restoring a copy before migrating. |
| Tests | The base application test refuses unapproved databases before RefreshDatabase. Use SQLite memory by default. MySQL tests erase the dedicated duerecover_test schema and require testing mode, DUERECOVER_MYSQL_TEST=1, loopback host, due_test and no DB_URL. Grant this user privileges solely on that disposable schema. Laravel HTTP client calls require fakes. |

This was a focused code and configuration review. Independent penetration testing, production load testing, provider acceptance and restore drills remain open. Review references include [OWASP response headers](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html), [Laravel deployment](https://laravel.com/docs/13.x/deployment) and [GitHub Actions security](https://docs.github.com/en/actions/reference/security/secure-use).

## Release procedure

[Verify and release](../.github/workflows/release.yml) runs on pull requests, main pushes and manual dispatch. It checks locked dependencies, builds assets and runs PHPUnit against in-memory SQLite and an ephemeral MySQL 8.4 service. The MySQL job also compiles production caches and runs `php artisan app:production-check`. No deployment happens on push.

1. Provision a Linux host with PHP 8.4, Composer 2, required extensions, GNU tar, MySQL and a dedicated unprivileged deploy user. Create /var/www/duerecover/releases and shared/storage with app/private, app/public, framework/cache/data, framework/sessions, framework/views and logs below storage. Grant restricted shared write access to storage and bootstrap/cache for PHP and the deploy user. Install a reviewed executable copy of [deploy.sh](../scripts/deploy.sh) as /var/www/duerecover/deploy.sh. Maintain that copy separately.
2. Create protected shared/.env under the same root. Set APP_ENV=production, APP_DEBUG=false, a stable unique APP_KEY, HTTPS APP_URL, MySQL credentials and database or Redis session, queue and cache drivers. Use a unique cache prefix. Configure a real password reset mail transport. Keep secrets and cached config outside the web root. Point the site at current/public and configure HTTPS, PHP-FPM, a supervised queue worker and the [minute scheduler](communications.md).
3. Protect main and the GitHub production environment with branch restrictions and required reviewers. Set environment variable DEPLOY_TARGET to user@hostname and secrets DEPLOY_KEY and DEPLOY_KNOWN_HOSTS to a restricted SSH private key and independently verified host key entry. Use a staging host for rehearsal. Never paste secrets into workflow inputs.
4. Back up the database, confirm compatibility with the previous release and assess index build time and locks on a representative copy. Select main in Run workflow and enable deploy. After both jobs pass, the workflow rebuilds assets and streams tracked application paths and assets over SSH. The host installs production dependencies, compiles caches, checks settings and MySQL connectivity, migrates, atomically switches current and requests queue restart.
5. Check /up, login, dashboard, failed jobs, scheduler and provider logs. Reload PHP-FPM as required for OPcache. The preflight does not verify service health, backup integrity, TLS routing or secrets with providers. Monitor latency, error rates, queue age, delivery failures and disk usage. Retain the previous release until verified.

For recovery, stop affected workers and writes. If the schema remains compatible, make a temporary symlink to the previous release and use GNU mv -Tf to replace current, then reload PHP and restart workers. Otherwise restore a verified backup under maintenance and reconcile later payments and webhook events before reopening. A failed deployment can leave applied migrations or a switched release. There is no automatic database rollback. Retire old releases securely because config caches contain secrets.

## Customer invoice payments

See [the customer portal guide](invoice-payments.md) for separate merchant credentials, signed callbacks, partial receipts and review exceptions. Invoice checkout history locks edits. Keep customer receipts separate from SaaS subscription payments.

## Workflow operations

Check the 15-minute workflows:run entry after migration. Monitor the scheduler exit status, last run timestamps and database lock duration. Review the [workflow operating guide](workflows.md) before enabling rules.

## Accounting sync

Keep the workspace binding unset until provider grants, storage encryption and the target company are verified. Review the [accounting runbook](accounting.md) for scheduler and exception handling. Back up the application key and source records before rollback. Dropping the integration tables removes token rotation, links and run history while imported invoices and payments remain.

## Payment plans

The migration changes invoice balance calculations. Deploy the application and worker updates together. Review policy limits before allowing discounts. Restore a consistent backup if rollback is necessary. See [negotiation controls](negotiations.md).

## Phase 32 · Commercial readiness

After migrations and cache compilation, run the [commercial release checks](launch-readiness.md) separately for each selected billing provider. The infrastructure check now rejects URL paths, credentials, query strings and fragments.
