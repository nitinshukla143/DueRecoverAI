<?php

namespace App\Http\Controllers;

use App\Jobs\SyncBankFeed;
use App\Services\GlobalBank;
use App\Services\Ledger;
use App\Services\TrueLayer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class BankFeedController extends Controller
{
    public function index(Ledger $ledger, TrueLayer $provider, GlobalBank $global): View
    {
        $mode = $provider->mode();
        $workspace = $ledger->workspace;
        $feeds = DB::table('bank_feeds')->where('workspace_id', $workspace->id)->orderByDesc('id')->paginate(12, ['id', 'account', 'state', 'currency', 'mode', 'starts_on', 'synced_at', 'opening', 'expected', 'current']);
        $today = min($ledger->today, now('UTC')->toDateString());

        $sources = DB::table('bank_sources')->where('workspace_id', $workspace->id)->get()->keyBy('provider');

        return view('bank-feeds', compact('workspace', 'feeds', 'mode', 'today', 'global', 'sources'));
    }

    public function connect(Request $request, Ledger $ledger, TrueLayer $provider): RedirectResponse
    {
        $mode = $provider->mode();
        abort_unless($mode, 403);
        $input = $request->validate(['consent' => 'accepted', 'currency' => 'required|in:GBP,EUR,USD,AUD', 'opening' => ['required', 'string', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/D'], 'starts_on' => 'required|date_format:Y-m-d|before_or_equal:'.min($ledger->today, now('UTC')->toDateString())]);
        $input['opening'] = TrueLayer::minor($input['opening'], $input['currency']);
        if ($mode === 'simulation') {
            return $this->finish($ledger, $provider, $input, '');
        }
        $state = Str::random(64);
        $request->session()->put('bank_consent', ['workspace' => $ledger->workspace->id, 'owner' => $request->user()->id, 'state' => $state, 'mode' => $mode, 'expires' => now()->addMinutes(10)->timestamp, 'input' => $input]);

        return redirect()->away($provider->authorize($state));
    }

    public function callback(Request $request, Ledger $ledger, TrueLayer $provider): RedirectResponse
    {
        $pending = $request->session()->pull('bank_consent');
        abort_unless($pending && $pending['workspace'] === $ledger->workspace->id && $pending['owner'] === $request->user()->id && $pending['mode'] === $provider->mode() && $pending['expires'] > now()->timestamp && is_string($request->query('state')) && hash_equals($pending['state'], $request->query('state')), 403);
        $code = $request->query('code');
        if (! is_string($code) || blank($code) || $request->has('error')) {
            return to_route('feeds')->withErrors(['bank' => 'Bank consent was not completed.']);
        }

        return $this->finish($ledger, $provider, $pending['input'], $code);
    }

    private function finish(Ledger $ledger, TrueLayer $provider, array $input, string $code): RedirectResponse
    {
        try {
            $id = $provider->connect($ledger->workspace, $input, $code);
        } catch (Throwable) {
            return to_route('feeds')->withErrors(['bank' => 'Could not link the account. Share one account, check currency and use the original opening details when reconnecting.']);
        }
        $provider->sync($id);

        return to_route('feeds')->with('status', 'Connection saved. Check the balance and sync status below.');
    }

    public function manage(Request $request, Ledger $ledger, int $feed, TrueLayer $provider): RedirectResponse
    {
        $query = DB::table('bank_feeds')->where('workspace_id', $ledger->workspace->id)->where('id', $feed)->whereNotNull('credentials');
        $row = (clone $query)->first();
        abort_unless($row, 404);
        $input = $request->validate(['action' => 'required|in:sync,disconnect', 'confirm' => 'accepted_if:action,disconnect']);
        if ($input['action'] === 'disconnect') {
            $query->update(['credentials' => null, 'task' => null, 'state' => 'disconnected', 'updated_at' => now()]);

            return to_route('feeds')->with('status', 'Local access removed. Revoke consent at your bank as well.');
        }
        abort_unless($row->mode === $provider->mode(), 409);
        $provider->sync($feed, false, $row->task);

        return to_route('feeds')->with('status', 'Refresh requested. Check the last sync time below.');
    }

    public function webhook(Request $request): Response
    {
        $task = $request->input('task_id');
        abort_unless(is_string($task) && Str::isUuid($task), 400);
        $id = DB::table('bank_feeds')->where('state', 'fetching')->where('task', $task)->value('id');
        if ($id) {
            SyncBankFeed::dispatch($id, $task);
        }

        return response()->noContent();
    }
}
