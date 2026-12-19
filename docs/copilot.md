# Financial copilot · Phase 19

Open **Financial copilot** from the owner dashboard. Select an invoice currency and click **Refresh**. All portfolio figures, rankings and reports use that single currency. Dates follow the business timezone. The page reads the current records on each request. No migration, background task or extra dependency is required. Refresh cached routes and views on an existing deployment.

## Ask a question

**Ask locally** uses English phrase matching. The matched metric appears with the answer. The examples are clickable. Each question stands alone. Try the following.

| Question | How to read the answer |
| --- | --- |
| How much is overdue? | Unpaid balances due before the workspace date |
| What is our outstanding balance? | Gross invoices less recorded receipts and settlement credits |
| How much did we collect this month? | Confirmed receipts by payment date in the current calendar month |
| What cash is expected in the next 30 days? | Today through day 29, with commitments separated from estimates |
| How much is promised in the next 30 days? | Remaining eligible promises and scheduled installments in the forecast |
| Who owes us the most? | Highest outstanding customer balance, with the top five available below |
| How much is disputed? | Outstanding balances on dispute hold |
| Who should I follow up with? | Eligible count and ranked recommendations |
| Which balances are at risk? | Active alert types and exposure per alert |
| How much does Juniper Books owe? | Local lookup of an exact, unique customer name and its overdue portion |

Customer lookups change the answer only. The cards, alerts and report remain workspace-wide. Missing or duplicate customer names require clarification. Use **Customers** to check the name. Unsupported periods, multiple conditions and arbitrary filters can be misunderstood. Confirm the displayed metric and currency. Use Analytics for other reporting windows. This is a receivables snapshot and does not measure profit or recognized revenue.

## Risk alerts and decisions

The dashboard links to balances more than 30 days overdue. The copilot shows separate alerts when at least half of outstanding debt is overdue, any invoice is over 30 days late, a disputed balance is open, a confirmed promise remains short after its date, or one customer holds at least 40% of outstanding balances. The thresholds are fixed product defaults. The missed commitment alert counts the uncovered amount. Other flags use relevant outstanding balances. Alerts can overlap, so do not sum them. They appear on page load and do not send notifications.

The action list uses [collection priorities](intelligence.md) and shows up to five eligible invoices and five requiring review. Pending live calls and voice reviews move otherwise eligible invoices into review on this page. Paused invoices remain in the counts. Verify contact preferences and payment activity before acting. The copilot cannot send a message, approve a promise or post a payment.

## Executive reports and external AI

**Download summary PDF** creates an on-demand report locally. It includes the portfolio snapshot, alert exposures and selected invoice priorities. Store downloads securely. The report can contain the business name and invoice references. Requests and reports are not saved as a copilot chat history.

The existing OPENAI_API_KEY and model configuration enable two optional actions unless **Region & privacy → Disable external AI processing** is on. Each requires explicit consent and reserves one monthly AI request before the provider call. An unsuccessful provider response may consume quota. Local operations remain available.

- **Ask AI** sends the question and example metrics to classify the requested metric. A recognized customer lookup stays local. Name matching is not general redaction. Keep sensitive details out of AI questions. The provider cannot run queries or supply monetary answers.
- **Generate AI report PDF** sends currency, aggregate minor-unit figures, alert labels and group counts. Customer identities, invoice references, question text and transcripts are omitted. The assistant drafts a summary and internal review priority. Laravel supplies amounts and invoice decisions. Output with numeric digits, currency symbols, markup or excessive length is rejected. Review the commentary for factual errors before sharing.

Local labels and PDFs are mainly English. No provider is needed for the fictional walkthrough. Run `vendor/bin/phpunit --filter CopilotTest` for the focused suite.
