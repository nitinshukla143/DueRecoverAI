# DueRecover AI architecture

## User problem

A business may receive a promise for part of an invoice across time zones. Treating that message as payment understates the balance. The first validation target is an agency handling international invoices. Ask how they track promises today, what confirms a receipt and how often a follow-up is missed. No interviews or revenue are claimed.

## Implemented boundaries

GET / renders a named Blade view inside layouts.app. Vite bundles Bootstrap CSS and plain JavaScript locally. The two example states are fixed copy. No customer data is read. Laravel uses database-backed sessions, cache and queues with the default environment template.

One user can own many workspaces. Each workspace has a name, required three-character currency, locale (default en), IANA time zone field (default UTC) and timestamps. The owner foreign key prevents accidental deletion. Ownership transfer requires a future workflow. The table alone does not enforce request-level tenant isolation.

## Phase 2 accounts and access

Guest routes handle registration, session sign-in, reset requests and password changes. POST actions use CSRF protection and separate IP throttle buckets. Laravel hashes passwords, rotates sessions on authentication and invalidates them on logout. The password broker creates single-use links anchored to APP_URL. Reset responses for known and unknown email addresses share the same message.

The dashboard requires authentication. An account with no workspace goes to onboarding. The creation transaction locks the owner row in MySQL before checking for an existing workspace. The schema allows multiple businesses, but this UI creates one and opens the oldest by ID. Owner-scoped database queries constrain reads and updates, returning 404 for another owner’s ID. No client-supplied owner ID is accepted.

Business settings support 32 currency codes, ten language preferences and PHP’s IANA zone list. Browser time zone detection only suggests an initial value. The dashboard renders the local date on the server. Sample mode uses fixed fictional values with the selected currency label and performs no conversion or invoice writes. Bootstrap Offcanvas handles narrow screens. The theme is stored in browser local storage.

## Phase 3 receivables

Ledger resolves the selected workspace against the signed-in owner and defaults to their oldest business. Its queries scope customer and invoice IDs to that workspace, including PDF and payment requests. InvoiceImport reuses the invoice validator. LedgerController renders Bootstrap Blade pages, including a shared workspace menu and invoice rows.

The migration creates workspace_customers, workspace_invoices and workspace_payments. These coexist with legacy organization tables. No organization ownership mapping was inferred. Rolling back this migration drops the three new tables and all their rows. Never use migrate:fresh on a shared database.

Invoices store positive integer minor units and a currency fixed at creation. Payments inherit the invoice currency. Under a transaction, payment entry locks the invoice, checks the reference and remaining balance, and appends a receipt. Editing an invoice takes the same lock. Dashboard queries aggregate receipts per invoice before grouping balances by currency. Local calendar dates decide whether an unpaid balance is overdue. See [receivables](receivables.md) for operational limits.

## Phase 4 recovery

RecoveryController scopes the invoice through Ledger and checks entry ownership through invoice_id. RecoveryAssistant uses Laravel HTTP with bounded timeouts, strict JSON schemas and local validation. External calls happen outside database transactions. Saving rechecks invoice terms and balance under the same row lock used by receipt entry. Review updates are serialized under the invoice lock. The migration adds workspace_recovery and leaves all existing invoice and payment rows intact. Rolling it back destroys the review history.

A draft transitions from pending to approved or dismissed. A reply can be dismissed, reviewed without action or confirmed with a promise, dispute or both. A confirmed entry closes with an outcome note. Ledger computes missed counts from confirmed amounts, local dates and subsequent reductions in balance. No assistant operation writes payments. [Recovery rules and limitations](recovery.md) describe the remaining manual steps.

## Phase 5 communications

CommunicationController authorizes a schedule for a workspace-owned approved draft. FollowUps computes the recipient, wording and channel mode server-side. An HMAC binds the displayed snapshot to the submitted form. One row per step in workspace_communications records the authorizing owner, recipient, message, UTC schedule, local zone and current outcome. A unique key covers draft, channel and step. Rolling back this migration removes history and the customer WhatsApp preference.

The minute scheduler finds due rows. Unique database queue jobs carry only the row ID. A transaction locks the invoice and scheduled row, rechecks eligibility and commits the sending state before provider I/O. This prevents duplicate claims. A later cancellation cannot recall an in-flight request. An unconfirmed outcome needs provider reconciliation before another attempt. See [operations](communications.md).

