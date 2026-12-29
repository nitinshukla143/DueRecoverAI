<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\Subscriptions;
use App\Services\WorkflowEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkflowController extends Controller
{
    private function currencies(Ledger $ledger): Collection
    {
        return $ledger->invoices()->distinct()->pluck('currency')->prepend($ledger->workspace->currency)->unique();
    }

    public function index(Request $request, Ledger $ledger, WorkflowEngine $engine): View
    {
        $input = $request->validate(['preview' => 'sometimes|integer']);
        $rule = null;
        if (isset($input['preview'])) {
            $rule = DB::table('collection_workflows')->where('workspace_id', $ledger->workspace->id)->find($input['preview']);
            abort_unless($rule, 404);
        }

        return $this->page($ledger, $engine, $rule);
    }

    private function page(Ledger $ledger, WorkflowEngine $engine, ?object $rule): View
    {
        $workspace = $ledger->workspace;
        $currencies = $this->currencies($ledger);
        $rules = DB::table('collection_workflows')->where('workspace_id', $workspace->id)->orderByDesc('id')->paginate(10);
        $rows = $rule ? $engine->preview($workspace, $rule) : collect();
        $history = DB::table('team_events as e')->join('workspace_invoices as i', 'i.id', '=', 'e.invoice_id')->where('e.workspace_id', $workspace->id)->whereNotNull('e.workflow_id')->orderByDesc('e.id')->paginate(10, ['e.action', 'i.number', 'e.created_at'], 'history_page');

        return view('workflows', compact('workspace', 'currencies', 'rules', 'rows', 'rule', 'history'));
    }

    public function store(Request $request, Ledger $ledger, WorkflowEngine $engine): View|RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:70', 'signal' => ['required', Rule::in(array_keys(WorkflowEngine::SIGNALS))], 'days' => 'required_unless:signal,dispute|integer|min:1|max:3650', 'currency' => ['required', Rule::in($this->currencies($ledger)->all())], 'minimum' => 'nullable|string|max:15', 'effect' => ['required', Rule::in(array_keys(WorkflowEngine::EFFECTS))], 'mode' => 'required|in:simulate,save']);
        $mode = $data['mode'];
        unset($data['mode']);
        $data['minimum'] = isset($data['minimum']) ? Ledger::minor($data['minimum'], $data['currency']) : 0;
        if ($data['signal'] === 'dispute') {
            $data['days'] = 0;
        }
        if ($mode === 'simulate') {
            return $this->page($ledger, $engine, (object) $data);
        }
        $id = DB::table('collection_workflows')->insertGetId($data + ['workspace_id' => $ledger->workspace->id, 'created_at' => now(), 'updated_at' => now()]);

        return to_route('workflows', ['preview' => $id])->with('status', 'Saved paused. Review the simulation before activating.');
    }

    public function change(Request $request, Ledger $ledger, WorkflowEngine $engine, int $workflow): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:activate,pause,run'])['action'];
        $workspace = $ledger->workspace->id;
        $query = DB::table('collection_workflows')->where('workspace_id', $workspace)->where('id', $workflow);
        abort_unless($query->exists(), 404);
        if ($action === 'run') {
            $count = $engine->run($workspace, $workflow, true);

            return to_route('workflows')->with('status', $count.' '.str('case')->plural($count).' updated.');
        }
        DB::transaction(function () use ($workspace, $workflow, $query, $action): void {
            Subscriptions::lock($workspace);
            $query->update(['active' => $action === 'activate', 'updated_at' => now()]);
            DB::table('team_events')->insert(['workspace_id' => $workspace, 'actor_id' => auth()->id(), 'action' => "Workflow #$workflow ".($action === 'activate' ? 'activated' : 'paused'), 'created_at' => now()]);
        });

        return to_route('workflows')->with('status', $action === 'activate' ? 'Workflow active. Run now or wait for the scheduler.' : 'Workflow paused.');
    }
}
