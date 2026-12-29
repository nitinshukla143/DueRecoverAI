# DueRecover AI product walkthrough

[Deploy rc.5 to private staging](staging-rc5.md) · [Nine test logins](staging-rc5.md#6-create-the-nine-role-accounts) · [Cron and worker setup](staging-rc5.md#8-install-the-queue-worker)

## Workspace navigation and lists

Use Ctrl+K or Cmd+K to search the workspace menu. On a phone, open the menu from the header. Start on Overview and follow a currency total into Invoices. Search for a customer, filter by payment status and currency, then move to the next page. Clear filters to return to the complete list.

In Customers, search by name or email. Choose New invoice for the selected customer or open the three-dot menu for portal access, consent, editing and deletion.

Lists with totals show row ranges and numbered pages. Simple pagers offer previous and next links. Lists on the same screen use separate page parameters. Short dashboard previews, selectors and export contents remain independent of list pagination.

Inventory and invoice forms show 50 choices per page. With JavaScript enabled, choose a line item, switch item pages and add a second item. Verify the first selection, prices and draft reference before saving. Without JavaScript these links reload the form. To invoice a specific customer, use New invoice in the searchable directory.

The catalog and supplier lists show 15 rows each. Check that stock totals stay constant as pages change. Annual journals and customer scores still use full report calculations. Profile those reports with representative history before production sign-off.

## Demo setup

The disposable demo uses its own launcher. For a persistent MySQL installation, follow the [environment and worker guide](environment.md).

[Video with English narration and open captions](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/product-tour-rc5.mp4) · [Timed transcript](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/product-tour-rc5.srt) · [Desktop](../codex-evidence/workspace-1440.png) · [Mobile](../codex-evidence/workspace-390.png)

For the challenge, [Download the Codex Evidence Pack (PDF)](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/DueRecover-AI-Codex-Evidence-Pack-rc4.pdf) for the file upload. Use the [plain-text submission](submission-rc4.txt) and [phase audit](challenge-entry.md) alongside this walkthrough.

## Phase 35 website

Use the [compiled release ZIP](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.5/DueRecoverAI-v1.0.0-rc.5.zip) under Assets. The GitHub source ZIP requires an additional frontend build. After starting the demo, choose Product tour to play the self-hosted video or jump to a chapter. Pricing, Features and Help are in the main menu. Use the footer for Contact, Privacy and Terms. The demo uses self-service help unless an operator configures a public email address.

## Start a clean demo

Use a separate local directory with Bash, PHP 8.4, Composer 2, PDO SQLite, GD, ZIP, XML, intl and mbstring. Use a local development machine. The release ZIP contains built assets. For a source checkout, also install Node.js and run `npm ci --ignore-scripts` and `npm run build`. Stop Vite and any previous demo using port 8176 first.

```sh
composer install --prefer-dist --no-interaction
bash scripts/demo.sh --walkthrough
```

Open the address printed by the launcher. Keep the temporary login outside screenshots. The launcher prints a path to studio.csv for the bank import. Copy the path before switching to the browser. On macOS use Command+Shift+G in the file chooser. The walkthrough checks for due finance reviews every five seconds within the disposable environment. External summary delivery is disabled. The ordinary demo command omits the file and polling.

[Business presentation (PDF)](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-pitch.pdf)

## Current 84-second product tour

[Play the current narrated walkthrough](../resources/product-tour.mp4) or open Product tour in the app. The recording uses isolated fictional data created during capture. For a fresh demo, add a print at USD 50 and supplier North Press. Order ten units at USD 20 each, receive all ten, invoice three to Blue Peak and record a USD 50 receipt. Expect USD 100 outstanding, USD 140 remaining inventory and USD 90 gross profit. No provider is needed.

- 00:00 Payment promises
- 00:07 Collections
- 00:14 Purchasing
- 00:21 Receiving stock
- 00:28 Catalog sales
- 00:35 Itemized invoices
- 00:42 Partial payments
- 00:49 Outstanding balance
- 00:56 Gross margin
- 01:03 Supplier balances
- 01:10 General ledger
- 01:17 Choosing a plan

## Archived rc.4 recording (125 seconds)

| Start | Action | What to verify |
| --- | --- | --- |
| 00:00 | Toggle the landing page example from Promise received to Payment verified. | The GBP balance changes from 3,000 to 2,000. This illustration is independent of the USD ledger. |
| 00:12 | Visit Features and open registration. | Use the seeded account for the walkthrough. |
| 00:23 | Sign in to Harbor Design Studio. Compare Overview with Collection priorities. | USD 6,600 outstanding and 3,425 overdue. A promise and an estimate are separate from receipts. |
| 00:37 | Open DR-107 in Recovery. | The dispute blocks reminders while the studio investigates. |
| 00:44 | Open DR-105 from Invoices. In the fictional workspace only, record a verified payment of 250 dated today with reference Studio-250. | The invoice balance falls from 750 to 500. Record it only once. |
| 00:58 | Open its recovery assistant, select Spanish and draft a reminder. Leave it pending. | The draft reflects the remaining balance. The local template sends nothing. |
| 01:04 | Return to Overview. | Outstanding is 6,350. Overdue is 3,175. Verified receipts are 4,000. DR-106 still has a promise. |
| 01:13 | In Bank reconciliation use account Operating. Import the generated studio.csv once. In Cash plan confirm 7,500 cash and a 6,500 reserve. Add a Facilities expense of 3,500 due five days ahead and a Payroll budget of 5,000. | The file has eight weeks of fictional Sales, hosting and payroll entries. Scheduled expenses remain separate from posted spending. |
| 01:19 | Open Virtual CFO and then Command Center. | In the 30-day window, 11,700 in Sales credits less 8,350 in operating costs gives 3,350 cash profit and 28.6% margin. This estimate uses bank activity. |
| 01:32 | Ask “How profitable are we?” then “Why?” | The local response explains the calculation. |
| 01:39 | Enable Daily review, choose 00:00 and both simulated channels. Save, wait one polling interval and refresh. | One review appears. Weekly median flags can differ from the 30-day comparison. |
| 01:45 | Approve the proposal once. Check Executive actions. | One task appears. Approval never moves money. |
| 01:52 | Open Help. | Review setup and invoice guidance. |
| 01:58 | Open Pricing from the home page. | Free covers ten monthly invoices. Starter offers 100 at USD 9 per month. Live checkout requires provider setup. |

Stop with Ctrl+C. A new run resets the fictional ledger. If the date changes during the session, restart before comparing time-sensitive figures.

## Explore the rest of the product

Use fresh disposable sessions for scenarios that modify balances. Menu search finds tools by name. An empty search restores navigation.

- **Setup and sales** — [Region, consent and currencies](regional.md), [invoices and imports](receivables.md), [customer portal](invoice-payments.md), [payment plans](negotiations.md).
- **Collection operations** — [Priority scoring](intelligence.md), [reply analysis](recovery.md), [inbox](inbox.md), [outbound scheduling](communications.md), [voice](voice.md), [team](team.md) and [workflows](workflows.md).
- **Money and accounting** — [Accounting sync](accounting.md), [payment exceptions](payment-review.md), [reconciliation](bank-reconciliation.md), [bank feeds](bank-feeds.md) and [international banking](global-banking.md).
- **Planning** — [Financial copilot](copilot.md), [cash plan](cash-plan.md), [scenarios](financial-scenarios.md), [Virtual CFO](virtual-cfo.md), [Command Center](command-center.md) and [daily reviews](finance-assistant.md).
- **Business model** — [SaaS plans](billing.md), [agency workspaces](agency.md), [reseller revenue](agency-revenue.md) and [recurring collection](recurring-payments.md).

See the [extended demonstration scenarios](submission.md) for portal and integration examples. Provider simulations do not establish production readiness.
