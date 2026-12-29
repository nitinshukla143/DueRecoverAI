# DueRecover AI environment, cron and queues

[Deploy rc.5 to private staging](staging-rc5.md) · [Nine test logins](staging-rc5.md#6-create-the-nine-role-accounts) · [Cron and worker setup](staging-rc5.md#8-install-the-queue-worker)

[Variable inventory](environment.csv) · [Example settings](../.env.example) · [Launch checks](launch-readiness.md)

The CSV lists 172 example settings including commented options, followed by 83 additional overrides referenced in config/*.php. Filter by Area for a particular service. The example column shows template values only. Keep advanced overrides unset unless the host requires them. A blank field does not mean a required credential is available.

## Local MySQL setup

Use PHP 8.4 CLI, Composer, the [project prerequisites](../README.md#run-locally) and a provisioned MySQL database. Only create .env if it does not exist. Keep the existing APP_KEY for an existing database. Generating another key can make stored credentials unreadable.

```sh
test -f .env || cp .env.example .env
```

Set these values in the private file. Replace the sample connection details with the database host, port, schema and application user created in your hosting panel. Quote values containing spaces or a hash.

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=due_recover
DB_USERNAME=duerecover_app
DB_PASSWORD="replace-with-the-database-password"
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=log
```

For a brand-new installation with an empty APP_KEY, run `php artisan key:generate --no-interaction` once. After configuring the database run `php artisan config:clear --no-interaction` and `php artisan migrate --no-interaction` on the intended local database. Migrations provide the session, cache, lock, jobs and failed job tables. Keep external secrets blank for simulation. Log mail can contain message data, so use fictional records locally. The disposable release walkthrough has its own launcher and does not require provider keys.

## Production changes

Use APP_ENV=production, APP_DEBUG=false, LOG_LEVEL=warning, APP_URL set to your HTTPS root, PUBLIC_BUSINESS_NAME and PUBLIC_SUPPORT_EMAIL. Use SESSION_ENCRYPT=true, SESSION_SECURE_COOKIE=true, SESSION_HTTP_ONLY=true and SESSION_SAME_SITE=lax. Production forces encryption and secure HTTP-only cookies. Keep SESSION_DOMAIN=null unless you have reviewed cross-host cookie scope. Set MAIL_MAILER=smtp, the provider's SMTP connection and verified sender for password resets. Use a separate database user and a stable deployment key. Keep secrets outside Git and out of VITE_* variables. Serve only public/.

Follow the [release checks](launch-readiness.md). With built assets and production configuration in place, run `php artisan app:production-check --no-interaction` before migrations. After approved migrations, cache configuration and check the chosen commercial provider with `php artisan app:launch-check --provider=stripe --no-interaction` or substitute razorpay. The commercial check requires live billing configuration, SMTP, cached configuration and no failed jobs. Add --ai if required. The optional --verify flag contacts the provider. A local demo does not need commercial credentials.

## Where integrations connect

Use the actual provider account and the intended internal workspace ID. Match sandbox credentials with sandbox resources. Blank live switches alone do not disable every integration. Leave unused credentials and workspace mappings unset. Test with fictional data before enabling any automated delivery, collection, refund or payout.

| Feature | Setup and callback path relative to the HTTPS root |
| --- | --- |
| OpenAI | Use a project API key and model ID for the optional AI features. Local templates work without a key. |
| Email and WhatsApp | [Delivery](communications.md) and [inbox](inbox.md). Meta verification uses GET /webhooks/inbox/whatsapp and events use POST on the same path. Postmark sends POST /webhooks/inbox/email. |
| Prepaid communications | COMMUNICATION_CREDITS_ENABLED defaults to false. CREDIT_RAZORPAY_ACCOUNT_ID identifies the Razorpay merchant. [Configure billing events and workers](billing.md#prepaid-communications) before enabling. |
| SaaS subscriptions | POST /webhooks/billing/stripe or /webhooks/billing/razorpay. Configure monthly IDs for all five paid tiers. Optional STRIPE_<TIER>_ANNUAL_PRICE and RAZORPAY_<TIER>_ANNUAL_PLAN entries enable [annual checkout](billing.md#annual-billing-and-plan-changes) per tier. |
| Invoice merchant | [Invoice payments](invoice-payments.md). Use INVOICE_* credentials and separate POST /webhooks/invoices/stripe or /webhooks/invoices/razorpay. |
| Agency billing and transfers | [Recurring payments](recurring-payments.md), [payouts](agency-revenue.md) and [payment review](payment-review.md). Use POST /webhooks/agency/stripe and /webhooks/agency/razorpayx with separate signing secrets. |
| Accounting | [OAuth and company bindings](accounting.md). Authorize each company before enabling scheduled imports. |
| Voice | [Twilio setup](voice.md). The app builds POST /webhooks/voice/{call}/{step} per call. Do not register the literal placeholders. |
| Banks | [TrueLayer](bank-feeds.md) uses GET /bank/feeds/callback and POST /webhooks/bank/truelayer. [Other bank sources](global-banking.md) require authorized account identifiers. |
| Owner alerts | [Plan alerts](financial-scenarios.md) and [finance summaries](finance-assistant.md) use PLAN_* switches and distinct WhatsApp templates. Confirm recipient consent. |

## One scheduler and one worker

For local testing use two terminals from the project root. These commands process due work. Check the environment, external connections and existing scheduled records before starting.

```sh
php artisan schedule:work --no-interaction
```

```sh
php artisan queue:work database --queue=default --sleep=3 --tries=1 --timeout=60 --no-interaction
```

On a server replace schedule:work with **one** crontab line on one scheduler host. Use the deployment user, the real directory containing artisan and the PHP 8.4 CLI path from `command -v php`. In a hosting panel select every minute and paste only the command after the five stars. Rotate the log.

```cron
* * * * * cd /var/www/duerecover && /usr/bin/php artisan schedule:run --no-interaction >> storage/logs/scheduler.log 2>&1
```

Run a persistent worker under the host's process manager. Example Supervisor configuration for the database backend follows. Replace user and paths. Use a queue-capable host if persistent processes are unavailable.

```ini
[program:duerecover-worker]
directory=/var/www/duerecover
command=/usr/bin/php artisan queue:work database --queue=default --sleep=3 --tries=1 --timeout=60 --max-time=3600 --no-interaction
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=120
redirect_stderr=true
stdout_logfile=/var/www/duerecover/storage/logs/worker.log
```

For Redis change QUEUE_CONNECTION and the worker connection together. If you rename DB_QUEUE or REDIS_QUEUE change --queue too. Keep the reservation time above the worker and job timeout. Both drivers default to 90 seconds here. All processes need the same key, database, queue, configuration and shared cache for locks. After deployment or production environment changes run `php artisan config:cache --no-interaction` then `php artisan queue:restart --no-interaction`. The process manager must restart exited workers.

## Scheduler entries

[Schedule source](../routes/console.php). Times are UTC. Polling frequency differs from the owner’s local delivery time.

| Frequency | Entry | Work |
| --- | --- | --- |
| Every 5 minutes | worker-heartbeats | Dispatch a freshness probe to each configured lane. |
| Every 15 minutes | app:monitor-operations | Check freshness and failures. Log degraded checks. |
| Hourly | reports:prune | Expire reports and flag stalled work. |
| Daily 02:15 UTC when enabled | app:backup-database | Run an encrypted MySQL snapshot in the background. |
| Every minute | reminders:dispatch | Queue due reminders |
| Every minute | voice:dispatch | Scheduled closure, not an Artisan command. Queue up to 100 due calls and escalate stale calls. |
| Every 5 minutes | agency:collect | Process eligible recurring charges |
| Every 5 minutes | bank:sync | Queue due TrueLayer feeds and pending tasks. Normal refresh eligibility is six hours. |
| Every 5 minutes | plans:notify | Queue opted-in cash plan alerts |
| Every 15 minutes | workflows:run | Evaluate enabled collection rules |
| Every 15 minutes | agency:collect --reconcile | Recheck recurring payment outcomes |
| Every 15 minutes | cfo:reports | Generate due weekly or monthly reports by workspace time |
| Every minute | mobile:dispatch | Queue SendMobileAlert for active opted-in workspaces when VAPID is configured. Uses the default queue. |
| Hourly | invoices:automate | Issue agreed monthly invoices and eligible fees, then capture opted-in customer statements. Runs synchronously with overlap protection. See [invoice rules](invoice-payments.md#invoice-automation). |
| Hourly | sales:follow-up | Check up to 100 due proposal reminders on the default queue. Requires SALES_EMAIL_ENABLED=true and production SMTP over an HTTPS site. Preview with php artisan sales:follow-up --preview --no-interaction. |
| Hourly | retention:dispatch | Queue verified opt-in trial, failed-payment and return notices. Preview with php artisan retention:dispatch --preview --no-interaction. |
| Every 15 minutes | finance:monitor | Run enabled daily reviews and maintain summary delivery states |
| Every 30 minutes | accounting:sync | Import configured accounting changes |
| Hourly at :00 | agency:rebill | Check agency billing cycles |
| Hourly at :00 | payments:reconcile | Review payment and refund outcomes |
| Hourly at :20 | bank:reconcile | Match transactions and check settlements |
| Daily at 03:15 | bank:global | Refresh eligible Plaid and GoCardless sources. Setu is excluded. |

## Queued jobs

| Job | Trigger |
| --- | --- |
| [BuildAnalyticsExport](../app/Jobs/BuildAnalyticsExport.php) | User requests a PDF or Excel file in Analytics. |
| [WorkerHeartbeat](../app/Jobs/WorkerHeartbeat.php) | Scheduled probe for each queue lane. |
| [DeliverReminder](../app/Jobs/DeliverReminder.php) | reminders:dispatch for reviewed email or WhatsApp reminders |
| [PlaceVoiceCall](../app/Jobs/PlaceVoiceCall.php) | voice:dispatch for scheduled calls |
| [SyncBankFeed](../app/Jobs/SyncBankFeed.php) | bank:sync or the bank feed controller |
| [DeliverPlanAlert](../app/Jobs/DeliverPlanAlert.php) | PlanAlerts for owner notifications |
| [SendRetention](../app/Jobs/SendRetention.php) | One attempt per notice. Recheck consent and eligibility before sending. [Settings and recovery](billing.md#retention-campaigns) |
| [DeliverFinanceSummary](../app/Jobs/DeliverFinanceSummary.php) | FinanceMonitor for each selected summary channel |

Each class sets one attempt. Use `php artisan schedule:list --no-interaction` to inspect timings and `php artisan queue:failed --no-interaction` to inspect failures. Check worker status, pending jobs, logs and application delivery history. A schedule listing alone cannot confirm the server cron is running. Before replaying a failed job, verify the provider outcome and the application record to avoid duplicate side effects.

## Performance and operations

Install the migration before serving updated code and restart workers after configuration changes. The migration creates analytics_exports and indexes invoice payments by invoice/date, subscription events by subscription/time/ID and queued jobs by queue/reservation/availability. Plan index creation on large production tables during a suitable maintenance window.

### Caching and queue priorities

- Existing database cache and queue settings remain supported. ADMIN_INSIGHTS_CACHE_SECONDS=60 caches Super admin revenue and activation aggregates for one minute. Default 0 disables this cache and 300 is the maximum. Operational checks and customer balances bypass it.
- To use Redis, provision a private Redis service and install PhpRedis for both web and CLI PHP. Configure REDIS_CLIENT=phpredis, REDIS_HOST, REDIS_PORT, REDIS_PASSWORD and separate cache/queue databases. Set CACHE_STORE=redis. QUEUE_CONNECTION=redis is optional. Isolate each environment with separate databases and prefixes. Drain old queues before switching backends. Refresh config and restart workers together. Verify connectivity, queue durability and cache eviction policy before launch.
- PRIORITY_QUEUES defaults to false. Before enabling, provision workers that cover urgent, default and reports. Urgent carries reminders and voice calls. Reports handles file generation. Other jobs retain the configured default. For a database installation with the standard queue name, examples follow.

```bash
php artisan queue:work database --queue=urgent,default --sleep=2 --tries=1 --timeout=60 --max-time=3600 --no-interaction
php artisan queue:work database --queue=reports --sleep=3 --tries=1 --timeout=60 --max-time=3600 --no-interaction
```

Supervise both processes. For Redis replace database with redis. Keep retry_after above the longest timeout. If urgent volume starves default, dedicate a default worker. Drain named queues before turning priorities off.

### Reports and monitoring

Queued files use data at worker execution time and the selected currency, history and forecast. Up to two active requests per workspace are allowed. Local private storage must be durable and shared by web, worker and scheduler hosts. Keep storage/app/private outside public paths. Reports expire after 24 hours from request. Hourly cleanup deletes expired files and flags requests stalled for two hours. Background execution still loads the report dataset into memory. Benchmark large workspaces before increasing concurrency.

Super admin → Operations shows recent reminder scheduler success, worker freshness, failed jobs, stalled reports and backup freshness when enabled. Allow a heartbeat cycle after startup. Run `php artisan app:monitor-operations --no-interaction` from an independent monitor. Exit code 1 indicates degraded checks. Alert on missed checks as well as failures because a stopped scheduler cannot alert on itself. The freshness threshold is 15 minutes for scheduler and worker probes and 26 hours for enabled backups. Dispatch latency is included. No external paging is configured.

### Encrypted MySQL snapshots

Backups default off. On the scheduler host provide Bash, mysqldump, gzip and OpenSSL with streaming CMS AES-256-GCM support. Use a dedicated backup account. Set BACKUP_MYSQL_OPTIONS to an absolute path to a private 0600 MySQL client options file with a [client] section targeting the same server as Laravel. The database name comes from Laravel. Set BACKUP_PUBLIC_CERTIFICATE to the absolute path of the backup recipient's PEM public certificate. Keep the matching private key off the application host. Set BACKUP_DIRECTORY to an existing 0700 directory outside the web root, preferably a dedicated mounted backup volume. Keep all keys and client settings outside Git.

Set DATABASE_BACKUPS_ENABLED=true only after provisioning. Rebuild cached configuration and run `php artisan app:backup-database --no-interaction` manually before relying on the daily schedule. The command streams a consistent transactional dump through gzip and encrypted CMS, then renames a successful file. The task uses a 90-minute process timeout. Avoid concurrent schema changes. Store copies off-site, monitor space and configure retention externally. No automatic deletion of historical backups is enabled.

On an isolated restore host, create an empty disposable database, set the variables below to verified paths and use a client profile pointing only at the restore server. Never target the production schema.

```bash
set -o pipefail
openssl cms -decrypt -binary -inform DER -in "$SNAPSHOT" -inkey "$RECOVERY_KEY" -recip "$RECIPIENT_CERT" | gzip -dc | mysql --defaults-file="$RESTORE_OPTIONS" "$EMPTY_RESTORE_DB"
```

Verify tables, row counts, payment totals and checksums. Rehearse recovery with the correct application key and separately backed-up files. These snapshots cover the application database only. They exclude Redis, environment files, private storage and server configuration.

## Account security

Run `php artisan migrate --no-interaction` before serving the updated application. Preserve APP_KEY and back it up securely. It protects enrolled secrets. Keep server clocks synchronized, use HTTPS and secure cookies, and verify that the displayed IP matches the client before configuring any network restriction behind a proxy. Use shared server-side sessions and an atomic lock-capable shared cache on multi-node installations. No additional environment variable or worker is required.

1. In the workspace open **Account security**. Enter your password and select **Set up authenticator**. Add the private key manually in a time-based authenticator using SHA-1, six digits and 30 seconds. Enter the current code and password within ten minutes. Restart setup if interrupted. Confirmation replaces email sign-in codes and ends other sessions.
2. Save all eight case-sensitive recovery codes offline immediately. One recovery code can replace one app code. Wait for a fresh app code after each use. A sign-in challenge allows one submitted code within five minutes. Replace the entire set before running out. A password reset ends sessions and preserves the authenticator and network restrictions. If the phone is lost, use a recovery code to sign in and another to disable the old authenticator before reenrolling. There is no self-service bypass if both are lost.
3. Leave allowed networks blank for dynamic connections. Otherwise include your current address among up to 20 IPv4, IPv6 or CIDR entries. These apply across your workspaces. A recovery code cannot override network restrictions. Retain access to an approved network.
4. Review the latest 30 account events. A new browser and IP combination after a previous sign-in, three failures within 15 minutes, blocked access and recovery use can trigger review flags. These are in-app indicators. If you see unknown activity, revoke sessions and reset your password. Revocation blocks subsequent protected requests. Session activity is approximate and may include closed tabs until expiry.

The existing scheduler invokes `security:prune` daily at midnight in scheduler time. It removes events older than 90 days and session markers inactive longer than seven days or session lifetime plus a day, whichever is longer. Check `php artisan schedule:list --no-interaction` and monitor the scheduler. Events contain IP addresses and browser identifiers. Restrict database and backup access accordingly.

## Retention and growth

No new environment variable, migration or queue is needed. The existing hourly retention:dispatch schedule and SendRetention worker now cover a mid-trial guide. Preview counts with `php artisan retention:dispatch --preview --no-interaction`. Review opt-in wording and SMTP configuration before enabling RETENTION_EMAIL_ENABLED. Deploy web and workers together and restart long-running queue workers.

Verified owners who opted into billing reminders on their primary workspace can receive one guide with more than six and at most seven days left and an expiry reminder within the final three days. The normal pending checkout, consent, occasion deduplication, three-day spacing and delivery-time checks apply. The guide includes a workflow suggestion. No plan changes or charges happen automatically.

Billing compares customer count, monthly invoices and AI requests with the standard plans in catalog order. It suggests the first tier with usage below 80% on all three limits. Trials can see Free. Outside trials only higher-priced tiers are suggested. This comparison excludes agency bundles and does not assess feature requirements. Cancellation remains available alongside help and plan comparison.

In Super admin, lifetime gross sums recorded paid subscription events per workspace and currency before refunds or fees. The 30-day forecast estimates recurring monthly value for existing subscriptions at catalog prices. Annual plans contribute one monthly equivalent. Stopping plans contribute zero. Confirmed changes due in the window use the scheduled plan. No growth from new signups is assumed.

The local statistical model groups the opening paid cohort by provider and subscription age under or over 30 days (30 counts as established). Workspaces without paid access today count as lost. Estimated group churn is (lost + 1) / (opening + 2). The forecast adds value covered beyond day 30 to renewal value weighted by group retention. If any exposed group has fewer than ten opening workspaces, only the two renewal scenarios are shown. These are planning estimates. Groups include subscriptions that were not due for renewal, so they can understate renewal losses. Validate against actual renewals before making decisions. An existing admin cache may need to expire before new fields appear.

## Mobile dashboard

Build with npm run build and serve the public directory at the origin root over HTTPS or localhost. Serve /sw.js and /offline.js as JavaScript and /manifest.webmanifest as a web manifest. Allow service worker updates. The dashboard registers the worker on a real workspace visit. Use the browser Install option or Share → Add to Home Screen where supported. No additional environment settings, migration, cron or queue changes are required for this part.

- Quick invoice suggests a number and a due date 14 days from the workspace date. Review both before saving. The existing invoice form and server validation apply.
- Enable alerts from a visible owner dashboard. Grant browser permission. Checks run every 30 seconds and on returning to the dashboard. Increases in confirmed receipt or overdue invoice counts trigger a generic notification. Changes that cancel each other between polls can be missed. Browser alerts follow one workspace session at a time. They do not run after closing the dashboard.
- Save counts offline is optional. Only open, overdue and receipt counts and a timestamp are saved for the offline view. Anyone with access to the device can see these counts. The snapshot replaces any earlier one. The offline view rejects data older than 24 hours and removes expired data when opened. Clear saved counts manually on shared devices. Submitting the sign-out form also clears snapshot and alert state when JavaScript is active. Browser storage can persist after a session times out.
- With the worker installed, disconnect and revisit /dashboard to see the read-only fallback. No form submissions are queued. Reconnect to change data. Do not include signed-in responses, invoice links or payment requests in a CDN cache.
- Run node --test tests/Unit/mobile.test.mjs. Before rollout check installation on target Android and iOS devices, offline reopening, notification permission denial, lock-screen privacy and sign-out.

## Passkeys and Web Push

Use PHP 8.4 with curl, OpenSSL and mbstring. Run composer install, php artisan migrate --no-interaction, npm ci and npm run build. Serve the app at the exact origin configured in APP_URL, including the port. Use HTTPS or localhost. A different host, including a numeric loopback address, is not interchangeable with localhost. Keep APP_KEY stable. Passkeys are scoped to the relying party host. Use the main application origin for enrollment and sign-in.

### Passkeys

Open Account security, enter your current password and a fresh authenticator or recovery code if enabled, then choose Add passkey. The browser prompts for local user verification. Enrollment authorization lasts two minutes. A compatible browser needs native WebAuthn JSON conversion. Sign out and select Sign in with a passkey. Existing IP restrictions, session checks and configured second factors apply. Password sign-in remains available. Remove a lost passkey in Account security and revoke the missing device's sessions separately.

### Background alerts

The dashboard displays background controls when all three VAPID settings are present. For local preparation only, keep VAPID_SUBJECT blank to disable live dispatch. Preserve existing keys and skip generation if a pair already exists. Generate a separate matching pair per environment. The command below writes only to a new private file. Keep that file out of the repository, logs, evidence and shared folders.

    (umask 077; set -C; php -r 'require "vendor/autoload.php"; $k=Minishlink\WebPush\VAPID::createVapidKeys(); echo "VAPID_PUBLIC_KEY=".$k["publicKey"].PHP_EOL."VAPID_PRIVATE_KEY=".$k["privateKey"].PHP_EOL;' > "$HOME/.duerecover-vapid")

Load VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY into private environment configuration and set VAPID_SUBJECT to a monitored mailto URI or public HTTPS contact page. Preserve the pair across deployments. Clear cached config locally or rebuild production config and restart workers after changing settings. Keep the one-minute Laravel scheduler and default queue worker running. No extra cron entry is needed if schedule:run already runs each minute.

On the owner dashboard, enable background alerts and allow notifications. A subscription follows one workspace for that browser endpoint. The mobile:dispatch schedule checks active workspace sessions every minute through SendMobileAlert on the default queue. The baseline is the latest confirmed receipt ID and the overdue invoice count in workspace time. New receipt IDs and net increases in overdue count trigger generic encrypted notifications. Use one alert mode to avoid duplicates. Expired subscriptions are removed. Failed delivery can be attempted on a later scan. Revocation, sign-out and session inactivity stop new delivery. Already accepted notifications may still arrive. Re-enable after signing in again. Stop background alerts unregisters the browser and clears subscriptions for this session.

### Physical device checklist

Use a staging origin with HTTPS, a test account, fictional records and the intended browser. Install the app, register a passkey, sign out and verify device sign-in. Enable background alerts, close the app, record a small test receipt from a second session and verify one generic notification. Open it to check the dashboard. Stop alerts and repeat to confirm suppression. Check offline reopening and clear saved counts. Verify supported push endpoints before expanding the allowlist.

## Document storage

Apply the migrations with php artisan migrate --no-interaction. The document_versions table stores encrypted contents and acceptance records. Preserve APP_KEY separately from database backups. Titles, file type, customer and invoice IDs, timestamps and renewal dates remain queryable. Account for all versions and encryption overhead in database and backup capacity. Ensure PHP fileinfo is enabled, upload_max_filesize permits 2 MiB, and post_max_size and reverse proxy request limits allow multipart overhead. Provide sufficient MySQL packet capacity for the encrypted payload.

Verified account sharing uses existing email verification. Renewal reminders are computed in the owner dashboard. There is no additional scheduler, worker, storage bucket, dependency or environment key. Review the [document guide](invoice-payments.md#documents-and-electronic-signatures) before use.
