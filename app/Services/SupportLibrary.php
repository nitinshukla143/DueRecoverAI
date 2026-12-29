<?php

namespace App\Services;

class SupportLibrary
{
    public const Articles = [
        'Getting started' => [
            'How do I set up my workspace?' => 'Create an account, add your business name and choose your base currency, language and time zone. Open Customers to add your first client, then create an invoice.',
            'Can I bring in existing invoices?' => 'Choose Import invoices in your workspace. Download the template, match its columns and upload a CSV or Excel file. Check the import results before following up.',
            'How do I join an existing team?' => 'Sign in with your own account. Choose Join or open a team during setup or open Team and use the invitation from the workspace owner.'],
        'Payments and reminders' => [
            'I received a payment link. Who can correct an invoice?' => 'Use the contact details on the original invoice to reach the business that issued it. Keep the private payment link out of support messages.',
            'How do I record a partial payment?' => 'Open the invoice and choose Record a verified payment. Enter only the amount received, the payment date and a reference. Check the details before saving. A promise belongs in Recovery.',
            'Why has a reminder stopped?' => 'Review the invoice for a dispute, an opt-out or a cleared balance. Check Communications for delivery status and confirm that the channel is configured before retrying.'],
        'Accounts and billing' => [
            'What happens when I reach a plan limit?' => 'Open Billing to review usage and renewal dates. Monthly invoice and AI allowances reset at the start of the month in your workspace time zone. Customer limits apply to the current number of customer records.',
            'How do I stop a subscription renewal?' => 'In Billing, open Manage renewal for an eligible subscription. Confirm cancellation and check the resulting status. Your subscription and your clients’ invoice payments are separate.',
            'Can I keep AI questions local?' => 'A workspace owner can enable private AI in Region & privacy. Use local questions in Command Center. External AI interpretation requires configuration and permission.'],
        'Inventory and accounting' => [
            'When does inventory change?' => 'Receive an entire purchase order to add products. Issuing a catalog invoice deducts stock immediately and locks edits. Services do not move stock.',
            'How do I record a supplier payment or return?' => 'Open Finance → General ledger, select the purchase currency and expand a supplier balance. Record money already paid or return available units against the unpaid balance. No transfer takes place.',
            'What happens at year end?' => 'Closing freezes the selected annual statement and journal for one currency. Review source records and tax adjustments first. The app does not file returns.',
        ],
        'Workspace tools' => [
            'How do I check my WhatsApp or voice credits?' => 'Open Billing and choose Communication credits. Check the usage history for held credits before retrying an uncertain delivery.',
            'Where can I see referral commission status?' => 'Open Affiliates to review the commission hold and payout status. Both accounts must verify their email before payout.',
            'How do I get help with a failed subscription payment?' => 'Open Billing and check your existing subscription before starting another checkout. Review the unpaid Stripe invoice when available or request payment assistance.',
            'How can I reopen a support ticket?' => 'Open Support, choose an unrated resolved ticket and describe the remaining issue. Once rated, start a new ticket instead.',
        ],
        'Workspace navigation' => [
            'How do I find tools and use invoice filters?' => 'Press Ctrl+K or Cmd+K to search the workspace menu. On a phone, open the menu in the header. Open Invoices and filter by currency and payment status. Your filters stay in place when you change pages.',
            'Who can change team access?' => 'Ask your workspace owner to review your membership and permissions. Managers can assign cases and review escalations. Agents see assigned cases. Sales, inventory, accounting and support specialists have separate dashboards.',
            'Can I select products from different pages?' => 'With JavaScript enabled, use the item page buttons inside the inventory form. Earlier selections and the draft number stay in place. Check prices and quantities before issuing the invoice.',
        ],
    ];

    public static function search(string $term): array
    {
        $matches = [];
        foreach (self::Articles as $group => $items) {
            foreach ($items as $title => $answer) {
                if ($term === '' || mb_stripos($group.' '.$title.' '.$answer, $term) !== false) {
                    $matches[$group][$title] = $answer;
                }
            }
        }

        return $matches;
    }

    public static function choices(): array
    {
        $items = [];
        foreach (self::Articles as $articles) {
            foreach ($articles as $title => $answer) {
                $items['article_'.count($items)] = ['title' => $title, 'answer' => $answer];
            }
        }

        return $items;
    }
}
