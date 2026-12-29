<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Agency;
use App\Services\Ledger;
use App\Services\RecurringPayments;
use App\Services\Regional;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AgencyController extends Controller
{
    public function index(Request $request, Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $workspace->brand = DB::table('agency_brands')->where('workspace_id', $workspace->id)->first();
        $portfolio = Agency::portfolio($workspace->owner_id);
        $businesses = DB::table('workspaces')->where('owner_id', $workspace->owner_id);
        $portfolioRows = (clone $businesses)->orderBy('id')->paginate(15, ['*'], 'business_page');
        $counts = DB::table('workspace_customers')->whereIn('workspace_id', $portfolioRows->pluck('id'))->selectRaw('workspace_id,count(*) as contacts')->groupBy('workspace_id')->pluck('contacts', 'workspace_id');
        $fees = $businesses->whereNotNull('agency_fee')->groupBy('fee_currency')->selectRaw('fee_currency, sum(agency_fee) as fees')->pluck('fees', 'fee_currency');
        $customer = null;
        if ($request->has('customer')) {
            $request->validate(['customer' => 'required|integer']);
            $customer = $ledger->customers()->find($request->integer('customer'));
            abort_unless($customer, 404);
        }
        $links = DB::table('client_portals as p')->leftJoin('workspace_customers as c', 'c.id', '=', 'p.customer_id')->where('p.workspace_id', $workspace->id)->where('p.expires_at', '>', now())->select('p.*', 'c.name')->orderByDesc('p.id')->simplePaginate(10)->withQueryString();
        $domain = Agency::host($workspace);

        return view('agency', compact('portfolioRows', 'workspace', 'counts', 'fees', 'links', 'domain', 'portfolio', 'customer'));
    }

    public function create(Request $request, Ledger $ledger): RedirectResponse
    {
        $fields = $request->validate(['name' => 'required|string|max:120', 'currency' => ['required', Rule::in(Regional::CURRENCIES)], 'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())], 'locale' => ['required', Rule::in(array_keys(WorkspaceController::LOCALES))]]);
        $owner = $ledger->workspace->owner_id;
        $id = DB::transaction(function () use ($owner, $fields): int {
            User::lockForUpdate()->findOrFail($owner);
            $owned = DB::table('workspaces')->where('owner_id', $owner);
            if ($owned->count() >= Agency::portfolio($owner)['limit']) {
                throw ValidationException::withMessages(['plan' => 'Workspace limit reached. Review billing in the primary business.']);
            }
            if ($owned->where('name', $fields['name'])->exists()) {
                throw ValidationException::withMessages(['name' => 'Choose a distinct business name.']);
            }

            return DB::table('workspaces')->insertGetId($fields + ['owner_id' => $owner, 'private_ai' => true, 'strict_email' => true, 'created_at' => now(), 'updated_at' => now()]);
        });

        return $this->activate($request, $id);
    }

    public function activate(Request $request, int $workspace): RedirectResponse
    {
        abort_unless(DB::table('workspaces')->where('owner_id', $request->user()->id)->where('id', $workspace)->exists(), 404);
        $request->session()->put('active_workspace', $workspace);
        $request->session()->regenerateToken();
        $request->session()->forget(['_old_input', 'errors', 'url.intended']);

        return to_route('dashboard')->with('status', 'Workspace selected. Refresh other open tabs before editing.');
    }

    public function settings(Request $request, Ledger $ledger): RedirectResponse
    {
        $workspace = $ledger->workspace;
        $data = $request->validate(['brand_name' => 'required|string|max:80', 'brand_color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'], 'brand_email' => 'nullable|email|max:255', 'portal_domain' => 'nullable|string|max:253', 'agency_reference' => 'nullable|string|max:80', 'agency_fee' => 'nullable|string|max:16']);
        $brand = $request->validate(['tagline' => 'nullable|string|max:100', 'footer' => 'nullable|string|max:240', 'logo' => 'nullable|file|image|mimes:png,jpg,jpeg|max:256|dimensions:max_width=1200,max_height=600', 'remove_logo' => 'sometimes|boolean']);
        unset($brand['remove_logo'],$brand['logo']);
        if ($request->hasFile('logo')) {
            $image = $request->file('logo');
            $brand['logo'] = 'data:'.$image->getMimeType().';base64,'.base64_encode($image->get());
        } elseif ($request->boolean('remove_logo')) {
            $brand['logo'] = null;
        }
        $domain = isset($data['portal_domain']) ? strtolower($data['portal_domain']) : null;
        if ($domain && ! Agency::validHost($domain)) {
            throw ValidationException::withMessages(['portal_domain' => 'Enter a dedicated hostname without a URL scheme, port or path.']);
        }
        $data['portal_domain'] = $domain;
        $data['agency_fee'] = isset($data['agency_fee']) && ! in_array($data['agency_fee'], ['0', '0.00'], true) ? Ledger::minor($data['agency_fee'], $workspace->currency) : null;
        $data['fee_currency'] = $data['agency_fee'] ? $workspace->currency : null;
        DB::transaction(function () use ($workspace, $data, $domain, $brand): void {
            $query = DB::table('workspaces')->where('id', $workspace->id)->where('owner_id', $workspace->owner_id);
            $previous = (clone $query)->lockForUpdate()->first();
            if ($previous->portal_domain !== $domain) {
                DB::table('client_portals')->where('workspace_id', $workspace->id)->delete();
            }
            if ($previous->agency_fee != $data['agency_fee'] || $previous->fee_currency !== $data['fee_currency']) {
                $agreements = DB::table('agency_contracts')->where('business_id', $workspace->id)->where('enabled', true);
                foreach ((clone $agreements)->lockForUpdate()->pluck('id') as $contractId) {
                    RecurringPayments::stop($contractId, 'Billing terms changed');
                }
                $agreements->update(['enabled' => false, 'issue' => 'Fee changed. Confirm the customer and terms again.', 'updated_at' => now()]);
            }
            if ($brand) {
                DB::table('agency_brands')->updateOrInsert(['workspace_id' => $workspace->id], $brand + ['updated_at' => now()]);
            }
            $query->update($data + ['updated_at' => now()]);
        });

        return to_route('agency')->with('status', 'Brand and agency settings saved.');
    }

    public function issue(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['scope' => 'required|in:business,customer', 'customer' => 'required_if:scope,customer|prohibited_if:scope,business|integer', 'days' => 'required|integer|between:1,30']);
        $token = bin2hex(random_bytes(32));
        $url = DB::transaction(function () use ($data, $ledger, $token): string {
            $workspace = DB::table('workspaces')->lockForUpdate()->find($ledger->workspace->id);
            $customer = $data['customer'] ?? null;
            if ($customer !== null) {
                abort_unless($ledger->customers()->lockForUpdate()->find($customer), 404);
            }
            $domain = Agency::host($workspace);
            if ($workspace->portal_domain && ! $domain) {
                throw ValidationException::withMessages(['portal_domain' => 'The requested domain is inactive. Verify the mapping and plan or clear the domain first.']);
            }
            $scope = ['workspace_id' => $workspace->id, 'customer_id' => $customer];
            DB::table('client_portals')->where($scope)->delete();
            DB::table('client_portals')->insert($scope + ['token_hash' => hash('sha256', $token), 'host' => $domain ?? Agency::mainHost(), 'expires_at' => now()->addDays((int) $data['days']), 'created_at' => now(), 'updated_at' => now()]);

            return ($domain ? 'https://'.$domain : rtrim(config('app.url'), '/')).route('client.show', $token, false);
        });

        return to_route('agency', array_intersect_key($data, ['customer' => true]))->with('client_url_'.$ledger->workspace->id, $url);
    }

    public function revoke(Ledger $ledger, int $link): RedirectResponse
    {
        abort_unless(DB::table('client_portals')->where('workspace_id', $ledger->workspace->id)->where('id', $link)->delete(), 404);

        return to_route('agency')->with('status', 'Client link revoked.');
    }

    public function client(Request $request, string $token): View
    {
        $link = DB::table('client_portals')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->where('host', $request->getHost())->first();
        abort_unless($link, 404);
        $workspace = DB::table('workspaces')->find($link->workspace_id);
        abort_unless($workspace && $link->host === ($workspace->portal_domain ? Agency::host($workspace) : Agency::mainHost()), 404);
        $workspace->brand = DB::table('agency_brands')->where('workspace_id', $workspace->id)->first();
        app()->setLocale($workspace->locale);
        $today = now($workspace->timezone)->toDateString();
        $source = Ledger::workspaceBalances($workspace->id);
        $customer = null;
        $invoices = null;
        if ($link->customer_id !== null) {
            $customer = DB::table('workspace_customers')->where('workspace_id', $workspace->id)->find($link->customer_id);
            abort_unless($customer, 404);
            $source->where('i.customer_id', $customer->id);
            $invoices = (clone $source)->orderByDesc('i.issued_on')->orderByDesc('i.id')->simplePaginate(15);
        }
        $totals = DB::query()->fromSub($source, 'b')->selectRaw('currency,sum(balance) as outstanding,sum(paid) as received,sum(case when due_on < ? then balance else 0 end) as overdue', [$today])->groupBy('currency')->orderBy('currency')->get();

        return view('client', compact('workspace', 'customer', 'invoices', 'totals', 'today'));
    }
}
