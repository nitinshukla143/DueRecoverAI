<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\PaymentReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PaymentReviewController extends Controller
{
    public function index(Request $request, Ledger $ledger, PaymentReview $review): View
    {
        $workspace = $ledger->workspace;
        $query = $review->receipts($workspace->id);
        if ($request->boolean('open')) {
            $query->whereIn('p.id', DB::table('payment_cases')->where('open', true)->select('payment_id'));
        }
        $receipts = $query->orderByDesc('p.id')->simplePaginate(15)->withQueryString();
        $cases = DB::table('payment_cases')->whereIn('payment_id', $receipts->pluck('id'))->orderByDesc('open')->orderBy('deadline')->get()->groupBy('payment_id');

        return view('payment-review', compact('workspace', 'receipts', 'cases'));
    }

    public function act(Request $request, Ledger $ledger, PaymentReview $review, int $payment): RedirectResponse
    {
        $receipt = $review->receipts($ledger->workspace->id)->where('p.id', $payment)->first();
        abort_unless($receipt, 404);
        $input = $request->validate(['action' => 'required|in:refund,check,note', 'amount' => 'required_if:action,refund|string', 'reference' => 'required_if:action,refund|uuid', 'confirm' => 'accepted_if:action,refund', 'case' => 'required_if:action,note|integer', 'note' => 'required_if:action,note|string|max:1000']);
        if ($input['action'] === 'note') {
            $case = DB::table('payment_cases')->where('payment_id', $payment)->find($input['case']);
            abort_unless($case, 404);
            $values = ['note' => $input['note'], 'owner_id' => $request->user()->id, 'updated_at' => now()];
            if ($case->kind === 'risk' && $request->boolean('clear')) {
                $values += ['open' => false, 'state' => 'reviewed'];
            }
            DB::table('payment_cases')->where('id', $case->id)->update($values);
        } else {
            $amount = $input['action'] === 'refund' ? Ledger::minor($input['amount'], $receipt->currency) : null;
            $review->sync($receipt, $amount, $request->user()->id, $input['reference'] ?? null);
        }

        return back()->with('status', 'Review updated. Check the recorded status before taking further action.');
    }
}
