# Receivables analytics

Open **Analytics** in the workspace menu. The default view uses six calendar months and 30 forecast days. Select 3, 6 or 12 months and 30, 60 or 90 days. Apply changes before exporting. The default currency is the workspace currency when invoices exist in it, otherwise the first available currency in alphabetical order. No conversion is performed.

## Reading the dashboard

- **Outstanding** includes every unpaid balance in the selected currency. **Overdue** is the portion due before today in the workspace time zone. An invoice due today is current. Age buckets reflect calendar days, including weekends.
- **Received** sums verified receipts by payment date over the chosen calendar months, including the current partial month. The activity chart groups invoice totals by issue month and receipts by payment month. A payment can appear in a different month from its invoice.
- **Forecast** estimates incoming receipts from today through the selected number of days, inclusive of today. Seven-day buckets begin today. The final bucket may be shorter. The chart separates promised and other estimated receipts. Select a legend label to toggle a series or expand **View figures** to read exact amounts.
- The activity setting changes the monthly chart and received total. The horizon changes the forecast. Neither limits current balances or customer history.

## Allocation order

1. Start with the original invoice total less accepted settlement credits and verified payments. A pending dispute flag or unresolved confirmed dispute puts the full remaining balance on hold.
2. For an active [installment plan](negotiations.md), allocate unpaid installments to their scheduled dates in the promised series. Otherwise, for an open confirmed promise, subtract the reduction in balance since confirmation from the promised amount. Limit the result to the range from zero through the current balance. Allocate this amount to the promised date.
3. Allocate the rest to the due date plus the customer's median nonnegative settlement delay. Use zero additional days until three fully paid, undisputed invoices in this currency are available. Early payments count as zero days. Round half days up.
4. Keep past expected dates and dates beyond the selected horizon separate. A missed date needs review and is never automatically moved to today.

Outstanding equals forecast plus dispute holds, past expected amounts and amounts beyond the horizon. A promise affects timing only. For example, a USD 100.50 overdue invoice with a USD 40 future promise and a subsequent USD 30 receipt has USD 70.50 outstanding. USD 10 remains promised. If the other USD 60.50 has no future expected date, it stays outside the forecast.

This estimate assumes payment on the assigned date. It has no probability weighting or projections for future sales, bank balances or expenses. It has not been calibrated on customer outcomes.

## Customer scoring

The payment score is the rounded percentage of eligible invoices paid in full by the due date. Eligible invoices have a due date before today and no active dispute. An open overdue invoice counts as a miss. The final payment date determines whether an instalment invoice was on time. Each invoice has equal weight. The table shows the numerator and denominator, sorted by overdue balance then outstanding balance. A dash indicates no eligible history. A score from one invoice has limited predictive value.

## Export behavior

Both downloads recalculate from the ledger at request time. New activity between downloads can change the figures. The PDF contains summary, monthly activity, weekly forecast, ageing and customer tables. Excel provides those same five sections as sheets. The workbook is a static snapshot. Names are literal text even when they begin with an equals sign. Very large money values exceeding Excel's 15 significant digits are written as text to preserve precision. The application retains integer minor units in calculations. JPY and KRW use whole units.

Reports include customer names. Share real exports only with authorized recipients. Large histories are processed in memory and have not been load-tested. PDF script coverage depends on the installed fonts.

## Seven-day collection priorities

[Collection priorities](intelligence.md) shares the median delay and remaining-promise calculations. Its short-term estimate requires settlement history and excludes pending or uncertain online payments. The analytics forecast also uses contractual due dates when history is sparse.

The copilot uses current-month receipts and a fixed 30-day forecast for its executive PDF. See [Financial copilot](copilot.md).

Service invoices are part of billing-home receivables. The separate agency dashboard groups revenue by service month and currency. See [agency revenue](agency-revenue.md).
