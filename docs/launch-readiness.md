# Phase 32 · Commercial launch review

[Deploy rc.5 to private staging](staging-rc5.md) · [Nine test logins](staging-rc5.md#6-create-the-nine-role-accounts) · [Cron and worker setup](staging-rc5.md#8-install-the-queue-worker)

Before deploying, review the [production settings](environment.md#production-changes), [variable inventory](environment.csv) and [cron and worker setup](environment.md#one-scheduler-and-one-worker).

**Decision on 21 December 2026 — hold public release.** The local build and disposable production rehearsal passed. The development environment intentionally lacks production configuration. No live provider requests, deployments, customer messages or payment operations were authorized for this phase.

See the [CommonMark upgrade steps](production.md#commonmark-security-update) before using an existing installation.

## Private staging decision

29 December 2026 · **Go for isolated acceptance testing with fictional data. Hold public production and live transactions.** This is a review of local source, not a deployment. Build from the current commit with locked dependencies. The historic rc.4 ZIP predates this candidate.

A fresh disposable MySQL installation passed migrations and the seven production checks using temporary production-mode settings, a placeholder HTTPS origin and encrypted secure sessions. Config, routes and views cached successfully. The empty worker exited and the scheduler listed its tasks. These checks do not test real TLS, running supervisors or delivery. The developer environment itself failed production mode, HTTPS, session, SMTP, cached configuration and live Stripe and Razorpay checks. No provider verification was attempted.

### Large data and access rehearsal

29 December 2026 · Local commit `23d189d`. The isolated MySQL rehearsal passed migration, testing-mode rollback and reapplication, cached configuration, routes and views, all seven production checks, scheduler listing and empty-worker startup. Production rollback protection remains enabled. Index creation can take longer on populated tables. Back up staging and check lock time before rolling out to a larger database.

The development configuration passes MySQL connectivity but fails production mode, HTTPS and secure encrypted sessions. Configure these independently on the isolated host. Confirm TLS and cookies in a real browser, route mail to a test inbox and verify background delivery with a canary. Use sandbox callbacks and rehearse backup recovery before production. The local checks do not establish concurrent capacity or delivery.

The automated suite covers all nine demo accounts including the custom reviewer. Test owner and manager assignments, agent case restrictions, specialist dashboards, role changes, administrator access and suspension with separate sessions on staging. Compare memory and response times for the largest annual journals and customer score reports. The catalog test used 10,000 items and a deep page, without concurrent traffic.

### Acceptance checklist

Record the candidate SHA, tester, host, date, result and redacted evidence for each row. All host checks are pending.

| Gate | Acceptance test |
| --- | --- |
| Isolation | Restrict access to testers. Use a dedicated origin, key, database, queue, cache, private document storage and cookies. Disable debug and live delivery. Route mail to a test inbox. Do not copy production credentials or customer records. |
| Installation | Use the [deployment guide](production.md). Run migrations, build assets and cache configuration, views and routes. Verify HTTPS, secure cookies, the health endpoint and app logs. Run `php artisan app:production-check --no-interaction` for production-mode rehearsal. |
| First use | Register, verify email, reset a password, create a workspace, import a sample invoice and download its PDF. Check that a second owner cannot read the invoice, files or reports. |
| Order to cash | Follow the [current walkthrough](walkthrough.md#current-84-second-product-tour). Confirm 7 prints, USD 140 stock, USD 90 gross profit and USD 100 receivable. Repeat the receipt reference and confirm no extra money is counted. |
| Recovery | Record a promise without reducing the balance. Test disputes, opt-outs and a paid invoice against queued reminders. Require zero unwanted messages and zero duplicates. |
| Books | Compare the trial balance with source records. Test a partial supplier payment, return and overpayment refusal. Close a fictional past year, then verify a late change triggers a warning. Treat tax and year-end outputs as review tools. |
| Pricing and billing | Compare plan results to configured limits. With sandbox credentials only, test checkout, cancellation, failed renewal, delayed or repeated callbacks and reconciliation. No duplicate charges or entitlements. |
| Operations | Run a real scheduled canary and queued job. Check worker restarts, alerting and failed jobs. Restore the database and encrypted files to a separate environment, verify access, rehearse rollback and record recovery time. |

### Role acceptance

Use the [isolated access fixture](team.md#isolated-staging-accounts) on a dedicated test instance. Confirm each dashboard, changing and withdrawing custom permissions, rejecting cross-business requests and ending a signed-in session through suspension. Verify reset mail for newly provisioned users. Test console revocation on a spare administrator. Recheck administrator grants against the production database separately.

### Production decision

Resolve all blocking defects and repeat acceptance with representative data volumes. Require operator sign-off for domain, mail delivery, security, privacy, backup recovery, support and accounting review. Verify each enabled integration separately. Before taking paid traffic, run the live provider check documented below in the authorized target environment, confirm actual checkout prices and reconcile a controlled transaction. Keep any unverified channel disabled. No deployment or live sign-off has taken place.

## Local follow-up

The updated working tree addresses the Carbon advisories and verification gate. Review [local checks and outstanding gates](product-audit.md#local-implementation-follow-up). Live provider approval remains pending. The historical counts below describe earlier builds.

## Application audit

**28 December 2026 update.** The [current audit](product-audit.md) found two Carbon advisories after the earlier release checks. Keep live launch on hold until the affected gates pass.

| Area | Evidence and result | Remaining acceptance work |
| --- | --- | --- |
| Route access | 135 application routes, excluding framework and package routes. 107 have web, auth and auth.session. The reviewed public list includes 8 guest auth routes, 8 webhook routes and 12 other entry points, including token portals. LaunchReadinessTest checks method and URI against the allowlist and middleware on remaining routes. | Recheck ingress, custom domain isolation and provider signature configuration on the target host. |
| Owner experience | 25 core pages redirected guests and rendered for the fictional owner with private no-store responses. Ordinary owner denied admin. Browser checked registration entry, pricing and responsive menu filtering. | Review translations, keyboard and assistive technology coverage and longer data sets. |
| Pricing and acquisition | /plans renders six tiers from billing.plans. Paid checkout is labeled unavailable when neither gateway is configured. Registration starts free. Existing billing validation is shared with the new price check. | Confirm prices, supported currencies, renewal wording, tax handling, cancellation and customer support arrangements before advertising. |
| Receivables and money movement | Regression suites cover imports, invoicing, receipts, promises, disputes, recurring collection, refunds, reconciliation, subscriptions and agency billing. | Rehearse checkout, provider callbacks, duplicate events, refund and settlement reconciliation with controlled accounts. |
| Intelligence and financial planning | Existing suites cover forecast, scenarios, CFO, chat, goals, summaries and owner decisions. No provider key is required for local rules. | Confirm model availability, quota, approved data flows and human review on a configured system. |
| Messaging, voice, bank and accounting | Test doubles exercise application contracts. Daily review and notification scheduling are documented separately. | Validate grants, production mappings, templates, recipient consent, webhook signing, opt-out and failure recovery individually. |
| Deployment and dependencies | Composer validation, Composer and npm advisory audits, Vite, shell syntax, Pint and both full suites passed. Production caches and infrastructure preflight passed against temporary MySQL. Tracked filename check found no .env, SQLite, PEM or key files. | Independent assessment, load test, backup restore, credential review and host monitoring remain open. Filename review does not inspect secret contents. |

The audit combines route inventory, selected code review, test suites and a fictional browser walkthrough. It does not certify every business path, regulatory compliance or infrastructure security.

## Local findings

- The old URL check accepted paths, user information and query strings. The infrastructure check now requires an HTTPS origin with an optional trailing slash.
- The original preflight runs before database migration. Keep it in place. The commercial check runs after migrations and checks cached configuration, pending migrations, failed job records, SMTP configuration and the selected provider.
- Local MySQL, applied migrations, no failed job records, persistent drivers, application key and compiled assets passed. Local mode, non-HTTPS origin, session settings, uncached config, log mail, absent live billing keys and plans, and missing OpenAI configuration block sign-off. Do not turn the development workspace into production to clear these results.

## Release sequence

1. Review [production operations](production.md), [subscription configuration](billing.md) and the provider-specific guides. Use a separately configured release environment. Keep credentials in its secret store. Build assets, migrate, cache configuration, then check the exact release.
2. Run the offline commands below for each offered gateway. Omit --ai for a deployment with no AI offering. This commercial profile assumes SMTP for password resets and all five paid plans for each selected gateway. Other mail transports need a separate review. A zero exit in offline mode only validates configuration. The command checks failed_jobs and migration records, not worker health or schema integrity.

```sh
php artisan app:launch-check --provider=stripe --ai --no-interaction
php artisan app:launch-check --provider=razorpay --no-interaction
```

3. Only when provider access is authorized, append `--verify` to request read-only metadata for configured subscription prices and optionally the OpenAI model. The command uses fixed provider hosts, refuses redirects and prints status labels. It compares plan ID, currency, monthly interval and amount. Stripe also requires active live prices. Razorpay mode is inferred from the key prefix. Webhook secret presence cannot establish that callbacks work. No checkout, generation request, email or WhatsApp is created. See [Stripe price retrieval](https://docs.stripe.com/api/prices/retrieve) and [OpenAI model retrieval](https://developers.openai.com/api/reference/resources/models/methods/retrieve).
4. Before accepting customers, record a named operator, timestamp, commit and redacted result for each acceptance check. Include password reset inbox delivery, TLS and headers, provider test transactions and webhook reconciliation, worker and scheduler heartbeats, backup restoration and rollback. Disable unsupported integrations. Never store tokens, personal data or provider payloads in evidence.
5. Obtain approval before enabling paid traffic. Start with a limited cohort. Monitor failed jobs, checkout mismatches, response latency and duplicate delivery. Pause signups or checkout on critical failure and follow the recovery procedure in the production guide.

## Public website

Phase 35 adds six public information pages and the GET /demo/video endpoint. The application now has 142 non-vendor routes including the same 107 session-protected routes. The earlier audit table records Phase 32.

1. Set PUBLIC_BUSINESS_NAME to the operator's public name and PUBLIC_SUPPORT_EMAIL to an inbox the operator monitors. An empty or invalid email activates the self-service help fallback. The site never exposes the mail transport username. The contact page opens the visitor's mail application when configured. There is no support ticket queue.
2. Confirm business identity, support procedures, data retention, privacy rights, payment conditions, refunds and applicable jurisdiction before approving /privacy and /terms. The included copy describes product behavior and needs operator review before public use.
3. Build with npm ci and npm run build. Deploy public/mark.svg, public/tour-poster.jpg and resources/product-tour.mp4 with the views and routes. Refresh production configuration, view and route caches as part of deployment. Check byte-range support through any proxy by seeking to the 44-second chapter.
4. Check public navigation, the invoice toggle, mobile menu, tour, transcript, account creation and reset email. Confirm paid plan availability against the configured providers. Keep the provider and hosting checks above in place.

The rc.5 tour uses fictional data. Verify its 84-second runtime, open captions and transcript. Seek to Accounting at 01:10. Upgrade from rc.4 using the locked dependencies and all pending migrations.

## Staging release candidate 5

[Phase 35 distribution](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.5) includes compiled assets and the self-hosted tour. Follow the [fresh install steps](walkthrough.md#start-a-clean-demo). Verify chapter seeking and responsive navigation, then sign in to the fictional studio. This distribution is for evaluation. The production hold remains in place.
