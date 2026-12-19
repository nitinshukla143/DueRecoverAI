<?php

namespace App\Http\Controllers;

use App\Services\Inbox;
use App\Services\Ledger;
use App\Services\Regional;
use App\Services\Subscriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegionalController extends Controller
{
    public function index(Request $request, Ledger $ledger): View
    {
        $input = $request->validate(['customer' => 'sometimes|integer']);
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $rates = Regional::rates($ledger);
        $customer = null;
        $events = DB::table('consent_events')->where('workspace_id', $workspace->id);
        $blocked = [];
        if (isset($input['customer'])) {
            $customer = $ledger->customers()->find($input['customer']);
            abort_unless($customer, 404);
            $events->where('customer_id', $customer->id);
            foreach (['email' => $customer->email, 'whatsapp' => $customer->phone] as $channel => $address) {
                $blocked[$channel] = $address && Inbox::blocked($workspace->id, $channel, $address);
            }
        }
        $events = $events->latest('id')->paginate(12)->withQueryString();

        return view('regional', compact('workspace', 'today', 'rates', 'customer', 'events', 'blocked'));
    }

    public function rate(Request $request, Ledger $ledger): RedirectResponse
    {
        $input = $request->validate(['currency' => ['required', Rule::in(Regional::CURRENCIES), Rule::notIn([$ledger->workspace->currency])],
            'rate' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,9}(?:\.\d{1,8})?$/D'],
            'effective_on' => 'required|date_format:Y-m-d|before_or_equal:'.$ledger->today]);
        DB::table('workspace_rates')->upsert([$input + ['workspace_id' => $ledger->workspace->id, 'base' => $ledger->workspace->currency, 'created_at' => now(), 'updated_at' => now()]], ['workspace_id', 'base', 'currency', 'effective_on'], ['rate', 'updated_at']);

        return back()->with('status', __('Exchange rate saved'));
    }

    public function privacy(Request $request, Ledger $ledger): RedirectResponse
    {
        $request->validate(['private_ai' => 'required|boolean', 'strict_email' => 'required|boolean']);
        DB::table('workspaces')->where('id', $ledger->workspace->id)->update(['private_ai' => $request->boolean('private_ai'), 'strict_email' => $request->boolean('strict_email'), 'updated_at' => now()]);

        return back()->with('status', __('Privacy settings saved'));
    }

    public function consent(Request $request, Ledger $ledger, int $customer): RedirectResponse
    {
        $data = $request->validate(['channel' => 'required|in:email,whatsapp', 'decision' => 'required|in:grant,withdraw', 'evidence' => 'required|string|min:4|max:160', 'address' => 'required|string|max:255']);
        DB::transaction(function () use ($data, $ledger, $customer): void {
            $workspace = $ledger->workspace->id;
            Subscriptions::lock($workspace);
            $row = $ledger->customers()->lockForUpdate()->find($customer);
            abort_unless($row, 404);
            $channel = $data['channel'];
            $recipient = $channel === 'email' ? $row->email : $row->phone;
            if (! $recipient || $recipient !== $data['address'] || ($channel === 'whatsapp' && ! preg_match('/^\+[1-9]\d{7,14}$/D', $recipient))) {
                throw ValidationException::withMessages(['address' => 'Review the current destination and international phone format.']);
            }
            if ($data['decision'] === 'withdraw') {
                Inbox::suppress($workspace, $channel, $recipient, 'Owner withdrawal', $customer, auth()->id(), $data['evidence']);

                return;
            }
            $blocks = DB::table('workspace_contact_blocks')->where('workspace_id', $workspace)->where('channel', $channel)->where('recipient', $recipient);
            $block = (clone $blocks)->lockForUpdate()->first();
            if ($block && in_array($block->reason, ['Postmark suppression', 'Spam complaint'], true)) {
                throw ValidationException::withMessages(['channel' => 'Provider suppression requires separate provider review.']);
            }
            if ($channel === 'whatsapp' && $ledger->customers()->where('phone', $recipient)->count() > 1) {
                throw ValidationException::withMessages(['channel' => 'Resolve the shared phone number before granting permission.']);
            }
            $blocks->delete();
            $ledger->customers()->where('id', $customer)->update([$channel === 'email' ? 'email_opt_in' : 'whatsapp_opt_in' => true, 'updated_at' => now()]);
            Regional::record($workspace, $channel, $recipient, true, $data['evidence'], $customer, auth()->id());
        }, 3);

        return back()->with('status', __('Consent recorded'));
    }

    public function export(Ledger $ledger, int $customer): JsonResponse
    {
        $contact = $ledger->customers()->find($customer);
        abort_unless($contact, 404);
        $invoices = $ledger->balances()->where('i.customer_id', $customer)->get()->map(fn (object $bill): array => ['number' => $bill->number, 'currency' => $bill->currency, 'issued_on' => $bill->issued_on, 'due_on' => $bill->due_on, 'total_minor' => $bill->total, 'paid_minor' => $bill->paid, 'balance_minor' => $bill->balance, 'tax_minor' => $bill->tax_amount, 'credit_minor' => $bill->settlement_credit]);
        $preferences = DB::table('consent_events')->where('workspace_id', $ledger->workspace->id)->where('customer_id', $customer)->orderBy('id')->get(['channel', 'granted', 'created_at']);

        return response()->json(['contact' => ['name' => $contact->name, 'email' => $contact->email, 'phone' => $contact->phone, 'voice_opt_in' => (bool) $contact->voice_opt_in, 'email_opt_in' => (bool) $contact->email_opt_in, 'whatsapp_opt_in' => (bool) $contact->whatsapp_opt_in], 'invoices' => $invoices, 'consent_history' => $preferences])->header('Content-Disposition', 'attachment; filename="customer-record.json"');
    }

    public function redact(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['days' => 'required|integer|between:30,3650', 'confirm' => 'accepted']);
        $count = DB::transaction(function () use ($ledger, $data): int {
            $cutoff = now()->subDays((int) $data['days']);
            $scope = DB::table('workspace_inbox')->where('workspace_id', $ledger->workspace->id)->whereNotNull('read_at')->where('received_at', '<', $cutoff)->whereNull('redacted_at')
                ->where(function ($query) use ($ledger, $cutoff): void {
                    $query->whereNull('recovery_id')->orWhereIn('recovery_id', DB::table('workspace_recovery')->whereIn('invoice_id', $ledger->invoices()->select('id'))->where('kind', 'reply')->where('updated_at', '<', $cutoff)->where(function ($closed): void {
                        $closed->whereIn('state', ['reviewed', 'dismissed'])->orWhereNotNull('resolved_at');
                    })->select('id'));
                });
            $rows = $scope->orderBy('id')->limit(500)->lockForUpdate()->get(['id', 'recovery_id']);
            DB::table('workspace_recovery')->whereIn('id', $rows->pluck('recovery_id')->filter())->update(['body' => '[Redacted]', 'summary' => null, 'resolution' => null, 'updated_at' => now()]);

            return DB::table('workspace_inbox')->whereIn('id', $rows->pluck('id'))->update(['body' => '[Redacted]', 'subject' => null, 'redacted_at' => now(), 'updated_at' => now()]);
        }, 3);

        return back()->with('status', __('Messages redacted').' · '.$count);
    }
}