## Phase 6 analytics

AnalyticsController validates filters against the authenticated workspace and loads ReceivablesReport inside a database transaction. The report uses Ledger balances, receipt dates and unresolved review entries. The same report supplies Chart.js data, accessible HTML tables, a Dompdf report and five PhpSpreadsheet worksheets. Only the analytics view dynamically loads Chart.js. All calculations use the workspace calendar and one invoice currency per report.

GET /analytics and GET /analytics/export/{format} require a signed-in owner with a workspace. Export formats are pdf and xlsx. Downloads use private no-store headers and a ten-per-minute throttle. Reports are generated synchronously on request. No new tables, background tasks or provider credentials are required. See [analytics](analytics.md).

## Phase 7 subscription billing

Subscriptions resolves effective access from workspace_subscriptions. Checkout reserves a reference under a workspace lock. BillingGateway verifies the configured provider price, starts hosted checkout and supports cancellation at period end. Provider requests run outside database transactions. Webhooks use stateless POST routes outside the session middleware. A signed event is matched to a provider and local subscription before a locked transaction records the event and adjusts access. Unique event and payment references suppress duplicates. Terminal cancellations prevent late payment events from reopening a cancelled subscription.

Customer creation, invoice creation and spreadsheet import check quotas under a workspace lock. OpenAI calls reserve an attempt in workspace_ai_usage before network I/O. Billing history is scoped to the workspace. A Laravel Gate protects the read-only platform dashboard. The billing migration is additive. Rolling it back removes charge history, provider mappings and AI usage without cancelling remote renewals. See [billing operations](billing.md).

## Phase 8 performance and deployment

Imports parse up to 500 rows before entering the workspace transaction. The importer checks batch quotas, fetches tenant contacts and existing invoice numbers in sets, validates invoice fields through Ledger and inserts in bounded chunks. The transaction rolls back as a unit. Indexes support monthly workspace invoice counts, currency filters and subscription expiry scans. The 100-invoice regression test permits 20 SQL statements. Query counts measure database round trips only. Review real query plans as data grows.

See the [production guide](production.md) for the deployment boundary and isolated demo.

## Phase 10 invoice collection

Each owner can issue one expiring, revocable capability per invoice. The guest controller resolves its hash and scopes guest PDFs and replies to that invoice. Payment setup locks the invoice before reserving an amount. Network calls occur outside the lock. Orders have unique references, provider checkout IDs and payment IDs. The webhook controller validates the signature, locks the invoice and checkout in that order, verifies the payment and posts the receipt in one transaction. Manual and online receipts share Ledger::postReceipt and its cancellation rules. Subscription records remain independent. See [invoice payment operations](invoice-payments.md).

## Phase 11 decision support

GET /intelligence uses the authenticated Ledger and a transactional snapshot shared with ReceivablesReport. CollectionIntelligence combines payment history with recovery, delivery and checkout states in bulk. Ranking and arithmetic stay local. POST /intelligence/{invoice}/strategy checks ownership, eligibility and freshness, reserves plan usage and sends only constrained signals to RecoveryAssistant. Session data carries a short-lived suggestion through a redirect. No schema changes or additional workers are required. See [decision rules](intelligence.md).

## Phase 12 inbound communication

InboxWebhookController authenticates provider callbacks outside the session routes. Inbox serializes receipt per workspace and saves a unique event hash, optional invoice and pending recovery link in one transaction. DeliveryTracking updates the outgoing record separately from dispatch status. Contact blocks apply to scheduling, worker checks and email recommendations. The authenticated InboxController scopes manual entry, linking, review and optional AI calls through Ledger. See [setup and limitations](inbox.md).

## Phase 13 team collaboration

TeamController resolves each team from its route and the authenticated account. The owner comes from workspaces. Accepted team_members grant board access only. Agent queries constrain cases to the current assignee. Writes lock the workspace, check the current role, scope invoice access and record the event in the same transaction. Team cases store stage, deadline and assignee. Internal notes live in team_events, separate from outbound recovery and portal views. Ledger preserves the original customer once team history exists. See [team operations](team.md).

## Phase 14 collection workflows

