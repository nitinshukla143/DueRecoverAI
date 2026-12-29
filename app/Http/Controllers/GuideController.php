<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\WorkspaceGuide;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GuideController extends Controller
{
    public function index(Request $request, Ledger $ledger, WorkspaceGuide $guide): View|RedirectResponse
    {
        $data = $request->validate(['step' => 'sometimes|integer|between:1,4', 'answer' => 'sometimes|in:promise,receipt']);
        $step = (int) ($data['step'] ?? 0);
        if ($step === 4 && ($data['answer'] ?? null) !== 'promise') {
            return to_route('guide', ['step' => 3]);
        }
        $workspace = $ledger->workspace;
        $template = WorkspaceGuide::template($workspace->industry);
        $progress = $guide->progress($ledger, $ledger->summary());

        return view('guide', compact('workspace', 'template', 'progress', 'step'));
    }

    public function update(Request $request, Ledger $ledger): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:hide,show,complete', 'workspace' => 'required|integer', 'answer' => 'required_if:action,complete|in:promise']);
        abort_unless((int) $data['workspace'] === $ledger->workspace->id, 409);
        $query = DB::table('workspaces')->where('id', $ledger->workspace->id)->where('owner_id', $request->user()->id);
        if ($data['action'] === 'complete') {
            $query->whereNull('tour_completed_at')->update(['tour_completed_at' => now()]);

            return to_route('guide')->with('status', 'Practice complete. Your invoices and payments are unchanged.');
        }
        $query->update(['guide_hidden' => $data['action'] === 'hide']);

        return to_route('dashboard');
    }
}
