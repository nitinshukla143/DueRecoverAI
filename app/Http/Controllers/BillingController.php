<?php

namespace App\Http\Controllers;

use App\Services\Agency;
use App\Services\BillingGateway;
use App\Services\Ledger;
use App\Services\Retention;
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
            ->where('s.workspace_id', $workspace->id)->select('e.*', 's.plan', 's.cycle')->orderByDesc('e.occurred_at')->paginate(15);
        $renewal = Subscriptions::renewal($workspace->id);

        $primary = Agency::primary($workspace->owner_id);
        $plan = Agency::effectivePlan($workspace);

        $first = $workspace->id === $primary && ! DB::table('workspace_subscriptions')->where('workspace_id', $workspace->id)->whereNotNull('paid_until')->exists();
        $trial = $first && auth()->user()->trial_ends_at?->isFuture();
        $eligible = $first && ! $pending && ! $renewal && ! auth()->user()->trial_ends_at;

        $failure = Retention::failure($renewal);

        $suggested = $pending || $failure || $renewal?->cancel_requested || $renewal?->next_price || (! $current && ! $trial && $plan !== 'free') ? null : Retention::fit($plan, $usage, $trial);

        return view('billing', compact('first', 'suggested', 'failure', 'trial', 'eligible', 'primary', 'plan', 'workspace', 'current', 'pending', 'usage', 'history', 'renewal'));
    }

    public function checkout(Request $request, Ledger $ledger, BillingGateway $gateway): RedirectResponse
    {
        $data = $request->validate(['coupon' => 'nullable|string|max:40', 'cycle' => 'sometimes|in:annual,monthly', 'plan' => 'required|in:starter,professional,business,reseller,enterprise', 'provider' => 'required|in:stripe,razorpay']);
        $cycle = $data['cycle'] ?? 'monthly';
        $provider = $data['provider'];
        $plan = $data['plan'];
        if (Agency::primary($ledger->workspace->owner_id) !== $ledger->workspace->id && (isset(config('billing.plans')[$plan]['workspaces']) || Agency::effectivePlan($ledger->workspace) !== 'free')) {
            throw ValidationException::withMessages(['billing' => 'Manage agency subscriptions in the primary workspace.']);
        }
        if (! BillingGateway::configured($provider, $plan, $cycle)) {
            throw ValidationException::withMessages(['billing' => 'This payment option is not configured.']);
        }
        $order = DB::transaction(function () use ($ledger, $provider, $plan, $cycle, $data) {
            $id = $ledger->workspace->id;
            Subscriptions::lock($id);
            if (Subscriptions::renewal($id) || Subscriptions::pending($id)) {
                throw ValidationException::withMessages(['billing' => 'An existing subscription or checkout needs attention first.']);
            }
            $bonus = Retention::bonus($id, $data['coupon'] ?? null);
            $pk = DB::table('workspace_subscriptions')->insertGetId($bonus + [
                'workspace_id' => $id, 'provider' => $provider, 'plan' => $plan, 'reference' => (string) Str::uuid(),
                'cycle' => $cycle, 'price_id' => BillingGateway::price($provider, $plan, $cycle), 'expires_at' => now()->addHour(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('workspace_subscriptions')->find($pk);
        });
        $result = $gateway->checkout($order);
        DB::table('workspace_subscriptions')->where('id', $order->id)->where('status', 'pending')->update($result + ['updated_at' => now()]);

        return redirect()->away($result['checkout_url']);
    }

    public function change(Request $request, Ledger $ledger, BillingGateway $gateway): RedirectResponse
    {
        $data = $request->validate(['reference' => 'required|uuid', 'confirm' => 'accepted', 'plan' => 'required|in:starter,professional,business,reseller,enterprise']);
        $order = Subscriptions::current($ledger->workspace->id);
        abort_unless($order && $order->reference === $data['reference'], 404);
        $target = $data['plan'];
        if ($order->status !== 'active' || $order->next_price || $order->cancel_requested || $target === $order->plan || ! preg_match('/^sub_[a-zA-Z0-9]+$/D', (string) $order->provider_id) ||
            (isset(config('billing.plans')[$target]['workspaces']) && Agency::primary($ledger->workspace->owner_id) !== $ledger->workspace->id) ||
            ! BillingGateway::configured($order->provider, $target, $order->cycle)) {
            throw ValidationException::withMessages(['billing' => 'This plan change is unavailable. Check the current renewal and provider settings.']);
        }
        $gateway->change($order, $target, BillingGateway::price($order->provider, $target, $order->cycle));

        return to_route('billing')->with('status', 'Plan change scheduled. Limits change after verified renewal payment.');
    }

    public function cancel(Request $request, Ledger $ledger, BillingGateway $gateway): RedirectResponse
    {
        $request->validate(['reason' => 'nullable|in:price,features,usage,support,other', 'confirm' => 'accepted', 'reference' => 'required|uuid']);
        $order = Subscriptions::renewal($ledger->workspace->id);
        abort_unless($order && $order->reference === $request->input('reference'), 404);
        if (! $order->cancel_requested) {
            $gateway->cancel($order);
            DB::table('workspace_subscriptions')->where('id', $order->id)->update(['cancel_requested' => true, 'cancel_reason' => $request->input('reason'), 'updated_at' => now()]);
        }

        return to_route('billing')->with('status', 'Cancellation requested for the end of the billing period.');
    }
}
