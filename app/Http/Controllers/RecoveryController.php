<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Subscriptions;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecoveryController extends Controller
{
    private function invoice(Ledger $ledger, int $id): object
    {
        $record = $ledger->balances()->where('i.id', $id)->first();
        abort_unless($record, 404);

        return $record;
    }

    private function entries(int $invoice): Builder
    {
        return DB::table('workspace_recovery')->where('invoice_id', $invoice);
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['recovery' => $message]);
        }
    }

    private function canRemind(object $bill): bool
    {
        return ! $bill->active_plan_id && $bill->balance > 0 && ! $this->entries($bill->id)->where('disputed', true)->whereIn('state', ['pending', 'confirmed'])->whereNull('resolved_at')->exists();
    }

    public function index(Ledger $ledger, ?int $invoice = null): View
    {
        $bill = $invoice === null ? null : $this->invoice($ledger, $invoice);
        $query = DB::table('workspace_recovery as r')->joinSub($ledger->balances(), 'b', 'b.id', '=', 'r.invoice_id')
            ->select('r.*', 'b.number', 'b.customer', 'b.currency', 'b.balance as remaining')
            ->when($bill, fn ($q) => $q->where('invoice_id', $invoice));
        $entries = $query->orderByRaw("case when state = 'pending' then 0 when state = 'confirmed' and resolved_at is null then 1 else 2 end")
            ->orderByDesc('r.id')->paginate(12);

        return view('recovery', [
            'workspace' => $ledger->workspace, 'invoice' => $bill, 'entries' => $entries, 'today' => $ledger->today,
            'canRemind' => $bill && $this->canRemind($bill), 'languages' => RecoveryAssistant::LANGUAGES,
        ]);
    }

    public function store(Request $request, Ledger $ledger, RecoveryAssistant $assistant, int $invoice): RedirectResponse
    {
        $bill = $this->invoice($ledger, $invoice);
        $kind = $request->validate(['kind' => 'required|in:reply,reminder'])['kind'];
        $attempt = null;
        $outcome = 'invalid';
        try {
            if ($kind === 'reminder') {
                $this->check($this->canRemind($bill), 'Reminders are paused for a dispute or settled invoice.');
                $locale = $request->validate(['locale' => ['required', Rule::in(array_keys(RecoveryAssistant::LANGUAGES))]])['locale'];
                if ((! $ledger->workspace->private_ai && config('services.openai.key'))) {
                    $attempt = Subscriptions::reserveAI($ledger->workspace);
                }
                $data = $assistant->draft($bill, $locale, $ledger->today, $ledger->workspace->private_ai) + ['locale' => $locale];
            } else {
                $data = $request->validate(['body' => 'required|string|max:4000', 'received_on' => 'required|date_format:Y-m-d|after_or_equal:'.$bill->issued_on.'|before_or_equal:'.$ledger->today]);
                if ((! $ledger->workspace->private_ai && config('services.openai.key')) && ! $request->boolean('manual')) {
                    $attempt = Subscriptions::reserveAI($ledger->workspace);
                }
                $data += $request->boolean('manual') ? ['source' => 'Manual'] : $assistant->analyze($bill, $data['body'], $data['received_on'], $ledger->workspace->timezone, $ledger->workspace->private_ai);
            }

            $outcome = 'discarded';
            DB::transaction(function () use ($invoice, $ledger, $bill, $data, $kind, $attempt) {
                $current = $ledger->invoices()->lockForUpdate()->find($invoice);
                $fresh = $this->invoice($ledger, $invoice);
                $this->check($current->customer_id === $bill->customer_id && $current->number === $bill->number && $current->due_on === $bill->due_on && $fresh->balance == $bill->balance, 'The invoice changed. Please try again.');
                if ($kind === 'reminder') {
                    $this->check($this->canRemind($fresh), 'Reminders are paused.');
                }
                DB::table('workspace_recovery')->insert($data + ['invoice_id' => $invoice, 'kind' => $kind, 'balance' => $bill->balance, 'created_at' => now(), 'updated_at' => now()]);
                if ($attempt) {
                    DB::table('workspace_ai_usage')->where('id', $attempt)->update(['outcome' => 'saved']);
                }
            });
        } catch (ValidationException $error) {
            if ($attempt) {
                DB::table('workspace_ai_usage')->where('id', $attempt)->update(['outcome' => $outcome]);
            }
            throw $error;
        }

        return to_route('recovery.invoice', $invoice)->with('status', 'Ready for review. No message sent.');
    }

    public function review(Request $request, Ledger $ledger, int $invoice, int $entry): RedirectResponse
    {
        DB::transaction(function () use ($request, $ledger, $invoice, $entry) {
            abort_unless($ledger->invoices()->lockForUpdate()->find($invoice), 404);
            $bill = $this->invoice($ledger, $invoice);
            $query = $this->entries($invoice)->where('id', $entry);
            $item = $query->first();
            abort_unless($item, 404);
            $action = $request->validate(['action' => 'required|in:approve,dismiss,resolve'])['action'];
            if ($action === 'resolve') {
                $this->check($item->state === 'confirmed' && ! $item->resolved_at, 'Already closed or awaiting review.');
                $changes = $request->validate(['resolution' => 'required|string|max:500']) + ['resolved_at' => now()];
            } else {
                $this->check($item->state === 'pending', 'Already reviewed.');
                if ($action === 'dismiss') {
                    $changes = ['state' => 'dismissed'];
                } elseif ($item->kind === 'reminder') {
                    $this->check($this->canRemind($bill) && $bill->balance == $item->balance, 'Draft paused or out of date. Check disputes and regenerate if needed.');
                    $changes = $request->validate(['body' => 'required|string|max:2000']) + ['state' => 'approved'];
                } else {
                    $fields = $request->validate([
                        'amount' => 'nullable|required_with:promised_on|string',
                        'promised_on' => 'nullable|required_with:amount|date_format:Y-m-d|after_or_equal:'.$item->received_on,
                        'disputed' => 'sometimes|boolean',
                    ]);
                    $amount = isset($fields['amount']) ? Ledger::minor($fields['amount'], $bill->currency) : null;
                    if ($amount !== null) {
                        $this->check(! $bill->active_plan_id, 'An active installment plan already exists.');
                        $this->check($amount <= $bill->balance, 'Promise exceeds the current balance.');
                        $this->check(! $this->entries($invoice)->where('state', 'confirmed')->whereNotNull('amount')->whereNull('resolved_at')->exists(), 'Close the existing promise first.');
                    }
                    $disputed = $request->boolean('disputed');
                    $changes = ['amount' => $amount, 'promised_on' => $fields['promised_on'] ?? null, 'disputed' => $disputed,
                        'balance' => $bill->balance, 'state' => ($amount || $disputed) ? 'confirmed' : 'reviewed'];
                }
            }
            $query->update($changes + ['updated_at' => now()]);
        });

        return to_route('recovery.invoice', $invoice)->with('status', 'Review saved. No message sent.');
    }
}
