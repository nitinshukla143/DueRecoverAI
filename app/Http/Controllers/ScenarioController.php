<?php

namespace App\Http\Controllers;

use App\Services\CashForecast;
use App\Services\FinancialScenario;
use App\Services\Ledger;
use App\Services\PlanAlerts;
use App\Services\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ScenarioController extends Controller
{
    public function __construct(private PlanAlerts $alerts, private FinancialScenario $model, private CashForecast $forecast) {}

    public function index(Request $request, Ledger $ledger): View
    {
        $currency = $request->validate(['currency' => ['sometimes', 'string', Rule::in(Regional::CURRENCIES)]])['currency'] ?? $ledger->workspace->currency;
        $row = null;
        if ($request->filled('scenario')) {
            $row = DB::table('financial_scenarios')->where('workspace_id', $ledger->workspace->id)->where('currency', $currency)->find($request->integer('scenario'));
            abort_unless($row, 404);
        }

        return $this->page($ledger, $currency, $row);
    }

    private function page(Ledger $ledger, string $currency, ?object $scenario): View
    {
        $workspace = $ledger->workspace;
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $saved = DB::table('financial_scenarios')->where($scope)->latest('updated_at')->latest('id')->paginate(12, ['*'], 'scenario_page');
        $settings = DB::table('plan_subscriptions')->where($scope)->where('owner_id', $workspace->owner_id)->first();
        $history = $settings ? DB::table('plan_notifications')->where('subscription_id', $settings->id)->latest('id')->paginate(8, ['*'], 'notice_page') : null;
        $channels = [];
        foreach (['email', 'whatsapp'] as $channel) {
            $fingerprint = $this->alerts->fingerprint($workspace, $channel);
            $channels[$channel] = ['enabled' => $fingerprint && $fingerprint === $settings?->$channel, 'mode' => ! $fingerprint ? 'Setup required' : ($this->alerts->live($channel) ? 'Live' : 'Simulation')];
        }
        $base = $this->forecast->build($ledger, $currency);
        $scenario ??= (object) ['growth' => 0, 'delay' => 0, 'cut' => 0, 'category' => 'Software', 'week' => 1, 'adjustment' => 0, 'name' => ''];
        $result = $this->model->simulate($base, $scenario, $currency);

        return view('scenarios', compact('workspace', 'currency', 'saved', 'scenario', 'settings', 'channels', 'history', 'base', 'result'));
    }

    public function store(Request $request, Ledger $ledger): View|RedirectResponse
    {
        $input = $request->validate(['currency' => ['required', 'string', Rule::in(Regional::CURRENCIES)], 'action' => 'required|in:simulate,save,delete,alerts']);
        $currency = $input['currency'];
        $scope = ['workspace_id' => $ledger->workspace->id, 'currency' => $currency];
        $route = to_route('scenarios', ['currency' => $currency]);
        if ($input['action'] === 'alerts') {
            $data = $request->validate(['hour' => 'required|integer|between:0,23', 'email' => 'sometimes|accepted', 'whatsapp' => 'sometimes|accepted']);
            $record = $scope + ['hour' => $data['hour'], 'owner_id' => $ledger->workspace->owner_id, 'revision' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()];
            foreach (['email', 'whatsapp'] as $channel) {
                $record[$channel] = isset($data[$channel]) ? $this->alerts->fingerprint($ledger->workspace, $channel) : null;
                if (isset($data[$channel]) && ! $record[$channel]) {
                    throw ValidationException::withMessages([$channel => 'Check the owner destination before subscribing.']);
                }
            }
            DB::table('plan_subscriptions')->upsert([$record], array_keys($scope), ['owner_id', 'hour', 'email', 'whatsapp', 'revision', 'updated_at']);

            return $route->with('status', 'Daily alert preferences saved.');
        }
        if ($input['action'] === 'delete') {
            $data = $request->validate(['scenario' => 'required|integer', 'confirm' => 'accepted']);
            abort_unless(DB::table('financial_scenarios')->where($scope)->where('id', $data['scenario'])->delete(), 404);

            return $route->with('status', 'Scenario deleted.');
        }
        $values = $request->validate(['name' => 'nullable|required_if:action,save|string|max:80', 'growth' => 'required|integer|between:-100,100', 'delay' => 'required|integer|between:0,4', 'category' => ['required', 'string', Rule::in(FinancialScenario::CATEGORIES)], 'cut' => 'required|integer|between:0,100', 'week' => 'required|integer|between:1,5', 'adjustment' => ['required', 'string', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/D']]);
        foreach (['growth', 'delay', 'cut', 'week'] as $key) {
            $values[$key] = (int) $values[$key];
        }
        $adjustment = $values['adjustment'];
        $values['adjustment'] = preg_match('/[1-9]/', $adjustment) ? Ledger::minor(ltrim($adjustment, '-'), $currency) * (str_starts_with($adjustment, '-') ? -1 : 1) : 0;
        if ($input['action'] === 'simulate') {
            return $this->page($ledger, $currency, (object) $values);
        }
        DB::table('financial_scenarios')->upsert([$values + $scope + ['created_at' => now(), 'updated_at' => now()]], ['workspace_id', 'currency', 'name'], ['growth', 'delay', 'category', 'cut', 'week', 'adjustment', 'updated_at']);
        $id = DB::table('financial_scenarios')->where($scope)->where('name', $values['name'])->value('id');

        return to_route('scenarios', ['currency' => $currency, 'scenario' => $id])->with('status', 'Assumptions saved. Your cash plan is unchanged.');
    }
}
