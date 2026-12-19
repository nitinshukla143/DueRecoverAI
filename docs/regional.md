# Phase 17 · Region and privacy

Run `php artisan migrate --no-interaction` and restart long-running workers on upgrade. No additional credentials or packages are required. Back up before upgrading. Rollback refuses to discard recorded rates, redactions, consent events, taxed invoices or enabled privacy policies.

## Language and invoices

Select **Business settings → Preferred language**. English, UK English and Indian English share labels. Spanish, French, German, Brazilian Portuguese, Hindi, Arabic and Japanese use JSON dictionaries in `resources/lang`. The workspace controls navigation, dashboard, customer and invoice labels and selected portal text. Arabic sets RTL direction. Date and money displays use regional formatting on core screens. Enter amounts with a decimal point and no grouping. Advanced workflows, some form text, validation, PDFs and exports still use English. Customer data stays in its original language. Review translations with native speakers before launch.

Choose one of 32 currencies when creating an invoice. The currency is fixed on edit. Enter one GST or VAT percentage from 0 to 100 with up to two decimal places and optionally a registration identifier. Exclusive mode adds tax. Inclusive mode extracts tax from the entered total. Rounding is half up to the invoice minor unit, including whole JPY and KRW. For example, 120 inclusive of 20% VAT gives 100 net and 20 VAT. A 30 receipt leaves 90 due, with no change to the original tax. Invoice, portal and PDF show the breakdown. Existing and imported totals have no separate tax breakdown. There is no jurisdiction lookup, split tax, filing or automatic adjustment for settlement credits. Verify applicable rules before issuing invoices.

## Exchange rates

Under **Region & privacy**, enter the base currency equivalent of one foreign unit with up to eight decimal places. The latest applicable workspace date wins for each pair. Saving the same pair and date replaces that quote. Future dates are rejected. The dashboard estimates each outstanding foreign subtotal separately and prompts for missing rates. Check displayed dates for stale quotes. Changing base currency changes which pairs apply. Rates are manual. Payments, promises, credits and reconciliation remain in invoice currency.

## Owner controls

- Enable **Require explicit consent for email reminders** to block reminder delivery until a grant exists. Existing workspaces start with this switch off. WhatsApp requires opt-in. Opt-outs apply regardless of these settings. Workers check before sending. A request already in flight cannot be recalled.
- Use **Customers → Consent** to review the destination and record a verified grant or withdrawal with a short evidence reference. Use a ticket identifier without personal data. New permission can clear an ordinary block. Provider suppressions and spam complaints stay blocked. Shared WhatsApp numbers require review. The invoice link holder can stop reminders for the associated contact across that business, so treat links as confidential.
- Enable **Disable external AI processing** to prevent new OpenAI calls in collection workflows. Local templates and rules remain available. This setting does not disable payment, accounting or messaging integrations or remove earlier provider data.
- Download the customer JSON only for authorized recipients. It contains contact details, invoice summaries in minor units and consent history. It excludes message text and internal evidence. Store it securely.
- **Message retention** permanently removes text from up to 500 eligible read inbox messages per confirmed run. Choose 30–3650 days since receipt. Linked replies must also be closed and old enough. Their body, summary and resolution text are cleared. Unread items, pending cases, addresses, payment history, evidence, other copies, backups and provider data may remain. Check retention obligations before confirming. This is a manual tool with limited scope, without automatic compliance guarantees.

Voice permission is independent of WhatsApp. Private AI mode also disables live voice processing. Inbox redaction excludes voice transcripts. See [voice operations](voice.md).
