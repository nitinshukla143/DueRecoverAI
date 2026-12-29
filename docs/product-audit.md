# DueRecover AI | Product, engineering and growth audit

28 December 2026 IST · Main dea6da9 · Application release v1.0.0-rc.4

## Decision

Keep the fictional demo available. Start a supervised pilot with fictional records now, then use authorized business records only after the relevant launch gates below pass. Hold unattended live delivery and payment processing until the dependency, owner verification and provider checks are complete. The most valuable next feature is a guided first collection followed by a safe subscription upgrade.

This review covers the 35-phase inventory through the [phase index](challenge-entry.md), both full automated suites, route and dependency inventories, selected code paths and a synthetic benchmark. It does not certify every branch. No active security probes, production data, real payment, live AI call or new browser accessibility study were used. The previous [launch review](launch-readiness.md) is historical evidence. Conversion, retention, revenue and willingness to pay are unknown.

## Findings in priority order

P0 blocks the relevant live launch. P1 merits the next product sprint. P2 should follow pilot feedback. Effort estimates are rough solo developer days, excluding third-party approval and customer recruitment.

### P0 · Two new dependency advisories · 0.5–1 day

The current lockfile resolves nesbot/carbon 3.15.2. Composer reports one [medium advisory](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c) and one [low advisory](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8) affecting versions below 3.17.0. The issue is excessive CPU use in date processing. This confirms a flagged dependency. Exposure through a particular application endpoint was not established. The release workflow runs Composer audit, so a fresh build may fail despite the earlier green CI run.

A targeted dry run selected 3.17.0 with one update, no new packages and no reported advisories in the proposed set. The installed dependency remains unchanged. After approval, update Carbon alone, inspect the lock diff, rerun audits and both suites, check month boundaries, DST, promises and due dates, then publish a fresh ZIP and verify it installs the patch. Keep the audit gate enabled.

### P0 · Verify owner email before live notifications · 2–3 days

