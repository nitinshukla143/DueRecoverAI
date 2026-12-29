<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FollowUps
{
    public const LOCALES = ['en' => 'en_US', 'es' => 'es', 'fr' => 'fr', 'de' => 'de', 'pt-BR' => 'pt_BR', 'hi' => 'hi', 'ar' => 'ar', 'ja' => 'ja'];

    public function context(int $entry, int $workspace): object
    {
        $row = DB::table('workspace_recovery as r')
            ->join('workspace_invoices as i', 'i.id', '=', 'r.invoice_id')
            ->join('workspace_customers as c', 'c.id', '=', 'i.customer_id')
            ->join('workspaces as w', 'w.id', '=', 'i.workspace_id')
            ->where('i.workspace_id', $workspace)->whereColumn('c.workspace_id', 'i.workspace_id')
            ->where('r.id', $entry)->where('r.kind', 'reminder')->where('r.state', 'approved')
            ->select('r.*', 'i.number', 'i.workspace_id', 'i.due_on', 'i.total', 'i.active_plan_id', 'i.settlement_credit', 'i.currency', 'c.name', 'c.email', 'c.phone', 'c.whatsapp_opt_in', 'w.strict_email', 'c.email_opt_in', 'w.owner_id', 'w.timezone')->first();
        abort_unless($row, 404);

        return $row;
    }

    public function parameters(object $row): array
    {
        return [$row->number, $row->currency.' '.Ledger::format($row->balance, $row->currency), $row->due_on];
    }

    public function snapshot(object $row, string $channel): array
    {
        $wa = $channel === 'whatsapp';

        return [
            'metered' => $wa && config('billing.credits.enabled') && config('services.reminders.whatsapp'),
            'channel' => $channel, 'live' => config("services.reminders.$channel") === true,
            'recipient' => $wa ? $row->phone : $row->email,
            'body' => $wa ? str_replace([':id', ':sum', ':due'], $this->parameters($row), RecoveryAssistant::TEMPLATES[$row->locale]) : $row->body,
            'template' => $wa ? config('services.reminders.template') : null,
        ];
    }

    public function signature(array $snapshot): string
    {
        return hash_hmac('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function blocked(object $row, string $channel, string $date): ?string
    {
        $recipient = $channel === 'email' ? $row->email : $row->phone;
        if ($recipient && Inbox::blocked($row->workspace_id, $channel, $recipient)) {
            return 'Recipient opted out';
        }
        if ($channel === 'email' && $row->strict_email && ! $row->email_opt_in) {
            return 'Explicit email consent required';
        }
        $mapped = config('services.inbox.workspace');
        if (config("services.reminders.$channel") && filled($mapped) && (string) $row->workspace_id !== (string) $mapped) {
            return 'The live inbox belongs to another workspace';
        }
        $paid = DB::table('workspace_payments')->where('invoice_id', $row->invoice_id)->sum('amount');
        if ($row->active_plan_id) {
            return 'Active installment plan';
        }
        if ($paid >= $row->total - $row->settlement_credit) {
            return 'Invoice settled';
        }
        if ($row->total - $row->settlement_credit - $paid != $row->balance) {
            return 'Balance changed. Approve a new draft.';
        }
        if ($channel === 'whatsapp' && (! $row->whatsapp_opt_in || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', (string) $row->phone))) {
            return 'WhatsApp permission or international number missing';
        }
        $open = DB::table('workspace_recovery')->where('invoice_id', $row->invoice_id)->whereNull('resolved_at')->whereIn('state', ['pending', 'confirmed']);
        if ((clone $open)->where('disputed', true)->exists()) {
            return 'Unresolved dispute';
        }
        if ($open->where('state', 'confirmed')->where('promised_on', '>=', $date)->exists()) {
            return 'Payment promise still active';
        }

        return null;
    }

    public function times(string $local, string $zone, int $count, int $interval): array
    {
        $wall = Carbon::createFromFormat('!Y-m-d\TH:i', $local, 'UTC');
        $times = [];
        for ($i = 0; $i < $count; $i++) {
            $value = $wall->copy()->addDays($interval * $i)->format('Y-m-d H:i');
            $date = Carbon::createFromFormat('!Y-m-d H:i', $value, $zone);
            if ($date->format('Y-m-d H:i') !== $value || $date->lte(now())) {
                throw ValidationException::withMessages(['start' => 'Choose a future local time that exists on every date.']);
            }
            $offsets = array_unique(array_column($date->getTimezone()->getTransitions($date->timestamp - 86400, $date->timestamp + 86400), 'offset'));
            foreach ($offsets as $offset) {
                if ($offset !== $date->offset && $date->copy()->setTimestamp($date->timestamp + $date->offset - $offset)->format('Y-m-d H:i') === $value) {
                    throw ValidationException::withMessages(['start' => 'This time occurs twice when clocks change. Choose another time.']);
                }
            }
            $times[] = $date->utc();
        }

        return $times;
    }
}
