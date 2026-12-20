<?php

namespace App\Http\Controllers;

use App\Services\Agency;
use App\Services\AgencyRevenue;
use App\Services\Ledger;
use App\Services\RecurringPayments;
use App\Services\ResellerPayout;
use App\Services\Subscriptions;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AgencyRevenueController extends Controller
{
    private function home(Ledger $ledger): int
    {
        $id = $ledger->workspace->id;
        abort_unless(Agency::primary($ledger->workspace->owner_id) === $id, 403);

        return $id;
    }

    public function index(Request $request, Ledger $ledger, AgencyRevenue $revenue): View
    {
        $home = $this->home($ledger);
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $businesses = DB::table('workspaces')->where('owner_id', $workspace->owner_id)->orderBy('name')->get()->keyBy('id');
        $customers = $ledger->customers()->orderBy('name')->get()->keyBy('id');
        $contracts = DB::table('agency_contracts')->where('home_id', $home)->get()->keyBy('business_id');
        $cycles = $revenue->cycles($home);
        $totals = $revenue->totals($cycles);
        $resellers = $cycles->groupBy('reseller')->sortKeys()->map(fn ($rows) => $revenue->totals($rows));
        $months = $cycles->groupBy('period')->sortKeysDesc()->take(6)->map(fn ($rows) => $revenue->totals($rows));
        $recurring = $contracts->where('enabled', true)->groupBy('currency')->map->sum('fee');
        $payouts = DB::table('agency_payouts as p')->join('agency_cycles as y', 'p.cycle_id', '=', 'y.id')->join('workspace_invoices as i', 'i.id', '=', 'y.invoice_id')
            ->where('p.home_id', $home)->where('i.workspace_id', $home)->select('p.*', 'y.reseller', 'i.currency', 'i.number')->orderByDesc('p.id')->simplePaginate(15, ['*'], 'transfers')->withQueryString();
        $page = max(1, $request->integer('page', 1));
        $cycles = new LengthAwarePaginator($cycles->forPage($page, 15), $cycles->count(), 15, $page, ['path' => route('agency.revenue')]);

        return view('agency-revenue', compact('workspace', 'today', 'businesses', 'customers', 'contracts', 'cycles', 'totals', 'recurring', 'months', 'payouts', 'resellers'));
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $home = $this->home($ledger);
        $data = $request->validate(['business_id' => 'required|integer', 'customer_id' => 'required|integer', 'reseller' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,64}$/D'], 'percent' => ['required', 'numeric', 'between:0,100', 'regex:/^\d{1,3}(\.\d{1,2})?$/D'], 'start' => 'required|date_format:Y-m-d|after_or_equal:'.$ledger->today, 'terms' => 'required|integer|between:0,90', 'confirm' => 'accepted', 'fee' => 'required|integer|min:1', 'currency' => 'required|string|size:3']);
        DB::transaction(function () use ($home, $ledger, $data): void {
            Subscriptions::lock($home);
            $business = DB::table('workspaces')->where('owner_id', $ledger->workspace->owner_id)->lockForUpdate()->find($data['business_id']);
            abort_unless($business && $ledger->customers()->where('id', $data['customer_id'])->exists(), 404);
            if (! $business->agency_fee || $business->agency_fee != $data['fee'] || $business->fee_currency !== $data['currency']) {
                throw ValidationException::withMessages(['fee' => 'Check the saved fee and currency before enabling billing.']);
            }
            $existing = DB::table('agency_contracts')->where('business_id', $business->id)->first();
            if ($existing && ($existing->enabled || DB::table('agency_cycles')->where('contract_id', $existing->id)->where('period', '>=', substr($data['start'], 0, 7))->exists())) {
                throw ValidationException::withMessages(['contract' => 'Pause billing before replacing terms and choose an unbilled month.']);
            }
            DB::table('agency_contracts')->updateOrInsert(['business_id' => $business->id], [
                'home_id' => $home, 'customer_id' => $data['customer_id'], 'fee' => $business->agency_fee, 'currency' => $business->fee_currency,
                'reseller' => $data['reseller'], 'basis' => BigDecimal::of((string) $data['percent'])->multipliedBy(100)->toInt(),
                'billing_day' => CarbonImmutable::parse($data['start'])->day, 'terms' => $data['terms'], 'next_on' => $data['start'], 'enabled' => true, 'issue' => null,
                'created_at' => $existing?->created_at ?? now(), 'updated_at' => now(),
            ]);
        }, 3);

        return to_route('agency.revenue')->with('status', 'Monthly rebilling enabled.');
    }

    public function manage(Request $request, Ledger $ledger, AgencyRevenue $revenue, int $contract): RedirectResponse
    {
        $home = $this->home($ledger);
        $action = $request->validate(['action' => 'required|in:pause,issue'])['action'];
        $query = DB::table('agency_contracts')->where('home_id', $home)->where('id', $contract);
        abort_unless($query->exists(), 404);
        if ($action === 'pause') {
            DB::transaction(function () use ($query, $contract): void {
                $query->update(['enabled' => false, 'updated_at' => now()]);
                RecurringPayments::stop($contract, 'Agreement paused');
            }, 3);

            return to_route('agency.revenue')->with('status', 'Future billing paused.');
        }
        $invoice = $revenue->issue($contract, $home);

        return to_route('agency.revenue')->with('status', $invoice ? 'Service invoice issued.' : 'No invoice is due.');
    }

    public function approve(Request $request, Ledger $ledger, ResellerPayout $payouts, int $cycle): RedirectResponse
    {
        $home = $this->home($ledger);
        $fields = $request->validate(['method' => 'required|in:manual,razorpayx', 'expected' => 'required|integer|min:1', 'confirm' => 'accepted']);
        $payouts->approve($home, $cycle, $ledger->workspace->owner_id, $fields['method'], (int) $fields['expected']);

        return to_route('agency.revenue')->with('status', 'Commission reserved. Payment is still pending.');
    }

    public function payout(Request $request, Ledger $ledger, ResellerPayout $payouts, int $payout): RedirectResponse
    {
        $home = $this->home($ledger);
        $input = $request->validate(['action' => 'required|in:record,send,check,cancel', 'proof' => ['nullable', 'required_if:action,record', 'string', 'min:4', 'max:80', Rule::unique('agency_payouts', 'proof')->where('home_id', $home)], 'confirm' => 'accepted']);
        $payouts->act($home, $payout, $input['action'], $input['proof'] ?? null);

        return to_route('agency.revenue')->with('status', 'Payout status updated.');
    }
}
