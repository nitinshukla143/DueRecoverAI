# Accounting integrations

The owner can import receivables and payment allocations from QuickBooks Online, Xero, Zoho Books and TallyPrime. Imports are one-way. DueRecover never writes back to the accounting provider. The cloud features require administrator-provisioned OAuth credentials. There is no browser OAuth onboarding flow. Live accounts have not been tested.

## Try Tally without credentials

1. Start the disposable demo with `bash scripts/demo.sh`. Sign in with the account printed in the terminal and open **Accounting**.
2. Upload [the fictional voucher example](tally-example.xml), keep 30 days and confirm the USD company and terms. Check the new invoice TL-501 for Juniper Books. Its $800 total and $250 receipt leave $550 due.
3. Upload the same file again. The run should show zero new invoices and zero new receipts. The demo disables cloud providers.

Use a [TallyPrime export](https://help.tallysolutions.com/tally-prime/data-exchange-tally-prime/export-data-in-tally/) in the [voucher XML format](https://help.tallysolutions.com/sample-xml/). This importer accepts a subset. Filter to posted Sales and Receipt vouchers for one company, one workspace currency and one payment term. Export UTF-8 XML up to 2 MB and 500 vouchers. Keep a stable company per workspace. The operator verifies company, terms and currency.

- The party ledger name must exactly match one existing customer. Supply DATE in YYYYMMDD, VOUCHERNUMBER and PARTYLEDGERNAME. Keep GUID stable when supplied. The fallback identifier is the voucher number.
- Each sale needs one negative New Ref bill allocation matching the party ledger amount. The bill reference becomes the invoice number. Due dates use the selected days after issue. Each receipt needs positive Agst Ref allocations totaling its party entry. Include the original sales and their full receipt histories together on every upload.
- Exclude cancelled, optional, postdated and deleted vouchers. Convert unsupported encodings or layouts before import. DTDs and entity declarations are rejected. This feature does not connect to the Tally desktop process.

## Cloud setup

Review and run `php artisan migrate --no-interaction`. Use a test company first. Configure the private environment using the empty entries in .env.example. Set ACCOUNTING_WORKSPACE_ID to the intended business ID. Each installation supports one cloud workspace with one company per provider. Use distinct receivable portfolios to avoid duplicate debts across sources.

Obtain an authorized refresh token through the provider's own OAuth application. Use minimum permissions for invoices, contacts and payments and offline authorization where required. Do not paste credentials into chat, screenshots, Git or the run history.

| Provider | Private configuration and behavior |
| --- | --- |
| QuickBooks Online | QBO_REALM_ID, QBO_CLIENT_ID, QBO_CLIENT_SECRET and QBO_REFRESH_TOKEN. QBO_SANDBOX defaults to true. Use matching company and environment credentials. The adapter checks [linked payment lines](https://static.developer.intuit.com/output_html/qbo/docs/workflows/manage-linked-transactions.html) and uses the latest [refresh token](https://static.developer.intuit.com/output_html/qbo/docs/develop/authentication-and-authorization/faq.html). |
| Xero | XERO_TENANT_ID, XERO_CLIENT_ID, XERO_CLIENT_SECRET and XERO_REFRESH_TOKEN. Request [offline access](https://developer.xero.com/documentation/guides/oauth2/token-types). The adapter reads authorised and paid [sales invoices](https://developer.xero.com/documentation/api/accounting/invoices) and checks authorised receivable [payments](https://developer.xero.com/documentation/api/accounting/payments). |
| Zoho Books | ZOHO_ORGANIZATION_ID, ZOHO_CLIENT_ID, ZOHO_CLIENT_SECRET and ZOHO_REFRESH_TOKEN. Set ZOHO_REGION to the account suffix supported by this adapter (com, in, eu, com.au, jp or sa). Verify [OAuth endpoints](https://www.zoho.com/books/api/v3/oauth/) against the account region and confirm access to [invoice payment allocations](https://www.zoho.com/books/api/v3/invoices/). |

Refresh the Laravel configuration cache after changes. A provider marked **Configured** has settings present. Use **Sync next page** to check authorization and import the next page. This action writes eligible invoices and receipts immediately. To disconnect, disable the provider configuration, refresh the cache and revoke its grant. Reauthorization with a different seed refresh token replaces the stored rotation on the next successful refresh. Protect APP_KEY, configuration caches and database backups. Losing APP_KEY prevents decrypting rotated credentials.

## Scheduled operation

The existing Laravel scheduler must run every minute. Verify with `php artisan schedule:list --no-interaction`. The task `php artisan accounting:sync --no-interaction` processes one page per configured provider every 30 minutes. It requests ten records, resumes at the next page and wraps to the first after the last. This is a rolling scan. Large books take multiple intervals and page shifts can delay changes. No webhook or historical deletion feed is installed.

Run history is scoped to the owner. It shows source, UTC time, page, rows examined, newly created invoices, new receipts and up to 100 exceptions per run. Rows examined include excluded document types. Check the provider if a page repeatedly fails. Interrupted pages retain their cursor and previously committed invoices. Each invoice is its own transaction. Correct individual exceptions at the source and let the scan revisit them. Review plan limits and provider rate limits before enabling large imports.

## Reconciliation controls

- Stable source, company and remote invoice IDs establish the link. Existing unlinked numbers require review. Cloud customers match email and name. Missing contact details, unsupported invoice numbers, currency differences and over-quota records are skipped. Imported invoices are summaries without item or tax breakdowns.
- Local edits to linked invoices are blocked. A source can update totals and dates only before open plans, receipts, recovery, team events, portal links or checkout activity. Compare voids, deleted invoices, refunds and credit notes manually. No automatic reversal is attempted.
- Cloud totals less explicit allocations must equal the provider balance. A balance change alone cannot create a receipt. Payment IDs produce reserved acct- references scoped to the source and invoice. Replays check date and amount. A different local receipt, changed allocation, unexplained credit, active checkout or unresolved payment review prevents automatic posting. Reconcile these exceptions with source documents before taking further collection action.
- Posted receipts use the ledger's existing receipt path and cancel stale scheduled reminders. Promises remain separate. Tests use simulated provider responses. Validate authorization, payment details, pagination, revocation and rate limits against each intended account before production.
