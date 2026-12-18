# DueRecover AI

A payment follow-up tool for businesses working across currencies and time zones. Phase 1 provides the MySQL workspace schema and a public Blade preview. Select either scenario to see how a promise differs from a verified receipt. The sample is fictional and changes nothing in the database.

## Run locally

Use PHP 8.4 with PDO MySQL and SQLite, Composer 2, MySQL 8 and a current Node.js with npm. This build was tested with Node 26.

1. Run `composer install`. For a new checkout only, copy `.env.example` to `.env` and run `php artisan key:generate`. Preserve existing keys.
2. Create an empty MySQL database with `CREATE DATABASE due_recover CHARACTER SET utf8mb4;` if it does not already exist. Configure DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env for a local account with access to that schema. Switching drivers does not transfer SQLite data.
3. Run `php artisan migrate`, then `npm ci` and `npm run build`.
4. Run `php artisan serve` and visit [the preview](http://127.0.0.1:8000). For asset changes run `npm run dev` in another terminal.

## Verify

Run `php artisan test --compact` with the default in-memory SQLite test settings. Keep test databases separate from development and production. Check MySQL with `php artisan migrate:status`. Run `composer audit` and `npm audit` when updating dependencies.

See [architecture and roadmap](docs/architecture.md) and the [Codex evidence pack](codex-evidence/README.md). There is no authentication, live invoice processing, messaging or AI service in this preview.
