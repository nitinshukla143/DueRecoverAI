# Recovery assistant

## Setup and data handling

The application works locally with no API key. The available reminder languages are English, Spanish, French, German, Brazilian Portuguese, Hindi, Arabic and Japanese. Local keyword checks are limited and can miss disputes or flag innocent phrases. Read every original reply.

For OpenAI, place a project API key in the server's private environment as OPENAI_API_KEY. OPENAI_MODEL defaults to gpt-4.1-mini. Clear cached configuration and restart long-lived workers after a change. The label “OpenAI configured” means a key is present. It does not check access or billing. Requests may incur API charges. Each saved model result shows the configured model and reported total token count when available. This is not a billing report.

- Reminder requests contain language instructions and overdue status. The application substitutes the invoice number, balance and due date after generation.
- Reply analysis sends the pasted text, date received, time zone, currency and balance. Remove sensitive details from replies first. Customer names and emails are not added separately. **Review manually** skips the provider.
- The server requests store=false. Replies, suggestions, approved wording and resolution notes are stored in the application database. Restrict access to backups and define retention before processing real customer data.
- Requests use the [Responses API](https://developers.openai.com/api/docs/quickstart) and [Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs). Check [model support](https://developers.openai.com/api/docs/models/gpt-4.1-mini) when changing models.

## Review workflow

1. Choose a real workspace invoice with an open balance. Saving any draft or reply locks invoice edits. Review drafts for accuracy and tone before approving. Approval saves wording only. Scheduling requires separate authorization. See [delivery rules](communications.md).
2. Paste a reply, specify the date in the workspace time zone, and choose analysis or manual review. AI summaries are in English. The model is asked for the first explicit commitment only. Confirm or correct the suggested fields. Leave both amount and date blank for non-commitments.
3. Confirm a dispute to keep reminders paused. Pending dispute flags also block new drafts and approvals. Dismiss incorrect flags or clear the checkbox before confirming. Existing approved text is historical and may be stale.
4. Only one promise may remain open per invoice. When the due date passes, the app compares the confirmed amount with the reduction in balance since confirmation. This measures receipts entered later, including backdated entries. It does not verify whether payment arrived on time. Verify the history before contacting a customer.
5. Close an entry with a resolution note. Closing a combined dispute and promise closes both. A receipt alone does not resolve a dispute. Use a separate review when a new commitment is agreed.

## Provider smoke test

Use fictional data only. Create a USD invoice for 100.50 and request a Spanish draft. Check that the invoice number, balance and date match the ledger. Analyze “I will pay USD 30 tomorrow. Please check the duplicate charge.” with an explicit received date. Check the suggested amount, next calendar day, and dispute flag before confirming. Confirm the balance remains 100.50. Provider behavior may vary.

If a request fails, check credentials, access to the model, billing and connectivity privately. The app rejects incomplete or invalid responses. Use manual review for replies. Leaving the key blank enables local templates.

## Plan usage

The [billing page](billing.md) counts model attempts before the provider call, including attempts that fail. Manual reply review and local templates do not use the AI allowance. Token counts on successful entries are separate from plan request counts.

## Choosing which invoices to review

[Collection priorities](intelligence.md) recommends a next step and links to the relevant record. Optional AI tactic selection uses the same monthly allowance. It cannot issue payment instructions or send messages.

## Payment plans

Active plans pause standard reminders and prevent confirming a parallel promise. Existing promises and disputes require review before approval. See [negotiation controls](negotiations.md).
