# Phase 25 · Read-only bank connections

The workspace owner opens **Bank reconciliation → Bank connections** at `/bank/feeds`. This integration uses TrueLayer Data API v1. The default live provider group is UK Open Banking. Available banks and permissions depend on the provider account. This connector does not initiate payments.

For Plaid, GoCardless and India Account Aggregator through Setu, see [additional bank sources](global-banking.md).

## Setup

1. Back up the database and run `php artisan migrate --no-interaction`. Use a stable application encryption key, durable queues and shared lock-capable cache. Populated feed history prevents rollback.
2. In an isolated nonproduction workspace configure `TRUELAYER_CLIENT_ID`, `TRUELAYER_CLIENT_SECRET`, `TRUELAYER_LIVE=false` and the canonical `APP_URL`. The connector requests the mock bank in sandbox. Keep secrets and callback query strings out of logs. Never mix test and live financial records.
3. Register the exact redirect URL `{APP_URL}/bank/feeds/callback`. Enable accounts, balance, transactions and offline access. Allow HTTPS POST requests to `{APP_URL}/webhooks/bank/truelayer`. Use the same origin for sign-in and the redirect. The single-use consent state lasts ten minutes and binds the owner, workspace and environment.
4. Run Laravel's scheduler every minute and supervise a default queue worker using `php artisan queue:work --no-interaction`. Restart workers and refresh configuration after changing credentials. `php artisan bank:sync --no-interaction` queues due feeds. Run it only when provider access is intended.
5. Before production, verify sandbox consent, refresh, callback delivery, balance comparison and disconnection. Use approved live credentials, production mode, HTTPS, debug off and `TRUELAYER_LIVE=true`. Set `TRUELAYER_PROVIDERS` to the permitted provider group if different from `uk-ob-all`. Missing credentials disable new connections. No live or hosted sandbox access was exercised in local verification.

## Connect and reconcile

Choose one account per authorization. Enter its currency, first posting day and booked balance immediately before that day. Avoid overlap with manual imports. Choose a date supported by the bank's history. Confirm read-only access and authorize at the bank. Additional accounts need separate authorizations. Reconnecting the same provider account requires the original opening details. An account issued a new provider identifier may appear as a new feed. Review history before reconnecting.

- The first sync and manual refresh fetch directly. Every five minutes the scheduler checks for feeds due after six hours or pending results. Scheduled HTTPS requests use asynchronous fetching. Each subsequent sync overlaps seven days to capture late postings.
- A completion callback can trigger immediate reconciliation of a requested fetch. It does not stream every bank posting. The callback is an untrusted hint. The app checks the stored task UUID and fetches results with the encrypted account credentials from a fixed provider host. It ignores supplied URLs, amounts and unknown tasks. The scheduler polls pending tasks if callbacks are missed.
- Posted transactions use a hash of the stable normalized provider ID. The reference comes from provider reference metadata or the complete short description. Exact [Phase 24 matching](bank-reconciliation.md) runs during ingestion. Bank fees appear as posted by the bank. Review grouped deposits or unmatched records manually. File imports cannot write to reserved FEED- aliases.
- **Balanced** means opening plus signed feed entries equals the bank's current booked balance. Available funds and pending items are excluded. This check does not prove every entry has a ledger match. **Difference** shows the signed gap. Check the opening figure, late postings, duplicates and missing history. No balancing receipt is created.
- **Attention** retains the last successful snapshot. Check consent, currency, provider response and date range. A changed transaction, missing stable ID, incomplete response or over 5,000 rows in a fetch requires review. Very old corrections and removed transactions may need manual investigation. The connector does not automatically delete or overwrite posted records.
- **Disconnect** clears local credentials and stops syncing while preserving history. Revoke provider consent at the bank too. An invalid refresh grant removes local tokens and marks the connection expired. Reauthorize to resume.

## Fictional demo

Use the isolated demo at `/bank/feeds`. Keep USD 1,000 as the opening balance, confirm and select **Simulate connection**. The fictional USD 650 deposit brings the booked and expected balances to USD 1,650. Refresh and inspect the single transaction. An existing allocation of Receipt-1 leaves it pending for review.

Provider references include [authorization](https://docs.truelayer.com/docs/create-a-connection-v1), [auth links](https://docs.truelayer.com/docs/generate-an-auth-link), [transaction identifiers and dates](https://docs.truelayer.com/reference/getaccounttransactions), [booked balances](https://docs.truelayer.com/reference/getaccountbalance) and [asynchronous completion notifications](https://docs.truelayer.com/docs/asynchronous-calls-and-webhooks).
