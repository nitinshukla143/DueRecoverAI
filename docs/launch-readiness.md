# Phase 32 · Commercial launch review

Before deploying, review the [production settings](environment.md#production-changes), [variable inventory](environment.csv) and [cron and worker setup](environment.md#one-scheduler-and-one-worker).

**Decision on 21 December 2026 — hold public release.** The local build and disposable production rehearsal passed. The development environment intentionally lacks production configuration. No live provider requests, deployments, customer messages or payment operations were authorized for this phase.

See the [CommonMark upgrade steps](production.md#commonmark-security-update) before using an existing installation.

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

The walkthrough uses fictional data and shows the Phase 35 website. Verify the 2:05 runtime and the English transcript. No new database migration or package dependency is required.

## Release candidate 2

[Phase 35 distribution](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.4) includes compiled assets and the self-hosted tour. Follow the [fresh install steps](walkthrough.md#start-a-clean-demo). Verify chapter seeking and responsive navigation, then sign in to the fictional studio. This distribution is for evaluation. The production hold remains in place.
