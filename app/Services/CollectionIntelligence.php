<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CollectionIntelligence
{
    public const GROUPS = ['all' => 'All open', 'follow' => 'Follow up', 'review' => 'Review first', 'wait' => 'Wait'];

    public const TACTICS = [
        'date' => 'Ask the billing contact to confirm a specific payment date.',
        'routing' => 'Check whether the invoice reached the person who approves payment.',
        'documentation' => 'Ask whether the customer needs a purchase order or another invoice copy.',
        'partial' => 'Acknowledge the receipt and ask when the remaining balance will arrive.',
        'missed' => 'Check for a transfer in progress before asking for a revised commitment.',
        'instalments' => 'Ask if the customer wants to discuss instalments. Confirm any terms internally first.',
    ];

    public function __construct(private ReceivablesReport $report) {}

    public function queue(Ledger $ledger, string $currency, ?int $onlyInvoice = null): Collection
    {
        return DB::transaction(function () use ($ledger, $currency, $onlyInvoice) {
            $data = $this->report->snapshot($ledger, $currency);
            $signals = $this->signals($ledger, $currency);
            $today = CarbonImmutable::parse($ledger->today, 'UTC');
            $history = [];
            foreach ($data['invoices'] as $bill) {
                if ($bill->balance || ! isset($data['last'][$bill->id]) || isset($data['holds'][$bill->id]) || isset($signals[$bill->id]['payment_review'])) {
                    continue;
                }
                $history[$bill->customer_id][] = max(0, (int) CarbonImmutable::parse($bill->due_on, 'UTC')->diffInDays($data['last'][$bill->id], false));
            }
            $profiles = [];
            foreach ($history as $customer => $lags) {
                $profiles[$customer] = ['count' => count($lags), 'delay' => ReceivablesReport::typicalDelay($lags)];
            }
            $rows = $days = $predictions = [];
            foreach ($data['invoices'] as $bill) {
                if (! $bill->balance || ($onlyInvoice !== null && $bill->id !== $onlyInvoice)) {
                    continue;
                }
                $id = $bill->id;
                $late = $days[$bill->due_on] ??= (int) CarbonImmutable::parse($bill->due_on, 'UTC')->diffInDays($today, false);
                $profile = $profiles[$bill->customer_id] ?? ['count' => 0, 'delay' => null];
                $delay = $profile['delay'];
                $expected = $delay === null ? null : ($predictions[$late][$delay] ??= $today->addDays($delay - $late)->toDateString());
                $promise = $data['promises'][$id] ?? null;
                $promised = $promise ? ReceivablesReport::outstandingPromise($promise, (int) $bill->balance) : 0;
                $signal = $signals[$id] ?? [];
                if ($bill->active_plan_id) {
                    $signal['plan'] = true;
                }
                $dispute = isset($data['holds'][$id]);
                $pending = isset($data['pending'][$id]);
                $decision = $this->decision($signal, $dispute, $pending, $promise, $promised, $late, $ledger->today, (bool) $bill->paid);
                $facts = ['days_overdue' => max(0, $late), 'partially_paid' => (bool) $bill->paid, 'missed_promise' => $promise && $promised > 0 && $promise->promised_on < $ledger->today,
                    'settled_count' => $profile['count'], 'median_delay_days' => $delay, 'past_typical_date' => $expected !== null && $expected < $ledger->today];
                $choices = ['date', 'routing', 'documentation'];
                if ($bill->paid) {
                    $choices[] = 'partial';
                }
                if ($facts['missed_promise']) {
                    $choices[] = 'missed';
                }
                if ($late >= 30 || $facts['missed_promise']) {
                    $choices[] = 'instalments';
                }
                $forecastable = ! $bill->active_plan_id && ! $dispute && ! isset($signal['payment_review']) && ! isset($signal['checkout']);
                $rows[$id] = $decision + [
                    'id' => $id, 'customer' => $bill->customer, 'number' => $bill->number, 'balance' => (int) $bill->balance, 'due' => $bill->due_on,
                    'days' => $late, 'facts' => $facts, 'choices' => $choices, 'expected' => $forecastable ? $expected : null,
                    'estimated' => $forecastable && $expected !== null && $expected >= $ledger->today ? (int) $bill->balance - $promised : 0,
                    'promised' => $promised, 'promiseDate' => $promise?->promised_on, 'forecastable' => $forecastable,
                    'fingerprint' => hash('sha256', json_encode([$ledger->workspace->id, $id, $bill->customer_id, $bill->number, $bill->balance, $currency, $ledger->today, $decision, $facts, $bill->due_on], JSON_THROW_ON_ERROR)),
                ];
            }

            uasort($rows, static fn (array $a, array $b): int => ($a['rank'] <=> $b['rank']) ?: ($b['days'] <=> $a['days']) ?: ($b['balance'] <=> $a['balance']) ?: ($a['id'] <=> $b['id']));

            return collect($rows);
        });
    }

    private function signals(Ledger $ledger, string $currency): array
    {
        $ids = $ledger->invoices()->where('currency', $currency)->select('id');
        $signals = [];
        $orders = DB::table('invoice_checkouts')->whereIn('invoice_id', clone $ids)
            ->whereIn('status', ['review', 'unknown', 'pending', 'opening'])->select('invoice_id', 'status', 'expires_at')->cursor();
        foreach ($orders as $order) {
            if (in_array($order->status, ['review', 'unknown'], true)) {
                $signals[$order->invoice_id]['payment_review'] = true;
            } elseif ($order->expires_at > now()->toDateTimeString()) {
                $signals[$order->invoice_id]['checkout'] = true;
            }
        }
        $blocks = DB::table('workspace_contact_blocks')->where('workspace_id', $ledger->workspace->id)->where('channel', 'email')->select('recipient');
        foreach ($ledger->invoices()->where('currency', $currency)->whereIn('customer_id', $ledger->customers()->whereIn('email', $blocks)->select('id'))->pluck('id') as $invoice) {
            $signals[$invoice]['email_blocked'] = true;
        }
        if ($ledger->workspace->strict_email) {
            foreach ($ledger->invoices()->where('currency', $currency)->whereIn('customer_id', $ledger->customers()->where('email_opt_in', false)->select('id'))->pluck('id') as $invoice) {
                $signals[$invoice]['email_blocked'] = true;
            }
        }
        $cutoff = now()->subHours(48)->toDateTimeString();
        $messages = DB::table('workspace_communications as c')->join('workspace_recovery as r', 'r.id', '=', 'c.recovery_id')
            ->whereIn('r.invoice_id', $ids)->whereIn('c.status', ['accepted', 'unknown', 'sending', 'scheduled'])
            ->select('r.invoice_id', 'c.status', 'c.updated_at')->cursor();
        foreach ($messages as $message) {
            if ($message->status === 'accepted' && $message->updated_at <= $cutoff) {
                continue;
            }
            if ($message->status === 'accepted') {
                $until = CarbonImmutable::parse($message->updated_at, 'UTC')->addHours(48);
                $signals[$message->invoice_id]['accepted'] = max($signals[$message->invoice_id]['accepted'] ?? null, $until);
            } else {
                $signals[$message->invoice_id][$message->status] = true;
            }
        }

        foreach ($signals as $id => $signal) {
            if (isset($signal['accepted'])) {
                $signals[$id]['accepted'] = $signal['accepted']->setTimezone($ledger->workspace->timezone)->format('Y-m-d H:i e');
            }
        }

        return $signals;
    }

    private function decision(array $signal, bool $dispute, bool $pending, ?object $promise, int $promised, int $late, string $today, bool $partial): array
    {
        [$group,$rank,$reason,$advice,$route] = match (true) {
            $dispute => ['review', 20, 'Open dispute', 'Investigate the disputed charge before contacting the customer.', 'recovery.invoice'],
            isset($signal['payment_review']) => ['review', 21, 'Check provider', 'Match the provider payment against receipts before requesting money.', 'invoices.show'],
            isset($signal['plan']) => ['review', 22, 'Installment plan', 'Check installment dates before any contact.', 'invoices.show'],
            $pending => ['review', 22, 'Pending review', 'Review the existing reply or draft before starting another follow-up.', 'recovery.invoice'],
            isset($signal['email_blocked']) => ['review', 23, 'Email opted out', 'Do not email this address. Check communication preferences before any follow-up.', 'invoices.show'],
            isset($signal['unknown']) => ['review', 23, 'Delivery uncertain', 'Check the provider for an earlier delivery before retrying.', 'communications'],
            $promise && ! $promised => ['review', 24, 'Promise covered', 'Verify receipt dates and close the covered promise.', 'recovery.invoice'],
            $promise && $promise->promised_on >= $today => ['wait', 30, 'Active promise', 'Hold reminders through the promised date. Check receipts on '.CarbonImmutable::parse($promise->promised_on, 'UTC')->addDay()->toDateString().'.', 'recovery.invoice'],
            isset($signal['checkout']) => ['wait', 31, 'Checkout open', 'Wait for payment confirmation and check the invoice before following up.', 'invoices.show'],
            isset($signal['scheduled']) || isset($signal['sending']) => ['wait', 32, 'Follow-up planned', 'Check the existing delivery before scheduling another message.', 'communications'],
            isset($signal['accepted']) => ['wait', 33, 'Recent reminder', 'Allow 48 hours after provider acceptance. Check for a reply after '.$signal['accepted'].'.', 'communications'],
            $promise && $promised > 0 => ['follow', 0, 'Missed promise', self::TACTICS['missed'], 'recovery.invoice'],
            $late < 0 => ['wait', 34, 'Not due', 'Check for payment on the due date.', 'invoices.show'],
            $partial => ['follow', $late > 0 ? 1 : 2, 'Partial payment', self::TACTICS['partial'], 'recovery.invoice'],
            $late >= 30 => ['follow', 1, 'Long overdue', 'Email the billing contact to check for a blocker. Discuss instalments if needed.', 'recovery.invoice'],
            $late > 0 => ['follow', 1, 'Overdue', self::TACTICS['date'], 'recovery.invoice'],
            default => ['follow', 2, 'Due today', 'Check receipts first. If still unpaid, send a friendly due-date reminder.', 'recovery.invoice'],
        };

        return compact('group', 'rank', 'reason', 'advice', 'route');
    }
}
