<?php

namespace App\Http\Controllers;

use App\Services\CommunicationCredits;
use App\Services\Ledger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CreditController extends Controller
{
    public function index(Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $balances = DB::table('credit_wallets')->where('workspace_id', $workspace->id)->pluck('balance', 'channel');
        $orders = DB::table('credit_orders')->where('workspace_id', $workspace->id)->latest('id')->paginate(10, ['*'], 'orders');
        $usage = DB::table('credit_usage')->where('workspace_id', $workspace->id)->latest('id')->paginate(10, ['*'], 'usage');

        $bonus = DB::table('workspace_subscriptions')->where('workspace_id', $workspace->id)->whereNotNull('bonus_at')->sum('bonus_units');

        return view('credits', compact('bonus', 'workspace', 'balances', 'orders', 'usage'));
    }

    public function buy(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['channel' => 'required|in:voice,whatsapp', 'provider' => 'required|in:stripe,razorpay']);

        return redirect()->away(CommunicationCredits::checkout($ledger->workspace->id, $data['channel'], $data['provider']));
    }

    public function reconcile(Request $request, int $usage): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:used,released', 'confirm' => 'accepted']);
        $row = DB::table('credit_usage')->where('status', 'held')->where('created_at', '<', now()->subMinutes(10))->find($usage);
        abort_unless($row, 404);
        CommunicationCredits::settle($row->channel, $row->source_id, $data['decision'] === 'used', $request->user()->id);

        return back()->with('status', 'Credit review completed.');
    }
}
