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
            default => $this->copilot->answer($intent,$data['collections']),
        };
    }
}
