<?php

namespace App\Http\Controllers;

use App\Services\Agency;
use App\Services\BillingGateway;
use App\Services\Ledger;
use App\Services\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function index(Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $current = Subscriptions::current($workspace->id);
        $pending = Subscriptions::pending($workspace->id);
        $usage = [];
        foreach (['customers', 'invoices', 'ai'] as $resource) {
            $usage[$resource] = Subscriptions::usage($workspace, $resource);
        }
        $history = DB::table('workspace_billing_events as e')->join('workspace_subscriptions as s', 's.id', '=', 'e.subscription_id')
            ->where('s.workspace_id', $workspace->id)->select('e.*', 's.plan')->orderByDesc('e.occurred_at')->paginate(15);
        $renewal = Subscriptions::renewal($workspace->id);

        $primary = Agency::primary($workspace->owner_id);
        $plan = Agency::effectivePlan($workspace);

        return view('billing', compact('primary', 'plan', 'workspace', 'current', 'pending', 'usage', 'history', 'renewal'));
    }

    public function checkout(Request $request, Ledger $ledger, BillingGateway $gateway): RedirectResponse
    {
        $data = $request->validate(['plan' => 'required|in:starter,professional,business,reseller,enterprise', 'provider' => 'required|in:stripe,razorpay']);
        $provider = $data['provider'];
        $plan = $data['plan'];
        if (Agency::primary($ledger->workspace->owner_id) !== $ledger->workspace->id && (isset(config('billing.plans')[$plan]['workspaces']) || Agency::effectivePlan($ledger->workspace) !== 'free')) {
            throw ValidationException::withMessages(['billing' => 'Manage agency subscriptions in the primary workspace.']);
        }
        if (! BillingGateway::configured($provider, $plan)) {
            throw ValidationException::withMessages(['billing' => 'This payment option is not configured.']);
        }
        $order = DB::transaction(function () use ($ledger, $provider, $plan) {
            $id = $ledger->workspace->id;
            Subscriptions::lock($id);
            if (Subscriptions::renewal($id) || Subscriptions::pending($id)) {
                throw ValidationException::withMessages(['billing' => 'An existing subscription or checkout needs attention first.']);
            }
            $pk = DB::table('workspace_subscriptions')->insertGetId([
                'workspace_id' => $id, 'provider' => $provider, 'plan' => $plan, 'reference' => (string) Str::uuid(),
                'price_id' => config("billing.$provider.prices.$plan"), 'expires_at' => now()->addHour(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('workspace_subscriptions')->find($pk);
        });
        $result = $gateway->checkout($order);
        DB::table('workspace_subscriptions')->where('id', $order->id)->where('status', 'pending')->update($result + ['updated_at' => now()]);

        return redirect()->away($result['checkout_url']);
    }

    public function cancel(Request $request, Ledger $ledger, BillingGateway $gateway): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted', 'reference' => 'required|uuid']);
        $order = Subscriptions::renewal($ledger->workspace->id);
        abort_unless($order && $order->reference === $request->input('reference'), 404);
        if (! $order->cancel_requested) {
            $gateway->cancel($order);
            DB::table('workspace_subscriptions')->where('id', $order->id)->update(['cancel_requested' => true, 'updated_at' => now()]);
        }

        return to_route('billing')->with('status', 'Cancellation requested for the end of the billing period.');
    }
}