[Registration](../app/Http/Controllers/AuthController.php#L26) signs the user in immediately. The [user model](../app/Models/User.php) casts email_verified_at but does not implement email verification. [PlanAlerts](../app/Services/PlanAlerts.php#L21) reads the recorded owner address and can send currency, alert count and overdue task count. Consent and destination fingerprints help, but a mistyped address can still point to the wrong person. No actual disclosure was observed.

Allow sample use immediately. Require proof of the destination before enabling owner email, check it again when the job executes, and invalidate consent when the address changes. Add tests for unverified, changed, verified and disabled destinations. Make the UI explain why delivery is paused. Keep live sends disabled until the tests and SMTP rehearsal pass.

### P0 · Separate demo readiness from operating readiness · 3–5 days for one provider

[Production checks](../app/Console/Commands/ProductionCheck.php) cover the HTTPS origin, sessions, backend, assets and MySQL. [Launch checks](../app/Console/Commands/LaunchCheck.php) add mail, cached configuration, migrations, failed jobs and a selected provider. [Deployment](../scripts/deploy.sh#L16) runs the first before migration and switches the release without the second. Provider configuration checks alone do not demonstrate charge, refund, settlement or message delivery.

Introduce a separate paid-launch gate after migrations and before enabling paid traffic. Keep a demo-only path. For the first approved market rehearse one provider in its sandbox, including missed, delayed and repeated callbacks, expired checkout, partial receipts, failed renewal, cancellation and refund. Confirm the provider ledger matches the app. Rehearse backup restoration and reversion of a release. Require worker heartbeat, oldest-job age, failed-job and unknown-delivery alerts with an assigned responder. Keep additional providers disabled until their own checks pass.

### P1 · Paying users cannot move directly to a higher plan · 4–8 days

[Billing](../resources/views/billing.blade.php#L74) hides checkout while a renewal exists. [The controller](../app/Http/Controllers/BillingController.php#L51) also prevents a second checkout. This is useful duplicate protection, but no in-place tier change is offered. An active Starter account near 100 invoices cannot directly upgrade to Professional. The likely conversion cost is unmeasured.

Add a change-plan path for the existing subscription. Show new limits, effective date and provider-confirmed amount before consent. Grant entitlements only after verified provider confirmation. Test repeated requests, pending payments, cancellation and secondary workspaces. Keep one renewing agreement and one audit record per change. Offer a support-assisted change while building self-service.

### P1 · A stalled billing event can leave a workspace on Free and unable to restart · 2–4 days

[Renewal lookup](../app/Services/Subscriptions.php#L21) treats active and awaiting rows as renewals even after paid access expires. [Webhook processing](../app/Http/Controllers/BillingWebhookController.php#L62) can move a pending checkout to awaiting. The one-hour pending timeout no longer applies then. With a missing terminal callback, the local state can block checkout indefinitely. Agency collection reconciliation handles a different product. This is a code-path finding, not a reported production incident.

Add read-only subscription reconciliation for stale awaiting rows and expired active rows. Show last checked time and a “Check payment status” action. Resolve against provider state before retrying. Never remove the duplicate guard simply because time passed. Cover a missing event, late payment and duplicate reconciliation. Track oldest unresolved subscription and paid-to-active delay.

### P1 · Activation takes unnecessary detours · 2–4 days

[Overview](../resources/views/dashboard.blade.php#L14) displays six actions even with no invoices. The primary New invoice route then [asks for a customer](../resources/views/invoice-form.blade.php#L6) and sends the user elsewhere. [Import](../resources/views/imports.blade.php#L6) requires ordered columns and does offer a template. It advertises 500 rows while [Free](../config/billing.php#L15) allows 10 monthly invoices and five customers. [Import validation](../app/Services/InvoiceImport.php#L24) protects data but the user may discover limits after preparing a file.

For an empty workspace offer “Add my first invoice” with inline customer creation, “Import invoices” with remaining allowance, and the existing fictional sample. Show a preview with new customer count, duplicate numbers, row errors and capacity before committing. Preserve atomic import. After saving, show the exact amount due, the reason a reminder is allowed or paused, and a local draft. Never send by default. Defer advanced navigation until requested. Test with five first-time users on phone and desktop. Aim for four completing a draft in five minutes without assistance or an external send.

### P1 · AI usage counts attempts even when no draft is saved · 1–3 days

[RecoveryController](../app/Http/Controllers/RecoveryController.php#L65) reserves quota before calling the assistant and rechecking the balance. [Subscriptions](../app/Services/Subscriptions.php#L66) stores the reservation as usage. [Provider errors](../app/Services/RecoveryAssistant.php#L138) can prevent a usable result. The catalog says requests, so charging attempts may be intentional. No cash charge per failed request was established.

Disclose the meter before submitting. Distinguish attempted, completed, invalid, timed out and discarded results. Keep an abuse limit on attempts, and consider restoring customer allowance for confirmed service failures. Preserve manual review and offer a local fallback. Monitor provider cost per accepted draft, failure percentage and repeat attempts.

### P1 · Collection priorities rebuilds all history to show ten rows · 3–6 days

[Snapshot](../app/Services/ReceivablesReport.php#L10) loads all currency invoices and iterates payment and review history. [Scoring](../app/Services/CollectionIntelligence.php#L24) runs inside a transaction. [The controller](../app/Http/Controllers/IntelligenceController.php#L28) slices ten rows only after scoring and rebuilds the queue again for a single strategy. Query count stays low while compute grows.

| Fictional invoices | Overview median | Priority queue median | Queue peak PHP memory increase |
| ---: | ---: | ---: | ---: |
| 100 | 0.6 ms | 4.7 ms | 0.4 MiB |
| 1,000 | 1.5 ms | 56.1 ms | 3.6 MiB |
| 10,000 | 11.3 ms | 730.8 ms | 36.1 MiB |

Method: PHP CLI, in-memory SQLite, challenge seed plus copies of the open DR-109 invoice with unique numbers. One USD workspace, four customers. One warm-up and three timed service calls per size. Memory is the last measured call’s incremental peak. Ledger summary issued three queries and priority scoring six. This is a scaling signal, not HTTP latency or a MySQL capacity forecast. No concurrent users or provider traffic.

Precompute customer payment history and incremental workspace scores. Page filtered results in SQL after ranking, preserving global ordering, counts and forecasts. Fetch an individual strategy by invoice. Invalidate on payment, dispute, reply, opt-out and plan changes. Recheck live balances and holds before any action. Benchmark a representative MySQL dataset with many customers, currencies and payments. Proposed acceptance target: p95 under 500 ms for the first page with 10,000 invoices and ten concurrent readers, with identical balances and hold decisions. Measure before adding indexes.

### P2 · Reporting, scheduling and maintainability

- [Analytics](../app/Http/Controllers/AnalyticsController.php#L32) builds the full dataset and tables before a PDF or streamed spreadsheet response. Streaming the response does not bound preparation. Measure peak memory and latency for large histories. Queue large exports with workspace authorization, expiring private download and retention limits.
- [Scheduled commands](../routes/console.php) use overlap locks. Several iterate across all eligible workspaces. Work per run and lock duration matter as the tenant count grows. Use one scheduler, a shared lock store and separate worker capacity for slow feeds versus reminders once measured lag warrants it. Monitor due-to-dispatch time and investigate unknown outcomes before replay.
- Pint changed 10 files in an isolated copy, mostly argument spacing. Examples include AccountingController, CashPlanController, Regional and FinanceMonitorTest. Apply a formatting-only change separately, then enforce style in CI. The application checkout was left untouched.
- Keep provider adapters and money rules separate from HTTP controllers. Prioritize a small subscription state-transition service shared by callbacks and reconciliation. Add a regression test for each transition before extraction. Avoid a broad framework rewrite.
- The public evidence PDF and source history describe implementation decisions. Keep customer data and credentials out of future exports. Review retention and owner consent before publishing additional conversations.

## Functional coverage and remaining checks

| Area | Evidence found | Acceptance still needed |
| --- | --- | --- |
| Accounts, workspace isolation, team and agency | Owner-scoped [Ledger](../app/Services/Ledger.php#L19), test suites for accounts, teams and agencies | Verify destination ownership, revoked access, domain setup and role-specific mobile navigation |
| Receivables, imports and payments | Quota checks, transaction locks, outstanding-balance checks, PDF and portal tests | Parallel receipt and checkout behavior under production-like MySQL load |
| AI, inbox, negotiation, voice and workflows | Structured model output, local mode, owner approval and [pre-send checks](../app/Services/FollowUps.php#L50) | Multilingual review with human readers, consent withdrawal, provider delivery evidence and escalation drills |
| Accounting, banking, refunds and reconciliation | Connector, settlement and payment review tests with controlled fixtures | Provider sandbox parity, reconnect and expiry, duplicate settlements and unmatched-item operations |
| Forecasts, CFO and executive reports | Reports, scenarios, approval flows and scheduled summaries | Compare estimates with actual cash outcomes by currency and period before claiming accuracy |
| Billing and release | Verified payment events, quota and cancellation tests, reproducible demo | Plan changes, paid reactivation, recovery after missing events and independent launch acceptance |

## Customer value and revenue plan

**Initial customer:** a design or services studio issuing 10–100 invoices monthly, with the owner or bookkeeper chasing partial payments across languages. Interview five studios and two bookkeepers. Ask them to walk through their last three overdue cases, the time spent and what they would pay to avoid one mistake. Do not assume demand for a complete finance suite.

**First product promise:** “See who needs a reminder today and what they still owe.” Show a daily worklist with three clear outcomes: follow up, wait for a promise, resolve a dispute. Include the balance, last verified receipt and next action. Keep the reason visible. Give owners a weekly report of verified receipts after follow-up, active disputes and time saved from measured workflow steps. Avoid claiming the software caused every receipt.

**Pricing experiments.** Keep the current catalog as the baseline. Test the display before changing prices. The [plans page](../resources/views/plans.blade.php#L24) sends guest paid interest to generic registration when configured and displays an unavailable message otherwise. Preserve the selected plan across sign-up, show Free, Starter and Professional first, and offer a separate agency comparison. When billing is unavailable, use a consent-based pilot request in place of a dead end.

| Offer | Existing monthly USD / INR | Experiment and guardrail |
| --- | --- | --- |
| Free | 0 / 0 | Show remaining capacity during import. Let users inspect records and resolve disputes even when over quota. |
| Starter | 9 / 799 | Prompt at 80% of customer or invoice capacity with exact benefits. Measure upgrades and abandoned imports. |
| Professional | 29 / 2,499 | Test a 14-day guided pilot for studios needing more volume. Require explicit paid opt-in. |
| Business | 79 / 6,499 | Offer assisted migration once volume and support economics justify it. |
| Reseller and Enterprise | 149 / 11,999 and 399 / 32,999 | Test bookkeeper referrals and multi-workspace onboarding with two partners. Measure support time and margin per managed business. |

**Illustrative economics, not a forecast.** With 1,000 monthly sign-ups, 40% activation and 5% of activated workspaces converting, 20 new subscriptions at $9 would add $180 gross monthly recurring revenue. Moving activation alone to 55% gives $247.50 in expected new MRR. Moving conversion alone to 8% at the original activation gives $288. Both together give $396. These are separate scenarios, excluding churn, taxes, discounts and variable costs. Track USD and INR separately. At $9, a proposed 75% gross margin leaves $2.25 monthly for all direct costs per account. Measure AI, voice, messaging, payments, infrastructure and support before bundling unlimited usage. Customer invoice receipts are never SaaS revenue.

## Delivery roadmap and success criteria

| Window | Owner and deliverable | Exit check |
| --- | --- | --- |
| Days 1–7 | Engineering: Carbon patch, verification gate for live owner mail, billing state instrumentation. Founder: recruit pilot users. | Both suites and audits pass on a clean release. No live owner notification can go to an unverified address. Five walkthroughs scheduled. |
| Days 8–21 | Product and engineering: guided first invoice, import preview, daily priority list, plan-intent tracking. | Four of five pilot users complete an unassisted draft in five minutes. Zero real sends in simulation. Record baseline funnel. |
| Days 22–45 | Engineering: one gateway rehearsal, stale subscription recovery, plan changes and queue alerting. | No duplicate subscriptions across retries. Verified paid account gets correct limits. Provider ledger and local ledger reconcile. |
| Days 46–60 | Engineering: optimize priority scoring, measure MySQL under concurrency and rehearse restore. | Meet or revise the latency target using measured results. Preserve score order and balance correctness. Record restore time and data loss window. |
| Days 61–90 | Founder: test guided upgrades, weekly value report and bookkeeper channel. | Review four-week retention, paid conversion, contribution margin, support burden and incorrect reminders. Expand only profitable cohorts. |

### Measurement contract

Capture first-party events for signup, workspace creation, first real invoice, first reviewed draft, first approved send, verified receipt, plan selection, checkout start, verified subscription, plan change and cancellation. Use pseudonymous workspace IDs, timestamp, currency, plan, acquisition source and simulation flag. Exclude sample data, staff use, message bodies, phone numbers, account details and names. Deduplicate recurring provider events. No dedicated end-to-end funnel was identified in the reviewed code.

- **Activation:** share of new workspaces creating a real invoice and reviewing a draft within seven days. Track median and p90 time separately. Count import and manual flows separately.
- **Customer outcome:** weekly workspaces resolving an overdue case with a verified receipt or documented dispute resolution. Track missed promises separately. Compare reminder handling time with the prior four weeks.
- **Safety:** reminders sent during an active hold, after opt-out or for an outdated balance. Target zero. Pause affected automation and investigate any incident.
- **Conversion and retention:** activated workspaces starting a verified paid subscription within 30 days, plus week-four active workspaces among those activated. Use mature cohorts and report numerator and denominator.
- **Revenue:** opening MRR plus new and expansion MRR less downgrades and churn. Track failed-renewal recovery and variable cost by plan. Start with interviews and observed sessions when traffic is too small for a meaningful controlled experiment.

## Verification record

- Source inventory: 88 tracked PHP files under app, 59 Blade views, 29 migrations, 34 PHPUnit test files. The router listed 142 non-vendor entries, 107 with auth middleware. The remainder includes public pages, portal links and provider callbacks. See [route coverage](../tests/Feature/LaunchReadinessTest.php).
- PHPUnit passed 249 tests and 3,002 assertions on each backend. Recorded elapsed times were 8.9 seconds on SQLite and 11.1 seconds on isolated MySQL. Tests use provider fakes. Passing tests do not establish production acceptance.
- Composer strict validation passed. The actual locked Composer audit returned the two Carbon advisories above. npm audit returned zero known vulnerabilities. Vite built successfully in a clean tracked-source copy with installed dependencies. Gzip estimates were 34.05 kB CSS, 8.35 kB primary JS and 74.30 kB analytics JS.
- Filename inspection found no tracked .env, SQLite database, PEM or key file. This was not a full history secret scan. The unrelated untracked ZIP was excluded.
- For the dependency evidence and follow-up tracking see the [dated audit record](../codex-evidence/phase-35.md#product-and-engineering-audit).

## Local implementation follow-up

28 December 2026 · Changes after dea6da9. The findings above describe the earlier build. The published rc.4 archive and evidence PDF predate these changes.

### Upgrade and operate

1. Back up the database and environment. Install from the updated lockfile with `composer install`, then run `php artisan migrate --no-interaction`, `npm ci`, `npm run build` and `php artisan queue:restart --no-interaction`. The migration adds user settings, an AI outcome column and workspace requests. Rolling it back removes those records and settings. Preserve the schema during a code rollback. Carbon is pinned to 3.17.0 in the lockfile.
2. Configure the correct HTTPS application URL, authenticated SMTP, a persistent session store and shared cache with locks. Under Account security, request a signed verification link. Only verified owners can receive live financial plan and monitoring emails. Optional email codes require the current password to enable or disable. A code expires after five minutes and one valid-format submission consumes it. Check SMTP recovery before enabling this option. Email codes depend on mailbox access. Changing the email through the User model clears verification, remembered login and email codes.
3. Use the existing scheduler and queue workers. Super admin now shows late database jobs, failed jobs, uncertain deliveries, old awaiting subscriptions and reminder scheduler health. A value of one for overdue or unknown means no successful reminder dispatch recorded in the last five minutes. Inspect logs and provider delivery history before retrying. Configure external paging separately. On the deployment host, exporting `DUERECOVER_BILLING_PROVIDER=stripe` or `razorpay` in the deploy script process enables the offline launch gate after migrations and before switching releases. This shell setting is optional. The existing live metadata check remains manual.
4. Check the first invoice flow with a new contact or use Imports. Reordered template headers and selected aliases are supported. The UI validates and previews up to five examples before confirmation. The encrypted cache entry expires in ten minutes. The legacy file-only POST still imports directly. Review today’s priorities on Overview and the last seven local calendar days in Weekly review. Receipts are grouped by currency and payment date. Reminder counts reflect scheduled dates and current statuses. Open disputes are a current snapshot. `GET /api/v1/receivables` returns the active owner's workspace totals in minor units under the existing authenticated browser session.
5. Registration accepts a plan and optional referral code. Try `/features?industry=bookkeepers`, `agencies` or `freelancers` for examples. Attribution is self-reported. Eligible verified owners may opt into one 14-day Professional trial on the primary workspace without a card. Paid coverage takes precedence. Capacity prompts begin at 80%. Recovery AI attempts consume quota and record saved, invalid or discarded results where known. A transport failure can appear as invalid. Manual review remains available.
6. Billing accepts plan change, annual, pilot, partnership, migration and communications requests. Support reviews the latest open request of each kind per workspace in Super admin. Closing a request changes no provider or entitlement. The owner can check a linked subscription against the [Stripe retrieval API](https://docs.stripe.com/api/subscriptions/retrieve) or [Razorpay retrieval API](https://razorpay.com/docs/api/payments/subscriptions/fetch-subscription/). A matching terminal response can release a stale renewal while preserving unexpired paid coverage. A status lookup never grants paid time. Investigate missing IDs, mismatches and missing payments against provider records before restarting checkout.

### Verification and remaining work

- SQLite and socket-only MySQL each passed 255 tests with 3,088 assertions. Composer validation, Composer and npm audits, Vite, Pint, shell syntax and whitespace checks passed. CI now checks formatting. These are local results.
- The same SQLite service benchmark now took 1.5, 7.6 and 85.7 ms for 100, 1,000 and 10,000 invoices. Scoring reuses date calculations and compares rank, age, balance and ID directly. Single-invoice strategies skip unrelated open rows during scoring. Six queries and 36.1 MiB peak delta at 10,000 remain. The full snapshot still grows with history.
- Three concurrent local MySQL CLI readers measured 92.5, 100.9 and 101.2 ms median priority time at 10,000 fictional invoices, 36.5 MiB per process. Summary medians were 78.6–82.5 ms. One warm-up and three timed calls per reader. These measurements exclude browser rendering, concurrent writes, network latency and production traffic.
- A first same-server restore encountered overlapping GTIDs. Repeating the disposable rehearsal with a single-transaction dump and GTID metadata omitted restored 10,000 invoice rows to a separate schema in 0.423 seconds. Only the row count was checked. Rehearse the actual backup policy and recovery window before launch.
- [Annual checkout and same-cycle plan changes](billing.md#annual-billing-and-plan-changes) now have local coverage. [Prepaid packs](billing.md#prepaid-communications) have local coverage. Still open are immediate prorated changes, live credit reconciliation, external queue paging, incremental ranking and bounded exports. The session JSON endpoint has no external token access. [Revenue and retention](billing.md#revenue-and-retention) now tracks completed trial conversion and first-payment cohorts. Week-four product activity remains unmeasured.
- Before commercial use, rehearse one gateway with approved credentials, test real mail delivery and recovery, check consent and retention, and run the five observed onboarding sessions. Compare trial conversion and support costs before changing prices. No live charges, outbound customer messages, publication or deployment were performed.

## Guided onboarding

Apply `php artisan migrate --no-interaction` before serving the updated code. The workspace stores an optional industry, dashboard checklist visibility and first tour completion time. No additional credentials, queue workers or scheduled tasks are needed.

- Under Overview → Getting started, review business defaults, email verification, practice, the first customer and the first invoice. Creating a customer with an invoice or importing both advances both steps. Verification links use the existing SMTP setup. Hiding the checklist affects the active workspace only. Reopen Getting started to restore it or replay practice.
- The practice tour uses fictional amounts in the workspace currency. A promise of 400 leaves 1,000 due until a receipt is confirmed. The last screen demonstrates the remaining 600. Finishing records a completion timestamp once. It never inserts ledger entries or sends a reminder.
- Choose freelance services, creative agency, accounting services, wholesale and distribution, or consulting during onboarding or in Business settings. Start with the suggested description and due date only if they fit the agreement. The date uses the workspace calendar at form opening. Review it manually if the issue date changes. Existing invoices remain unchanged.
- Recommendations use current records, prioritizing dispute review, pending items and missed promises before routine follow-up. A settled workspace links to Weekly review. Owners decide what to send or record.
- Super admin → Workspace activation groups workspaces by current industry. The rate divides workspaces with a first saved invoice within seven days of creation by all dated workspaces at least seven days old. Tour and invoice counts include all ages. Saved imports and seeded records count. The read-only sample dashboard and practice tour do not. Deletion or industry changes may alter historical results. This metric does not establish collection success or replace observed onboarding sessions.

## Customer support

Run `php artisan migrate --no-interaction` to create the ticket and message tables. Use the existing SUPER_ADMIN_IDS configuration. No new credentials, scheduled tasks or workers are required. Tickets stay in the application. Staff must monitor the desk and owners must check their threads for replies.

- Public Help center searches article categories, headings and answers locally. Use general keywords because the query appears in the URL. Update the curated articles in app/Services/SupportLibrary.php.
- Workspace owners use Overview → Support to create and follow tickets for the active business. Keep credentials, customer data and private payment links out of messages. Existing plan and billing requests remain in their original review queue.
- Optional AI article matching requires a configured OpenAI key, private AI disabled, consent and remaining monthly allowance. Each attempt counts. Only the separate question and help titles are supplied as input. The model selects a local answer or indicates no match. It cannot post a reply, change a ticket or access thread history.
- Super admin → Support desk shows all workspace tickets and filters for open, waiting for owner, overdue and resolved. Staff replies move a ticket to waiting. Owner replies return it to open. Staff resolve with a written response. An owner may reopen before rating. A single 1–5 rating finalizes the ticket.
- Internal targets use continuous elapsed hours from creation and display in UTC. Normal tickets target a first staff reply within 24 hours and resolution within 72. Urgent tickets target 4 and 24 hours respectively. Waiting and reopening do not reset the deadlines. Overdue includes unresolved tickets missing either target. On-time rates use answered and currently resolved tickets respectively. Satisfaction is the mean of submitted ratings only.

Review staffing, data retention, user-facing commitments and live AI behavior before commercial rollout. The local tests do not establish a contractual service level.

## Performance and operations follow-up

29 December 2026 IST. [Operations setup](environment.md#performance-and-operations) covers aggregate caching, database indexes, private asynchronous report delivery, priority workers, health checks and opt-in encrypted database snapshots. Reporting still materializes full datasets. Large-workspace memory profiling, real Redis testing, external paging, production backup retention and a full recovery rehearsal remain open. The local monitor initially lacked fresh scheduler and worker probes. An isolated three-lane database worker rehearsal passed. No production infrastructure was changed.

## Account security

29 December 2026 · Local implementation. Account-level authenticator enrollment, recovery, session revocation, IP restrictions and activity review are available. See [setup and recovery](environment.md#account-security). These controls cover authenticated web accounts. Public invoice links and provider webhooks retain their own access rules. Before rollout verify the proxy chain, scheduler, physical authenticator enrollment and recovery on staging. Organization-wide enforcement, external alerts and assisted identity recovery remain outside this phase.

## Retention and growth

29 December 2026 · Locally implemented usage suggestions, mid-trial guidance, cancellation alternatives, per-workspace gross revenue and cohort-based MRR scenarios. Review [assumptions](environment.md#retention-and-growth). Next measure conversion among eligible trials and compare forecast error against realized MRR separately for USD and INR. No conversion lift or individual churn accuracy has been established.

## Sales pipeline

29 December 2026 · [Signed-in prospect acquisition](billing.md#sales-pipeline) now tracks first payments and local lead scoring. Before launch verify SMTP and worker health, test proposal printing across devices and evaluate score quality against later outcomes. No external CRM sync or anonymous lead intake.

## Customer self-service

29 December 2026 · [My invoices](invoice-payments.md#my-invoices) adds verified, explicitly linked access and PDF statements. Existing guest links remain available. Before rollout check email verification across devices, mobile PDF rendering, statement volume and the retention policy for inactive associations.

## Mobile dashboard

29 December 2026 · Local implementation includes the mobile dashboard, offline counts, quick invoice, foreground alerts, WebAuthn and Web Push. Chrome virtual device enrollment, login and offline reload passed. See [mobile setup](environment.md#passkeys-and-web-push). Physical-device notifications, platform biometrics and production VAPID delivery still require verification. The [four dependency updates](production.md#commonmark-security-update) cleared all seven reported advisories locally. Chrome received a simulated push event. Live push remains deferred.

## Invoice automation

29 December 2026 · Local implementation of reusable templates, monthly invoicing, fee deferral and waiver, early credits, credit limits, monthly snapshots and PDF reporting. See [scope and operation](invoice-payments.md#invoice-automation). Review customer agreements and statement retention before deployment. Tax itemization remains on standard invoices. External accounting and agency invoices do not use the new credit guard. The scheduler generates documents for review without outbound delivery.

## Documents and electronic signatures

29 December 2026 · Local implementation of private file storage, agreement generation, typed electronic acceptance, version history, invoice attachments, revocable time-limited access and dashboard renewal reminders. See [document controls](invoice-payments.md#documents-and-electronic-signatures). Before rollout define retention and deletion procedures, assess malware scanning and confirm whether the intended use needs an external signature provider.

## Inventory and purchasing

29 December 2026 · Local owner workflow covers product and service pricing, supplier contacts, full purchase receipts, low-stock warnings, itemized billing, sales history and gross margins. See the [operating guide](invoice-payments.md#inventory-and-purchasing). Before expanding beyond small pilots, add audited reversals, partial deliveries, tax handling, searchable selectors and concurrent load tests. Track time from first receipt to first itemized sale and the share of accounts returning to reorder before deciding on paid inventory tiers.

## General ledger

29 December 2026 · Owner pilot includes double-entry reports, supplier credits, partial payments and per-currency calendar-year snapshots. See the [operating guide](invoice-payments.md#general-ledger). Before wider use, validate tax treatment with a local accountant, benchmark full-history report generation, add reviewed restatements and integrate refunds and chargebacks. Monitor time to reconcile a first order and unresolved closed-period differences.
