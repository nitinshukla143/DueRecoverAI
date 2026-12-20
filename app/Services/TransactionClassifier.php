<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TransactionClassifier
{
    public const EXAMPLES = [
        'Sales' => 'invoice receipt payment revenue customer sales client deposit settlement payout',
        'Payroll' => 'salary salaries payroll wages bonus pension employee',
        'Software' => 'subscription hosting software cloud github adobe microsoft saas',
        'Facilities' => 'rent utilities electricity water internet office lease',
        'Travel' => 'flights travel train hotel taxi uber airline fuel',
        'Fees' => 'fee fees commission charges surcharge processing',
        'Taxes' => 'vat gst tax taxes withholding income_tax',
        'Refunds' => 'refund refunds chargeback reversal reimbursement',
        'Transfer' => 'transfer internal sweep savings',
        'Other' => '',
    ];

    private array $counts = [];

    private array $totals = [];

    private array $vocabulary = [];

    private function words(string $text): array
    {
        return preg_split('/[^\p{L}_]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function learn(string $category, string $description): void
    {
        foreach ($this->words($description) as $word) {
            $this->counts[$category][$word] = ($this->counts[$category][$word] ?? 0) + 1;
            $this->totals[$category] = ($this->totals[$category] ?? 0) + 1;
            $this->vocabulary[$word] = true;
        }
    }

    public function train(int $workspace): void
    {
        $this->counts = $this->totals = $this->vocabulary = [];
        foreach (self::EXAMPLES as $category => $example) {
            $this->learn($category, $example);
        }
        foreach (DB::table('bank_entries')->where('workspace_id', $workspace)->where('classified_by', 'owner')->latest('updated_at')->limit(1000)->get(['category', 'description']) as $row) {
            $this->learn($row->category, $row->description);
        }
    }

    public function predict(string $description): string
    {
        $words = array_intersect_key(array_count_values($this->words($description)), $this->vocabulary);
        if (! $words) {
            return 'Other';
        }
        $scores = [];
        foreach ($this->counts as $category => $counts) {
            $score = 0;
            foreach ($words as $word => $frequency) {
                $score += $frequency * log((($counts[$word] ?? 0) + 1) / ($this->totals[$category] + count($this->vocabulary)));
            }
            $scores[$category] = $score;
        }
        arsort($scores);
        $rank = array_values($scores);

        return $rank[0] - $rank[1] < 0.25 ? 'Other' : array_key_first($scores);
    }

    public function classify(int $workspace): void
    {
        $this->train($workspace);
        $query = DB::table('bank_entries')->where('workspace_id', $workspace);
        foreach ((clone $query)->where(function (Builder $q): void {
            $q->whereNull('classified_by')->orWhere('classified_by', 'model');
        })->lazyById(250) as $row) {
            $category = $this->predict($row->description);
            if ($category !== $row->category) {
                (clone $query)->where('id', $row->id)->where('classified_by', $row->classified_by)->update(['category' => $category, 'classified_by' => 'model']);
            }
        }
    }
}
