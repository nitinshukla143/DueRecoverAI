<?php

namespace App\Http\Controllers;

use App\Services\Agency;
use App\Services\Ledger;
use App\Services\SubscriptionReview;
use App\Services\Subscriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GrowthController extends Controller
{
    public function receivables(Ledger $ledger): JsonResponse
    {
        return response()->json(['workspace_id' => $ledger->workspace->id, 'as_of' => $ledger->today, 'amount_unit' => 'minor', 'data' => $ledger->summary()['stats']])->header('Cache-Control', 'private, no-store');
    }

    public function review(Ledger $ledger, SubscriptionReview $review): RedirectResponse
    {
        return to_route('billing')->with('status', $review->refresh($ledger->workspace->id));
    }

    public function trial(Request $request, Ledger $ledger): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);
        DB::transaction(function () use ($request, $ledger) {
            $id = $ledger->workspace->id;
            Subscriptions::lock($id);
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            if (! $user->hasVerifiedEmail() || $user->trial_ends_at || Agency::primary($user->id) !== $id || Subscriptions::renewal($id) || Subscriptions::pending($id) || DB::table('workspace_subscriptions')->where('workspace_id', $id)->whereNotNull('paid_until')->exists()) {
                throw ValidationException::withMessages(['plan' => 'A trial requires a verified first-time owner on the primary Free workspace.']);
            }
            $user->forceFill(['trial_ends_at' => now()->addDays(14)])->save();
        });
        $request->user()->refresh();

        return to_route('billing')->with('status', 'Professional trial started. No automatic charge.');
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:payment,change,annual,pilot,feedback,partner,voice,whatsapp,migration', 'plan' => ['nullable', 'required_if:kind,change,annual,pilot', Rule::in(array_keys(config('billing.plans')))], 'message' => 'nullable|required_if:kind,feedback|string|max:500']);
        DB::transaction(function () use ($ledger, $data) {
            $id = $ledger->workspace->id;
            Subscriptions::lock($id);
            DB::table('workspace_requests')->updateOrInsert(['workspace_id' => $id, 'kind' => $data['kind'], 'closed_at' => null], ['plan' => $data['plan'] ?? null, 'message' => $data['message'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        });

        return back()->with('status', 'Request saved for review. No charges or plan changes were made.');
    }

    public function close(int $ticket): RedirectResponse
    {
        abort_unless(DB::table('workspace_requests')->where('id', $ticket)->whereNull('closed_at')->update(['closed_at' => now(), 'updated_at' => now()]), 404);

        return back()->with('status', 'Request closed.');
    }

    public function weekly(Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $start = now($workspace->timezone)->startOfDay()->subDays(6);
        $window = [$start->toDateString(), $today];
        $receipts = DB::table('workspace_payments as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')->where('i.workspace_id', $workspace->id)->whereBetween('p.paid_on', $window)->groupBy('i.currency')->selectRaw('i.currency, count(*) as receipts, sum(p.amount) as amount')->get();
        $messages = DB::table('workspace_communications as c')->join('workspace_recovery as r', 'r.id', '=', 'c.recovery_id')->join('workspace_invoices as i', 'i.id', '=', 'r.invoice_id')->where('i.workspace_id', $workspace->id)->whereBetween('c.scheduled_at', [$start->copy()->utc(), now()])->selectRaw('c.status, count(*) as total')->groupBy('c.status')->pluck('total', 'c.status');
        $holds = DB::table('workspace_recovery')->whereIn('invoice_id', $ledger->invoices()->select('id'))->whereNull('resolved_at')->whereIn('state', ['pending', 'confirmed'])->where('disputed', true)->distinct()->count('invoice_id');

        return view('weekly', compact('workspace', 'today', 'window', 'receipts', 'messages', 'holds'));
    }
}
