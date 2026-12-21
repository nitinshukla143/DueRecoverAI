<?php

namespace App\Services;

class CommandCenter
{
    public const QUESTIONS = [
        'profit' => 'How profitable are we?',
        'runway' => 'How long will cash last?',
        'changes' => 'What looks unusual?',
        'priority' => 'What should I review first?',
        'goals' => 'Which goals are at risk?',
    ] + FinancialCopilot::Questions;

    public function __construct(private VirtualCfo $cfo, private FinancialCopilot $copilot) {}

    public function overview(Ledger $ledger, string $currency): array
    {
        $cash = $this->cfo->snapshot($ledger->workspace, $currency, $ledger->today);
        $collections = $this->copilot->snapshot($ledger, $currency);
        $metrics = $collections['metrics'];
        $signals = [];
        $recommendations = [];
        foreach (['sales' => 'Sales receipts', 'cost' => 'Operating expenses'] as $key => $label) {
            $before = $cash['previous'][$key];
            $now = $cash['current'][$key];
            if ($before <= 0) {
                continue;
            }
            $change = ($now - $before) * 100 / $before;
            if ($key === 'sales' ? $change <= -25 : $change >= 25) {
                $signals[] = $label.($change < 0 ? ' down ' : ' up ').round(abs($change), 1).'% ('.Regional::money($before, $currency).' → '.Regional::money($now, $currency).').';
                $recommendations[] = $key === 'sales' ? 'Check bank coverage and reconcile missing sales receipts.' : 'Compare the largest expense categories with the prior period.';
            }
        }
        if ($metrics['Outstanding'] > 0 && $metrics['Outstanding'] <= $metrics['Overdue'] * 2) {
            $recommendations[] = 'Review overdue invoices and dispute holds before follow-up.';
        }
        if ($cash['runway'] === 'No cash buffer' || str_starts_with($cash['runway'], 'Week ')) {
            array_unshift($recommendations, 'Check upcoming payments against the projected cash shortfall.');
        }
        $recommendations = array_values(array_unique([...$recommendations, ...$cash['actions']]));

        return compact('cash', 'collections', 'metrics', 'signals', 'recommendations');
    }

    public function localIntent(string $question): string
    {
        $text = mb_strtolower(trim($question, ' ?!.'));
        foreach (self::QUESTIONS as $intent => $example) {
            if ($text === mb_strtolower(rtrim($example, '?'))) {
                return $intent;
            }
        }

        return match (true) {
            (bool) preg_match('/^(?:(?:show|what is|what’s|how much is) )?(?:our |the |my )?(?:cash )?profit(?:ability| margin)?$/', $text) => 'profit',
            (bool) preg_match('/^(?:(?:show|what is) )?(?:our |the )?(?:cash )?runway$/', $text) => 'runway',
            in_array($text, ['anomalies', 'show anomalies', 'what changed'], true) => 'changes',
            in_array($text, ['recommendations', 'priorities'], true) => 'priority',
            default => $this->copilot->intent($question),
        };
    }

    public function followUp(string $question, ?string $previous): ?string
    {
        if (! isset(self::QUESTIONS[$previous])) {
            return null;
        }

        return match (mb_strtolower(trim($question, ' ?!.'))) {
            'why','why is that','explain','tell me more','break it down','how is that calculated' => 'explain',
            'what next','what should i do','what should i do about it','next steps' => 'next',
            default => null,
        };
    }

    public function explain(string $intent, string $follow, array $data): string
    {
        $cash = $data['cash'];
        $money = fn (int $n): string => Regional::money($n, $cash['currency']);
        $current = $cash['current'];
        $topic = self::QUESTIONS[$intent].' · ';
        if ($follow === 'next') {
            return $topic.match ($intent) {
                'profit','changes' => 'Verify Sales credits and compare major debits against the previous 30 days.',
                'runway' => 'Confirm the starting balance and test committed expenses in Cash plan.',
                'goals' => 'Review goal deadlines and progress in Virtual CFO.',
                'priority' => $data['recommendations'][1] ?? $data['recommendations'][0],
                default => 'Check payment records, disputes and pending commitments before follow-up.',
            };
        }

        return $topic.match ($intent) {
            'profit' => $money($current['sales']).' in Sales credits less '.$money($current['cost']).' in non-transfer debits over 30 days.',
            'runway' => 'Uses confirmed cash and projected weekly closes over five weeks. Current estimate · '.$cash['runway'].'.',
            'changes' => 'Sales drops or spending increases of at least 25% versus the preceding 30 days are flagged. '.$this->answer('changes', $data),
            'goals' => 'A goal is flagged when its pace misses the target or spending exceeds the limit.',
            'priority' => 'Cash shortfalls come first, then operating changes, overdue concentration and CFO guidance.',
            'overdue','outstanding','customers','held','risk' => $this->answer('overdue', $data).' Balances deduct receipts and settlement credits. Past due means the due date has passed.',
            'strategy' => 'Follow-up eligibility depends on holds and recorded collection activity.',
            'receipts' => 'Only confirmed receipts in the current calendar month count.',
            default => $this->answer('promises', $data),
        };
    }

    public function answer(string $intent, array $data): string
    {
        $cash = $data['cash'];
        $current = $cash['current'];
        $risk = array_filter($cash['goals'], fn (array $goal): bool => in_array($goal['status'], ['At risk', 'Over limit'], true));

        return match ($intent) {
            'profit' => '30-day cash profit is '.$cash['currency'].' '.($current['profit'] < 0 ? '-' : '').Regional::money(abs($current['profit']), $cash['currency']).'. '.($current['margin'] === null ? 'Margin unavailable.' : 'Margin is '.$current['margin'].'%.'),
            'runway' => 'Five-week cash runway estimate · '.$cash['runway'].'.',
            'changes' => implode(' ', $data['signals']) ?: 'No threshold crossings found. A positive prior baseline is required.',
            'priority' => $data['recommendations'][0],
            'goals' => $risk ? implode(', ', array_column($risk, 'label')) : 'No goals currently flagged.',
            default => $this->copilot->answer($intent, $data['collections']),
        };
    }
}
