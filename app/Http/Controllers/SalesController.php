<?php

namespace App\Http\Controllers;

use App\Services\Retention;
use App\Services\SalesPipeline;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesController extends Controller
{
    public function show(Request $request): View
    {
        $lead = SalesPipeline::leads()->where('l.user_id', $request->user()->id)->first();

        return view('proposal', compact('lead'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($request->input('action') === 'stop') {
            DB::table('sales_leads')->where('user_id', $user->id)->update(['recipient' => null, 'consent_at' => null, 'delivery' => 'off', 'updated_at' => now()]);

            return to_route('sales')->with('status', 'Sales email disabled.');
        }
        $data = $request->validate(['plan' => ['required', Rule::in(array_diff(array_keys(config('billing.plans')), ['free']))], 'timeline' => 'required|in:now,month,later', 'consent' => 'sometimes|accepted']);
        if (SalesPipeline::payments()->where('w.owner_id', $user->id)->exists()) {
            return back()->withErrors(['plan' => 'Already a customer? Use Billing to review plan changes.']);
        }
        $opted = $request->boolean('consent') && $user->hasVerifiedEmail();
        $created = DB::table('sales_leads')->insertOrIgnore(['user_id' => $user->id, 'plan' => $data['plan'], 'timeline' => $data['timeline'], 'recipient' => $opted ? Retention::recipient($user->id, $user->email) : null, 'consent_at' => $opted ? now() : null, 'delivery' => $opted ? 'pending' : 'off', 'due_at' => now()->addDays(2), 'created_at' => now(), 'updated_at' => now()]);

        return to_route('sales')->with('status', $created ? 'Request received. Return here to review your proposal.' : 'You already have a request.');
    }

    public function index(Request $request): View
    {
        $request->validate(['stage' => ['sometimes', Rule::in(array_keys(SalesPipeline::Stages))]]);
        $stage = $request->input('stage');
        $summary = SalesPipeline::summary();
        $leads = DB::query()->fromSub(SalesPipeline::leads(), 'a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->select('a.*', 'u.name', 'u.email')->where('a.outcome', '!=', 'existing')
            ->when($stage, fn (Builder $query) => $query->where('a.outcome', $stage))
            ->orderByRaw("case when a.outcome in ('won','lost') then 1 else 0 end")->orderBy('a.id')->paginate(20)->withQueryString();

        return view('sales', compact('leads', 'stage', 'summary'));
    }

    public function update(Request $request, int $lead): RedirectResponse
    {
        $stage = $request->validate(['stage' => 'required|in:qualified,proposal,lost'])['stage'];
        $from = match ($stage) {
            'qualified' => ['new'],'proposal' => ['qualified'],'lost' => ['new', 'qualified', 'proposal']
        };
        $row = SalesPipeline::leads()->where('l.id', $lead)->first();
        abort_unless($row, 404);
        abort_unless(in_array($row->outcome, $from, true), 409);
        $changes = ['stage' => $stage, 'updated_at' => now()];
        if ($stage === 'proposal') {
            $plan = config("billing.plans.$row->plan");
            $changes += ['price_usd' => $plan['usd'], 'price_inr' => $plan['inr'], 'quoted_at' => now()];
        }
        abort_unless(DB::table('sales_leads')->where('id', $lead)->where('stage', $row->stage)->update($changes), 409);

        return back()->with('status', 'Pipeline updated.');
    }
}
