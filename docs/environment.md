# DueRecover AI environment, cron and queues

[Variable inventory](environment.csv) · [Example settings](../.env.example) · [Launch checks](launch-readiness.md)

The CSV lists 147 example settings including three commented options, followed by 83 additional overrides referenced in config/*.php. Filter by Area for a particular service. The example column shows template values only. Keep advanced overrides unset unless the host requires them. A blank field does not mean a required credential is available.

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
| SaaS subscriptions | POST /webhooks/billing/stripe or /webhooks/billing/razorpay. Configure matching recurring price or plan IDs for all five paid tiers. |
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

## All 14 scheduler entries

[Schedule source](../routes/console.php). Times are UTC. Polling frequency differs from the owner’s local delivery time.

| Frequency | Entry | Work |
| --- | --- | --- |
| Every minute | reminders:dispatch | Queue due reminders |
| Every minute | voice:dispatch | Scheduled closure, not an Artisan command. Queue up to 100 due calls and escalate stale calls. |
| Every 5 minutes | agency:collect | Process eligible recurring charges |
| Every 5 minutes | bank:sync | Queue due TrueLayer feeds and pending tasks. Normal refresh eligibility is six hours. |
| Every 5 minutes | plans:notify | Queue opted-in cash plan alerts |
| Every 15 minutes | workflows:run | Evaluate enabled collection rules |
| Every 15 minutes | agency:collect --reconcile | Recheck recurring payment outcomes |
| Every 15 minutes | cfo:reports | Generate due weekly or monthly reports by workspace time |
| Every 15 minutes | finance:monitor | Run enabled daily reviews and maintain summary delivery states |
| Every 30 minutes | accounting:sync | Import configured accounting changes |
| Hourly at :00 | agency:rebill | Check agency billing cycles |
| Hourly at :00 | payments:reconcile | Review payment and refund outcomes |
| Hourly at :20 | bank:reconcile | Match transactions and check settlements |
| Daily at 03:15 | bank:global | Refresh eligible Plaid and GoCardless sources. Setu is excluded. |

## All five queued jobs

| Job | Trigger |
| --- | --- |
| [DeliverReminder](../app/Jobs/DeliverReminder.php) | reminders:dispatch for reviewed email or WhatsApp reminders |
| [PlaceVoiceCall](../app/Jobs/PlaceVoiceCall.php) | voice:dispatch for scheduled calls |
| [SyncBankFeed](../app/Jobs/SyncBankFeed.php) | bank:sync or the bank feed controller |
| [DeliverPlanAlert](../app/Jobs/DeliverPlanAlert.php) | PlanAlerts for owner notifications |
| [DeliverFinanceSummary](../app/Jobs/DeliverFinanceSummary.php) | FinanceMonitor for each selected summary channel |

Each class sets one attempt. Use `php artisan schedule:list --no-interaction` to inspect timings and `php artisan queue:failed --no-interaction` to inspect failures. Check worker status, pending jobs, logs and application delivery history. A schedule listing alone cannot confirm the server cron is running. Before replaying a failed job, verify the provider outcome and the application record to avoid duplicate side effects.
