# DueRecover AI challenge submission

[Plain text for the form](submission-rc4.txt) · [35-phase audit](challenge-entry.md) · [Official brief](https://www.geeksforgeeks.org/build-with-codex-access-code)

## Submission links

| Field | Public link |
| --- | --- |
| Project and code | [DueRecover AI](https://github.com/nitinshukla143/DueRecoverAI) |
| Commit history and instructions | [History](https://github.com/nitinshukla143/DueRecoverAI/commits/main/) and [AGENTS.md](https://github.com/nitinshukla143/DueRecoverAI/blob/main/AGENTS.md) |
| Runnable release | [v1.0.0-rc.4](https://github.com/nitinshukla143/DueRecoverAI/releases/tag/v1.0.0-rc.4) |
| Compiled application | [DueRecoverAI-v1.0.0-rc.4.zip](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/DueRecoverAI-v1.0.0-rc.4.zip) |
| Codex Evidence Pack File | [Download the Codex Evidence Pack (PDF)](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/DueRecover-AI-Codex-Evidence-Pack-rc4.pdf) |
| Supporting evidence | [Stage index and dated logs](https://github.com/nitinshukla143/DueRecoverAI/blob/main/codex-evidence/README.md) |
| Product video | [Narrated MP4](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-demo.mp4) and [English captions](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-demo.srt) |
| Business pitch | [Business presentation (PDF)](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-pitch.pdf) |
| Reproduction | [Guided tour](https://github.com/nitinshukla143/DueRecoverAI/blob/main/docs/walkthrough.md) |
| Optional server setup | [Environment, cron and queues](https://github.com/nitinshukla143/DueRecoverAI/blob/main/docs/environment.md) and [variable inventory](https://github.com/nitinshukla143/DueRecoverAI/blob/main/docs/environment.csv) |
| Release test results | [SQLite and MySQL CI](https://github.com/nitinshukla143/DueRecoverAI/actions/runs/51049079619) |

Use the runnable release link in the working-result field. There is no hosted app URL. The v1.0.0-rc.4 tag pins Phase 35 with the CommonMark security fix, refreshed recording and pitch. Choose DueRecoverAI-v1.0.0-rc.4.zip under Assets. Use main for the publication record and updated challenge documents.

[Release checksums and download verification](../codex-evidence/phase-35.md#commonmark-security-update)

## Website preview

Start the downloaded app and open /demo for chapter navigation and the transcript. Test the interactive promise and receipt example on the homepage, then explore the pricing and help pages. See the current [desktop homepage](../codex-evidence/site-1440.png), [mobile layout](../codex-evidence/site-390.png) and [tour page](../codex-evidence/tour-1440.png).

## Submission package

**Project name** — DueRecover AI

**One-line pitch** — Small studios can track a client’s promise, pause reminders on a dispute and follow up only on the balance they still owe.

[Watch the 125-second demo](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-demo.mp4) · [Read the guided tour](walkthrough.md) · [Review evidence](../codex-evidence/README.md) · [See the operational limits](launch-readiness.md)

The separate seven-slide business presentation covers the client problem, studio workflow, pricing and a proposed pilot. The video and screen captures use fictional data. No customer results or live integrations are claimed.

## Short description for the form

Small studios can lose track of which clients promised to pay and which actually paid. DueRecover AI keeps the invoice, reply and verified receipts together. A dispute pauses reminders. In the fictional walkthrough, a USD 250 receipt reduces the open balance from USD 750 to USD 500. The owner reviews a Spanish reminder for the remainder, then asks the finance assistant to explain cash profit. The Laravel and MySQL application includes a disposable SQLite demo with simulated delivery so reviewers can try it without provider credentials.

## How Codex contributed

Codex traced invoice balances through Laravel services and Blade views, helped implement tenant checks and payment rules, tested failure cases with provider fakes and exercised the demo in Chrome. An early import produced 705 SQL statements for 100 invoices. Batching reduced that measured run to 12. The regression test permits up to 20. Phase 33 added a repeatable demonstration after identifying that a separately started scheduler could not decrypt temporary demo data.

## Evidence mapped to the published rubric

| Criterion | Points | Where to look |
| --- | ---: | --- |
| Lifecycle coverage and depth | 30 | [Day one](../codex-evidence/day-01.md), [architecture](architecture.md), [release review](launch-readiness.md) and dated phase logs |
| Codex capability use and fit | 25 | [AI classification and approval](../codex-evidence/phase-31.md), [route audit and browser checks](../codex-evidence/phase-32.md) |
| Model and reasoning-effort discipline | 20 | [Session index](../codex-evidence/README.md) and individual logs. Page 3 of the PDF explains the recovered model and effort metadata. |
| Working result and engineering craft | 15 | [Reproduction steps](walkthrough.md), [access tests](../tests/Feature/LaunchReadinessTest.php) and both database suites |
| Problem worth solving and originality | 10 | Video scenes 5–11 and the proposed pilot below |

## Project summary

A client promises to pay on Friday. Another questions a charge. A third sends part of the balance. A small studio needs a different next step for each invoice. DueRecover AI connects those replies to the original invoice and keeps the balance open until the owner records a receipt.

The owner can import invoices, review suggested payment promises and schedule multilingual reminders in the business time zone. A dispute pauses reminders. OpenAI can draft messages and analyze replies when configured. The offline walkthrough uses local templates and manual review.

## Launch readiness walkthrough

Open /plans, compare monthly invoice limits, then follow the Free registration link. In the fictional dashboard search the workspace menu for “cash” and “command”. Show the [audit report](launch-readiness.md) and identify the pending external acceptance checks. Keep configuration and credentials off-screen.

## Autonomous finance assistant walkthrough

Use an isolated demo with simulated channels and the [assistant setup](finance-assistant.md). Enable the daily review at 00:00, run the monitor and process its jobs in the same environment. Show both simulated statuses. Ask “How profitable are we?” followed by “Why?”. Approve the proposal and show the new task.

## Financial Command Center walkthrough

After importing the fictional cash plan data, open Command Center in USD. Compare prior and current operating expenses, ask “How profitable are we?” and check the answer against Virtual CFO. Choose Track today, complete the action and reopen it. Switch currencies to show separate histories and actions. [Guide](command-center.md).

## Virtual CFO walkthrough

Open Virtual CFO after the [cash plan demo](cash-plan.md). Review cash profit, the largest expense and weekly runway. Set a sales target, check its pace, choose Monday reporting and save a manual snapshot. Download the PDF. The [fictional sample](../codex-evidence/cfo-sample.pdf) and [Phase 29 evidence](../codex-evidence/phase-29.md) use an isolated workspace with an additional software expense.

## Scenario walkthrough

Save a lower-sales scenario, compare its closing cash with the baseline and inspect the estimated reserve gap. Show the protected commitments and potential savings. Select simulated daily digests. [Phase 28 evidence](../codex-evidence/phase-28.md) includes provider-fake tests and mobile and desktop screenshots.

## Cash planning walkthrough

Use the [fictional eight-week statement](cash-plan-demo.csv) and [walkthrough](cash-plan.md) in a fresh demo. Show how rent lowers projected cash below reserve, then compare Payroll spend with the month-end budget estimate. Explain that no funds move and the health score is a planning heuristic. [Phase 27 evidence](../codex-evidence/phase-27.md) includes desktop and mobile views.

## Cash flow walkthrough

Import the [fictional bank statement](bank-demo.csv) in a fresh demo. Open Cash flow, correct a suggested category and refresh suggestions. Show that the confirmed label remains and that the cash total is unchanged. The 30-day charts require current sample dates. Show the provider cards as setup options. [Phase 26 evidence](../codex-evidence/phase-26.md) uses simulated responses.

## Connected bank walkthrough

In a fresh isolated demo, simulate one bank connection at `/bank/feeds`. Show the USD 1,650 booked and expected balances, refresh and open the single matched transaction. Explain that scheduled TrueLayer fetches can trigger reconciliation on completion. The demo uses fictional data. [Phase 25 evidence](../codex-evidence/phase-25.md) covers refresh, expiry and callback tests.

## Bank walkthrough

Import the [fictional statement](bank-demo.csv) under Operating in the December 2026 demo. Show two automatic matches. Link B102 to Receipt-3 and Receipt-4 for USD 1,925. Leave the USD 85 debit pending. Compare USD 3,263.50 net movement with USD 3,348.50 matched and download both reports. See [Phase 24 evidence](../codex-evidence/phase-24.md).

## Refund walkthrough

Simulate a USD 1,250 one-time invoice payment in the isolated demo. Open Payment review and approve a USD 250 simulated refund. Show the original receipt, USD 1,000 net and adjusted agency earnings. [Phase 23 evidence](../codex-evidence/phase-23.md) includes mobile and desktop captures and automated dispute checks.

## Automatic payment walkthrough

In the isolated demo, issue a monthly service invoice and open its private payment link in a separate browser session. Review the terms and simulate consent. Show the active mandate in Agency revenue, revoke it and confirm the original invoice remains unpaid. Use [Phase 22 evidence](../codex-evidence/phase-22.md) for retry and reconciliation tests. No live transfer is demonstrated.

## Recurring revenue walkthrough

In the fictional demo, set a USD 1,250 monthly fee, enable billing from today for Juniper Books at 12.5% commission, and issue the due invoice. Record a fictional USD 800 receipt. Show USD 450 outstanding, USD 100 commission and USD 700 net. Reserve the commission and record a simulated external settlement. Open the client view without exposing its URL. No real funds are moved in this walkthrough. [Desktop](../codex-evidence/revenue-1440.png) · [Mobile](../codex-evidence/revenue-390.png) · [Branded statement](../codex-evidence/branded-client-390.png)

## Agency walkthrough

Use fictional records. Add a second business in **Agency & workspaces**, show the empty EUR ledger, and switch back to the original USD workspace. Set a display name and accent. From Customers, create a seven-day customer link and preview it privately. Hide the URL and show only the scoped statement. Revoke access and verify the old link returns 404. The demo uses the app host. Domain mapping and subscription activation were tested with fixtures. [Portfolio](../codex-evidence/agency-1440.png) · [Mobile statement](../codex-evidence/client-390.png)

## Financial copilot walkthrough

In the fictional USD workspace, ask “How much is overdue?” and show USD 3,425 overdue out of USD 6,600 outstanding. Contrast the partial receipt on DR-105 with the dispute on DR-107. Ask “How much does Juniper Books owe?” locally and show USD 2,400 outstanding with USD 750 overdue. Download the executive summary. The local demo uses deterministic figures. AI commentary was tested separately with simulated responses. [Desktop](../codex-evidence/copilot-1440.png) · [Mobile](../codex-evidence/copilot-390.png) · [Sample PDF](../codex-evidence/copilot-summary.pdf)

## Voice walkthrough

Use the [offline practice steps](voice.md) with a fictional number. Preview a Spanish prompt and enter a typed payment commitment. Show the proposed amount and unchanged invoice balance. Demonstrate a callback request using a separate practice reply containing “human”. Label the provider flow as simulated. [Desktop](../codex-evidence/voice-1440.png) · [Mobile](../codex-evidence/voice-390.png)

## Global workspace walkthrough

Use fictional data. Choose Spanish and create a EUR 1,250 invoice with 20% exclusive VAT. Enter a rate of 1.09 USD per EUR and show EUR 1,500 outstanding beside its USD 1,635 estimate. Switch on local AI and strict email consent. Open a customer record to show channel permission history. Skip destructive retention actions. [Desktop](../codex-evidence/regional-1440.png) · [Mobile](../codex-evidence/regional-390.png)

## Payment negotiation walkthrough

Use [the two-session demo](negotiations.md) with DR-105. A customer requests time, the owner revises and approves the schedule, and the guest accepts. Show the distinction between the $75 settlement credit and $225 simulated receipt. Reopen the plan to show $450 still outstanding.

## Accounting walkthrough

Choose Accounting and upload [the fictional Tally XML](tally-example.xml) with the 30-day term in the disposable demo. Open TL-501 and verify $550 remains due. Repeat the upload to show duplicate prevention. The [cloud connectors](accounting.md) use simulated responses in automated tests.

## Workflow walkthrough

In a fresh demo, simulate a USD balance overdue by 7 days with **Assign and escalate**. Show how DR-105 qualifies while DR-106 and DR-107 are skipped. Save paused, activate, run once and open the team board to see the new escalation. A repeat run preserves the first deadline. See the [demo guide](workflows.md).

## Team walkthrough

Open Team and choose Harbor Design Studio in a fresh demo. Compare the agent workload and unassigned invoices. Open DR-107, read the private note, start review and record a reason for resolving the escalation. Show the team audit entry. The disputed invoice remains open. See [role boundaries](team.md).

## Inbox walkthrough

In a fresh demo, open Inbox and compare the WhatsApp dispute and email promise. Record an email from accounts0@example.test with subject DR-105 and text “We paid this morning.” Follow the conversation to the invoice and show the unchanged balance. Filter by WhatsApp to isolate the dispute. The [provider guide](inbox.md) distinguishes the offline flow from external services.

## Reproduce the demo

Use the release ZIP on macOS or Linux with Bash, PHP 8.4, Composer 2, PDO SQLite, GD, ZIP, XML, intl and mbstring. Extract it into a new folder, open a terminal there and run the following commands. The archive includes compiled assets. For a source checkout build them first with `npm ci && npm run build`.

```sh
composer install --prefer-dist --no-interaction
bash scripts/demo.sh --walkthrough
```

Use the login printed in the terminal at [the local demo](http://127.0.0.1:8176). Stop with Ctrl+C. For a persistent workspace follow the [MySQL setup](../README.md#run-locally).

1. On the home page select Payment verified. The sample balance falls from GBP 3,000 to GBP 2,000.
2. Sign in and open Recovery. DR-106 has a promise. DR-107 has a dispute and blocks reminders.
3. Open DR-105 in Invoices. Record USD 250 using a unique fictional reference. The remaining balance falls to USD 500. Choose Spanish in Recovery assistant and draft a reminder. Leave it pending.
4. Review Analytics and Overview. The overdue total falls from USD 3,425 to USD 3,175. The promise still awaits verification.

[Watch the current 125-second walkthrough](https://github.com/nitinshukla143/DueRecoverAI/releases/download/v1.0.0-rc.4/phase-35-demo.mp4). All records are fictional. No external messages, provider charges or real bank transfers occur.

## Additional customer demonstration

In a fresh disposable demo, use the [Phase 10 walkthrough](invoice-payments.md#try-the-customer-flow) to let a customer pay part of DR-105 and submit a promise for the rest. The original Phase 9 video demonstrates the earlier owner workflow. [Desktop portal](../codex-evidence/portal-1366.png) and [mobile portal](../codex-evidence/portal-390.png) show the additional experience. The demo simulates payments and the integration tests use signed provider fixtures.

## Daily priority walkthrough

Start a fresh demo, open **Collection priorities** and compare the USD 1,275 promise with the USD 1,525 historical estimate. Use **Review first** to locate the disputed invoice and **Follow up** to open the partial payment in the assistant. Neither forecast amount counts as a receipt. See the [method and limitations](intelligence.md), [desktop view](../codex-evidence/intelligence-1440.png) and [mobile view](../codex-evidence/intelligence-390.png).

## Business case

Start with small design studios and agencies that invoice across borders. Recruit five studios through bookkeeper referrals for a proposed four-week pilot. Measure minutes spent per overdue invoice against the prior four weeks, check for reminders sent during disputes and ask whether owners would pay $9 per month. The free tier supports 10 invoices per month. Starter supports 100. These are configured offers. Pilot results, paying customers and recovery improvements remain unverified.

## Codex and engineering evidence

Use the [lifecycle index](../codex-evidence/README.md), [project instructions](../AGENTS.md) and [architecture](architecture.md). A reproducible example of Codex iteration is the import regression test. It started at 705 SQL statements for 100 invoices and measured 12 after batching. The original logs used GPT-6 as a family label. The saved turn context later identified gpt-6.3-astra with low effort. The PDF maps the work to Understand, Plan, Build, Test, Review, Document, Ship and Automate.

## Before submitting

The [GeeksforGeeks challenge brief](https://www.geeksforgeeks.org/build-with-codex-access-code) calls for a public repository with commit history and AGENTS.md, a Codex evidence pack and a live URL or runnable release. It sets a one-month window from the workshop. The workshop date remains unspecified.

- [x] Publish the reviewed commits. Verify AGENTS.md, the evidence index, the Phase 35 log, a screenshot and the tour from the public tag without authentication.
- [x] Publish the runnable ZIP, demo, captions and pitch. Download all four anonymously and compare SHA-256 digests. Confirm the clean rc.4 installation uses CommonMark 2.11.1 and passes the SQLite suite.
- [x] Verify the standalone 127-page PDF against the [published checksum](../codex-evidence/phase-35.md#evidence-pack-publication).
- [ ] Download the PDF and attach it to the required **Codex Evidence Pack File** field. The separate business presentation is optional supporting material.
- [ ] Confirm workshop eligibility and inspect the [submission form](https://docs.google.com/forms/d/e/1FAIpQLScmhNGybHj5MBDIqfYy_u_bZWBR7xec9_VbiInaSVbRYESVjg/viewform) for current fields. Google requires sign-in to view the form. Its exact fields remain unverified.
- [ ] Review public materials for personal information and secrets, then submit with authorization. No entry has been sent.
