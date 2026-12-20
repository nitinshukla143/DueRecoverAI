<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TrueLayer
{
    public function __construct(private StatementReconciliation $bank) {}

    public function mode(): ?string
    {
        if (app()->environment('demo')) {
            return DB::getDriverName() === 'sqlite' && basename(DB::getDatabaseName()) === 'demo.sqlite' ? 'simulation' : null;
        }
        if (! filled(config('services.truelayer.id')) || ! filled(config('services.truelayer.secret'))) {
            return null;
        }
        if (config('services.truelayer.live') === true) {
            return app()->isProduction() && str_starts_with(config('app.url'), 'https://') && ! config('app.debug') ? 'live' : null;
        }

        return app()->isProduction() ? null : 'sandbox';
    }

    private function host(string $subdomain): string
    {
        $domain = match ($this->mode()) {
            'sandbox' => 'truelayer-sandbox.com','live' => 'truelayer.com',default => throw new RuntimeException
        };

        return "https://$subdomain.$domain";
    }

    private function url(string $name): string
    {
        return rtrim(config('app.url'), '/').route($name, [], false);
    }

    public function authorize(string $state): string
    {
        return $this->host('auth').'/?'.http_build_query(['client_id' => config('services.truelayer.id'), 'response_type' => 'code', 'redirect_uri' => $this->url('feeds.callback'), 'state' => $state, 'scope' => 'accounts balance transactions offline_access', 'providers' => $this->mode() === 'sandbox' ? 'uk-cs-mock' : config('services.truelayer.providers')], '', '&', PHP_QUERY_RFC3986);
    }

    private function http(): PendingRequest
    {
        return Http::withoutRedirecting()->acceptJson()->connectTimeout(4)->timeout(12);
    }

    /** @return array{access:string,refresh:string,expires:int} */
    private function tokens(array $grant): array
    {
        $response = $this->http()->asForm()->post($this->host('auth').'/connect/token', $grant + ['client_id' => config('services.truelayer.id'), 'client_secret' => config('services.truelayer.secret')]);
        if ($response->status() === 400 && $response->json('error') === 'invalid_grant') {
            throw new RuntimeException('Consent expired', 401);
        }
        $refresh = $response->json('refresh_token') ?? $grant['refresh_token'] ?? null;
        if (! $response->successful() || ! is_string($refresh) || blank($refresh) || ! is_string($response->json('access_token')) || blank($response->json('access_token'))) {
            throw new RuntimeException;
        }

        return ['access' => $response->json('access_token'), 'refresh' => $refresh, 'expires' => now()->timestamp + (int) $response->json('expires_in', 3600) - 90];
    }

    private function api(array $auth): PendingRequest
    {
        return $this->http()->baseUrl($this->host('api').'/data/v1')->withToken($auth['access']);
    }

    private function results(Response $response): array
    {
        $rows = $response->json('results');
        if (! $response->ok() || ! is_array($rows) || ! array_is_list($rows) || $response->json('next') || count($rows) > 5000) {
            throw new RuntimeException;
        }

        return $rows;
    }

    public function connect(object $workspace, array $settings, string $code): int
    {
        $mode = $this->mode();
        if ($mode === 'simulation') {
            $auth = ['account' => 'demo'];
            $currency = 'USD';
        } else {
            $auth = $this->tokens(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->url('feeds.callback')]);
            $accounts = $this->results($this->api($auth)->get('accounts'));
            if (count($accounts) !== 1 || ! is_string($accounts[0]['account_id'] ?? null) || blank($accounts[0]['account_id'])) {
                throw new RuntimeException;
            }
            $auth['account'] = $accounts[0]['account_id'];
            $currency = $accounts[0]['currency'] ?? null;
        }
        if ($currency !== $settings['currency']) {
            throw new RuntimeException;
        }
        $identity = hash('sha256', $mode.':'.$auth['account']);

        return DB::transaction(function () use ($workspace, $identity, $mode, $auth, $settings, $currency): int {
            Subscriptions::lock($workspace->id);
            $scope = DB::table('bank_feeds')->where('workspace_id', $workspace->id)->where('identity', $identity);
            $prior = (clone $scope)->lockForUpdate()->first();
            $data = ['credentials' => Crypt::encrypt($auth), 'state' => 'ready', 'requested_at' => null, 'task' => null, 'updated_at' => now()];
            if ($prior) {
                if ($prior->starts_on !== $settings['starts_on'] || $prior->currency !== $currency || $prior->opening !== $settings['opening']) {
                    throw new RuntimeException;
                }
                $scope->update($data);

                return $prior->id;
            }
            $account = 'FEED-'.strtoupper(Str::random(12));
            if ($this->bank->entries($workspace->id)->where('account', $account)->exists()) {
                throw new RuntimeException;
            }

            return DB::table('bank_feeds')->insertGetId($data + ['workspace_id' => $workspace->id, 'owner_id' => $workspace->owner_id, 'identity' => $identity, 'account' => $account, 'mode' => $mode, 'currency' => $currency, 'opening' => $settings['opening'], 'starts_on' => $settings['starts_on'], 'created_at' => now()]);
        }, 3);
    }

    public static function minor(mixed $value, string $currency): int
    {
        if (! is_numeric($value) || ! preg_match('/^-?\d{1,12}(\.\d{1,2})?$/D', (string) $value)) {
            throw new RuntimeException;
        }
        if ((float) $value === 0.0) {
            return 0;
        }

        return ($value < 0 ? -1 : 1) * Ledger::minor(ltrim((string) $value, '-'), $currency);
    }

    private function rows(object $feed, array $transactions): array
    {
        $rows = [];
        foreach ($transactions as $transaction) {
            $id = $transaction['normalised_provider_transaction_id'] ?? null;
            $date = $transaction['timestamp'] ?? '';
            $amount = self::minor($transaction['amount'] ?? null, $feed->currency);
            if (! is_string($id) || blank($id) || ($transaction['currency'] ?? null) !== $feed->currency || ! $amount || ($transaction['transaction_type'] ?? null) !== ($amount < 0 ? 'DEBIT' : 'CREDIT') || ! preg_match('/^\d{4}-\d{2}-\d{2}T/', $date)) {
                throw new RuntimeException;
            }
            $day = substr($date, 0, 10);
            if (! CarbonImmutable::canBeCreatedFromFormat($day, 'Y-m-d') || CarbonImmutable::parse($day)->toDateString() !== $day || $day < $feed->starts_on || $day > now('UTC')->toDateString()) {
                throw new RuntimeException;
            }
            $key = 'TL-'.hash('sha256', $id);
            $description = trim((string) ($transaction['description'] ?? ''));
            $reference = trim((string) ($transaction['meta']['provider_reference'] ?? $description));
            $data = ['transaction_id' => $key, 'posted_on' => $day, 'amount' => $amount, 'fee' => 0, 'currency' => $feed->currency, 'reference' => mb_strlen($reference) <= 120 ? $reference : '', 'description' => mb_substr($description, 0, 255)];
            if (isset($rows[$key]) && $rows[$key] !== $data) {
                throw new RuntimeException;
            }
            $rows[$key] = $data;
        }

        return $rows;
    }

    public function sync(int $id, bool $background = false, ?string $task = null): void
    {
        $lock = Cache::lock('bank-feed-'.$id, 120);
        if (! $lock->get()) {
            return;
        }
        $query = DB::table('bank_feeds')->where('id', $id)->whereNotNull('credentials');
        try {
            $feed = (clone $query)->first();
            if (! $feed || $feed->mode !== $this->mode() || $feed->task !== $task) {
                return;
            }
            $query->where('credentials', $feed->credentials);
            $auth = Crypt::decrypt($feed->credentials);
            if ($feed->mode === 'simulation') {
                $transactions = [['normalised_provider_transaction_id' => 'demo-1', 'currency' => 'USD', 'amount' => 650, 'transaction_type' => 'CREDIT', 'timestamp' => $feed->starts_on.'T00:00:00Z', 'description' => 'Receipt-1']];
                $current = 165000;
            } else {
                if ($auth['expires'] <= now()->timestamp) {
                    $auth = $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $auth['refresh']]) + ['account' => $auth['account']];
                    $cipher = Crypt::encrypt($auth);
                    if (! $query->update(['credentials' => $cipher, 'updated_at' => now()])) {
                        return;
                    }
                    $query = DB::table('bank_feeds')->where('id', $id)->where('credentials', $cipher);
                }
                $api = $this->api($auth);
                $base = 'accounts/'.rawurlencode($auth['account']);
                if ($task) {
                    $response = $api->get('results/'.rawurlencode($task));
                    if ($response->status() === 202 && $feed->requested_at > now()->subMinutes(30)->toDateTimeString()) {
                        return;
                    }
                } else {
                    $from = max($feed->starts_on, $feed->synced_at ? CarbonImmutable::parse($feed->synced_at)->subDays(7)->toDateString() : $feed->starts_on);
                    $params = ['from' => $from, 'to' => now('UTC')->toDateString()];
                    if ($background && str_starts_with(config('app.url'), 'https://')) {
                        $params += ['async' => 'true', 'webhook_uri' => $this->url('feeds.webhook')];
                    }
                    $response = $api->get($base.'/transactions', $params);
                    if ($response->status() === 202 && Str::isUuid($response->json('task_id'))) {
                        $query->update(['state' => 'fetching', 'task' => $response->json('task_id'), 'requested_at' => now(), 'updated_at' => now()]);

                        return;
                    }
                }
                $transactions = $this->results($response);
                $balances = $this->results($api->get($base.'/balance'));
                if (count($balances) !== 1 || ($balances[0]['currency'] ?? null) !== $feed->currency) {
                    throw new RuntimeException;
                }
                $current = self::minor($balances[0]['current'] ?? null, $feed->currency);
            }
            $rows = $this->rows($feed, $transactions);
            DB::transaction(function () use ($feed, $query, $rows, $current): void {
                Subscriptions::lock($feed->workspace_id);
                if (! (clone $query)->lockForUpdate()->first()) {
                    return;
                }
                $this->bank->ingest($feed->workspace_id, $feed->account, $rows);
                $expected = $feed->opening + (int) $this->bank->entries($feed->workspace_id)->where('account', $feed->account)->sum('amount');
                $query->update(['state' => $current === $expected ? 'balanced' : 'difference', 'expected' => $expected, 'current' => $current, 'task' => null, 'synced_at' => now(), 'requested_at' => now(), 'updated_at' => now()]);
            }, 3);
        } catch (Throwable $error) {
            if ($error instanceof RuntimeException && $error->getCode() === 401) {
                $query->update(['credentials' => null, 'state' => 'expired', 'task' => null, 'updated_at' => now()]);

                return;
            }
            $query->update(['state' => 'attention', 'task' => null, 'requested_at' => now(), 'updated_at' => now()]);
        } finally {
            $lock->release();
        }
    }
}
