<?php

namespace App\Jobs;

use App\Mail\InvoiceReminder;
use App\Services\CommunicationCredits;
use App\Services\FollowUps;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DeliverReminder implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $deliveryId)
    {
        if (config('operations.priority')) {
            $this->onQueue('urgent');
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(FollowUps $service): void
    {

        $invoice = DB::table('workspace_communications as d')->join('workspace_recovery as r', 'r.id', '=', 'd.recovery_id')
            ->where('d.id', $this->deliveryId)->value('r.invoice_id');
        if (! $invoice) {
            return;
        }
        $claim = DB::transaction(function () use ($service, $invoice) {
            $workspace = DB::table('workspace_invoices')->where('id', $invoice)->lockForUpdate()->value('workspace_id');
            $delivery = DB::table('workspace_communications')->where('id', $this->deliveryId)->where('status', 'scheduled')
                ->where('scheduled_at', '<=', now())->lockForUpdate()->first();
            if (! $delivery) {
                return null;
            }
            $row = $service->context($delivery->recovery_id, $workspace);
            $reason = $service->blocked($row, $delivery->channel, now($row->timezone)->toDateString());
            $actual = $service->snapshot($row, $delivery->channel);
            if ($row->owner_id != $delivery->authorized_by || $actual['recipient'] !== $delivery->recipient || $actual['body'] !== $delivery->body || $actual['template'] !== $delivery->template || $actual['live'] !== (bool) $delivery->live) {
                $reason = 'Owner, recipient, wording or channel configuration changed';
            }
            if ($delivery->scheduled_at < now()->subHour()->toDateTimeString()) {
                $reason = 'Delivery window expired';
            }
            if ($reason) {
                $this->update('skipped', $reason);

                return null;
            }
            if (! $delivery->live) {
                $this->update('simulated', 'No provider contacted');

                return null;
            }
            if ($delivery->metered && $delivery->channel === 'whatsapp' && ! CommunicationCredits::reserve($workspace, 'whatsapp', $delivery->id)) {
                $this->update('skipped', 'Insufficient WhatsApp credits');

                return null;
            }
            $this->update('sending');

            return [$delivery, $row];
        });
        if (! $claim) {
            return;
        }
        [$delivery,$row] = $claim;
        try {
            if ($delivery->channel === 'email') {
                if (config('services.inbox.postmark')) {
                    $this->sendPostmark($delivery, $row);

                    return;
                }
                if (config('mail.default') !== 'smtp') {
                    $this->update('failed', 'Live reminders require SMTP');

                    return;
                }
                $sent = Mail::to($delivery->recipient)->send(new InvoiceReminder($row->number, $delivery->body));
                if (! $sent) {
                    $this->update('failed', 'Mail transport did not accept the message');

                    return;
                }
                $this->update('accepted', null, $sent->getMessageId());

                return;
            }
            $config = config('services.reminders');
            if (! $config['token'] || ! ctype_digit((string) $config['phone_id']) || ! preg_match('/^v\d+\.\d+$/D', $config['version']) || ! $delivery->template) {
                CommunicationCredits::settle('whatsapp', $delivery->id, false);
                $this->update('failed', 'Incomplete WhatsApp configuration');

                return;
            }
            $response = Http::withToken($config['token'])->withoutRedirecting()->connectTimeout(5)->timeout(20)
                ->post("https://graph.facebook.com/{$config['version']}/{$config['phone_id']}/messages", [
                    'messaging_product' => 'whatsapp', 'type' => 'template', 'to' => ltrim($delivery->recipient, '+'),
                    'template' => ['name' => $delivery->template, 'language' => ['code' => FollowUps::LOCALES[$row->locale]],
                        'components' => [['type' => 'body', 'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => $value], $service->parameters($row))]]],
                ]);
            $id = $response->json('messages.0.id');
            if ($response->successful() && is_string($id) && $id !== '') {
                CommunicationCredits::settle('whatsapp', $delivery->id, true);
                $this->update('accepted', null, $id);
            } elseif ($response->clientError() && $response->status() !== 408) {
                CommunicationCredits::settle('whatsapp', $delivery->id, false);
                $this->update('failed', 'WhatsApp rejected the request (HTTP '.$response->status().')');
            } else {
                $this->update('unknown', 'Verify the WhatsApp provider record');
            }
        } catch (Throwable) {
            $this->update('unknown', 'Delivery not confirmed. Check provider before resending.');
        }
    }

    private function sendPostmark(object $delivery, object $row): void
    {
        $token = config('services.postmark.key');
        $reply = config('services.inbox.address');
        $from = config('mail.from.address');
        if (! filled($token) || blank(config('services.inbox.server')) || blank(config('services.inbox.username')) || blank(config('services.inbox.password')) || ! filter_var($reply, FILTER_VALIDATE_EMAIL) || ! filter_var($from, FILTER_VALIDATE_EMAIL)
            || (string) $row->workspace_id !== (string) config('services.inbox.workspace')) {
            $this->update('failed', 'Incomplete Postmark configuration');

            return;
        }
        $response = Http::acceptJson()->withHeaders(['X-Postmark-Server-Token' => $token])->withoutRedirecting()->connectTimeout(5)->timeout(20)
            ->post('https://api.postmarkapp.com/email', [
                'From' => $from, 'To' => $delivery->recipient, 'ReplyTo' => $reply, 'Subject' => 'Invoice '.$row->number,
                'TextBody' => $delivery->body, 'MessageStream' => 'outbound', 'TrackOpens' => false,
            ]);
        $id = $response->json('MessageID');
        if ($response->successful() && $response->json('ErrorCode') === 0 && is_string($id) && filled($id)) {
            $this->update('accepted', null, $id);
        } elseif ($response->clientError()) {
            $this->update('failed', 'Postmark rejected the message');
        } else {
            $this->update('unknown', 'Check Postmark before retrying');
        }
    }

    private function update(string $status, ?string $reason = null, ?string $id = null): void
    {
        DB::table('workspace_communications')->where('id', $this->deliveryId)->update([
            'status' => $status, 'reason' => $reason, 'provider_id' => $id, 'updated_at' => now(),
        ]);
    }
}
