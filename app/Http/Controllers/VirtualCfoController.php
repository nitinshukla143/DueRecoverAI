<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Regional;
use App\Services\Subscriptions;
use App\Services\VirtualCfo;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VirtualCfoController extends Controller
{
    public function __construct(private VirtualCfo $cfo) {}

    public function index(Request $request, Ledger $ledger, RecoveryAssistant $assistant): View|RedirectResponse
    {
        $workspace = $ledger->workspace;
        $input = $request->validate(['currency' => [$request->isMethod('post') ? 'required' : 'sometimes', 'string', Rule::in(Regional::CURRENCIES)], 'action' => $request->isMethod('post') ? 'required|in:goal,archive,schedule,generate,brief' : 'prohibited']);
        $currency = $input['currency'] ?? $workspace->currency;
        $today = $ledger->today;
        $scope = ['workspace_id' => $workspace->id, 'currency' => $currency];
        $action = $input['action'] ?? 'view';
        $online = ! $workspace->private_ai && filled(config('services.openai.key')) && ! app()->environment('demo');
        if ($action === 'goal') {
            $goal = $request->validate(['label' => 'required|string|max:100', 'metric' => ['required', 'string', Rule::in(array_keys(VirtualCfo::METRICS))], 'target' => 'required|string', 'starts_on' => 'required|date_format:Y-m-d', 'deadline' => 'required|date_format:Y-m-d|after_or_equal:starts_on']);
            $goal['target'] = Ledger::minor($goal['target'], $currency);
            DB::table('financial_goals')->insert($scope + $goal + ['created_at' => now(), 'updated_at' => now()]);
            $status = 'Goal added.';
        } elseif ($action === 'archive') {
            $fields = $request->validate(['goal' => 'required|integer', 'confirm' => 'accepted']);
            abort_unless(DB::table('financial_goals')->where($scope)->whereNull('archived_at')->where('id', $fields['goal'])->update(['archived_at' => now(), 'updated_at' => now()]), 404);
            $status = 'Goal archived. Existing executive reports are unchanged.';
        } elseif ($action === 'schedule') {
            $options = $request->validate(['frequency' => 'required|in:off,weekly,monthly', 'hour' => 'required|integer|between:0,23']);
            DB::table('cfo_schedules')->upsert([$scope + $options + ['owner_id' => $workspace->owner_id, 'created_at' => now(), 'updated_at' => now()]], array_keys($scope), ['owner_id', 'frequency', 'hour', 'updated_at']);
            $status = 'Report schedule updated.';
        } elseif ($action === 'generate') {
            $this->cfo->generate($workspace, $currency, $today, 'manual');
            $status = 'Today’s manual snapshot is available in the archive.';
        }
        if (isset($status)) {
            return to_route('cfo', ['currency' => $currency])->with('status', $status);
        }
        $brief = null;
        $data = $this->cfo->snapshot($workspace, $currency, $today);
        if ($action === 'brief') {
            abort_unless($online, 403);
            $request->validate(['consent' => 'accepted']);
            Subscriptions::reserveAI($workspace);
            $brief = $assistant->executiveBrief(['currency' => $currency, 'units' => 'minor currency units', 'period_days' => 30,
                'cash_sales' => $data['current']['sales'], 'cash_expenses' => $data['current']['cost'], 'cash_profit' => $data['current']['profit'], 'previous_cash_profit' => $data['previous']['profit'],
                'weekly_net_burn' => $data['burn'], 'runway' => $data['runway'], 'goals_at_risk' => $data['atRisk']], true);
        }
        $schedule = DB::table('cfo_schedules')->where($scope)->where('owner_id', $workspace->owner_id)->first();
        $reports = DB::table('cfo_reports')->where($scope)->orderByDesc('id')->simplePaginate(8, ['id', 'frequency', 'local_day'])->withQueryString();

        return view('cfo', compact('workspace', 'currency', 'data', 'today', 'schedule', 'reports', 'brief', 'online'));
    }

    public function download(Ledger $ledger, int $report): Response
    {
        $row = DB::table('cfo_reports')->where('workspace_id', $ledger->workspace->id)->find($report);
        abort_unless($row, 404);
        $data = json_decode(Crypt::decryptString($row->snapshot), true, flags: JSON_THROW_ON_ERROR);
        $pdf = new Dompdf;
        $pdf->loadHtml(view('reports.cfo', compact('data'))->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="cfo-'.$row->currency.'-'.$row->local_day.'-'.$row->frequency.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
