<?php

namespace App\Http\Controllers;

use App\Services\CommandCenter;
use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Regional;
use App\Services\Subscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommandCenterController extends Controller
{
    public function __invoke(Request $request, Ledger $ledger, CommandCenter $center, RecoveryAssistant $assistant): Response|RedirectResponse
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $post = $request->isMethod('post');
        $input = $request->validate([
            'currency' => [$post ? 'required' : 'sometimes', 'string', Rule::in(Regional::CURRENCIES)],
            'action' => $post ? 'required|string|in:add,complete,reopen,ask,interpret,clear' : 'prohibited',
        ]);
        $currency = $input['currency'] ?? $workspace->currency;
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $actions = DB::table('executive_actions')->where($scope);
        $online = ! $workspace->private_ai && filled(config('services.openai.key')) && ! app()->environment('demo');
        $key = "command.{$workspace->owner_id}.{$workspace->id}.{$currency}";
        $history = $request->session()->get($key, []);
        if ($post) {
            $action = $input['action'];
            $back = to_route('command', compact('currency'));
            if ($action === 'add') {
                $task = $request->validate(['title' => 'required|string|max:255', 'due_on' => 'required|date_format:Y-m-d|after_or_equal:'.$today]);
                DB::table('executive_actions')->insert($scope + $task + ['created_at' => now(), 'updated_at' => now()]);

                return $back->with('status', 'Action added.');
            }
            if (in_array($action, ['complete', 'reopen'], true)) {
                $id = $request->validate(['task' => 'required|integer'])['task'];
                $complete = $action === 'complete';
                abort_unless($actions->where('id', $id)->whereNull('completed_at', 'and', ! $complete)->update(['completed_at' => $complete ? now() : null, 'updated_at' => now()]), 404);

                return $back->with('status', $complete ? 'Action completed.' : 'Action reopened.');
            }
            if ($action === 'clear') {
                $request->session()->forget($key);

                return $back;
            }
            $question = $request->validate(['question' => 'required|string|max:300'])['question'];
            if ($action === 'interpret') {
                abort_unless($online, 403);
                $request->validate(['consent' => 'accepted']);
                Subscriptions::reserveAI($workspace);
                $intent = $assistant->financialIntent($question, CommandCenter::QUESTIONS);
            } else {
                $intent = $center->localIntent($question);
            }
            $answer = $center->answer($intent, $center->overview($ledger, $currency));
            array_unshift($history, compact('question', 'answer', 'today'));
            $request->session()->put($key, array_slice($history, 0, 5));

            return $back;
        }
        $tasks = $actions->orderByRaw('case when completed_at is null then 0 else 1 end')->orderBy('due_on')->orderBy('id')->simplePaginate(10)->withQueryString();

        return response()->view('command-center', $center->overview($ledger, $currency) + compact('workspace', 'today', 'currency', 'online', 'history', 'tasks'))->header('Cache-Control','private, no-store');
    }
}
