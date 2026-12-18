# DueRecover AI

A payment follow-up tool for businesses working across currencies and time zones. Phase 4 connects invoices and verified receipts to multilingual drafts, customer reply review, promises and disputes. Select either scenario to see how a promise differs from a verified receipt. The sample is fictional and changes nothing in the database.

## Run locally

Use PHP 8.4 with PDO MySQL, SQLite, GD, ZIP, XML and mbstring, Composer 2, MySQL 8 and a current Node.js with npm. This build was tested with Node 26.

1. Run `composer install`. For a new checkout only, copy `.env.example` to `.env` and run `php artisan key:generate`. Preserve existing keys.
2. Create an empty MySQL database with `CREATE DATABASE due_recover CHARACTER SET utf8mb4;` if it does not already exist. Configure DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env for a local account with access to that schema. Switching drivers does not transfer SQLite data.
3. Run `php artisan migrate`, then `npm ci` and `npm run build`.
4. Run `php artisan serve` and visit [the preview](http://127.0.0.1:8000). For asset changes run `npm run dev` in another terminal.

## Try the account flow

1. Choose **Create your workspace** on the homepage. Register with a unique email and a password of at least 10 characters within 72 bytes.
2. Enter your business name and currency. Confirm the suggested time zone and language preference. The interface currently uses English.
3. Open **Explore sample data** to see fictional balances. Exit the sample to return to your empty workspace. Use **Business settings** from the sidebar or mobile workspace menu to change defaults.
4. Toggle the theme with the half-circle button. Sign out, then sign back in to confirm settings persist.

For password recovery, set APP_URL to the exact origin you open, for example `http://127.0.0.1:8000`. Run `php artisan config:clear` after changing cached settings. With MAIL_MAILER=log, the reset notification appears in the private Laravel log. Use the link locally and never include it in evidence. Configure a real mail transport and HTTPS origin before public use.

## Phase 3 walkthrough

For an existing checkout run `composer install`, `php artisan migrate` and `npm run build`. Use an isolated workspace for demos. Existing organization-based data is untouched and excluded.

1. Open **Customers** and save a name and email. Choose **New invoice** next to the customer.
2. Enter a unique number, description, dates and total. The invoice keeps the workspace currency used when created.
3. Open the invoice and record only confirmed receipts. Each needs its own reference. A partial receipt leaves the rest outstanding. The first receipt locks invoice edits. There is no reversal screen.
4. Choose **Download PDF** for the current statement. Return to **Overview** to see totals, ageing and the six earliest open invoices.
5. For bulk entry open **Import invoices**. Download the template or see [the import guide](docs/receivables.md).

## Phase 4 walkthrough

For existing checkouts run `php artisan migrate`. Open **Invoices → an invoice → Recovery assistant**. Draft a reminder or paste a fictional reply. Review the suggestion and confirm the promised amount, date or dispute. Use **Recovery** to see activity across invoices. No message is sent.

Without a key the application uses eight local templates, basic dispute keywords and manual promise entry. To enable model-backed requests set `OPENAI_API_KEY` in the private .env file and run `php artisan config:clear`. The default `OPENAI_MODEL` is `gpt-4.1-mini`. Keep the key out of screenshots and Git. Read the [recovery guide](docs/recovery.md) for data handling, review rules and a provider smoke test.

## Verify

Run `php artisan test --compact` with the default in-memory SQLite test settings. Keep test databases separate from development and production. Check MySQL with `php artisan migrate:status`. Run `composer audit` and `npm audit` when updating dependencies.

See [architecture and roadmap](docs/architecture.md) and the [Codex evidence pack](codex-evidence/README.md). Outbound delivery and payment gateway reconciliation are pending.
