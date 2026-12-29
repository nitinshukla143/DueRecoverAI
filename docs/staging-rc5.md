# DueRecover AI rc.5 staging deployment

Use this guide for a **new, private installation with fictional records**. The application is pinned to [v1.0.0-rc.5](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.5), commit `8464b98`. The staging templates were published after the application ZIP. Download both as described below. Existing installations should start at [Updating staging](#11-updating-staging).

[Environment template](../.env.staging.example) · [System cron file](../scripts/duerecover-staging.cron) · [Supervisor program](../scripts/duerecover-staging.conf) · [Variable inventory](environment.csv) · [All nine accounts](#6-create-the-nine-role-accounts)

## 1. Prepare the host

These commands assume Ubuntu with SSH, a non-root deployment user with sudo, Nginx, PHP-FPM running as www-data, MySQL on the same host and the default Supervisor include directory. Start with 2 vCPUs, 4 GB RAM and 40 GB SSD for functional testing. Measure real load before sizing production.

- Point the staging DNS record at this host. Replace `staging.example.com` throughout. Restrict access with a VPN or IP allowlist **before** exposing the site or creating the administrator. Keep MySQL private. Give staging its own storage, application key, credentials and cache.
- Provision PHP 8.4 CLI and FPM, Composer 2 and MySQL 8.4 through your approved repositories or host. Ubuntu defaults may differ. Install cron, Supervisor, unzip, curl, Nginx and PHP extensions. After configuring a PHP 8.4 repository, for example, run the following.

```bash
sudo apt update
sudo apt install nginx supervisor cron unzip curl openssl \
  php8.4-cli php8.4-fpm php8.4-mysql php8.4-mbstring php8.4-xml \
  php8.4-curl php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath php8.4-gmp
php -v
php -m
composer --version
mysql --version
command -v php8.4
```

Check that CLI and FPM both use 8.4. Enable PCNTL for CLI workers. For imports, a starting point is 512M memory, 25M upload, 30M POST, 120 seconds execution and input time, and 5000 input variables. Disable display_errors and enable log_errors. Restart PHP-FPM after editing its configuration. Adjust the PHP path, socket and service user in every example if your host differs.

## 2. Get the application and templates

Use a fresh directory. The compiled asset includes the frontend. Automatic GitHub source ZIPs require a separate Node build.

```bash
set -e
umask 027
sudo install -d -o "$USER" -g www-data -m 2750 /var/www/duerecover-staging
cd /var/www/duerecover-staging
test ! -e artisan && test ! -e .env || exit 1
assets=https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5
work=$(mktemp -d)
curl -fsSL "$assets/DueRecoverAI-v1.0.0-rc.5.zip" -o "$work/app.zip"
echo "76d2acdfd393b39670fca42b58b209a13eb4362a0f3eba85a963752e2c9ff9b2  $work/app.zip" | sha256sum -c -
unzip -q "$work/app.zip"
test -f public/build/manifest.json
curl -fsSL "$assets/DueRecoverAI-rc.5-staging-kit.zip" -o "$work/kit.zip"
curl -fsSL "$assets/staging-kit.sha256" -o "$work/staging-kit.sha256"
(cd "$work" && mv kit.zip DueRecoverAI-rc.5-staging-kit.zip && sha256sum -c staging-kit.sha256)
unzip -q "$work/DueRecoverAI-rc.5-staging-kit.zip" -d "$work/kit"
cp "$work/kit/.env.staging.example" .env
cp "$work/kit/scripts/duerecover-staging."{cron,conf} scripts/
chmod 640 .env
```

The following commands assume this same project directory. Use a fresh SSH session if a command fails under set -e. Do not run the SQLite demo launcher or a general seeder on this installation.

## 3. Create a dedicated MySQL database

Run `sudo mysql` on the database host. Use a unique random password from your password manager in both MySQL and the server's private .env. The fixture checks the database suffix. Keep the migration account scoped to this database.

```sql
CREATE DATABASE duerecover_staging_access_demo
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'duerecover_stage'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_RANDOM_PASSWORD';
GRANT ALL PRIVILEGES ON duerecover_staging_access_demo.*
  TO 'duerecover_stage'@'127.0.0.1';
EXIT;
```

```bash
mysql -h 127.0.0.1 -u duerecover_stage -p duerecover_staging_access_demo
```

Exit with `exit`. Managed MySQL requires the assigned hostname, permitted client host and provider TLS settings. If the host cannot supply an empty database ending in `_access_demo`, provision a separate test instance. Never rename or clear a working database for this fixture.

## 4. Configure the private environment

Edit `.env` on the server. Never commit this file or paste it into a ticket. Check the host service environment for inherited credentials and overrides, especially DB_URL and MAIL_URL.

| Setting | Staging value |
| --- | --- |
| APP_ENV, APP_DEBUG | staging, false |
| APP_URL | HTTPS origin without a trailing slash |
| PUBLIC_BUSINESS_NAME, PUBLIC_SUPPORT_EMAIL | Staging operator and monitored address, or leave blank |
| APP_KEY | Blank until the one-time generation below |
| DB_CONNECTION, DB_HOST, DB_PORT | mysql, 127.0.0.1, 3306 |
| DB_DATABASE, DB_USERNAME | duerecover_staging_access_demo, duerecover_stage |
| DB_PASSWORD | Unique database secret, quoted as needed |
| SESSION_DRIVER, CACHE_STORE, QUEUE_CONNECTION | database for all three |
| SESSION_ENCRYPT, SESSION_SECURE_COOKIE, SESSION_HTTP_ONLY | true for each, with SameSite lax and SESSION_DOMAIN=null |
| DB_QUEUE, DB_QUEUE_RETRY_AFTER, PRIORITY_QUEUES | default, 90, false |
| SUPER_ADMIN_IDS | Empty |
| MAIL_MAILER | array discards email until a private capture service is configured |
| Live integrations | Keep secrets, provider IDs, workspace mappings and webhook keys empty. Keep live switches off. |

For verification links and password resets, use a private SMTP capture service such as Mailpit bound to loopback. Set its actual host, port, scheme and credentials. Do not use a production relay. For local Mailpit with no authentication, use the settings below.

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_SCHEME=null
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="noreply@example.test"
MAIL_FROM_NAME="${APP_NAME}"
```

Protect the capture inbox because messages can grant account access. Leave backup automation disabled until storage and encryption are configured. Take isolated host snapshots in the meantime.

## 5. Install and migrate

Run Composer as the deployment user. Use the lockfile. Generate the key once and store it securely with the backup.

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
php artisan config:clear --no-interaction
php artisan key:generate --no-interaction
php artisan env --no-interaction
php artisan config:show database.connections.mysql.database --no-interaction
```

Stop unless these identify staging and the designated empty database. Then run the migrations.

```bash
php artisan migrate --force --no-interaction
php artisan migrate:status --no-interaction
```

## 6. Create the nine role accounts

Before any registration, run this once in a private interactive SSH terminal.

```bash
php artisan app:access-demo
```

This is the exception to non-interactive setup. The command refuses non-interactive execution, existing users, configured administrator IDs or an unsuitable environment or database. Supply **nine unique passwords of 14–72 bytes each** at hidden prompts. Save them in a password manager. No passwords are shipped, printed or emailed. Keep the test administrator restricted to approved testers.

| Login | Role | Check after signing in at /login |
| --- | --- | --- |
| admin@example.test | Platform administrator | Open /admin and user management. Team membership is separate. |
| owner@example.test | Business owner | Manage Access Studio, invite members and change roles. |
| manager@example.test | Collections manager | Assign, review and resolve cases. Membership changes should fail. |
| agent@example.test | Collection agent | Add notes and escalate assigned cases. Unassigned cases should be hidden. |
| accountant@example.test | Accountant | Check balances, verified receipts and purchase orders. |
| sales@example.test | Sales | Add customers and check balances. Receipt history should be hidden. |
| inventory@example.test | Inventory | Check stock and orders. Invoice balances should be hidden. |
| support@example.test | Support | Check tickets and invoice balances. Receipt history should be hidden. |
| reviewer@example.test | Custom reviewer | Check stock and receipts. Invoice balances should be hidden. |

Use separate browser profiles. Confirm Access Studio, Fictional buyer, invoice ACCESS-01 for USD 150, receipt ACCESS-PAY for USD 50, USD 100 outstanding, the assigned case, PRINT stock and the sample import ticket. If prompted, verify email through the private inbox.

For an additional customer, use `/register?customer=1` with a fictional address you can verify. Open `/my-invoices`, save an authorized private invoice link and verify unrelated invoices remain inaccessible. The sample buyer record alone has no login.

## 7. Set permissions, cache and configure HTTPS

```bash
sudo chgrp -R www-data .
sudo chmod -R g+rX,o-rwx .
sudo chmod -R g-w .
sudo chmod 640 .env
sudo chmod -R ug+rwX storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2770 {} +
sudo -u www-data /usr/bin/php8.4 artisan config:cache --no-interaction
sudo -u www-data /usr/bin/php8.4 artisan route:cache --no-interaction
sudo -u www-data /usr/bin/php8.4 artisan view:cache --no-interaction
```

Keep source files owned by the deployer. PHP needs write access to storage and bootstrap/cache only. Protect cached configuration as carefully as .env. On hosts with separate service users, grant the corresponding group access. Run cache rebuilds and runtime tasks consistently as the runtime user.

Create `/etc/nginx/sites-available/duerecover-staging` behind the private network restriction. Expose only public/. Replace the hostname and socket.

```nginx
server {
    listen 80;
    server_name staging.example.com;
    root /var/www/duerecover-staging/public;
    index index.php;
    client_max_body_size 30M;
    add_header X-Content-Type-Options nosniff always;
    add_header X-Robots-Tag "noindex, nofollow" always;
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known).* { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/duerecover-staging /etc/nginx/sites-enabled/duerecover-staging
sudo nginx -t
sudo systemctl reload nginx
```

Provision trusted TLS and redirect HTTP to HTTPS before login. For a private hostname use provider-managed TLS, DNS validation or a trusted internal CA. Where HTTP validation is permitted, install Certbot and its Nginx plugin and run `sudo certbot --nginx -d staging.example.com`. Keep the application private. Verify the HTTPS certificate, redirect, cookie flags and `curl -fsS https://staging.example.com/up` from an authorized host. A noindex header does not restrict access.

## 8. Install the queue worker

Review the [Supervisor file](../scripts/duerecover-staging.conf). It starts one database worker on default with a 60-second timeout, one attempt unless a job overrides it, and an hourly restart. The 90-second reservation must exceed job and worker timeouts.

```bash
sudo systemctl enable --now supervisor cron
sudo install -o root -g root -m 0644 scripts/duerecover-staging.conf /etc/supervisor/conf.d/duerecover-staging.conf
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

Expect `duerecover-staging-worker:duerecover-staging-worker_00` to be RUNNING. Check storage/logs/worker.log if startup fails. If priority queues are enabled later, provision urgent, default and reports workers first. See [queue lanes and job inventory](environment.md#queued-jobs).

## 9. Install one scheduler

Verify all provider settings before starting automation. Use one scheduler host. The [system cron template](../scripts/duerecover-staging.cron) includes the www-data user field. The destination filename has no extension.

```bash
sudo -u www-data /usr/bin/php8.4 artisan schedule:list --no-interaction
sudo install -o root -g root -m 0644 scripts/duerecover-staging.cron /etc/cron.d/duerecover-staging
```

For a hosting panel or user crontab, skip that installation and schedule the following **instead** under the runtime account. In a panel select every minute and omit the five stars. Adjust absolute paths.

```cron
* * * * * cd /var/www/duerecover-staging && /usr/bin/php8.4 artisan schedule:run --no-interaction >> storage/logs/scheduler.log 2>&1
```

Do not also run schedule:work. Rotate scheduler.log. Laravel handles [all scheduled tasks](environment.md#scheduler-entries), including reminders, voice, mobile delivery, reconciliation, finance monitoring, cleanup and worker probes. Use a host with persistent process support for queues.

## 10. Validate operations and workflows

After 5–10 minutes run the following from the application directory.

```bash
sudo supervisorctl status
sudo -u www-data /usr/bin/php8.4 artisan queue:failed --no-interaction
sudo -u www-data /usr/bin/php8.4 artisan app:monitor-operations --no-interaction
sudo tail -n 40 storage/logs/scheduler.log storage/logs/worker.log
```

Expect Scheduler, No failed jobs, Report queue current and Worker default to say OK. If stale, check cron ownership, PHP binary, cached environment, worker log and queue name. Submit an Analytics export and verify download. Investigate failures before retrying jobs that may move money or send messages. The production checker deliberately flags APP_ENV=staging. Do not switch modes to silence it.

- Test registration, verification, password resets, MFA, passkeys, suspension and session revocation. Check each role above and a second owner for isolation.
- Import CSV and Excel invoices, generate PDFs and record partial payments. A promise must not reduce a balance. Check disputes, opt-outs, duplicate reminders, assignments, escalations and internal notes.
- Repeat the [84-second walkthrough](walkthrough.md#current-84-second-product-tour) with a separate item. Buy ten at USD 20, sell three at USD 50 and receive USD 50. Expect seven left, USD 140 stock, USD 90 gross profit and USD 100 outstanding.
- Check currency totals, cash forecasts, general ledger, customer portal, analytics and exports. Exercise pagination with 1,000 customers, 10,000 invoices and 10,000 products. Measure concurrent sessions, report memory and worker backlog.
- Enable one sandbox integration at a time using [provider configuration and callback paths](environment.md). Use Stripe and Razorpay test credentials and separate signing secrets. Verify success, failure, partial payment, duplicate callbacks, cancellation, refund and reconciliation. Keep webhook signature validation enabled and expose only required endpoints. Leave live messaging, banking, payouts and collection disabled.
- Confirm backup restoration and rollback before sign-off. Follow the [acceptance checklist](launch-readiness.md#private-staging-decision). Staging success alone does not authorize production.

## 11. Updating staging

Back up the database, encrypted files and existing key. Prepare new source and locked dependencies in a separate release directory. Review migrations for compatibility and locking. Pause the scheduler and stop Supervisor workers after allowing active jobs to finish. Put the old app into maintenance mode before replacing files. Preserve .env, APP_KEY, private storage and the correct database. Do not rerun the fixture or generate a new key.

```bash
php artisan down --no-interaction
# Switch to the prepared release and its project directory here.
php artisan migrate --force --no-interaction
sudo -u www-data /usr/bin/php8.4 artisan config:cache --no-interaction
sudo -u www-data /usr/bin/php8.4 artisan route:cache --no-interaction
sudo -u www-data /usr/bin/php8.4 artisan view:cache --no-interaction
php artisan up --no-interaction
sudo supervisorctl start 'duerecover-staging-worker:*'
```

Resume the single scheduler, verify /up and repeat the heartbeat and login checks. For configuration-only updates, rebuild cached configuration and run `php artisan queue:restart --no-interaction` as the runtime user. If an upgrade fails, keep traffic paused, restore the previous compatible release and recover data from the verified snapshot when necessary. Retire the demo instance and its accounts after testing. Never promote the fixture database to production.

Further reading includes [Laravel deployment](https://laravel.com/docs/13.x/deployment), [queues](https://laravel.com/docs/13.x/queues), [scheduling](https://laravel.com/docs/13.x/scheduling), [Supervisor configuration](https://supervisord.org/configuration.html) and [Ubuntu cron](https://manpages.ubuntu.com/manpages/noble/en/man8/cron.8.html).
