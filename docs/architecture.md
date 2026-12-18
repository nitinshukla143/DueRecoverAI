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

Ledger resolves the signed-in owner’s first workspace. Its queries scope customer and invoice IDs to that workspace, including PDF and payment requests. InvoiceImport reuses the invoice validator. LedgerController renders Bootstrap Blade pages, including a shared workspace menu and invoice rows.

The migration creates workspace_customers, workspace_invoices and workspace_payments. These coexist with legacy organization tables. No organization ownership mapping was inferred. Rolling back this migration drops the three new tables and all their rows. Never use migrate:fresh on a shared database.

Invoices store positive integer minor units and a currency fixed at creation. Payments inherit the invoice currency. Under a transaction, payment entry locks the invoice, checks the reference and remaining balance, and appends a receipt. Editing an invoice takes the same lock. Dashboard queries aggregate receipts per invoice before grouping balances by currency. Local calendar dates decide whether an unpaid balance is overdue. See [receivables](receivables.md) for operational limits.

## Next milestones and acceptance checks

1. Add membership policies before supporting shared businesses.
2. Design auditable corrections for receipts and snapshots for issued documents.
3. Extract suggested commitments from replies. Require review for uncertain amounts and dates. Resolve local business times before scheduling in UTC. Recheck balances before dispatch and suppress duplicates.
4. Add analytics, billing and deployment after testing with fictional data. Record pilot results only with permission.

## Operations

Review pending migrations before applying them. The first workspace migration creates a new table without changing existing users. Its down method drops the table and all workspace data. Back up populated databases before rollback. Keep credentials, customer records and raw provider logs outside public commits.
