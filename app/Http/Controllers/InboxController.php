<?php

namespace App\Http\Controllers;

use App\Services\Inbox;
use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Subscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InboxController extends Controller
{
    private function messages(Ledger $ledger): Builder
    {
        return DB::table('workspace_inbox')->where('workspace_id', $ledger->workspace->id);
    }

    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $input = $request->validate(['channel' => 'sometimes|in:email,whatsapp,all', 'filter' => 'sometimes|in:all,unread,unmatched,blocked', 'invoice' => 'sometimes|integer']);
        $filter = $input['filter'] ?? 'all';
        $channel = $input['channel'] ?? 'all';
        $invoice = isset($input['invoice']) ? $ledger->invoices()->find($input['invoice']) : null;
        abort_if(isset($input['invoice']) && ! $invoice, 404);
        $messages = DB::table('workspace_inbox as m')->where('m.workspace_id', $workspace->id)
            ->leftJoin('workspace_invoices as i', 'i.id', '=', 'm.invoice_id')
            ->leftJoin('workspace_recovery as r', 'r.id', '=', 'm.recovery_id')
            ->leftJoin('workspace_contact_blocks as b', function ($join) {
                $join->on('b.workspace_id', '=', 'm.workspace_id')->on('b.channel', '=', 'm.channel')->on('b.recipient', '=', 'm.sender');
            })->select('m.*', 'i.number', 'r.state', 'b.reason as blocked')
            ->when($invoice, fn ($q) => $q->where('m.invoice_id', $invoice->id))
            ->when($channel !== 'all', fn ($q) => $q->where('m.channel', $channel))
            ->when($filter === 'unread', fn ($q) => $q->whereNull('m.read_at'))
            ->when($filter === 'unmatched', fn ($q) => $q->whereNull('m.invoice_id')->where('m.category', '!=', 'opt_out'))
            ->when($filter === 'blocked', fn ($q) => $q->whereNotNull('b.id'))
            ->orderByDesc('m.received_at')->orderByDesc('m.id')->paginate(12)->withQueryString();
        $unread = $this->messages($ledger)->whereNull('read_at')->count();
        $outbound = $invoice ? DB::table('workspace_communications as d')->join('workspace_recovery as r', 'd.recovery_id', '=', 'r.id')->where('r.invoice_id', $invoice->id)
            ->when($channel !== 'all', fn ($q) => $q->where('d.channel', $channel))->select('d.*')->orderByDesc('d.id')->paginate(10, ['*'], 'out')->withQueryString() : null;
        $blocks = DB::table('workspace_contact_blocks')->where('workspace_id', $workspace->id)->latest('updated_at')->paginate(10, ['*'], 'blocks')->withQueryString();

        return view('inbox', compact('workspace', 'messages', 'unread', 'filter', 'channel', 'invoice', 'outbound', 'blocks'));
    }

    public function store(Request $request, Ledger $ledger, Inbox $inbox): RedirectResponse
    {
        $input = $request->validate(['channel' => 'required|in:email,whatsapp', 'sender' => 'required|string|max:255', 'subject' => 'nullable|string|max:255', 'body' => 'required|string|max:4000', 'reference' => 'required|uuid']);
        $request->validate(['sender' => $input['channel'] === 'email' ? 'email:filter' : 'regex:/^\+[1-9]\d{7,14}$/D']);
        $inbox->receive($ledger->workspace->id, $input['channel'], 'manual-'.$input['reference'], $input['sender'], $input['body'], CarbonImmutable::now('UTC'), $input['subject'] ?? null);

        return to_route('inbox')->with('status', 'Reply recorded. Check the match and classification below.');
    }

    public function update(Request $request, Ledger $ledger, Inbox $inbox, int $message): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:read,unread,link,block', 'number' => 'required_if:action,link|string|max:50']);
        DB::transaction(function () use ($ledger, $message, $input, $inbox) {
            $row = $this->messages($ledger)->lockForUpdate()->find($message);
            abort_unless($row, 404);
            if ($input['action'] === 'link') {
                abort_if($row->redacted_at !== null, 409);
                $id = $ledger->invoices()->where('number', $input['number'])->value('id');
                if (! $id) {
                    throw ValidationException::withMessages(['number' => 'Check the invoice number in this workspace.']);
                }
                $inbox->attach($row, $id, 'Owner linked');
            }
            if ($input['action'] === 'block') {
                Inbox::suppress($ledger->workspace->id, $row->channel, $row->sender, 'Owner recorded opt-out');
            }
            $this->messages($ledger)->where('id', $message)->update(['read_at' => $input['action'] === 'unread' ? null : now(), 'updated_at' => now()]);
        }, 3);

        return back()->with('status', 'Inbox updated.');
    }

    public function classify(Ledger $ledger, RecoveryAssistant $assistant, int $message): RedirectResponse
    {
        $row = $this->messages($ledger)->find($message);
        abort_unless($row, 404);
        if ($row->redacted_at !== null || $ledger->workspace->private_ai || ! config('services.openai.key') || $row->category === 'opt_out' || $row->source === 'OpenAI' || Inbox::blocked($row->workspace_id, $row->channel, $row->sender)) {
            throw ValidationException::withMessages(['classification' => 'AI classification is unavailable for this message.']);
        }
        Subscriptions::reserveAI($ledger->workspace);
        $category = $assistant->classify($row->body);
        DB::transaction(function () use ($ledger, $row, $category) {
            $fresh = $this->messages($ledger)->lockForUpdate()->find($row->id);
            if ($fresh->source === 'OpenAI') {
                return;
            }
            if ($fresh->recovery_id && $category === 'dispute') {
                $ledger->invoices()->lockForUpdate()->find($fresh->invoice_id);
                DB::table('workspace_recovery')->where('id', $fresh->recovery_id)->where('state', 'pending')->update(['disputed' => true, 'updated_at' => now()]);
            }
            $this->messages($ledger)->where('id', $row->id)->update(['category' => $category, 'source' => 'OpenAI', 'updated_at' => now()]);
        }, 3);

        return back()->with('status', 'AI label saved. Verify the original reply before acting.');
    }
}
