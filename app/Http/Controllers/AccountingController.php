<?php

namespace App\Http\Controllers;

use App\Services\AccountingClient;
use App\Services\AccountingSync;
use App\Services\Ledger;
use App\Services\TallyImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AccountingController extends Controller
{
    public function index(Ledger $ledger): View
    {
        $workspace = $ledger->workspace;
        $providers = AccountingClient::PROVIDERS;
        $history = DB::table('accounting_runs as r')->join('accounting_sources as s', 's.id', '=', 'r.source_id')->where('s.workspace_id', $workspace->id)->orderByDesc('r.id')->select('r.*', 's.provider')->paginate(10);

        return view('accounting', compact('workspace', 'providers', 'history'));
    }

    public function sync(Request $request, Ledger $ledger, AccountingSync $sync, TallyImport $import, string $provider): RedirectResponse
    {
        $rows = null;
        if ($provider === 'tally') {
            $input = $request->validate(['file' => 'required|file|max:2048|extensions:xml', 'terms' => 'required|integer|min:0|max:365', 'confirm' => 'accepted']);
            $rows = $import->read($input['file'], $ledger->workspace->currency, $input['terms']);
        }
        $finished = $sync->sync($ledger->workspace, $provider, $rows);

        return to_route('accounting')->with('status', $finished ? 'Batch processed. Check the run history for exceptions.' : 'Sync busy or interrupted. Check history before retrying.');
    }
}
