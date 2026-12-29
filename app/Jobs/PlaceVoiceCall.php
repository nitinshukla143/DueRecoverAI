<?php

namespace App\Jobs;

use App\Services\CommunicationCredits;
use App\Services\VoiceAgent;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class PlaceVoiceCall implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 600;

    public function __construct(public int $callId)
    {
        if (config('operations.priority')) {
            $this->onQueue('urgent');
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->callId;
    }

    public function handle(): void
    {
        $call = DB::transaction(function (): ?object {
            $row = DB::table('voice_calls')->where('state', 'scheduled')->where('scheduled_at', '<=', now('UTC'))->lockForUpdate()->find($this->callId);
            if (! $row) {
                return null;
            }
            $reason = VoiceAgent::blocked($row);
            if ($reason || ($row->live && ($row->scheduled_at < now('UTC')->subMinutes(5)->toDateTimeString() || now($row->timezone)->hour >= 18))) {
                VoiceAgent::change($row->id, 'cancelled', $reason ?? 'Missed call window');

                return null;
            }
            if ($row->metered && $row->live && ! CommunicationCredits::reserve($row->workspace_id, 'voice', $row->id)) {
                VoiceAgent::change($row->id, 'cancelled', 'Insufficient voice credits');

                return null;
            }
            VoiceAgent::change($row->id, $row->live ? 'dialing' : 'practice');

            return $row;
        });
        if (! $call?->live) {
            return;
        }
        $sid = config('services.voice.sid');
        $query = DB::table('voice_calls')->where('id', $call->id)->where('state', 'dialing');
        if (! (clone $query)->exists()) {
            CommunicationCredits::settle('voice', $call->id, false);

            return;
        }
        try {
            $response = Http::asForm()->withBasicAuth($sid, config('services.voice.token'))->timeout(10)->withoutRedirecting()->post("https://api.twilio.com/2010-04-01/Accounts/$sid/Calls.json", [
                'To' => $call->phone, 'From' => config('services.voice.from'), 'Url' => VoiceAgent::url($call->id, 'answer'), 'StatusCallback' => VoiceAgent::url($call->id, 'status'), 'Timeout' => 25, 'TimeLimit' => 120,
            ]);
            if ($response->successful() && preg_match('/^CA[a-f0-9]{32}$/iD', (string) $response->json('sid'))) {
                CommunicationCredits::settle('voice', $call->id, true);
                $query->update(['sid' => $response->json('sid'), 'updated_at' => now()]);

                return;
            }
            if ($response->clientError() && $response->status() !== 408) {
                CommunicationCredits::settle('voice', $call->id, false);
                $query->update(['state' => 'escalated', 'reason' => 'Provider rejected call', 'updated_at' => now()]);

                return;
            }
        } catch (Throwable) {
            /** An ambiguous outcome must never trigger an automatic redial. */
        }
        $query->update(['state' => 'escalated', 'reason' => 'Check provider outcome before retrying', 'updated_at' => now()]);
    }
}
