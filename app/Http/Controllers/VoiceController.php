<?php

namespace App\Http\Controllers;

use App\Services\FollowUps;
use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Regional;
use App\Services\VoiceAgent;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VoiceController extends Controller
{
    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $selected = $request->validate(['invoice' => 'sometimes|integer', 'review' => 'sometimes|boolean']);
        $bill = isset($selected['invoice']) ? $ledger->balances()->where('i.id', $selected['invoice'])->first() : null;
        abort_if(isset($selected['invoice']) && ! $bill, 404);
        $contact = $bill ? $ledger->customers()->find($bill->customer_id) : null;
        $calls = DB::table('voice_calls as v')->join('workspace_invoices as i', 'v.invoice_id', '=', 'i.id')->where('v.workspace_id', $workspace->id)->where('i.workspace_id', $workspace->id)
            ->when($bill, fn ($q) => $q->where('v.invoice_id', $bill->id))->when($request->boolean('review'), fn ($q) => $q->whereIn('v.state', ['review', 'escalated']))
            ->select('v.*', 'i.number', 'i.currency')->orderByDesc('v.id')->simplePaginate(15)->withQueryString();

        return view('voice', compact('workspace', 'calls', 'bill', 'contact'));
    }

    public function store(Request $request, Ledger $ledger, int $invoice): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:grant,withdraw,schedule', 'phone' => 'required|string|max:16', 'evidence' => 'required_if:action,grant,withdraw|nullable|string|min:4|max:160']);
        DB::transaction(function () use ($request, $data, $ledger, $invoice): void {
            $workspace = $ledger->workspace;
            $row = $ledger->invoices()->lockForUpdate()->find($invoice);
            abort_unless($row, 404);
            $contact = $ledger->customers()->lockForUpdate()->find($row->customer_id);
            if (! VoiceAgent::validPhone($contact->phone) || $contact->phone !== $data['phone']) {
                throw ValidationException::withMessages(['phone' => 'Check the current international number.']);
            }
            if ($data['action'] === 'withdraw') {
                VoiceAgent::withdraw($contact, $data['evidence'], auth()->id());

                return;
            }
            if ($ledger->customers()->where('phone', $contact->phone)->count() !== 1) {
                throw ValidationException::withMessages(['phone' => 'Resolve shared phone numbers first.']);
            }
            if ($data['action'] === 'grant') {
                $request->validate(['verified' => 'accepted']);
                $ledger->customers()->where('id', $contact->id)->update(['voice_opt_in' => true, 'updated_at' => now()]);
                Regional::record($workspace->id, 'voice', $contact->phone, true, $data['evidence'], $contact->id, auth()->id());

                return;
            }
            $input = $request->validate(['language' => ['required', Rule::in(array_keys(VoiceAgent::Scripts))], 'start' => 'required|date_format:Y-m-d\TH:i', 'mode' => 'required|in:live,practice', 'confirm' => 'required_if:mode,live|accepted_if:mode,live']);
            $live = $input['mode'] === 'live';
            $time = app(FollowUps::class)->times($input['start'], $workspace->timezone, 1, 1)[0];
            $hour = $time->copy()->tz($workspace->timezone)->hour;
            if ($live && ($hour < 9 || $hour >= 18)) {
                throw ValidationException::withMessages(['start' => 'Choose 09:00–17:59 workspace time.']);
            }
            $bill = $ledger->balances()->where('i.id', $invoice)->first();
            $fields = ['workspace_id' => $workspace->id, 'invoice_id' => $invoice, 'customer_id' => $contact->id, 'phone' => $contact->phone, 'balance' => $bill->balance, 'language' => $input['language'], 'scheduled_at' => $time, 'timezone' => $workspace->timezone, 'live' => $live, 'metered' => $live && config('billing.credits.enabled'), 'created_at' => now(), 'updated_at' => now()];
            if ($reason = VoiceAgent::blocked((object) $fields)) {
                throw ValidationException::withMessages(['start' => $reason]);
            }
            if (DB::table('voice_calls')->where('customer_id', $contact->id)->where('live', $live)->whereIn('state', ['scheduled', 'dialing', 'listening', 'practice', 'review', 'escalated'])->exists()) {
                throw ValidationException::withMessages(['start' => 'Complete the existing call or review for this customer first.']);
            }
            DB::table('voice_calls')->insert($fields);
        }, 3);

        return to_route('voice', ['invoice' => $invoice])->with('status', 'Voice settings updated.');
    }

    public function update(Request $request, Ledger $ledger, int $call, RecoveryAssistant $assistant): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:cancel,practice,simulate,review,ai,close'])['action'];
        $scope = DB::table('voice_calls')->where('workspace_id', $ledger->workspace->id);
        $item = (clone $scope)->find($call);
        abort_unless($item, 404);
        $result = null;
        if ($action === 'ai') {
            abort_unless($item->live && $item->state === 'review' && $item->transcript && ! $ledger->workspace->private_ai && config('services.openai.key') && ! VoiceAgent::blocked($item), 403);
            $request->validate(['share' => 'accepted']);
            $bill = $ledger->balances()->where('i.id', $item->invoice_id)->first();
            $result = $assistant->analyze($bill, $item->transcript, $this->received($item), $item->timezone);
        }
        DB::transaction(function () use ($request, $action, $scope, $call, $ledger, $result, $assistant, $item): void {
            $ledger->invoices()->lockForUpdate()->find($item->invoice_id);
            $row = $scope->lockForUpdate()->find($call);
            if ($action === 'cancel') {
                abort_unless(in_array($row->state, ['scheduled', 'practice'], true), 409);
                VoiceAgent::change($call, 'cancelled');

                return;
            }
            if ($action === 'practice') {
                abort_unless(! $row->live && $row->state === 'scheduled' && ! VoiceAgent::blocked($row), 409);
                VoiceAgent::change($call, 'practice');

                return;
            }
            if ($action === 'simulate') {
                abort_unless(! $row->live && $row->state === 'practice', 409);
                $data = $request->validate(['text' => 'required|string|max:1500', 'accepted' => 'accepted']);
                VoiceAgent::respond($row, $data['text']);

                return;
            }
            abort_unless(in_array($row->state, ['review', 'escalated'], true), 409);
            if ($action === 'close') {
                $note = $request->validate(['note' => 'required|string|min:4|max:200'])['note'];
                VoiceAgent::change($call, 'closed', $note, ['transcript' => null]);

                return;
            }
            abort_unless($row->live && $row->transcript && $row->transcript === $item->transcript, 409);
            $bill = $ledger->balances()->where('i.id', $row->invoice_id)->first();
            abort_unless($bill->customer_id == $row->customer_id && $bill->balance == $row->balance, 409);
            $date = $this->received($row);
            $entry = $result ?? $assistant->analyze($bill, $row->transcript, $date, $row->timezone, true);
            if (! $result && ! $entry['disputed']) {
                $entry += VoiceAgent::suggestion($row->transcript, $bill, $date) ?? [];
            }
            $id = DB::table('workspace_recovery')->insertGetId($entry + ['kind' => 'reply', 'body' => $row->transcript, 'invoice_id' => $bill->id, 'balance' => $bill->balance, 'received_on' => $date, 'created_at' => now(), 'updated_at' => now()]);
            VoiceAgent::change($call, 'forwarded', 'Pending human review', ['recovery_id' => $id, 'transcript' => null]);
        });

        return in_array($action, ['review', 'ai'], true) ? to_route('recovery.invoice', $item->invoice_id) : back()->with('status', 'Call updated.');
    }

    private function received(object $call): string
    {
        return CarbonImmutable::parse($call->updated_at, 'UTC')->tz($call->timezone)->toDateString();
    }

    public function callback(Request $request, int $call, string $step): Response
    {
        $token = config('services.voice.token');
        $data = $request->request->all();
        ksort($data);
        $payload = VoiceAgent::url($call, $step);
        foreach ($data as $key => $value) {
            abort_unless(is_string($value), 403);
            $payload .= $key.$value;
        }
        abort_unless(filled($token) && hash_equals(base64_encode(hash_hmac('sha1', $payload, $token, true)), (string) $request->header('X-Twilio-Signature')), 403);
        $xml = DB::transaction(function () use ($data, $call, $step): string {
            $row = DB::table('voice_calls')->where('live', true)->lockForUpdate()->find($call);
            abort_unless($row && $row->sid && $row->sid === ($data['CallSid'] ?? null) && ($data['AccountSid'] ?? null) === config('services.voice.sid'), 403);
            if (! in_array($row->state, ['dialing', 'listening'], true)) {
                return '';
            }
            if ($step === 'status') {
                VoiceAgent::change($call, 'escalated', 'Call ended without a response. Check provider status.');

                return '';
            }
            $lang = $row->language;
            $script = VoiceAgent::Scripts[$lang];
            $say = fn (string $text): string => '<Say language="'.$lang.'">'.htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</Say>';
            $digit = $data['Digits'] ?? '';
            if ($step === 'choice' && $digit === '9') {
                $customer = DB::table('workspace_customers')->where('phone', $row->phone)->lockForUpdate()->find($row->customer_id);
                if ($customer) {
                    VoiceAgent::withdraw($customer, 'Keypad opt-out');
                }
                VoiceAgent::change($call, 'stopped', 'Keypad opt-out');

                return $say($script[4]);
            }
            if ($reason = VoiceAgent::blocked($row)) {
                VoiceAgent::change($call, 'cancelled', $reason);

                return '';
            }
            if ($step === 'answer' && $row->state === 'dialing') {
                $name = DB::table('workspaces')->where('id', $row->workspace_id)->value('name');

                return '<Gather input="dtmf" numDigits="1" timeout="6" action="'.e(VoiceAgent::url($call, 'choice')).'">'.$say(sprintf($script[1], $name)).'</Gather>';
            }
            if ($step === 'choice' && $row->state === 'dialing') {
                if ($digit !== '1') {
                    VoiceAgent::change($call, 'escalated', $digit === '2' ? 'Human callback requested' : 'No speech consent');

                    return $digit === '2' ? $say($script[3]) : '';
                }
                VoiceAgent::change($call, 'listening', null, ['accepted_at' => now()]);

                return '<Gather input="speech" language="'.$lang.'" speechTimeout="auto" action="'.e(VoiceAgent::url($call, 'speech')).'">'.$say($script[2]).'</Gather>';
            }
            $text = trim($data['SpeechResult'] ?? '');
            if ($step === 'speech' && $row->state === 'listening' && $text !== '') {
                VoiceAgent::respond($row, mb_substr($text, 0, 1500));
                if (DB::table('voice_calls')->where('id', $call)->value('state') === 'stopped') {
                    return $say($script[4]);
                }

                return $say($script[3]);
            }

            return '';
        }, 3);

        return response('<Response>'.$xml.'<Hangup/></Response>', 200, ['Content-Type' => 'text/xml', 'Cache-Control' => 'no-store']);
    }
}
