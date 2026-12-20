# Phase 26 · Additional bank sources and cash flow

Run `php artisan migrate --no-interaction`. Workspace owners use **Bank reconciliation → Bank connections** for imports and **Cash flow** at `/bank/insights` for analysis. Provider credentials are optional. The existing [TrueLayer connection](bank-feeds.md) and [statement uploads](bank-reconciliation.md) still work.

## Provider setup

This first release uses existing account authorizations. Provision credentials and consent outside DueRecover. There is one private server mapping per provider for the deployment and one account per mapping. Never enter secrets in forms or commit populated environment files. Keep test and live databases separate.

Use `GLOBAL_BANK_LIVE=false` in a nonproduction test environment. The isolated demo disables external calls. For live mode use production, HTTPS, debug off and `GLOBAL_BANK_LIVE=true`. Refresh cached configuration after changes. Test against provider sandboxes and confirm account access, retention terms and refresh limits before live use.

- **Plaid** needs `PLAID_WORKSPACE_ID`, `PLAID_CLIENT_ID`, `PLAID_SECRET`, `PLAID_ACCESS_TOKEN` and `PLAID_ACCOUNT_ID` for an already linked account with Transactions access. The importer pages through [Transactions Get](https://plaid.com/docs/api/products/transactions/), checks account IDs, ignores pending rows and reverses the Plaid amount sign for the statement ledger.
- **GoCardless Bank Account Data** needs `GOCARDLESS_WORKSPACE_ID`, `GOCARDLESS_SECRET_ID`, `GOCARDLESS_SECRET_KEY` and `GOCARDLESS_ACCOUNT_ID` from a linked requisition. Test mode requires the sandbox institution SANDBOXFINANCE_SFIN0000. The live path rejects that institution. Only booked entries are used. Keep transaction identifiers consistent across requisition changes. See the [quickstart](https://docs.gocardless.com/docs/bank-account-data/quickstart-guide) and [transaction fields](https://docs.gocardless.com/docs/bank-account-data/output-transaction-details).
- **India Account Aggregator via Setu** needs `SETU_WORKSPACE_ID`, `SETU_ACCESS_TOKEN`, `SETU_PRODUCT_INSTANCE`, `SETU_CONSENT_ID`, `SETU_SESSION_ID` and `SETU_ACCOUNT_REF`. Use an authorized FIU integration, a completed JSON session and a delivered INR deposit account with matching linked account reference. The importer reads the selected account's transactions and discards profile fields. It does not create consent or data sessions. For a later session refresh the private session and token settings and explicitly approve another import. See [consent](https://docs.setu.co/data/account-aggregator/api-integration/consent-flow) and [data retrieval](https://docs.setu.co/data/account-aggregator/api-integration/data-apis).

## Operations

Select a first day after existing manual coverage, confirm authorization and click **Import now**. The initial account fingerprint and start date are pinned. Use separate sources for separate accounts. Overlapping imports under different aliases can double-count cash. **Pause imports** stops daily imports locally. Revoke access separately at the provider.

With Laravel's minute scheduler running, `php artisan bank:global --no-interaction` runs daily at 03:15 application time for enabled Plaid and GoCardless sources. Subsequent requests overlap the last successful import by 14 days. Setu imports require owner action. Each successful batch runs the existing matching engine. These new sources read transactions only. TrueLayer retains its separate balance verification.

**Attention** keeps the previous successful data. Check credentials, rate limits, provider mapping, changed records and stable IDs. Use at most 5,000 transactions per request window. Incomplete or conflicting results require review. Changes outside the lookback window and provider removals need manual investigation. Provider support varies by country and account. No live calls or provider-hosted sandbox tests were performed for this build.

## Local AI and reports

New entries get a local multinomial naive Bayes suggestion using description words, English starter examples and up to 1,000 recent confirmations from that workspace. Unfamiliar or close results fall under Other. No external AI service receives transaction descriptions. Confirm corrections and use **Refresh suggestions** to include older entries or reclassify unconfirmed rows. The settlement CSV includes category and classification source. The suggestions have no measured accuracy guarantee. Review them before use.

The dashboard compares the last 30 calendar days including today with the preceding 30, separately per currency. It includes unmatched entries and transfers. Net movement equals signed deposits plus debits. The bars show category shares of debits. Missing history can distort comparisons. The figures do not measure profit, predict future collections or certify bank balances. Changes to labels never create receipts or alter matches.

Use [Cash planning](cash-plan.md) for forward-looking spending estimates, budgets and reserve alerts.
