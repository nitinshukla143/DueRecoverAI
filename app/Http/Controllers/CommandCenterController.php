<?php

namespace App\Http\Controllers;

use App\Services\CommandCenter;
use App\Services\FinanceMonitor;
use App\Services\Ledger;
use App\Services\PlanAlerts;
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
    public function __invoke(Request $request, Ledger $ledger, CommandCenter $center, RecoveryAssistant $assistant, FinanceMonitor $finance, PlanAlerts $alerts): Response|RedirectResponse
    {
        $workspace = $ledger->workspace;
        $today = $ledger->today;
        $post = $request->isMethod('post');
        $input = $request->validate([
            'currency' => [$post ? 'required' : 'sometimes', 'string', Rule::in(Regional::CURRENCIES)],
            'action' => $post ? 'required|string|in:add,complete,reopen,ask,interpret,clear,monitor,approve,dismiss' : 'prohibited',
        ]);
        $currency = $input['currency'] ?? $workspace->currency;
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $actions = DB::table('executive_actions')->where($scope);
        $online = ! $workspace->private_ai && filled(config('services.openai.key')) && ! app()->environment('demo');
        $key = "command.{$workspace->owner_id}.{$workspace->id}.{$currency}";
        $history = $request->session()->get($key, []);
        $monitor = DB::table('finance_monitors')->where($scope + ['owner_id' => $workspace->owner_id])->first();
        if ($post) {
            $action = $input['action'];
            $back = to_route('command', compact('currency'));
            if ($action === 'monitor') {
                $finance->configure($workspace, $currency, $request->validate(['enabled' => 'sometimes|accepted', 'hour' => 'required|integer|between:0,23', 'email' => 'sometimes|accepted', 'whatsapp' => 'sometimes|accepted']));

                return $back->with('status', 'Daily review preferences saved.');
            }
            if (in_array($action, ['approve', 'dismiss'], true)) {
                abort_unless($monitor, 404);
                $review = $request->validate(['review' => 'required|integer'])['review'];
                $finance->decide($monitor->id, $review, $today, $action === 'approve');

                return $back->with('status', $action === 'approve' ? 'Proposal added to executive actions.' : 'Proposal dismissed.');
            }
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
            $previous = $history[0]['intent'] ?? null;
            $follow = $center->followUp($question, $previous);
            if ($follow !== null) {
                $intent = $previous;
            } elseif ($action === 'interpret') {
                abort_unless($online, 403);
                $request->validate(['consent' => 'accepted']);
                Subscriptions::reserveAI($workspace);
                $options = CommandCenter::QUESTIONS;
                if (isset($options[$previous])) {
                    $options += ['explain' => 'Explain the previous topic: '.$options[$previous], 'next' => 'Suggest a next step for the previous topic: '.$options[$previous]];
                }
                $intent = $assistant->financialIntent($question, $options);
                if (in_array($intent, ['explain', 'next'], true)) {
                    $follow = $intent;
                    $intent = $previous;
                }
            } else {
                $intent = $center->localIntent($question);
            }
            $data = $center->overview($ledger, $currency);
            $answer = $follow === null ? $center->answer($intent, $data) : $center->explain($intent, $follow, $data);
            array_unshift($history, compact('question', 'answer', 'today', 'intent'));
            $request->session()->put($key, array_slice($history, 0, 5));

            return $back;
        }
        $reviews = $monitor ? DB::table('finance_reviews')->where('monitor_id', $monitor->id)->orderByDesc('local_day')->latest('id')->paginate(7, ['*'], 'review_page') : null;
        foreach ($reviews ?? [] as $review) {
            $review->data = $finance->read($review);
        }
        $channels = [];
        foreach (FinanceMonitor::CHANNELS as $channel) {
            $channels[$channel] = ['live' => $alerts->live($channel), 'active' => $monitor?->$channel && $alerts->fingerprint($workspace, $channel) === $monitor->$channel];
        }
        $tasks = $actions->orderByRaw('case when completed_at is null then 0 else 1 end')->orderBy('due_on')->orderBy('id')->simplePaginate(10)->withQueryString();

        return response()->view('command-center', $center->overview($ledger, $currency) + compact('workspace', 'today', 'currency', 'online', 'history', 'tasks', 'reviews', 'monitor', 'channels'))->header('Cache-Control', 'private, no-store');
    }
}
