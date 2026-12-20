<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GlobalBank
{
    public const NAMES = ['plaid' => 'Plaid', 'gocardless' => 'GoCardless Bank Account Data', 'setu' => 'India Account Aggregator · Setu'];

    public function __construct(private StatementReconciliation $bank) {}

    public function configured(int $workspace, string $provider): bool
    {
        if (! isset(self::NAMES[$provider]) || app()->environment('demo')) {
            return false;
        }
        $live = config('services.global_bank_live') === true;
        if ($live !== app()->isProduction() || ($live && (config('app.debug') || ! str_starts_with(config('app.url'), 'https://')))) {
            return false;
        }
        $settings = config('services.bank_sources.'.$provider);

        return is_array($settings) && (string) ($settings['workspace'] ?? '') === (string) $workspace && ! array_filter($settings, fn (mixed $value): bool => blank($value));
    }

    private function identity(string $provider): string
    {
        return hash('sha256', json_encode([$provider, config('services.global_bank_live'), config("services.bank_sources.$provider.account")], JSON_THROW_ON_ERROR));
    }

    public function enable(int $workspace, string $provider, string $date): void
    {
        abort_unless($this->configured($workspace, $provider), 403);
        $identity = $this->identity($provider);
        $id = DB::transaction(function () use ($workspace, $provider, $date, $identity): int {
            Subscriptions::lock($workspace);
            $scope = DB::table('bank_sources')->where('workspace_id', $workspace)->where('provider', $provider);
            $prior = (clone $scope)->lockForUpdate()->first();
            if ($prior) {
                abort_unless($prior->identity === $identity && $prior->starts_on === $date, 409, 'Check the original account mapping and start date.');
                $scope->update(['state' => 'ready', 'updated_at' => now()]);

                return $prior->id;
            }
            $alias = 'FEED-'.strtoupper($provider).'-'.strtoupper(Str::random(10));

            return DB::table('bank_sources')->insertGetId(['workspace_id' => $workspace, 'provider' => $provider, 'account' => $alias, 'identity' => $identity, 'starts_on' => $date, 'state' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->sync($id);
    }

    private function http(): PendingRequest
    {
        return Http::withoutRedirecting()->acceptJson()->connectTimeout(4)->timeout(12);
    }

    private function plaid(array $settings, string $from, string $to): iterable
    {
        $url = config('services.global_bank_live') ? 'https://production.plaid.com' : 'https://sandbox.plaid.com';
        $offset = 0;
        $expected = null;
        $seen = [];
        do {
            $response = $this->http()->post($url.'/transactions/get', [
                'client_id' => $settings['client_id'], 'secret' => $settings['secret'], 'access_token' => $settings['access_token'],
                'start_date' => $from, 'end_date' => $to, 'options' => ['account_ids' => [$settings['account']], 'count' => 500, 'offset' => $offset],
            ])->throw()->json();
            $page = $response['transactions'];
            $total = $response['total_transactions'];
            if (! is_int($total) || $total < 0 || $total > 5000 || ! is_array($page) || (! $page && $offset < $total) || count($page) + $offset > $total) {
                throw new RuntimeException;
            }
            if ($expected !== null && $expected !== $total) {
                throw new RuntimeException;
            }
            $expected = $total;
            foreach ($page as $row) {
                if (isset($seen[$row['transaction_id']])) {
                    throw new RuntimeException;
                }
                $seen[$row['transaction_id']] = true;
                if ($row['account_id'] !== $settings['account'] || ! is_bool($row['pending'])) {
                    throw new RuntimeException;
                }
                if ($row['pending']) {
                    continue;
                }
                yield [$row['transaction_id'], $row['date'], $row['iso_currency_code'], -TrueLayer::minor($row['amount'], $row['iso_currency_code']), $row['name'] ?? '', $row['payment_meta']['reference_number'] ?? $row['name'] ?? ''];
            }
            $offset += count($page);
        } while ($offset < $total);
    }

    private function goCardless(array $settings, string $from, string $to): iterable
    {
        $base = 'https://bankaccountdata.gocardless.com/api/v2/';
        $token = $this->http()->post($base.'token/new/', ['secret_id' => $settings['secret_id'], 'secret_key' => $settings['secret_key']])->throw()->json('access');
        if (! is_string($token) || blank($token)) {
            throw new RuntimeException;
        }
        $account = $this->http()->withToken($token)->get($base.'accounts/'.rawurlencode($settings['account']).'/')->throw()->json();
        if (($account['id'] ?? null) !== $settings['account'] || blank($account['institution_id'] ?? null) || (($account['institution_id'] === 'SANDBOXFINANCE_SFIN0000') === config('services.global_bank_live'))) {
            throw new RuntimeException;
        }
        $data = $this->http()->withToken($token)->get($base.'accounts/'.rawurlencode($settings['account']).'/transactions/', ['date_from' => $from, 'date_to' => $to])->throw()->json();
        if (! is_array($data['transactions']['booked'] ?? null) || ! empty($data['next']) || ! empty($data['transactions']['_links']['next'])) {
            throw new RuntimeException;
        }
        foreach ($data['transactions']['booked'] as $row) {
            $currency = $row['transactionAmount']['currency'];
            $description = $row['remittanceInformationUnstructured'] ?? $row['additionalInformation'] ?? '';
            yield [$row['internalTransactionId'] ?? $row['transactionId'] ?? null, $row['bookingDate'], $currency, TrueLayer::minor($row['transactionAmount']['amount'], $currency), $description, $row['endToEndId'] ?? $description];
        }
    }

    private function setu(array $settings): iterable
    {
        $base = config('services.global_bank_live') ? 'https://fiu.setu.co' : 'https://fiu-sandbox.setu.co';
        $data = $this->http()->withToken($settings['token'])->withHeaders(['x-product-instance-id' => $settings['instance']])->get($base.'/sessions/'.rawurlencode($settings['session']))->throw()->json();
        if ($data['consentId'] !== $settings['consent'] || $data['id'] !== $settings['session'] || $data['status'] !== 'COMPLETED') {
            throw new RuntimeException;
        }
        $accounts = collect($data['fips'])->pluck('accounts')->flatten(1)->whereStrict('linkRefNumber', $settings['account']);
        $item = $accounts->sole();
        $account = $item['data']['account'];
        if ($item['status'] !== 'DELIVERED' || $account['linkedAccRef'] !== $settings['account'] || strtolower($account['type']) !== 'deposit' || $account['summary']['currency'] !== 'INR' || ! is_array($account['transactions']['transaction'] ?? null)) {
            throw new RuntimeException;
        }
        foreach ($account['transactions']['transaction'] as $row) {
            $amount = TrueLayer::minor($row['amount'], 'INR');
            if ($amount <= 0) {
                throw new RuntimeException;
            }
            yield [$row['txnId'], substr($row['transactionTimestamp'], 0, 10), 'INR', match ($row['type']) {
                'CREDIT' => $amount,'DEBIT' => -$amount
            }, $row['narration'] ?? '', $row['reference'] ?? ''];
        }
    }

    public function sync(int $id): void
    {
        $lock = Cache::lock('global-bank-'.$id, 240);
        if (! $lock->get()) {
            return;
        }
        $query = DB::table('bank_sources')->where('id', $id)->where('state', '<>', 'paused');
        try {
            $source = (clone $query)->first();
            if (! $source) {
                return;
            }
            $provider = $source->provider;
            if (! $this->configured($source->workspace_id, $provider) || $source->identity !== $this->identity($provider)) {
                throw new RuntimeException;
            }
            $settings = config('services.bank_sources.'.$provider);
            $from = $source->synced_at ? max($source->starts_on, CarbonImmutable::parse($source->synced_at)->subDays(14)->toDateString()) : $source->starts_on;
            if ($provider === 'setu') {
                $from = $source->starts_on;
            }
            $to = now('UTC')->toDateString();
            $transactions = match ($provider) {
                'plaid' => $this->plaid($settings, $from, $to),
                'gocardless' => $this->goCardless($settings, $from, $to),
                'setu' => $this->setu($settings),
            };
            $rows = [];
            foreach ($transactions as [$key,$date,$currency,$amount,$description,$reference]) {
                if (! is_string($key) || blank($key) || ! in_array($currency, Regional::CURRENCIES, true) || ! $amount || ! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || date('Y-m-d', strtotime($date)) !== $date || $date > $to) {
                    throw new RuntimeException;
                }
                if ($date < $from) {
                    continue;
                }
                $hash = strtoupper($provider).'-'.hash('sha256', $key);
                $reference = trim((string) $reference);
                $row = ['transaction_id' => $hash, 'posted_on' => $date, 'currency' => $currency, 'amount' => $amount, 'fee' => 0, 'description' => mb_substr($description, 0, 255), 'reference' => mb_strlen($reference) <= 120 ? $reference : ''];
                if (count($rows) >= 5000 || (isset($rows[$hash]) && $rows[$hash] !== $row)) {
                    throw new RuntimeException;
                }
                $rows[$hash] = $row;
            }
            DB::transaction(function () use ($query, $source, $rows): void {
                Subscriptions::lock($source->workspace_id);
                if (! (clone $query)->lockForUpdate()->first()) {
                    return;
                }
                $this->bank->ingest($source->workspace_id, $source->account, $rows);
                $query->update(['state' => 'synced', 'synced_at' => now(), 'updated_at' => now()]);
            }, 3);
        } catch (Throwable) {
            $query->update(['state' => 'attention', 'updated_at' => now()]);
        } finally {
            $lock->release();
        }
    }
}
