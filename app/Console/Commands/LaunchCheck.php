<?php

namespace App\Console\Commands;

use App\Services\BillingGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class LaunchCheck extends Command
{
    protected $signature = 'app:launch-check {--provider= : stripe or razorpay} {--ai : Require OpenAI} {--verify : Read provider metadata over HTTPS}';

    protected $description = 'Check commercial release prerequisites without printing secrets or creating payments';

    public function handle(BillingGateway $gateway): int
    {
        $provider = $this->option('provider');
        $verify = $this->option('verify');
        if (! in_array($provider, ['stripe', 'razorpay'], true)) {
            $this->error('Select --provider=stripe or --provider=razorpay.');

            return self::INVALID;
        }
        $passed = $this->call('app:production-check') === 0;
        $sender = config('mail.from.address');
        $checks = [
            'SMTP password reset configuration' => config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.host')) && filter_var($sender, FILTER_VALIDATE_EMAIL) && ! preg_match('/@example\.(com|org|net|test)$/i', $sender),
            'Production configuration cached' => app()->configurationIsCached(),
        ];
        try {
            $migrator = app('migrator');
            $checks['Application migrations applied'] = ! array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $migrator->getRepository()->getRan());
            $checks['No failed queue jobs'] = ! DB::table('failed_jobs')->exists();
        } catch (Throwable) {
            $checks['Schema and queue inspection'] = false;
        }
        $stripe = $provider === 'stripe';
        $live = $stripe ? preg_match('/^(sk|rk)_live_/', (string) config('billing.stripe.secret')) : str_starts_with((string) config('billing.razorpay.key'), 'rzp_live_');
        $checks["$provider live key format"] = (bool) $live;
        foreach (config('billing.plans') as $plan => $details) {
            if ($plan === 'free') {
                continue;
            }
            foreach (['monthly', 'annual'] as $cycle) {
                if ($cycle === 'annual' && ! filled(BillingGateway::price($provider, $plan, $cycle))) {
                    continue;
                }
                $ready = BillingGateway::configured($provider, $plan, $cycle);
                $price = (string) BillingGateway::price($provider, $plan, $cycle);
                $ready = $ready && preg_match($stripe ? '/^price_[A-Za-z0-9_]+$/D' : '/^plan_[A-Za-z0-9]+$/D', $price);
                if ($verify) {
                    try {
                        $ready = $ready && $live && $gateway->matchesPrice($provider, $plan, $price, true, $cycle);
                    } catch (Throwable) {
                        $ready = false;
                    }
                }
                $checks["$provider $plan ".($cycle === 'annual' ? 'annual ' : '').($verify ? 'verified price' : 'configuration')] = $ready;
            }
        }
        if ($this->option('ai')) {
            $model = config('services.openai.model');
            $key = config('services.openai.key');
            $ready = filled($key) && filled($model);
            if ($verify && $ready) {
                try {
                    $response = Http::withToken($key)->withoutRedirecting()->connectTimeout(4)->timeout(10)->get('https://api.openai.com/v1/models/'.rawurlencode($model));
                    $ready = $response->successful() && $response->json('id') === $model;
                } catch (Throwable) {
                    $ready = false;
                }
            }
            $checks[$verify ? 'OpenAI model metadata' : 'OpenAI configuration'] = $ready;
        }
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? 'PASS ' : 'FAIL ').$label);
            $passed = $passed && $ok;
        }
        if (! $verify) {
            $this->warn('Provider requests skipped. Configuration checks only.');
        }
        $this->line('Manual sign-off required for delivery, callbacks, workers and restore rehearsal.');

        return $passed ? self::SUCCESS : self::FAILURE;
    }
}
