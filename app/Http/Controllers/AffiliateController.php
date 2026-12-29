<?php

namespace App\Http\Controllers;

use App\Services\Affiliates;
use App\Services\Ledger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AffiliateController extends Controller
{
    public function landing(Request $request): View
    {
        $code = $request->query('ref');
        $link = $request->session()->get('affiliate_link');
        if (is_string($code) && preg_match('/^dr_[a-z0-9]{24}$/D', $code)) {
            $partner = DB::table('affiliates')->where('code', $code)->where('status', 'active');
            if ((! $link || $link['code'] !== $code || $link['until'] < now()->timestamp) && $partner->increment('visits')) {
                $link = ['code' => $code, 'until' => now()->addDays(7)->timestamp];
                $request->session()->put('affiliate_link', $link);
            }
        }
        $via = $link && $link['until'] >= now()->timestamp && ($code === null || $code === $link['code']) ? $link['code'] : null;

        return view('auth', ['mode' => 'register', 'via' => $via]);
    }

    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $partner = DB::table('affiliates')->where('user_id', $request->user()->id)->first();
        $query = DB::table('affiliate_referrals')->where('affiliate_id', $partner?->id);
        $signups = (clone $query)->count();
        $converted = (clone $query)->whereNotNull('event_id')->count();
        $totals = (clone $query)->whereNotNull('event_id')->selectRaw("currency,sum(case when status='paid' then commission else 0 end) as paid,sum(case when status not in ('paid','void') then commission else 0 end) as outstanding")->groupBy('currency')->get();
        $entries = $query->whereNotNull('event_id')->orderByDesc('available_at')->paginate(15);

        return view('affiliates', compact('workspace', 'partner', 'signups', 'converted', 'totals', 'entries'));
    }

    public function apply(Request $request, Ledger $ledger): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['partner' => 'Verify your email before applying.']);
        }
        DB::transaction(function () use ($user): void {
            $id = DB::table('affiliates')->insertOrIgnore(['user_id' => $user->id, 'code' => 'dr_'.Str::lower(Str::random(24)), 'created_at' => now(), 'updated_at' => now()]);
            if ($id) {
                Affiliates::log(DB::table('affiliates')->where('user_id', $user->id)->value('id'), $user->id, 'applied');
            }
        });

        return to_route('affiliates')->with('status', 'Application recorded for review.');
    }

    public function admin(): View
    {
        $stats = DB::table('affiliate_referrals')->selectRaw('affiliate_id,count(*) as signups,count(event_id) as conversions')->groupBy('affiliate_id');
        $partners = DB::table('affiliates as a')->leftJoinSub($stats, 'stats', 'stats.affiliate_id', '=', 'a.id')->join('users as u', 'u.id', '=', 'a.user_id')->select('a.*', 'u.name', 'u.email', 'stats.signups', 'stats.conversions')->orderByRaw("case when a.status='pending' then 0 else 1 end")->orderByDesc('a.id')->paginate(12, ['*'], 'partners');
        $totals = DB::table('affiliate_referrals')->whereNotNull('event_id')->selectRaw("currency,sum(gross) as sales,sum(case when status='paid' then commission else 0 end) as paid,sum(case when status not in ('paid','void') then commission else 0 end) as outstanding")->groupBy('currency')->get();
        $payments = DB::table('affiliate_referrals')->select('affiliate_referrals.*')->selectSub(DB::table('workspace_billing_events')->select('payment_id')->whereColumn('id', 'affiliate_referrals.event_id'), 'payment_reference')->whereNotNull('event_id')->orderByRaw("case status when 'requested' then 0 when 'approved' then 1 when 'held' then 2 else 3 end")->orderBy('id')->paginate(15, ['*'], 'payments');
        $actions = DB::table('affiliate_actions')->latest('id')->paginate(15, ['*'], 'actions');

        return view('affiliate-admin', compact('partners', 'payments', 'actions', 'totals'));
    }

    public function manage(Request $request, int $affiliate): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:active,suspended', 'rate' => 'required_if:status,active|nullable|integer|min:1|max:10000']);
        DB::transaction(function () use ($data, $request, $affiliate): void {
            $partner = DB::table('affiliates')->lockForUpdate()->find($affiliate);
            abort_unless($partner, 404);
            $actor = $request->user()->id;
            abort_if($actor === $partner->user_id, 403);
            $rate = $data['status'] === 'active' ? (int) $data['rate'] : $partner->rate_bps;
            DB::table('affiliates')->where('id', $affiliate)->update(['status' => $data['status'], 'rate_bps' => $rate, 'updated_at' => now()]);
            Affiliates::log($affiliate, $actor, $data['status'], null, $rate.' bps');
        });

        return back()->with('status', 'Partner updated.');
    }

    public function requestPayment(Request $request, int $referral, Affiliates $service): RedirectResponse
    {
        $service->transition($request->user(), $referral, 'requested');

        return back()->with('status', 'Payout requested.');
    }

    public function settle(Request $request, int $referral, Affiliates $service): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:approved,paid,void', 'confirm' => 'accepted', 'proof' => 'required_if:action,paid|nullable|string|max:80|alpha_dash:ascii|unique:affiliate_referrals,transfer_reference', 'reason' => 'required_if:action,void|nullable|string|max:200']);
        $service->transition($request->user(), $referral, $data['action'], $data['proof'] ?? null, $data['reason'] ?? null);

        return back()->with('status', 'Commission updated. No funds were transferred.');
    }
}
