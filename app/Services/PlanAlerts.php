<?php

namespace App\Services;

use App\Jobs\DeliverPlanAlert;
use App\Mail\PlanAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

class PlanAlerts
{
    public function __construct(private CashForecast $forecast) {}

    public function live(string $channel): bool
    {
        return config("services.plan_alerts.$channel") === true && (app()->isProduction() || app()->runningUnitTests());
    }

    public function recipient(object $workspace, string $channel): ?string
    {
        if ($channel === 'email') {
            return DB::table('users')->where('id', $workspace->owner_id)->when($this->live('email'), fn ($query) => $query->whereNotNull('email_verified_at'))->value('email');
        }
        $settings = config('services.plan_alerts');
        if ((string) $settings['workspace'] === (string) $workspace->id && (string) $settings['owner'] === (string) $workspace->owner_id && preg_match('/^\+[1-9]\d{7,14}$/D', (string) $settings['number'])) {
            return $settings['number'];
        }

        return null;
    }

    public function fingerprint(object $workspace, string $channel): ?string
    {
        return $this->destinationFingerprint($workspace, $channel, $this->recipient($workspace, $channel));
    }

    public function destinationFingerprint(object $workspace, string $channel, ?string $to): ?string
    {
        if (! $to && $this->live($channel)) {
            return null;
        }

        return hash_hmac('sha256', json_encode([$workspace->id, $workspace->owner_id, $channel, $this->live($channel), $to], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function context(object $preference): ?array
    {
        $workspace = DB::table('workspaces')->where('owner_id', $preference->owner_id)->find($preference->workspace_id);
        if (! $workspace) {
            return null;
        }
        $local = now($workspace->timezone);
        if ($local->hour !== $preference->hour) {
            return null;
        }

        return [$workspace, $local->toDateString()];
    }

    public function queueDue(): int
    {
        DB::table('plan_notifications')->where('state', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['state' => 'unknown', 'updated_at' => now()]);
        DB::table('plan_notifications')->where('state', 'queued')->where('created_at', '<', now()->subHour())->update(['state' => 'cancelled', 'updated_at' => now()]);
        $queued = 0;
        foreach (DB::table('plan_subscriptions')->lazyById(100) as $preference) {
            $context = $this->context($preference);
            if (! $context || (! $preference->email && ! $preference->whatsapp)) {
                continue;
            }
            [$workspace,$day] = $context;
            $channels = array_filter(['email', 'whatsapp'], fn (string $channel): bool => (bool) $preference->$channel);
            $existing = DB::table('plan_notifications')->where('subscription_id', $preference->id)->where('local_day', $day)->pluck('channel')->all();
            $channels = array_diff($channels, $existing);
            if (! $channels) {
                continue;
            }
            $alerts = $this->forecast->forWorkspace($workspace->id, $preference->currency, $day)['alerts'];
            if (! $alerts) {
                continue;
            }
            foreach ($channels as $channel) {
                $key = ['subscription_id' => $preference->id, 'channel' => $channel, 'local_day' => $day];
                if (DB::table('plan_notifications')->insertOrIgnore($key + ['revision' => $preference->revision, 'state' => 'queued', 'created_at' => now(), 'updated_at' => now()])) {
                    DeliverPlanAlert::dispatch(DB::table('plan_notifications')->where($key)->value('id'));
                    $queued++;
                }
            }
        }

        return $queued;
    }

    public function deliver(int $id): void
    {
        $query = DB::table('plan_notifications')->where('id', $id);
        $item = (clone $query)->where('state', 'queued')->first();
        if (! $item) {
            return;
        }
        $settings = DB::table('plan_subscriptions')->find($item->subscription_id);
        $context = $this->context($settings);
        $channel = $item->channel;
        $state = 'cancelled';
        if ($context && $context[1] === $item->local_day && $item->revision === $settings->revision && $settings->$channel && $this->fingerprint($context[0], $channel) === $settings->$channel) {
            $alerts = $this->forecast->forWorkspace($settings->workspace_id, $settings->currency, $item->local_day)['alerts'];
            if ($alerts) {
                $state = $this->live($channel) ? 'sending' : 'simulated';
            }
        }
        if (! (clone $query)->where('state', 'queued')->update(['state' => $state, 'updated_at' => now()]) || $state !== 'sending') {
            return;
        }
        try {
            $fresh = DB::table('plan_subscriptions')->where('revision', $item->revision)->find($settings->id);
            $recipient = $this->recipient($context[0], $channel);
            if (! $fresh || ! $recipient || $this->fingerprint($context[0], $channel) !== $settings->$channel) {
                $result = 'cancelled';
            } else {
                $result = $this->send($recipient, $channel, $settings->currency, count($alerts));
            }
        } catch (Throwable) {
            $result = 'unknown';
        }
        $query->where('state', 'sending')->update(['state' => $result, 'updated_at' => now()]);
    }

    public function send(string $recipient, string $channel, string $currency, int $count, ?int $overdue = null): string
    {
        if ($channel === 'email') {
            if (config('mail.default') !== 'smtp') {
                return 'failed';
            }
            $text = "Your $currency cash plan has $count active ".($count === 1 ? 'alert' : 'alerts').'. Sign in to DueRecover AI and open Cash plan to review.';

            return Mail::to($recipient)->send(new PlanAlert($overdue === null ? $text : "Daily $currency review · $count anomaly flags and $overdue overdue executive actions. Open Command Center to review the proposal.", $overdue !== null)) ? 'accepted' : 'unconfirmed';
        }
        $settings = config('services.reminders');
        $name = config($overdue === null ? 'services.plan_alerts.template' : 'services.plan_alerts.summary_template');
        $values = [$currency, (string) $count];
        if ($overdue !== null) {
            $values[] = (string) $overdue;
        }
        if (blank($settings['token']) || ! ctype_digit((string) $settings['phone_id']) || ! preg_match('/^v\d+\.\d+$/D', (string) $settings['version']) || ! preg_match('/^[a-z0-9_]+$/D', (string) $name)) {
            return 'failed';
        }
        $response = Http::withToken($settings['token'])->withoutRedirecting()->connectTimeout(4)->timeout(15)
            ->post("https://graph.facebook.com/{$settings['version']}/{$settings['phone_id']}/messages", [
                'messaging_product' => 'whatsapp', 'to' => ltrim($recipient, '+'), 'type' => 'template',
                'template' => ['name' => $name, 'language' => ['code' => 'en_US'], 'components' => [['type' => 'body', 'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $values)]]],
            ]);

        return $response->successful() && filled($response->json('messages.0.id')) ? 'accepted' : ($response->clientError() ? 'failed' : 'unknown');
    }
}
