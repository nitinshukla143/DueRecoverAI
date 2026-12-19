# Receivables guide

Customers are unique by email within the workspace. You can edit their contact details or delete contacts without invoices. An invoice has one description and one total. Use the final amount owed. Tax calculations, multiple line items and bank verification are outside this version.

## CSV and Excel

Download the blank CSV header in **Import invoices**. For Excel use one .xlsx sheet. For CSV use comma-separated UTF-8. Keep the exact column order shown here. These example records are fictional.

```csv
customer,email,number,description,issued_on,due_on,amount
Maple Studio,billing@example.test,INV-001,Design,2025-01-01,2025-02-01,1250
Maple Studio,billing@example.test,INV-002,Support,2025-02-01,2025-03-01,300
```

- Up to 500 invoice rows per file, 2 MB uploaded and 8 MB expanded for XLSX. Use values instead of formulas. Legacy .xls is unsupported.
- Enter dates as YYYY-MM-DD or Excel dates. Issue dates must be today or earlier in the business time zone. Due dates must be on or after issue.
- Invoice numbers accept up to 50 ASCII letters, digits, underscores or hyphens. Keep leading zeros using text cells. Use a new number for each invoice.
- Confirm the workspace currency before uploading. Enter positive plain amounts up to 12 whole digits. JPY and KRW require integers. Other supported currencies allow up to two decimal places.
- New customer emails create contacts. Existing emails must match the saved customer name. Any invalid invoice rolls back the entire batch. Correct the indicated row before retrying.

## Balance rules

Record only money confirmed by the operator, never a customer promise. Use the receipt date and a unique reference per invoice. Payment dates must fall between issue and today. Duplicate references and overpayments are rejected. Receipts cannot be changed through the UI.

Outstanding equals original total less accepted settlement credits and recorded receipts. Only receipts count as cash received. Overdue includes only positive balances due before the local date. Ageing groups those balances by days past due. Verified receipts are all-time totals. Different currencies are never added together.

PDFs are regenerated from current contact and business details and payment history. Save a copy for historical records. The bundled font has limited script coverage. Test representative names before distributing invoices.

## Follow-ups

Opening the recovery screen does not change the invoice. Saving a reminder or reply locks invoice edits even if later dismissed. Confirm terms before starting. Record receipts on the invoice separately. See [recovery](recovery.md).

Recording a partial or full receipt cancels all still-scheduled reminders for that invoice. Approve fresh wording for a remaining balance. See [communications](communications.md).

## Analytics

Overview shows all-time receipts and groups balances older than 60 days together. [Analytics](analytics.md) filters receipts by activity month and splits older balances into 61–90 and 91+ days. Outstanding and overdue totals use the same ledger on both screens. Confirmed promises influence expected timing only.

## Subscription limits

Imports share customer and monthly invoice quotas with manual entry. A row that exceeds either quota rolls back the batch. Existing customers matched by email do not consume an additional slot. See [billing](billing.md) for the reset rules.

## Customer invoice payments

See [the customer portal guide](invoice-payments.md) for separate merchant credentials, signed callbacks, partial receipts and review exceptions. Invoice checkout history locks edits. Keep customer receipts separate from SaaS subscription payments.

## Linked invoices

Use [Accounting](accounting.md) for provider sync or Tally vouchers. Source-linked invoices have protected fields. Manual receipt references cannot begin with acct- or online-. Review existing payments before importing.

Manual invoices support per-invoice currency, GST and VAT. Reporting conversions leave gross receipts and balances in their original currency. See [regional controls](regional.md).

Recurring agency invoices are locked after issue. Record payments through the normal receipt flow. See [agency revenue](agency-revenue.md).
