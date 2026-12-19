<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class FinancialCopilot
{
    public const Questions = [
        'overdue' => 'How much is overdue?',
        'strategy' => 'Who should I follow up with?',
        'risk' => 'Which balances are at risk?',
        'forecast' => 'What cash is expected in the next 30 days?',
        'receipts' => 'How much did we collect this month?',
        'outstanding' => 'What is our outstanding balance?',
        'promises' => 'How much is promised in the next 30 days?',
        'customers' => 'Who owes us the most?',
        'held' => 'How much is disputed?',
    ];

    public function __construct(private ReceivablesReport $report, private CollectionIntelligence $intelligence) {}

    public function customerQuestion(Ledger $ledger, string $question, string $currency): ?string
    {
        $text = trim($question, " \t\n\r?");
        $target = null;
        if (preg_match('/^how much does (.+?) owe(?: us)?$/iu', $text, $match) || preg_match('/^(?:what is |show |how much is )?(?:the )?(?:overdue|outstanding|balance|past due)(?: balance)? for (.+)$/iu', $text, $match)) {
            $target = mb_strtolower(trim($match[1]));
        }
        $matches = [];
        foreach ($ledger->customers()->select('id', 'name')->cursor() as $customer) {
            $name = mb_strtolower(trim($customer->name));
            if ($target !== null && $name === $target) {
                $matches[] = $customer;
            } elseif ($target === null && $name !== '' && preg_match('/(?<![\pL\pN])'.preg_quote($name, '/').'(?![\pL\pN])/iu', $text)) {
                return 'Use the exact local format “How much does [customer name] owe?”';
            }
        }
        if ($target === null) {
            return null;
        }
        if (count($matches) !== 1) {
            return 'No unique customer match. Check the full name in Customers.';
        }
        $customer = $matches[0];
        $totals = DB::query()->fromSub($ledger->balances()->where('i.customer_id', $customer->id)->where('i.currency', $currency), 'b')
            ->selectRaw('sum(balance) as total, sum(case when due_on < ? then balance else 0 end) as overdue', [$ledger->today])->first();

        return $customer->name.' owes '.$currency.' '.Regional::money($totals->total ?? 0, $currency).', including '.$currency.' '.Regional::money($totals->overdue ?? 0, $currency).' overdue.';
    }

    public function intent(string $question): string
    {
        $text = mb_strtolower(trim($question));
        if (preg_match('/\b(how many|does|yesterday|last|previous|week|quarter|year|since|between|before|after|older|more than|over \d|less than|by customer|for|send|delete|update|cancel|mark)\b|\d/u', str_replace('next 30 days', '', $text))) {
            return 'unsupported';
        }
        $intent = match (true) {
            (bool) preg_match('/\b(promis\w*|commitments?|instal+ments?)\b/', $text) => 'promises',
            (bool) preg_match('/\b(forecast\w*|expect\w*|cash flow|cash inflow|incoming|projected)\b/', $text) => 'forecast',
            (bool) preg_match('/\b(disput\w*|on hold|held)\b/', $text) => 'held',
            (bool) preg_match('/\b(risk\w*|alerts?|exposure)\b/', $text) => 'risk',
            (bool) preg_match('/\b(follow[ -]?up|prioriti\w*|contact|chase|strateg\w*|next steps?|remind)\b/', $text) => 'strategy',
            (bool) preg_match('/\b(biggest|largest|most|top|highest)\b/', $text) => 'customers',
            (bool) preg_match('/\b(overdue|late|past due|delinquent)\b/', $text) => 'overdue',
            (bool) preg_match('/\b(receipts?|received|collect(?:ed)?|collections|paid)\b/', $text) => 'receipts',
            (bool) preg_match('/\b(outstanding|unpaid|open balance|owed|owe|receivables)\b/', $text) => 'outstanding',
            default => 'unsupported',
        };
        if ((str_contains($text, 'today') && in_array($intent, ['forecast', 'promises', 'receipts'], true)) || (str_contains($text, 'month') && ($intent !== 'receipts' || ! str_contains($text, 'this month'))) || (str_contains($text, 'days') && (! str_contains($text, 'next 30 days') || ! in_array($intent, ['forecast', 'promises'], true)))) {
            return 'unsupported';
        }

        return $intent;
    }

    public function snapshot(Ledger $ledger, string $currency): array
    {
        return DB::transaction(function () use ($ledger, $currency): array {
            $report = $this->report->build($ledger, $currency, 3, 30);
            $queue = $this->intelligence->queue($ledger, $currency);
            $voice = DB::table('voice_calls')->where('workspace_id', $ledger->workspace->id)->where('live', true)->whereIn('state', ['scheduled', 'dialing', 'listening', 'review', 'escalated'])->pluck('invoice_id')->flip();
            $queue = $queue->map(function (array $row) use ($voice): array {
                if ($voice->has($row['id']) && $row['group'] === 'follow') {
                    return ['group' => 'review', 'reason' => 'Voice activity', 'advice' => 'Check the voice queue before further outreach.'] + $row;
                }

                return $row;
            });
            $totals = $report['totals'];
            $customers = collect($report['customers'])->where('balance', '>', 0)->sortByDesc('balance')->take(5)->values();
            $top = $customers->first();
            $exposure = $totals['outstanding'];
            $metrics = [
                'Outstanding' => $exposure, 'Overdue' => $totals['overdue'],
                'Receipts this month' => $report['trend'][substr($ledger->today, 0, 7)]['received'],
                'Disputed balance' => $totals['held'],
                'Promises and installments' => array_sum(array_column($report['weeks'], 'promise')),
                'Estimated remainder' => array_sum(array_column($report['weeks'], 'estimate')),
                '30-day forecast' => $totals['forecast'],
            ];
            $risks = [];
            if ($exposure && $exposure <= $totals['overdue'] * 2) {
                $risks['At least half the balance is overdue'] = $totals['overdue'];
            }
            if ($aged = $queue->where('days', '>', 30)->sum('balance')) {
                $risks['More than 30 days overdue'] = $aged;
            }
            if ($totals['held']) {
                $risks['Disputed invoices need review'] = $totals['held'];
            }
            if ($missed = $queue->filter(fn (array $row): bool => $row['facts']['missed_promise'])->sum('promised')) {
                $risks['Missed payment commitments'] = $missed;
            }
            if ($top && $exposure * 2 <= $top['balance'] * 5) {
                $risks['One customer holds at least 40% of the balance'] = $top['balance'];
            }
            $groups = $queue->countBy('group')->all();
            $steps = $queue->where('group', 'follow')->take(5);
            $review = $queue->where('group', 'review')->take(5);
            $end = $report['end'];
            $today = $ledger->today;

            return compact('metrics', 'risks', 'groups', 'steps', 'review', 'customers', 'currency', 'today', 'end');
        });
    }

    public function answer(string $intent, array $snapshot): string
    {
        $metrics = $snapshot['metrics'];
        $money = fn (string $name): string => $snapshot['currency'].' '.Regional::money($metrics[$name], $snapshot['currency']);

        return match ($intent) {
            'overdue' => $money('Overdue').' is past due out of '.$money('Outstanding').' outstanding.',
            'outstanding' => $money('Outstanding').' remains unpaid after receipts and settlement credits.',
            'held' => $money('Disputed balance').' is on dispute hold and excluded from the forecast.',
            'receipts' => $money('Receipts this month').' in confirmed receipts this calendar month.',
            'forecast' => $money('30-day forecast').' forecast through '.$snapshot['end'].', including '.$money('Promises and installments').' in commitments.',
            'promises' => $money('Promises and installments').' in scheduled commitments through '.$snapshot['end'].'. These are not receipts.',
            'risk' => count($snapshot['risks']).' risk alerts. The same invoice can trigger multiple alerts.',
            'strategy' => ($snapshot['groups']['follow'] ?? 0).' invoices eligible for follow-up. Review holds before contacting anyone.',
            'customers' => $snapshot['customers']->isEmpty() ? 'No open balances.' : $snapshot['customers']->first()['name'].' has the largest open balance of '.$snapshot['currency'].' '.Regional::money($snapshot['customers']->first()['balance'], $snapshot['currency']).'.',
            default => 'I could not match that question to a supported metric. Choose one of the examples below.',
        };
    }
}