WorkflowController uses the authenticated owner ledger. WorkflowEngine shares the ledger balance query and outstanding promise calculation with reporting. Simulation and live runs use the same planner. Live runs serialize changes on the workspace and lock invoices before reading balances. The case update and matching team events commit together. A unique workflow, invoice and effect key prevents repeated actions. The scheduler applies rules independently every 15 minutes. Dashboard and team alerts read current escalation status. See [workflow semantics](workflows.md).

## Phase 15 accounting

AccountingController scopes the page and imports through the owner's Ledger. SyncAccounting runs the same service on a configured workspace. AccountingClient refreshes tokens and reads fixed provider hosts. TallyImport converts local vouchers to the same invoice and payment structure. AccountingSync locks each source, records page progress and performs separate workspace and invoice transactions. The link table keeps a unique local invoice and source-specific remote key. Receipt posting reuses Ledger. See [accounting controls](accounting.md).

## Phase 16 settlement and installment tracking

NegotiationController scopes owner actions through Ledger. InvoicePortalController rechecks the token and locks the invoice for each customer decision. PaymentPlans validates terms against workspace policy and tracks proposal versions, owner approval and customer acceptance. A single active plan pointer and separate settlement credit keep balance calculations consistent across checkout, reconciliation, statements and analytics. The receipt path invalidates stale proposals and closes fully covered agreements. See [plan states and limits](negotiations.md).

## Phase 17 · Regional controls

Ledger resolves the owner workspace and locale. Regional calculates integer invoice taxes and decimal conversion estimates separately. Only gross invoice totals enter receivables. Workspace rates are keyed by base, source and effective date. Consent events store a keyed destination digest alongside the evidence reference. Delivery still checks destination blocks and channel permission. The portal resolves the contact from the invoice token. See [regional controls](regional.md).

## Phase 29 · Executive planning

VirtualCfo combines scoped bank aggregates, dated goal measurements and the existing CashForecast model. The controller gates optional aggregate commentary behind consent, privacy settings and subscription quota. Scheduled snapshots are encrypted and unique per workspace, currency, local date and frequency. The PDF renderer only reads stored owner-scoped snapshots. See [calculation and scheduling details](virtual-cfo.md).

## Phase 28 · Scenario and alert boundaries

The same workspace-scoped forecast supplies baseline numbers to the web page and scheduler. Scenario assumptions apply to copies of weekly values. Planned commitments remain protected. Daily notification records have a unique local date, subscription and channel. Jobs carry an ID, recheck settings and current conditions, and claim the queued row before provider I/O. An HMAC binds preferences to the owner, channel, destination and mode. See [delivery semantics](financial-scenarios.md).

## Phase 27 · Forecasting and expenses

Workspace and currency scope all position, budget and expense records. The expense editor locks the workspace and debit on settlement. A unique bank entry link prevents reuse. Local regression reads daily aggregates of posted bank movements. The plan combines weekly predictions and spending commitments, with a separate month-end budget projection. Alerts are computed on read. The [planning guide](cash-plan.md) specifies the score, thresholds and assumptions.

## Phase 26 · Additional providers and category learning

Server mappings bind an authorized account to a workspace. Adapters normalize posted credits and debits before atomic statement ingestion. Account fingerprints prevent silent switching. The classifier trains locally from starter examples and workspace corrections. Owner choices override suggestions. Cash flow groups signed bank entries by currency, independently of invoice accounting. See [operating notes](global-banking.md).

## Phase 25 · Open Banking

The TrueLayer connector stores encrypted account credentials, one account fingerprint per workspace and mode, and an owner-supplied opening balance. Unique jobs and a shared feed lock serialize refreshes. Updates verify the credential generation before committing. Callbacks carry no trusted financial data. Provider lookups return posted entries for atomic ingestion, matching and balance comparison. [Feed operations](bank-feeds.md) cover consent, polling, stale snapshots and disconnects.

## Phase 24 · Bank settlements

The invoice and bank importers share the bounded spreadsheet reader. Statement imports validate first and lock the workspace for atomic writes. Unique workspace, account and transaction IDs prevent duplicate entries. Unique source type and ID pairs prevent duplicate allocation. Reconciliation compares integer minor units and reserves links on exceptions. [Operational rules](bank-reconciliation.md) cover timing, group matching, fees and report scope.

## Phase 23 · Receipt adjustments

