<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResellerPayout
{
    public function __construct(private AgencyRevenue $revenue) {}

    public static function destination(int $home, string $reseller, string $currency): ?string
    {
        $config = config('billing.payouts');
        if ($currency !== 'INR' || app()->environment('demo') || (string) $home !== (string) $config['home'] || ! filled($config['key']) || ! filled($config['secret']) || ! filled($config['account'])) {
            return null;
        }
        $destination = null;
        foreach (explode(',', (string) $config['funds']) as $pair) {
            [$code,$fund] = array_pad(explode(':', trim($pair), 2), 2, null);
            if ($code === $reseller) {
                if ($destination !== null || ! preg_match('/^fa_[a-zA-Z0-9]+$/D', (string) $fund)) {
                    return null;
                }
                $destination = $fund;
            }
        }

        return $destination;
    }

    public function approve(int $home, int $cycle, int $owner, string $method, int $expected): void
    {
        DB::transaction(function () use ($home, $cycle, $owner, $method, $expected): void {
            $scope = DB::table('agency_contracts')->where('home_id', $home)->select('id');
            abort_unless(DB::table('agency_cycles')->whereIn('contract_id', $scope)->lockForUpdate()->find($cycle), 404);
            $row = $this->revenue->cycles($home, $cycle)->first();
            abort_unless($row, 404);
            $destination = $method === 'razorpayx' ? self::destination($home, $row->reseller, $row->currency) : null;
            if ($row->available !== $expected || $expected <= 0 || ($method === 'razorpayx' && ! $destination)) {
                throw ValidationException::withMessages(['payout' => 'Refresh the commission balance and check the configured destination.']);
            }
            DB::table('agency_payouts')->insert(['home_id' => $home, 'cycle_id' => $cycle, 'approved_by' => $owner, 'amount' => $expected, 'reference' => (string) Str::uuid(), 'method' => $method, 'destination' => $destination, 'state' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    public function act(int $home, int $id, string $action, ?string $proof): void
    {
        $row = DB::transaction(function () use ($home, $id, $action, $proof): ?object {
            $query = DB::table('agency_payouts')->where('home_id', $home)->where('id', $id);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($action === 'cancel') {
                abort_unless($row->state === 'approved', 409);
                $query->update(['state' => 'cancelled', 'updated_at' => now()]);

                return null;
            }
            if (in_array($action, ['record', 'send'], true)) {
                $balance = $this->revenue->cycles($home, $row->cycle_id)->first();
                abort_if(! $balance || $balance->held || $balance->available < 0, 409, 'Recheck payment cases and commission balance.');
            }
            if ($action === 'record') {
                abort_unless($row->method === 'manual' && $row->state === 'approved', 409);
                $query->update(['state' => 'paid', 'proof' => $proof, 'updated_at' => now()]);

                return null;
            }
            abort_unless($row->method === 'razorpayx', 409);
            $cycle = $this->revenue->cycles($home, $row->cycle_id)->first();
            abort_unless($cycle && $row->destination && $row->destination === self::destination($home, $cycle->reseller, $cycle->currency), 403);
            if ($action === 'send') {
                abort_unless($row->state === 'approved', 409);
                $query->update(['state' => 'processing', 'updated_at' => now()]);
            } else {
                abort_unless(in_array($row->state, ['processing', 'unknown', 'paid'], true), 409);
                $row->provider_id ??= $proof;
                abort_unless(preg_match('/^pout_[a-zA-Z0-9]+$/D', (string) $row->provider_id), 422);
            }

            return $row;
        });
        if (! $row) {
            return;
        }
        $http = Http::withBasicAuth(config('billing.payouts.key'), config('billing.payouts.secret'))->acceptJson()->withoutRedirecting()->timeout(15)->baseUrl('https://api.razorpay.com/v1');
        $result = null;
        try {
            $response = $action === 'send' ? $http->withHeaders(['X-Payout-Idempotency' => $row->reference])->post('payouts', [
                'account_number' => config('billing.payouts.account'), 'fund_account_id' => $row->destination,
                'amount' => (int) $row->amount, 'currency' => 'INR', 'mode' => 'NEFT', 'purpose' => 'vendor bill', 'reference_id' => $row->reference,
            ]) : $http->get('payouts/'.$row->provider_id);
            $result = $response->successful() ? $response->json() : null;
        } catch (ConnectionException) {
            /** Keep the amount reserved until the provider confirms the result. */
        }
        $query = DB::table('agency_payouts')->where('id', $id)->where('home_id', $home)->where('state', $action === 'send' ? 'processing' : $row->state);
        if (! is_array($result) || ! is_string($result['id'] ?? null) || ! preg_match('/^pout_[a-zA-Z0-9]+$/D', $result['id']) || ($row->provider_id && $row->provider_id !== $result['id']) || ($result['fund_account_id'] ?? null) !== $row->destination || ($result['reference_id'] ?? null) !== $row->reference || ($result['amount'] ?? null) !== (int) $row->amount || ($result['currency'] ?? null) !== 'INR') {
            if ($action === 'send') {
                $query->update(['state' => 'unknown', 'updated_at' => now()]);
            }
            throw ValidationException::withMessages(['payout' => 'Provider outcome unverified. Check the provider reference before reconciling.']);
        }
        $state = match ($result['status'] ?? null) {
            'processed' => 'paid','reversed' => 'reversed','failed','cancelled','rejected' => 'failed',default => 'processing',
        };
        if ($row->state === 'paid' && $state !== 'reversed') {
            return;
        }
        $query->update(['state' => $state, 'provider_id' => $result['id'], 'updated_at' => now()]);
    }
}
