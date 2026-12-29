<?php

namespace App\Http\Controllers;

use App\Services\BillingGateway;
use App\Services\Ledger;
use App\Services\Retention;
use App\Services\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RetentionController extends Controller
{
    public function recover(Ledger $ledger, BillingGateway $gateway): RedirectResponse
    {
        $order = Subscriptions::renewal($ledger->workspace->id);
        $failure = Retention::failure($order);
        abort_unless($order?->provider === 'stripe' && $failure?->failed_invoice, 404);

        return redirect()->away($gateway->recoveryUrl($order, $failure->failed_invoice));
    }

    public function preferences(Request $request, Ledger $ledger): RedirectResponse
    {
        $request->validate(['enabled' => 'required|boolean']);
        $enabled = $request->boolean('enabled');
        if ($enabled && ! $request->user()->hasVerifiedEmail()) {
            return back()->withErrors(['email' => 'Verify your email before subscribing.']);
        }
        DB::table('workspaces')->where('id', $ledger->workspace->id)->where('owner_id', $request->user()->id)->update([
            'retention_opted_at' => $enabled ? now() : null,
            'retention_recipient' => $enabled ? Retention::recipient($request->user()->id, $request->user()->email) : null,
        ]);

        return back()->with('status', $enabled ? 'Subscription emails enabled.' : 'Subscription emails disabled.');
    }

    public function open(Request $request, string $reference): View|RedirectResponse
    {
        $notice = DB::table('retention_notices as n')->join('workspaces as w', 'n.workspace_id', '=', 'w.id')->where('w.owner_id', $request->user()->id)->where('n.reference', $reference)->where('n.status', 'sent')->select('n.*', 'w.name')->first();
        abort_unless($notice, 404);
        if ($request->isMethod('get')) {
            return view('retention-review', compact('notice'));
        }
        if ($request->validate(['action' => 'required|in:review,stop'])['action'] === 'stop') {
            DB::table('workspaces')->where('id', $notice->workspace_id)->where('owner_id', $request->user()->id)->update(['retention_opted_at' => null, 'retention_recipient' => null]);

            return to_route('dashboard')->with('status', 'Subscription emails disabled for '.$notice->name.'.');
        }
        DB::table('retention_notices')->where('id', $notice->id)->whereNull('reviewed_at')->update(['reviewed_at' => now()]);
        $request->session()->put('active_workspace', $notice->workspace_id);

        return to_route('billing');
    }
}
