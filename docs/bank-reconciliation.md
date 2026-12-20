# Phase 24 · Bank reconciliation

Run `php artisan migrate --no-interaction`. Open **Bank reconciliation** at `/bank` as the workspace owner. Run the Laravel scheduler every minute. The hourly `php artisan bank:reconcile --no-interaction` runs at minute 20. Import and **Run matching** also check existing entries. File imports need no provider credentials. See [Bank connections](bank-feeds.md) for optional automated feeds.

## Prepare a statement

Download the template. Use a single worksheet XLSX or UTF-8 comma-separated CSV with exactly these headers, up to 500 rows, 2 MB uploaded and 8 MB expanded. Replace Excel formulas with values. Keep IDs as text. Use a stable account alias such as Operating and omit account numbers and sensitive descriptions. Uploaded files are parsed temporarily. Normalized transaction fields persist in the database.

| Column | Meaning |
| --- | --- |
| transaction_id | Unique ID within the workspace and account alias. Letters, digits, dot, underscore, slash, colon or hyphen. Start with a letter or digit. Aliases and IDs are uppercased. |
| reference | Exact ledger receipt reference, case external ID or fallback UUID, or paid reseller payout provider ID, proof or fallback UUID. Leave blank for manual matching. |
| currency | Supported three-letter currency. No exchange conversion. |
| amount | Signed net movement. Positive deposit or negative debit. Use decimal points without thousands separators. JPY and KRW use whole units. |
| posted_on | Posting date in YYYY-MM-DD format, no later than today in the workspace. |
| fee | Nonnegative fee already included in net movement. Leave blank if none. |
| description | Optional label up to 255 characters. |

Duplicate IDs within a file, changed details under an existing ID and invalid rows reject the whole import. Exact repeat imports skip unchanged entries. A different alias creates a separate account. Check the alias carefully.

## Match and investigate

Automatic matching needs one pending row and one unique, unused source with identical nonempty reference, currency and signed amount before fees. For example, USD 648.50 deposited plus USD 1.50 fee matches a USD 650 receipt. A debit of USD −41.25 plus USD 1.25 matches a USD −40 reversal. The bank date cannot precede the receipt date, original receipt date for a reversal, or invoice issue date for a payout. Verify provider timing separately.

- **Pending** means no unique eligible match. Review settlement lets the owner combine up to 100 unused records of the same currency with an exact signed total. Check bank details before confirming.
- **Automatic** and **Manual** reserve linked records against reuse. Linking never creates receipts, collects promises, changes invoice balances or initiates transfers.
- **Review** means a linked source disappeared or changed on recheck, for example a reversed payout. It remains reserved and excluded from matched net until investigated.
- **Unlink** removes all links and changes the entry to **Held**. The scheduler skips it. Confirm a new manual match when appropriate.

## Reports and limits

Filter by account, posting dates and status. Each currency shows deposits, debits, included fees, net movement, matched net and unresolved count. Fees are already in net movement. **Export CSV** uses the applied filters and includes category and classification source. See [cash flow and categorization](global-banking.md). **All unlinked ledger records** exports the whole workspace's unused receipts, successful refunds, lost disputes and paid reseller payouts, independent of filters. The reports contain financial data. Keep them private.

File imports check transactions against existing records. Connected accounts support separate booked balance checks. Neither workflow splits one receipt over multiple deposits or posts accounting adjustments. Unrelated bank expenses remain unresolved. Matching reads workspace history into memory. Profile larger ledgers before deployment. Back up before migrating. Rollback blocks removal of populated statement tables.

For a fictional walkthrough use [the sample statement](bank-demo.csv) with the December 2026 demo. For a newly seeded demo on another date, adjust posting dates to follow the seeded receipts and stay on or before today.