Payment cases link to posted receipts. Owner actions resolve the active workspace and provider reference server-side. A receipt lock serializes Stripe checks and refund submission. Request UUIDs link unknown outcomes to provider metadata. Signed callbacks trigger fresh lookups. Case adjustments feed agency earnings and hold commissions without changing invoice balances. See [reconciliation boundaries](payment-review.md).

## Phase 22 · Recurring collections

A mandate snapshots the agreement and provider identifiers. One charge per invoice uses a stable PaymentIntent and separate confirmation keys per attempt. In-flight charges block competing receipts and checkout. Signed events use unique event identifiers or payload digests. Status lookups and locked ledger writes protect against duplicate receipts. [Operations and exceptions](recurring-payments.md) cover delayed callbacks and review holds.

## Phase 21 · Rebilling and commission settlement

Agency contracts bind an owned business to a paying customer in the billing home. A transaction locks the home and agreement, checks invoice quotas and inserts the invoice and unique agreement-period cycle together. Cycles retain the reseller and commission basis points. Aggregate receipt and payout subqueries keep their sums independent. Approval locks a cycle and reserves its available earnings. Provider dispatch claims an approved payout before network I/O. An ambiguous outcome stays reserved. See [operations](agency-revenue.md).

## Phase 20 · Ownership and client access

Agency uses existing workspace ownership. The oldest workspace anchors plan capacity. Creation locks the owner and switches rotate the session form token. The client endpoint runs outside web sessions, verifies the token digest, expiry, host and current domain entitlement, then reads scoped ledger balances. Only the customer variant lists invoices. Private reference and fee fields are excluded. [Agency operations](agency.md) covers lifecycle and deployment.

## Phase 19 · Financial copilot

The owner-scoped Ledger supplies invoice currencies. FinancialCopilot builds a transaction-scoped portfolio view using ReceivablesReport and CollectionIntelligence. Local name lookups use scoped balances. The AI classifier can return only a supported intent or unsupported. Executive commentary uses a separate aggregate-only request. RecoveryAssistant validates the structured responses. The copilot has no ledger mutation or messaging endpoint. External requests consume quota. See [operating details](copilot.md).

## Phase 18 · Voice call lifecycle

The owner schedules a voice call with a contact, invoice, balance and timezone snapshot. The minute scheduler dispatches unique jobs. Workers claim a scheduled row once under lock, then release the transaction before provider I/O. Signed callbacks bind the account, call and step. Keypad consent unlocks a single speech response. Escalations stay visible until an owner acts. The owner can move a live transcript into pending Recovery review or close it. Practice data never enters Recovery. See [voice operations](voice.md).

## Next milestones and acceptance checks

1. Evaluate verified email invitations, external escalation notifications and delegated messaging permissions.
2. Design auditable corrections for receipts and snapshots for issued documents.
3. Add verified re-consent history and independent provider bindings per workspace.
4. Test provider sandboxes, renewals and webhook failures before deployment. Record pilot results only with permission.

## Operations

Review pending migrations before applying them. The first workspace migration creates a new table without changing existing users. Its down method drops the table and all workspace data. Back up populated databases before rollback. Keep credentials, customer records and raw provider logs outside public commits.

## Phase 30 · Financial Command Center

CommandCenter composes VirtualCfo and FinancialCopilot snapshots for the owner’s Ledger and selected currency. Thresholds and priority ordering run locally on request. RecoveryAssistant can classify a consented question against an expanded intent list. Calculations remain local. The session stores five recent exchanges per owner, workspace and currency. Scoped conditional updates protect executive_actions from stale completion and reopen requests. See the [operating guide](command-center.md).

## Phase 31 · Daily finance assistant

FinanceMonitor stores one encrypted review per owner monitor and local date, combining daily bank aggregates, VirtualCfo runway and overdue task counts. DeliverFinanceSummary claims each channel once and checks subscription revision, owner, day and destination fingerprint before using PlanAlerts transport. Owner decisions lock the review and create a task in the same transaction. Chat stores the intent with each exchange for scoped follow-ups. See [operations](finance-assistant.md).

## Phase 32 · Commercial readiness

The public plan comparison reads billing configuration without invoking providers. LaunchCheck combines ProductionCheck, migration and failed job inspection and optional GET requests. BillingGateway shares read-only price matching between checkout and release verification. See the [application audit](launch-readiness.md).
