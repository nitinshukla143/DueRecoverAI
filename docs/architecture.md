# Phase 1 design

## User problem

A business may receive a promise for part of an invoice across time zones. Treating that message as payment understates the balance. The first validation target is an agency handling international invoices. Ask how they track promises today, what confirms a receipt and how often a follow-up is missed. No interviews or revenue are claimed.

## Implemented boundaries

GET / renders a named Blade view inside layouts.app. Vite bundles Bootstrap CSS and plain JavaScript locally. The two example states are fixed copy. No customer data is read. Laravel uses database-backed sessions, cache and queues with the default environment template.

One user can own many workspaces. Each workspace has a name, required three-character currency, locale (default en), IANA time zone field (default UTC) and timestamps. The owner foreign key prevents accidental deletion. Ownership transfer requires a future workflow. The table alone does not enforce request-level tenant isolation.

## Next milestones and acceptance checks

1. Add authentication, workspace creation and policies. Validate ISO 4217 codes, locales and IANA zones before writes. Test two owners against every read and write route.
2. Scope customers and invoices by workspace. Keep integer minor units with an explicit currency and appropriate decimal scale. Aggregate each currency separately. Record confirmed payments once and preserve a separate promise history.
3. Extract suggested commitments from replies. Require review for uncertain amounts and dates. Resolve local business times before scheduling in UTC. Recheck balances before dispatch and suppress duplicates.
4. Add analytics, billing and deployment after testing with fictional data. Record pilot results only with permission.

## Operations

Review pending migrations before applying them. The first workspace migration creates a new table without changing existing users. Its down method drops the table and all workspace data. Back up populated databases before rollback. Keep credentials, customer records and raw provider logs outside public commits.
