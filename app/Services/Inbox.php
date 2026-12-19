<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Inbox
{
    public const LABELS = [
        'promise' => 'Payment promise', 'paid' => 'Payment claim', 'dispute' => 'Dispute', 'extension' => 'More time',
        'question' => 'Question', 'other' => 'Other', 'opt_out' => 'Opt-out',
    ];

    public static function blocked(int $workspace, string $channel, string $recipient): bool
    {
        return DB::table('workspace_contact_blocks')->where('workspace_id', $workspace)->where('channel', $channel)
            ->where('recipient', strtolower($recipient))->exists();
    }

    public static function suppress(int $workspace, string $channel, string $recipient, string $reason, ?int $customer = null, ?int $actor = null, ?string $evidence = null): void
    {
        DB::transaction(function () use ($workspace, $channel, $recipient, $reason, $customer, $actor, $evidence) {
            $recipient = strtolower($recipient);
            DB::table('workspace_contact_blocks')->upsert([['workspace_id' => $workspace, 'channel' => $channel, 'recipient' => $recipient, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]], ['workspace_id', 'channel', 'recipient'], in_array($reason, ['Postmark suppression', 'Spam complaint'], true) ? ['reason', 'updated_at'] : ['updated_at']);
            $contacts = DB::table('workspace_customers')->where('workspace_id', $workspace)->where($channel === 'email' ? 'email' : 'phone', $recipient);
            if (! $customer) {
                $ids = (clone $contacts)->limit(2)->pluck('id');
                $customer = $ids->count() === 1 ? $ids->first() : null;
            }
            Regional::record($workspace, $channel, $recipient, false, $evidence ?? $reason, $customer, $actor);
            if ($channel === 'email') {
                $contacts->update(['email_opt_in' => false, 'updated_at' => now()]);
            }
            if ($channel === 'whatsapp') {
                DB::table('workspace_customers')->where('workspace_id', $workspace)->where('phone', $recipient)->update(['whatsapp_opt_in' => false, 'updated_at' => now()]);
            }
            $entries = DB::table('workspace_recovery as r')->join('workspace_invoices as i', 'i.id', '=', 'r.invoice_id')
                ->where('i.workspace_id', $workspace)->select('r.id');
            DB::table('workspace_communications')->whereIn('recovery_id', $entries)->where('channel', $channel)
                ->where('recipient', $recipient)->where('status', 'scheduled')->update(['status' => $reason === 'Customer settings' ? 'skipped' : 'cancelled', 'reason' => 'Recipient opted out', 'updated_at' => now()]);
        }, 3);
    }

    private function classify(string $body): string
    {
        return match (true) {
            (bool) preg_match('/^(?:(?:hi|hello)[,!\s]+)?(?:please\s+)?(?:stop(?:all)?|(?:end|quit|cancel)[.!]?$|unsubscribe|opt[ -]?out|remove me|do not contact|don.t contact|no more (?:emails|messages)|baja|arrêt|abmelden|बंद)\b/iu', trim($body)) => 'opt_out',
            (bool) preg_match('/\b(dispute|wrong|incorrect|overcharged|duplicate|disagree|disputa|incorrecto|erreur|fehler|errado)\b|गलत|विवाद|اعتراض|خطأ|間違|異議/iu', $body) => 'dispute',
            (bool) preg_match('/\b(not|never) (?:yet )?paid\b/iu', $body) => 'other',
            (bool) preg_match('/\b(paid|transferred|payment sent|payment made)\b/iu', $body) => 'paid',
            (bool) preg_match('/\b(extension|more time|extra time|extend)\b/iu', $body) => 'extension',
            (bool) preg_match('/\b(will pay|shall pay|promise to pay|pay by|pay on|pay tomorrow|pay next)\b| ll pay\b/iu', str_replace(["'", '’'], ' ', $body)) => 'promise',
            str_contains($body, '?') => 'question',
            default => 'other',
        };
    }

    public function receive(int $workspace, string $channel, string $event, string $sender, string $body, CarbonImmutable $received, ?string $subject = null, ?string $context = null): void
    {
        $sender = strtolower(trim($sender));
        $body = mb_substr(trim($body), 0, 4000);
        $subject = mb_substr(trim((string) $subject), 0, 255);
        if (blank($event) || mb_strlen($sender) > 255 || ($channel === 'email' ? ! filter_var($sender, FILTER_VALIDATE_EMAIL) : ! preg_match('/^\+[1-9]\d{7,14}$/D', $sender))) {
            return;
        }
        $category = $this->classify($body);
        if ($this->classify($subject) === 'opt_out') {
            $category = 'opt_out';
        }
        $key = hash('sha256', json_encode([$workspace, $channel, $event], JSON_THROW_ON_ERROR));
        DB::transaction(function () use ($workspace, $channel, $sender, $body, $subject, $received, $context, $category, $key) {
            Subscriptions::lock($workspace);
            if (DB::table('workspace_inbox')->where('event_key', $key)->exists()) {
                return;
            }
            $id = DB::table('workspace_inbox')->insertGetId(['workspace_id' => $workspace, 'event_key' => $key, 'channel' => $channel, 'sender' => $sender,
                'subject' => $subject, 'body' => $body ?: '[No plain text supplied]', 'category' => $category, 'source' => 'Local rules',
                'match_reason' => 'Unmatched', 'received_at' => $received->utc(), 'created_at' => now(), 'updated_at' => now()]);
            if ($category === 'opt_out') {
                self::suppress($workspace, $channel, $sender, 'Incoming opt-out');
                DB::table('workspace_inbox')->where('id', $id)->update(['match_reason' => 'Channel blocked']);

                return;
            }
            $message = DB::table('workspace_inbox')->find($id);
            [$invoice,$reason] = $this->matchInvoice($message, $context);
            if ($invoice) {
                $this->attach($message, $invoice, $reason);
            } else {
                DB::table('workspace_inbox')->where('id', $id)->update(['match_reason' => $reason]);
            }
        }, 3);
    }

    /** @return array{0: int|null, 1: string} */
    private function matchInvoice(object $message, ?string $context): array
    {
        $customer = DB::table('workspace_customers')->where('workspace_id', $message->workspace_id)
            ->where($message->channel === 'email' ? 'email' : 'phone', $message->sender)->limit(2)->pluck('id');
        if ($customer->count() !== 1) {
            return [null, $customer->isEmpty() ? 'Unknown sender' : 'Shared contact'];
        }
        $bills = DB::table('workspace_invoices')->where('workspace_id', $message->workspace_id)->where('customer_id', $customer->first());
        $text = $message->subject."\n".$message->body;
        preg_match_all('/[A-Za-z0-9_-]+/', $text, $tokens);
        $numbers = array_unique(array_map('strtoupper', $tokens[0]));
        $candidates = $bills->select('id', 'number', 'total', 'settlement_credit')->selectSub(DB::table('workspace_payments')->selectRaw('sum(amount)')->whereColumn('invoice_id', 'workspace_invoices.id'), 'paid')->get();
        $references = $candidates->filter(fn (object $bill): bool => in_array(strtoupper($bill->number), $numbers, true)
            && (preg_match('/[0-9]/', $bill->number) && preg_match('/[a-z_-]/i', $bill->number)
            || preg_match('/\binvoice\s*[:#-]?\s*'.preg_quote($bill->number, '/').'(?![a-z0-9_-])/i', $text)));
        $referencePattern = '/\binvoice\s*[:#-]?\s*[a-z0-9_-]*\d|\b[a-z]+-\d+\b/i';
        if ($references->count() === 1) {
            $otherText = preg_replace('/(?<![a-z0-9_-])'.preg_quote($references->first()->number, '/').'(?![a-z0-9_-])/i', '', $text);
            if (preg_match($referencePattern, $otherText)) {
                return [null, 'Check references'];
            }
        } elseif ($references->count() > 1 || preg_match($referencePattern, $text)) {
            return [null, 'Check references'];
        }
        if (filled($context)) {
            $linked = (clone $bills)->join('workspace_recovery as r', 'r.invoice_id', '=', 'workspace_invoices.id')
                ->join('workspace_communications as d', 'd.recovery_id', '=', 'r.id')
                ->where('d.channel', $message->channel)->where('d.recipient', $message->sender)->where('d.provider_id', $context)->where('d.live', true)
                ->select('r.invoice_id', 'd.provider_id')->first();

            return $linked && $linked->provider_id === $context && ($references->isEmpty() || $references->first()->id === $linked->invoice_id) ? [$linked->invoice_id, 'Reply thread'] : [null, 'Unverified thread'];
        }
        if ($references->count() === 1) {
            return [$references->first()->id, 'Invoice number'];
        }
        $open = $candidates->filter(fn (object $bill): bool => $bill->total - $bill->settlement_credit > (int) $bill->paid);

        return $open->count() === 1 ? [$open->first()->id, 'Only open invoice'] : [null, 'Check invoices'];
    }

    public function attach(object $message, int $invoice, string $reason): void
    {
        $bill = DB::table('workspace_invoices')->where('workspace_id', $message->workspace_id)->lockForUpdate()->find($invoice);
        abort_unless($bill, 404);
        if ($message->invoice_id || $message->category === 'opt_out') {
            throw ValidationException::withMessages(['invoice' => 'This message cannot be linked again.']);
        }
        $zone = DB::table('workspaces')->where('id', $message->workspace_id)->value('timezone');
        $balance = $bill->total - $bill->settlement_credit - DB::table('workspace_payments')->where('invoice_id', $invoice)->sum('amount');
        $entry = DB::table('workspace_recovery')->insertGetId(['invoice_id' => $invoice, 'kind' => 'reply', 'body' => $message->body,
            'received_on' => CarbonImmutable::parse($message->received_at, 'UTC')->setTimezone($zone)->toDateString(),
            'balance' => $balance, 'source' => $message->channel === 'email' ? 'Inbox email' : 'Inbox WhatsApp', 'disputed' => $message->category === 'dispute',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_inbox')->where('id', $message->id)->update(['invoice_id' => $invoice, 'recovery_id' => $entry, 'match_reason' => $reason, 'updated_at' => now()]);
    }
}
