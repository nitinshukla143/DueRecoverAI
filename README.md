# DueRecover AI

[Download rc.5 for staging](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/DueRecoverAI-v1.0.0-rc.5.zip) · [Watch the 84-second tour](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/product-tour-rc5.mp4) · [Run the demo](docs/walkthrough.md#start-a-clean-demo)

**Private MySQL staging** · [Step-by-step rc.5 deployment](docs/staging-rc5.md) · [Staging kit](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/DueRecoverAI-rc.5-staging-kit.zip) · [Kit checksum](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/staging-kit.sha256) · [Nine testing accounts](docs/staging-rc5.md#6-create-the-nine-role-accounts)

Download both the compiled application and the separate staging kit. The kit contains the [environment template](.env.staging.example), [cron entry](scripts/duerecover-staging.cron), [Supervisor configuration](scripts/duerecover-staging.conf) and guide. Start with a fresh private database ending in `_access_demo`. Choose passwords interactively before registering users. The application ZIP already includes compiled assets.

The [workspace walkthrough](docs/walkthrough.md#workspace-navigation-and-lists) covers navigation search, filtered invoices and paginated directories in the current checkout.

A payment follow-up tool for businesses working across currencies and time zones. Schedule reviewed multilingual invoice follow-ups by email or WhatsApp, track promises and disputes, and reconcile verified receipts. Select either scenario to see how a promise differs from a verified receipt. The sample is fictional and changes nothing in the database.

**Security update** — This staging release updates four dependencies after the rc.4 release. Use the updated lockfile and rerun Composer audit before deploying. [Upgrade instructions](docs/production.md#commonmark-security-update)

## Staging candidate · 29 December 2026

Ready for private testing with fictional data. Production remains on hold. Use this checkout for the latest [84-second product tour](resources/product-tour.mp4), the usage-based plan finder at `/plans` and the [staging checklist](docs/launch-readiness.md#private-staging-decision). The rc.4 links below refer to the older release.

## User and access management

Run migrations, then use `php artisan app:create-super-admin you@example.com` with a new address you control. Enter a private password at the hidden prompts. Sign in at `/login` and open **Users & security**. No default admin credentials ship with the app. Owners manage specialist and custom roles under **Team**. See [administrator setup, permissions and isolated staging accounts](docs/team.md#platform-administrators).

## Documents and electronic signatures

After migrating, open **Receivables → Documents** to upload a file or create an agreement. Use **Attachments** on an invoice for an invoice-specific document. Customers review time-limited shares from **My invoices → Shared documents**. The [document guide](docs/invoice-payments.md#documents-and-electronic-signatures) explains signing, renewals, access and storage limits.

## Accounting, inventory and invoice automation

Open **Finance → General ledger** for per-currency journals, supplier payments and returns, annual statements and GST/VAT review. [Accounting guide](docs/invoice-payments.md#general-ledger)

Open **Receivables → Inventory** after running migrations to add products, services and suppliers, receive purchases, issue itemized invoices and review stock value and margins. [Inventory guide](docs/invoice-payments.md#inventory-and-purchasing)

Open **Invoices → Invoice automation** to create reusable invoice templates, schedule monthly billing, set customer credit limits and review optional fees and early discounts. Download a collection performance report or a monthly customer statement as PDF. Apply migrations before enabling the [hourly automation](docs/invoice-payments.md#invoice-automation). All schedules start disabled and require owner setup.

## Passkeys and background alerts

After Composer installation, migrations and an asset build, open **Account security → Passkeys** at the exact APP_URL origin. Enable optional background notifications under **Mobile alerts & offline access** once the VAPID pair, contact URI, scheduler and default worker are configured. See [device setup and verification](docs/environment.md#passkeys-and-web-push).

## Mobile dashboard

Open a real workspace dashboard over HTTPS or localhost. **Quick invoice** suggests an editable number and a 14-day due date. **Mobile alerts & offline access** offers optional foreground notifications and a read-only snapshot of invoice counts. [Mobile setup and limits](docs/environment.md#mobile-dashboard)

## Customer self-service

From Contact, create a customer account or sign in to **My invoices**. Verify the billing email and paste an active private link for each invoice. Review balances by currency, download statements and receipts, or open an invoice to manage payments, disputes, installments and reminder opt-outs. See the [customer account guide](docs/invoice-payments.md#my-invoices).

## Sales pipeline

After migrating, use Contact → Request a proposal to submit a signed-in plan enquiry. Super admin → Sales pipeline lets staff qualify requests, publish printable quotes and track first subscription payments. [Sales operations and scoring](docs/billing.md#sales-pipeline) covers the optional email worker and conversion rules.

## Customer retention and revenue growth

Billing compares usage with plan limits and offers alternatives before cancellation. Super admin shows lifetime subscription revenue, group churn estimates and 30-day MRR scenarios by currency. See [retention operations](docs/environment.md#retention-and-growth) for campaign timing and forecast assumptions.

## Account security

Run migrations before serving this checkout. Open **Account security** from the workspace to set up an authenticator, save recovery codes, restrict networks and review or revoke sessions. Read the [setup and recovery guide](docs/environment.md#account-security) before limiting access.

## Background reports and operations

Run migrations before serving this checkout. Analytics supports immediate and private queued PDF and Excel downloads. Super admin shows worker and scheduler checks. See [operations setup](docs/environment.md#performance-and-operations) for optional Redis caching, queue priorities, monitoring and encrypted database backups.

## Customer support

Search the public Help center, open a ticket under Overview → Support or review the queue under Super admin → Support desk. Apply the new migration before serving this checkout. See [support operations and response targets](docs/product-audit.md#customer-support).

## Guided onboarding

Open Overview → Getting started for the setup checklist, recommended action and four-step fictional practice tour. Select an optional industry in Business settings and choose the template when creating a new invoice. Existing installations need the workspace migration. See [setup and activation measurement](docs/product-audit.md#guided-onboarding).

## Affiliate partners

Verified owners can apply under Manage → Affiliates. Super admin → Affiliate partners handles rates, commission reviews and manual payout records. Run the new migration before using this checkout. See the [affiliate operating guide](docs/billing.md#affiliate-partners).

## Automated retention

Workspace owners can opt in under Billing → Subscription emails. [Setup and recovery](docs/billing.md#retention-campaigns) covers the hourly scheduler, consent, cancellation feedback, failed payments and bonus coupons. Email delivery and coupons default to disabled. Run the new migration before serving the updated application.

## Revenue and retention

Super admin → Revenue and retention shows USD and INR recurring revenue, trial conversion, estimated churn, six monthly payment cohorts and upcoming renewal risks. See [definitions and limitations](docs/billing.md#revenue-and-retention). This read-only addition requires no new migration or scheduled job.

## Prepaid communications

Open Billing → Communication credits for workspace balances, purchases and usage. [Credit setup and pricing](docs/billing.md#prepaid-communications) are opt-in. The new migration must run before serving this checkout.

## Subscription renewals and annual checkout

The local build supports [annual catalog setup and plan changes](docs/billing.md#annual-billing-and-plan-changes). Run the additive migrations before serving this checkout. Existing subscriptions default to monthly. Provider test-account rehearsal remains outstanding.

## Staging improvements

This checkout includes Carbon 3.17.0, email verification, guided invoicing, import preview, optional trials, weekly review and billing status checks. Existing installations need the new migration and rebuilt assets. See [upgrade instructions and verification](docs/product-audit.md#local-implementation-follow-up) before using live services. The rc.4 archive predates these updates.

## Phase 35 · Public website

The responsive site includes the interactive invoice homepage, /features, /demo, /plans, /help, /contact, /privacy and /terms. The narrated tour includes chapter navigation, burned-in captions and a transcript. Configure PUBLIC_BUSINESS_NAME and PUBLIC_SUPPORT_EMAIL before launch. Review the [public website checklist](docs/launch-readiness.md#public-website) before deploying. The rc.5 tour shows the current workspace. The original business presentation and challenge PDF remain archived on rc.4.

### Runnable staging release and challenge archive

[Download the Codex Evidence Pack (PDF)](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/DueRecover-AI-Codex-Evidence-Pack-rc4.pdf) · [Copy the rc.4 submission text](docs/submission-rc4.txt) · [Review all 35 phases](docs/challenge-entry.md)

[Download the runnable ZIP](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/DueRecoverAI-v1.0.0-rc.5.zip) · [Release notes](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.5) · [Narrated demo](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/product-tour-rc5.mp4) · [Submission links](docs/submission.md)

Use **DueRecoverAI-v1.0.0-rc.5.zip** for the compiled frontend. The automatic GitHub source downloads require a separate Node.js build. Extract the application ZIP and run these commands from the directory containing `artisan` on macOS or Linux with [the listed prerequisites](docs/walkthrough.md#start-a-clean-demo).

```sh
composer install --prefer-dist --no-interaction
bash scripts/demo.sh --walkthrough
```

This demo runs locally with fictional data and simulated notifications. The application uses MySQL in normal operation. Public hosting is deferred. The v1.0.0-rc.4 tag includes the Phase 35 website and verification screenshots. See the [signed-out download checks and SHA-256 digests](codex-evidence/phase-35.md#commonmark-security-update) on main.

## Phase 35 · Product tour and challenge release

[Business presentation (PDF)](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-pitch.pdf) · [English captions](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/product-tour-rc5.srt)

[Watch the narrated demo](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/product-tour-rc5.mp4) · [Read the walkthrough](docs/walkthrough.md) · [Review the challenge entry](docs/challenge-entry.md) · [Check Codex evidence](codex-evidence/README.md)

After installing dependencies and building production assets, run `bash scripts/demo.sh --walkthrough` on a development machine. The temporary SQLite workspace supplies fictional invoices, a dated bank CSV and simulated owner summaries. The production application uses MySQL. No provider credentials are needed for the tour.

## Phase 32 · Commercial launch checks

Compare the six configured plans at `/plans` and search the workspace menu. Run `php artisan app:launch-check --provider=stripe --ai --no-interaction` for an offline readiness report. See the [audit and release checklist](docs/launch-readiness.md) for Razorpay, optional provider verification and unresolved launch checks. Public launch remains pending.

## Phase 31 · Autonomous finance assistant

Run `php artisan migrate --no-interaction`. Open `/command-center` for opt-in daily monitoring, weekly anomaly checks, owner-approved tasks, contextual follow-ups and email or WhatsApp summaries. Configure the scheduler and queue worker using the [assistant guide](docs/finance-assistant.md).

## Phase 30 · Financial Command Center

Run `php artisan migrate --no-interaction` and open `/command-center`. Compare cash and receivables, investigate anomalies, ask financial questions and track recommendations as executive actions. [Setup, thresholds and privacy](docs/command-center.md).

## Phase 29 · Virtual CFO

Run `php artisan migrate --no-interaction` and open `/cfo`. Compare cash profitability, track financial goals, assess five-week runway and schedule private weekly or monthly executive snapshots with PDF downloads. Local forecasting works without external AI credentials. See the [operating guide](docs/virtual-cfo.md).

## Phase 28 · Financial scenarios and alerts

Run `php artisan migrate --no-interaction`. Open `/cash-plan/scenarios` to compare five-week what-if forecasts, review expense reductions and subscribe to daily owner digests. Email and WhatsApp default to simulation. Follow the [setup and simulation guide](docs/financial-scenarios.md) for queue and delivery requirements.

## Phase 27 · Cash planning

Run `php artisan migrate --no-interaction`. Open `/cash-plan` to plan bills, link posted expenses, set monthly budgets and review five-week forecasts, health scores and in-app alerts per currency. The local model needs four active weeks. See the [planning guide](docs/cash-plan.md) and [fictional statement](docs/cash-plan-demo.csv).

## Phase 26 · Global bank sources and cash flow

Run `php artisan migrate --no-interaction`. Pre-authorized Plaid and GoCardless accounts support daily imports. India Account Aggregator imports use completed Setu sessions. Open `/bank/insights` for per-currency movement, spending and local AI categorization. Review the [configuration and limits](docs/global-banking.md).

## Phase 25 · Bank connections

Run `php artisan migrate --no-interaction`. Open `/bank/feeds` to configure read-only TrueLayer connections or simulate a deposit in the isolated demo. Due feeds refresh every six hours. Completion callbacks trigger reconciliation and the dashboard compares booked and expected balances. Follow the [provider, scheduler and queue guide](docs/bank-feeds.md) before activation.

## Phase 24 · Bank reconciliation

Run `php artisan migrate --no-interaction`. Owners can import CSV or XLSX statements at `/bank`, match receipts and debits, review grouped settlements and export filtered bank and unlinked ledger reports. Matching runs on import, on demand and hourly through Laravel's scheduler. See the [operating guide](docs/bank-reconciliation.md) and [fictional sample](docs/bank-demo.csv).

## Phase 23 · Payment review

Run `php artisan migrate --no-interaction`. Owners can issue full or partial Stripe refunds, track chargebacks, review risk flags and reconcile net receipts at `/payment-review`. Configure the additional signed events and hourly checks in the [operating guide](docs/payment-review.md).

## Phase 22 · Automatic agency payments

Run `php artisan migrate --no-interaction`. Billing-home owners can manage opt-in Stripe mandates at `/agency/recurring`. New monthly invoices support scheduled debits and limited retries. Signed Stripe and RazorpayX callbacks reconcile payments and payouts alongside scheduled checks. Follow the [setup and recovery guide](docs/recurring-payments.md) before enabling providers.

## Phase 21 · Agency revenue

Run `php artisan migrate --no-interaction`. The billing-home owner can opt into monthly service invoices, track cash and reseller commissions per currency, reserve payouts and reconcile transfers. The hourly command requires the Laravel scheduler. Existing fees stay unenrolled. Portal settings support a custom logo, tagline and footer. Review the [operating guide](docs/agency-revenue.md) before configuring real payouts.

## Phase 20 · Agency and enterprise

Run `php artisan migrate --no-interaction` and open **Agency & workspaces** under the current business. Owners can switch ledgers, track monthly client fees by currency, customize branding and issue revocable read-only business or customer portals. Reseller and Enterprise add portfolio capacity and operator-approved custom domains. See the [agency guide](docs/agency.md) and [billing setup](docs/billing.md).

## Phase 19 · Financial copilot

Open **Financial copilot** to ask read-only receivables questions, check risk alerts, review collection priorities and download an executive PDF. Local mode works without credentials. Optional AI interpretation and executive commentary use the existing privacy and quota controls. See the [copilot guide](docs/copilot.md).

## Phase 18 · Voice collection agent

Migrate and restart workers. From an invoice, open **Voice agent** to verify voice consent, preview four languages and schedule a practice call. **Practice now** accepts a fictional typed reply without placing a call. Review suggested commitments in the voice queue. Live Twilio calls and owner-authorized OpenAI analysis require separate configuration. See the [voice guide](docs/voice.md).

## Phase 17 · Global workspaces

Run `php artisan migrate --no-interaction` and restart workers. Choose a language in **Business settings**, add GST or VAT when creating invoices, and open **Region & privacy** for dated reporting rates, consent history, local AI settings and message retention. See the [regional guide](docs/regional.md) for translation coverage and limits.

## Phase 16 payment negotiation

Migrate the database and open **Payment plans** to set settlement limits, review customer requests and propose installment schedules. Suggestions work offline and optionally use OpenAI. Approval publishes an offer. Customer acceptance applies the settlement credit. Confirmed receipts cover installments. See [walkthrough and safeguards](docs/negotiations.md) and [Phase 16 evidence](codex-evidence/phase-16.md).

## Phase 15 accounting integrations

Open **Accounting** to import TallyPrime XML or pull invoice and receipt pages from configured QuickBooks Online, Xero and Zoho Books accounts. Run the migration first. Cloud sync needs administrator-provisioned OAuth credentials and the Laravel scheduler. See [accounting setup and reconciliation](docs/accounting.md), [sample vouchers](docs/tally-example.xml) and [Phase 15 evidence](codex-evidence/phase-15.md).

## Phase 14 collection workflows

Open **Workflows** to simulate custom rules for overdue invoices, partial receipts, missed promises and disputes. Save rules paused, then activate to assign agents and alert team leads. Existing installations need the new migration and Laravel scheduler. See [workflow setup and demo](docs/workflows.md) and [Phase 14 evidence](codex-evidence/phase-14.md).

## Phase 13 team collections

Migrate the database and open **Team**. Invite managers or agents with private codes, assign invoices, review workload and track escalations with internal notes. See [team permissions and walkthrough](docs/team.md) and [Phase 13 evidence](codex-evidence/phase-13.md).

## Phase 12 unified inbox

Open **Inbox** to review WhatsApp and email replies, verify matches, classify replies and record opt-outs. Invoice conversations include outbound delivery updates. Existing installations need the new migration. Manual entry and local labels work offline. See [setup and walkthrough](docs/inbox.md) and [Phase 12 evidence](codex-evidence/phase-12.md).

## Phase 11 collection priorities

Open **Collection priorities** on the dashboard. Filter by currency and review which invoices need follow-up, an internal check or more time. The next seven days separate customer commitments from estimates based on settled invoices. Optional OpenAI guidance suggests a first tactic and an alternative for review.

[Priority rules and demo](docs/intelligence.md) · [Phase 11 evidence](codex-evidence/phase-11.md)

## Phase 10 customer payments

Open an invoice and choose **Create 14-day link**. Customers can view balances, download invoices and individual receipts, request more time, dispute a charge or promise payment. The disposable demo supports simulated partial payments. For a configured merchant, verified Stripe or Razorpay events post receipts and cancel outdated reminders. See the [merchant setup and test guide](docs/invoice-payments.md) and [Phase 10 evidence](codex-evidence/phase-10.md).

## Phase 9 walkthrough

On macOS after setup, double-click `scripts/Start-DueRecover.command` for your [persistent workspace](http://127.0.0.1:8190) or `scripts/Start-Demo.command` for the [fictional studio](http://127.0.0.1:8176/login). Each launcher runs in Terminal. Keep its window open while reviewing the app. The demo window prints a temporary login. Press Control+C to stop each server.

[Watch the captioned demo](codex-evidence/duerecover-demo.mp4) or follow the [judge walkthrough and pitch](docs/submission.md). See the [Phase 9 record](codex-evidence/phase-09.md). The desktop and mobile layouts show overdue share by currency, keyboard focus and the active workspace page. Public deployment is on hold.

Run `bash scripts/demo.sh` after installing dependencies and building assets for a temporary seeded workspace. For release builds, run `bash scripts/release.sh` from a clean committed checkout with Node, npm, zip and Git. It builds assets from the commit and prints a local ZIP path and SHA-256 digest. Composer dependencies install on first setup.

## Run locally

[Environment variables, cron and queues](docs/environment.md) · [Variable inventory](docs/environment.csv)

Use PHP 8.4 with PDO MySQL, SQLite, GD, ZIP, XML and mbstring, Composer 2, MySQL 8 and a current Node.js with npm. This build was tested with Node 26.

1. Run `composer install`. For a new checkout only, copy `.env.example` to `.env` and run `php artisan key:generate`. Preserve existing keys.
2. Create an empty MySQL database with `CREATE DATABASE due_recover CHARACTER SET utf8mb4;` if it does not already exist. Configure DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env for a local account with access to that schema. Switching drivers does not transfer SQLite data.
3. Run `php artisan migrate`, then `npm ci` and `npm run build`.
4. Set APP_URL to http://127.0.0.1:8190 in your local environment. Run `bash scripts/local.sh` and visit [the application](http://127.0.0.1:8190/register). Sign in if you already have an account. This starts the web server with live reminders disabled. Background processing requires the separate [worker and scheduler](docs/communications.md). For asset changes run `npm run dev` in another terminal.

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

## Phase 5 walkthrough

Run `php artisan migrate`. Keep both reminder live flags false for a local demo. Run these in separate terminals alongside the web server.

```sh
php artisan schedule:work
php artisan queue:work database --tries=1 --timeout=60
```

Approve a draft under **Recovery**, then open **Schedule follow-ups**. Review the recipient, channel and message, choose a future local time and confirm the simulation. Check **Communications** for scheduled dates, cancellations and outcomes. WhatsApp requires a customer with an international number and recorded consent. Read the [delivery guide](docs/communications.md) before enabling either provider.

## Phase 6 analytics

Run `npm ci` and `npm run build` when updating an existing checkout. No additional migrations are required. Choose **Analytics** from the workspace menu or **View analytics** on Overview. Select a currency, activity period and forecast horizon, then choose **Update report**. The PDF and Excel buttons use the applied filters.

See [forecast and score definitions](docs/analytics.md) and [Phase 6 evidence](codex-evidence/phase-06.md). The report estimates incoming invoice payments. Expenses, bank balances and currency conversion are outside its scope.

## Phase 7 subscriptions

Run `php artisan migrate` after updating. Sign in and open **Billing** for current limits, plan options, renewal controls and payment history. Free is the default, including for existing workspaces without a verified subscription. Setting up a paid plan requires provider credentials, matching monthly catalog entries and registered webhook endpoints. The administrator dashboard at `/admin` requires a console-created grant or a trusted existing ID in SUPER_ADMIN_IDS. No administrator is assigned by default.

See [billing and admin setup](docs/billing.md) and [Phase 7 evidence](codex-evidence/phase-07.md). The application bills businesses for DueRecover AI subscriptions. Their own customer receipts remain separate.

## Phase 8 demo and deployment

After building assets, stop Vite and run `bash scripts/demo.sh`. Use the temporary local login it prints. Explore the fictional studio’s overdue invoices, partial payment, promise and dispute. The launcher keeps demo data separate from MySQL.

See [security review and release guide](docs/production.md), [GitHub Actions](.github/workflows/release.yml) and [Phase 8 evidence](codex-evidence/phase-08.md). Production deployment requires manual dispatch and a configured host.

## Verify

[Product and engineering audit](docs/product-audit.md) · 28 December 2026. Review the Carbon dependency finding, production gates and 90-day roadmap before launching.

Run `php artisan test --compact` with the default in-memory SQLite test settings. Keep test databases separate from development and production. Check MySQL with `php artisan migrate:status`. Run `composer audit` and `npm audit` when updating dependencies.

See [architecture and roadmap](docs/architecture.md) and the [Codex evidence pack](codex-evidence/README.md). Live delivery requires provider setup. Provider sandbox verification and bank payout matching remain pending.
