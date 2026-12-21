<?php

namespace App\Services;

use App\Jobs\DeliverFinanceSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class FinanceMonitor
{
    public const CHANNELS = ['email', 'whatsapp'];

    public function __construct(private PlanAlerts $alerts, private VirtualCfo $cfo) {}

    public function configure(object $workspace, string $currency, array $settings): void
    {
        $key = ['workspace_id' => $workspace->id, 'owner_id' => $workspace->owner_id, 'currency' => $currency];
        $record = ['enabled' => isset($settings['enabled']), 'hour' => $settings['hour'], 'revision' => (string) Str::uuid(), 'updated_at' => now()];
        foreach (self::CHANNELS as $channel) {
            $selected = $record['enabled'] && isset($settings[$channel]);
            $record[$channel] = $selected ? $this->alerts->fingerprint($workspace, $channel) : null;
            if ($selected && ! $record[$channel]) {
                throw ValidationException::withMessages([$channel => 'Check the owner destination before subscribing.']);
            }
        }
        DB::table('finance_monitors')->upsert([$key + $record + ['created_at' => now()]], array_keys($key), array_keys($record));
    }

    /** @return array{signals:list<string>,baselines:int,overdue:int,proposal:string,runway:string} */
    private function snapshot(object $workspace, string $currency, string $today): array
    {
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $day = CarbonImmutable::parse($today, 'UTC');
        $weeks = ['Sales' => array_fill(0, 5, 0), 'Spending' => array_fill(0, 5, 0)];
        $rows = DB::table('bank_entries')->where($scope)->whereBetween('posted_on', [$day->subDays(35)->toDateString(), $day->subDay()->toDateString()])
            ->selectRaw("posted_on, sum(case when category='Sales' and amount>0 then amount else 0 end) as sales, sum(case when coalesce(category,'') <> 'Transfer' and amount<0 then -amount else 0 end) as cost")->groupBy('posted_on')->get();
        foreach ($rows as $row) {
            $week = intdiv((int) CarbonImmutable::parse($row->posted_on, 'UTC')->diffInDays($day) - 1, 7);
            $weeks['Sales'][$week] += (int) $row->sales;
            $weeks['Spending'][$week] += (int) $row->cost;
        }
        $signals = [];
        $baselines = 0;
        foreach ($weeks as $label => $samples) {
            $value = array_shift($samples);
            if (min($samples) <= 0) {
                continue;
            }
            sort($samples);
            $median = ($samples[1] + $samples[2]) / 2;
            $baselines++;
            $change = 100 * ($value - $median) / $median;
            if ($label === 'Sales' ? $change <= -30 : $change >= 30) {
                $signals[] = $label.($change < 0 ? ' down ' : ' up ').round(abs($change), 1).'% against the four-week median.';
            }
        }
        $cash = $this->cfo->snapshot($workspace, $currency, $today);
        $runway = $cash['runway'];
        $overdue = DB::table('executive_actions')->where($scope)->whereNull('completed_at')->where('due_on', '<', $today)->count();
        $proposal = match (true) {
            $runway === 'No cash buffer' || str_starts_with($runway, 'Week ') => 'Review upcoming commitments against the cash shortfall.',
            count($signals) > 0 => 'Reconcile the flagged week against bank statements and check for missing entries.',
            $overdue > 0 => 'Review overdue executive actions and confirm next steps.',
            default => Str::limit($cash['actions'][0], 240)
        };

        return compact('signals', 'baselines', 'overdue', 'proposal', 'runway');
    }

    public function run(object $monitor): void
    {
        $workspace = DB::table('workspaces')->where('owner_id', $monitor->owner_id)->find($monitor->workspace_id);
        if (! $workspace || ! $monitor->enabled) {
            return;
        }
        $local = now($workspace->timezone);
        if ($local->hour < $monitor->hour) {
            return;
        }
        $key = ['monitor_id' => $monitor->id, 'local_day' => $local->toDateString()];
        if (DB::table('finance_reviews')->where($key)->exists()) {
            return;
        }
        $snapshot = $this->snapshot($workspace, $monitor->currency, $key['local_day']);
        $record = $key + ['snapshot' => Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR)), 'revision' => $monitor->revision, 'created_at' => now(), 'updated_at' => now()];
        foreach (self::CHANNELS as $channel) {
            $record[$channel] = $monitor->$channel ? 'queued' : 'off';
        }
        if (DB::table('finance_reviews')->insertOrIgnore($record)) {
            $id = DB::table('finance_reviews')->where($key)->value('id');
            foreach (self::CHANNELS as $channel) {
                if ($monitor->$channel) {
                    DeliverFinanceSummary::dispatch($id, $channel);
                }
            }
        }
    }

    public function read(object $review): array
    {
        return json_decode(Crypt::decryptString($review->snapshot), true, flags: JSON_THROW_ON_ERROR);
    }

    public function deliver(int $id, string $channel): void
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            return;
        }
        $query = DB::table('finance_reviews')->where('id', $id);
        if (! (clone $query)->where($channel, 'queued')->update([$channel => 'sending', 'updated_at' => now()])) {
            return;
        }
        $result = 'cancelled';
        try {
            $review = $query->first();
            $monitor = DB::table('finance_monitors')->where('enabled', true)->where('revision', $review->revision)->find($review->monitor_id);
            $workspace = $monitor ? DB::table('workspaces')->where('owner_id', $monitor->owner_id)->find($monitor->workspace_id) : null;
            $recipient = $workspace ? $this->alerts->recipient($workspace, $channel) : null;
            if ($workspace && $monitor->$channel && $review->local_day === now($workspace->timezone)->toDateString() && $this->alerts->destinationFingerprint($workspace, $channel, $recipient) === $monitor->$channel) {
                $data = $this->read($review);
                $result = $this->alerts->live($channel) ? $this->alerts->send($recipient, $channel, $monitor->currency, count($data['signals']), $data['overdue']) : 'simulated';
            }
        } catch (Throwable) {
            $result = 'unknown';
        }
        $query->where($channel, 'sending')->update([$channel => $result, 'updated_at' => now()]);
    }

    public function decide(int $monitor, int $review, string $today, bool $approve): void
    {
        DB::transaction(function () use ($monitor, $review, $today, $approve): void {
            $settings = DB::table('finance_monitors')->lockForUpdate()->find($monitor);
            $query = DB::table('finance_reviews')->where('monitor_id', $monitor)->where('id', $review)->where('decision', 'pending')->where('local_day', $today);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            $task = null;
            if ($approve) {
                $task = DB::table('executive_actions')->insertGetId(['workspace_id' => $settings->workspace_id, 'currency' => $settings->currency, 'due_on' => $today, 'title' => $this->read($row)['proposal'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $query->update(['decision' => $approve ? 'approved' : 'dismissed', 'task_id' => $task, 'decided_at' => now(), 'updated_at' => now()]);
        });
    }
}
