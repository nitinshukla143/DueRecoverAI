<?php

namespace App\Http\Controllers;

use App\Services\FollowUps;
use App\Services\Inbox;
use App\Services\Ledger;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CommunicationController extends Controller
{
    public function index(Ledger $ledger): View
    {
        $history = DB::table('workspace_communications as d')->join('workspace_recovery as r', 'r.id', '=', 'd.recovery_id')
            ->join('workspace_invoices as i', 'i.id', '=', 'r.invoice_id')->where('i.workspace_id', $ledger->workspace->id)
            ->select('d.*', 'i.number', 'i.id as invoice_id')
            ->orderByRaw("case when d.status = 'scheduled' then 0 else 1 end")
            ->orderByRaw("case when d.status = 'scheduled' then scheduled_at end")->orderByDesc('d.updated_at')->paginate(15);

        return view('communications', ['workspace' => $ledger->workspace, 'history' => $history]);
    }

    public function create(Ledger $ledger, FollowUps $service, int $entry): View
    {
        $row = $service->context($entry, $ledger->workspace->id);
        $options = [];
        foreach (['email', 'whatsapp'] as $channel) {
            $snapshot = $service->snapshot($row, $channel);
            $options[$channel] = $snapshot + ['blocked' => Inbox::blocked($ledger->workspace->id, $channel, (string) $snapshot['recipient']), 'signature' => $service->signature($snapshot),
                'planned' => DB::table('workspace_communications')->where('recovery_id', $entry)->where('channel', $channel)->exists()];
        }

        return view('delivery', ['workspace' => $ledger->workspace, 'row' => $row, 'options' => $options, 'zones' => DateTimeZone::listIdentifiers()]);
    }

    public function store(Request $request, Ledger $ledger, FollowUps $service, int $entry): RedirectResponse
    {
        $row = $service->context($entry, $ledger->workspace->id);
        $data = $request->validate([
            'channel' => 'required|in:email,whatsapp', 'signature' => 'required|string', 'authorize' => 'accepted',
            'timezone' => 'required|timezone', 'start' => 'required|date_format:Y-m-d\TH:i',
            'count' => 'required|integer|between:1,3', 'interval' => 'required|integer|between:1,30',
        ]);
        $times = $service->times($data['start'], $data['timezone'], (int) $data['count'], (int) $data['interval']);
        DB::transaction(function () use ($ledger, $row, $data, $service, $entry, $times) {
            $ledger->invoices()->lockForUpdate()->find($row->invoice_id);
            $fresh = $service->context($entry, $ledger->workspace->id);
            $channel = $data['channel'];
            $snapshot = $service->snapshot($fresh, $channel);
            if (! hash_equals($service->signature($snapshot), $data['signature'])) {
                throw ValidationException::withMessages(['channel' => 'Delivery details changed. Reload and check the destination.']);
            }
            $reason = $service->blocked($fresh, $channel, $times[0]->copy()->tz($fresh->timezone)->toDateString());
            if ($reason) {
                throw ValidationException::withMessages(['channel' => $reason]);
            }
            if (DB::table('workspace_communications')->where('recovery_id', $entry)->where('channel', $channel)->exists()) {
                throw ValidationException::withMessages(['channel' => 'Already scheduled. Approve a new draft for another sequence.']);
            }
            foreach ($times as $step => $time) {
                DB::table('workspace_communications')->insert($snapshot + [
                    'authorized_by' => $fresh->owner_id, 'recovery_id' => $entry, 'timezone' => $data['timezone'],
                    'step' => $step + 1, 'scheduled_at' => $time, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        return to_route('communications')->with('status', 'Follow-ups scheduled. Review or cancel individual dates below.');
    }

    public function cancel(Ledger $ledger, int $delivery): RedirectResponse
    {
        $entries = DB::table('workspace_recovery')->whereIn('invoice_id', $ledger->invoices()->select('id'))->select('id');
        $changed = DB::table('workspace_communications')->where('id', $delivery)->whereIn('recovery_id', $entries)
            ->where('status', 'scheduled')->update(['status' => 'cancelled', 'reason' => 'Cancelled by owner', 'updated_at' => now()]);
        abort_unless($changed, 404);

        return to_route('communications')->with('status', 'Scheduled reminder cancelled.');
    }
}
