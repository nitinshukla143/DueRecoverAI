<?php

namespace App\Http\Controllers;

use App\Services\FinancialCopilot;
use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Subscriptions;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CopilotController extends Controller
{
    public function __invoke(Request $request, Ledger $ledger, FinancialCopilot $copilot, RecoveryAssistant $assistant): Response
    {
        $workspace = $ledger->workspace;
        $currencies = $ledger->invoices()->distinct()->orderBy('currency')->pluck('currency')->all() ?: [$workspace->currency];
        $input = $request->validate([
            'currency' => ['sometimes', 'string', Rule::in($currencies)],
            'action' => $request->isMethod('post') ? 'required|in:ask,interpret,report,brief' : 'prohibited',
            'question' => 'required_if:action,ask,interpret|nullable|string|max:300',
            'consent' => 'accepted_if:action,interpret,brief',
        ]);
        $currency = $input['currency'] ?? (in_array($workspace->currency, $currencies, true) ? $workspace->currency : $currencies[0]);
        $online = ! $workspace->private_ai && filled(config('services.openai.key'));
        $action = $input['action'] ?? 'overview';
        $question = $input['question'] ?? '';
        $external = in_array($action, ['interpret', 'brief'], true);
        abort_if($external && ! $online, 403);
        $data = $copilot->snapshot($ledger, $currency);
        $localAnswer = in_array($action, ['ask', 'interpret'], true) ? $copilot->customerQuestion($ledger, $question, $currency) : null;
        if ($localAnswer !== null) {
            $external = false;
            $action = 'customer';
        }
        if ($external) {
            Subscriptions::reserveAI($workspace);
        }
        if (in_array($action, ['report', 'brief'], true)) {
            $brief = null;
            if ($external) {
                $brief = $assistant->executiveBrief([
                    'currency' => $currency, 'amount_unit' => 'minor', 'metrics' => $data['metrics'],
                    'alerts' => array_keys($data['risks']), 'invoice_counts' => $data['groups'],
                ]);
            }
            $pdf = new Dompdf;
            $pdf->loadHtml(view('reports.executive', $data + compact('workspace', 'brief'))->render(), 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();

            return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="executive-'.$currency.'-'.$ledger->today.'.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        $intent = match ($action) {
            'interpret' => $assistant->financialIntent($question),
            'ask' => $copilot->intent($question),
            default => null,
        };
        $answer = $localAnswer ?? ($intent ? $copilot->answer($intent, $data) : null);
        $examples = FinancialCopilot::Questions;
        $caption = $localAnswer !== null ? 'Customer lookup' : ($examples[$intent] ?? 'Unsupported question');

        return response()->view('copilot', $data + compact('caption', 'workspace', 'currencies', 'examples', 'question', 'intent', 'answer', 'online', 'external'))->header('Cache-Control', 'private, no-store');
    }
}
