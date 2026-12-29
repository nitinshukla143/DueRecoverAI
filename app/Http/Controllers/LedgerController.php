<?php

namespace App\Http\Controllers;

use App\Services\Agency;
use App\Services\CashForecast;
use App\Services\DocumentVault;
use App\Services\Inbox;
use App\Services\Inventory;
use App\Services\InvoiceImport;
use App\Services\Ledger;
use App\Services\PaymentPlans;
use App\Services\RecurringPayments;
use App\Services\Regional;
use App\Services\Subscriptions;
use App\Services\VoiceAgent;
use App\Services\WorkspaceGuide;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LedgerController extends Controller
{
    private function page(Ledger $ledger, string $view, array $data = []): View
    {
        return view($view, $data + ['workspace' => $ledger->workspace, 'today' => $ledger->today]);
    }

    public function activity(Request $request, Ledger $ledger): JsonResponse
    {
        abort_unless($request->integer('workspace') === $ledger->workspace->id, 409);
        $counts = DB::query()->fromSub($ledger->balances(), 'b')->selectRaw(
            'sum(case when balance > 0 then 1 else 0 end) as unpaid,
            sum(case when balance > 0 and due_on < ? then 1 else 0 end) as late,
            sum(receipts) as receipts', [$ledger->today])->first();

        return response()->json(['open' => (int) $counts->unpaid, 'late' => (int) $counts->late, 'receipts' => (int) $counts->receipts]);
    }

    public function dashboard(Ledger $ledger, CashForecast $forecast, WorkspaceGuide $guide): View
    {
        $alerts = DB::table('team_cases')->whereIn('invoice_id', $ledger->invoices()->select('id'))->where('stage', 'escalated')->selectRaw('count(*) as waiting, sum(case when review_by < ? then 1 else 0 end) as late', [now()])->first();

        $latePlans = PaymentPlans::missed($ledger)->count();
        $requests = DB::table('payment_plans')->whereIn('invoice_id', $ledger->invoices()->select('id'))->where('state', 'requested')->count();

        $voiceReviews = DB::table('voice_calls')->where('workspace_id', $ledger->workspace->id)->where('live', true)->whereIn('state', ['review', 'escalated'])->count();
        $rates = Regional::rates($ledger);

        $cashAlerts = request()->boolean('sample') ? [] : $forecast->build($ledger, $ledger->workspace->currency)['alerts'];

        $summary = $ledger->summary();
        $progress = request()->boolean('sample') || $ledger->workspace->guide_hidden ? null : $guide->progress($ledger, $summary);

        $lowStock = request()->boolean('sample') ? 0 : (new Inventory($ledger))->low()->count();
        $renewals = request()->boolean('sample') ? 0 : DocumentVault::reminders($ledger)->count();

        return $this->page($ledger, 'dashboard', $summary + compact('lowStock', 'renewals', 'progress', 'cashAlerts', 'voiceReviews', 'alerts', 'latePlans', 'requests', 'rates'));
    }

    public function customers(Ledger $ledger, ?int $customer = null): View
    {
        $editing = $customer === null ? null : $ledger->customers()->find($customer);
        abort_if($customer !== null && ! $editing, 404);
        $term = request()->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $customers = $ledger->customers()->when($term !== '', fn ($query) => $query->where(fn ($match) => $match->where('name', 'like', "%$term%")->orWhere('email', 'like', "%$term%")))->orderBy('name')->orderBy('id')->paginate(15);

        return $this->page($ledger, 'customers', compact('editing', 'customers', 'term'));
    }

    public function saveCustomer(Request $request, Ledger $ledger, ?int $customer = null): RedirectResponse
    {
        $scope = $ledger->workspace->id;
        abort_if($customer !== null && ! $ledger->customers()->find($customer), 404);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('workspace_customers')->where('workspace_id', $scope)->ignore($customer)],
            'phone' => ['nullable', 'string', 'max:40', 'required_if:whatsapp_opt_in,1'],
            'whatsapp_opt_in' => 'sometimes|boolean',
        ]);
        $data['whatsapp_opt_in'] = $request->boolean('whatsapp_opt_in');
        if ($data['whatsapp_opt_in']) {
            $request->validate(['phone' => ['required', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/D']]);
        }
        $data['updated_at'] = now();
        DB::transaction(function () use ($scope, $ledger, $customer, $data): void {
            Subscriptions::lock($scope);
            $old = $customer === null ? null : $ledger->customers()->lockForUpdate()->find($customer);
            abort_if($customer !== null && ! $old, 404);
            if ($data['whatsapp_opt_in'] && $old?->whatsapp_opt_in && $old->phone !== $data['phone']) {
                throw ValidationException::withMessages(['phone' => 'Clear consent before changing numbers and record fresh permission afterwards.']);
            }
            if ($data['whatsapp_opt_in'] && Inbox::blocked($scope, 'whatsapp', $data['phone'])) {
                throw ValidationException::withMessages(['phone' => 'Use consent settings to record verified permission before enabling this number.']);
            }
            if ($old?->voice_opt_in && $old->phone !== ($data['phone'] ?? null)) {
                VoiceAgent::withdraw($old, 'Phone changed', auth()->id());
            }
            if ($old && ($old->email !== $data['email'] || $old->name !== $data['name'])) {
                $agreements = DB::table('agency_contracts')->where('home_id', $scope)->where('customer_id', $customer);
                foreach ((clone $agreements)->lockForUpdate()->pluck('id') as $contractId) {
                    RecurringPayments::stop($contractId, 'Billing terms changed');
                }
                $agreements->update(['enabled' => false, 'issue' => 'Customer details changed. Confirm billing terms again.', 'updated_at' => now()]);
                DB::table('client_portals')->where('workspace_id', $scope)->where('customer_id', $customer)->delete();
            }
            if ($old && $old->email !== $data['email']) {
                $data['email_opt_in'] = false;
            }
            if ($old) {
                $ledger->customers()->where('id', $customer)->update($data);
                $id = $customer;
            } else {
                Subscriptions::check($ledger->workspace, 'customers');
                $id = DB::table('workspace_customers')->insertGetId($data + ['workspace_id' => $scope, 'created_at' => now()]);
            }
            if ($old?->whatsapp_opt_in && (! $data['whatsapp_opt_in'] || $old->phone !== ($data['phone'] ?? null))) {
                Inbox::suppress($scope, 'whatsapp', $old->phone, 'Customer settings', $id, auth()->id());
            }
            if ($data['whatsapp_opt_in'] && (! $old?->whatsapp_opt_in || $old->phone !== $data['phone'])) {
                Regional::record($scope, 'whatsapp', $data['phone'], true, 'Customer settings confirmation', $id, auth()->id());
            }
        }, 3);

        return to_route('customers')->with('status', 'Customer saved.');
    }

    public function deleteCustomer(Ledger $ledger, int $customer): RedirectResponse
    {
        abort_unless($ledger->customers()->find($customer), 404);
        if (DB::table('agency_contracts')->where('home_id', $ledger->workspace->id)->where('customer_id', $customer)->exists()) {
            return back()->withErrors(['customer' => 'Keep customers linked to agency agreements.']);
        }
        if (DocumentVault::owned($ledger)->where('customer_id', $customer)->exists()) {
            return back()->withErrors(['customer' => 'Keep customers with document history.']);
        }
        if ($ledger->invoices()->where('customer_id', $customer)->exists()) {
            return back()->withErrors(['customer' => 'Keep customers with invoice history.']);
        }
        $ledger->customers()->where('id', $customer)->delete();

        return to_route('customers')->with('status', 'Customer deleted.');
    }

    public function invoices(Ledger $ledger): View
    {
        $filter = request()->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:open,overdue,partial,paid', 'currency' => ['nullable', Rule::in(Regional::CURRENCIES)]]);
        $term = $filter['q'] ?? '';
        $status = $filter['status'] ?? '';
        $currency = $filter['currency'] ?? '';
        $query = DB::query()->fromSub($ledger->balances(), 'balances')->when($currency, fn ($q) => $q->where('currency', $currency))
            ->when($term !== '', fn ($query) => $query->where(fn ($match) => $match->where('number', 'like', "%$term%")->orWhere('customer', 'like', "%$term%")));
        if ($status !== '') {
            $query->where('balance', $status === 'paid' ? '=' : '>', 0);
            if ($status === 'overdue') {
                $query->where('due_on', '<', $ledger->today);
            }
            if ($status === 'partial') {
                $query->where('paid', '>', 0);
            }
        }
        $invoices = $query->latest('id')->paginate(15);

        return $this->page($ledger, 'invoices', compact('invoices', 'term', 'status', 'currency'));
    }

    public function form(Ledger $ledger, ?int $invoice = null): View
    {
        $record = $invoice === null ? null : $ledger->invoices()->find($invoice);
        abort_if($invoice !== null && ! $record, 404);

        $suggestion = $record ? null : WorkspaceGuide::template($ledger->workspace->industry);
        $useTemplate = $suggestion && request()->boolean('template');
        $quick = ! $record && request()->boolean('quick');
        $days = $useTemplate ? $suggestion['days'] : ($quick ? 14 : null);
        $due = $days !== null ? Carbon::parse($ledger->today, 'UTC')->addDays($days)->toDateString() : null;
        $number = $quick ? 'INV-'.str_replace('-', '', $ledger->today).'-'.strtoupper(Str::random(6)) : null;

        $selected = old('customer_id', $record?->customer_id ?? request()->integer('customer'));
        $customers = $ledger->customers()->orderBy('name')->orderBy('id')->paginate(50, ['id', 'name', 'email'], 'customers_page');
        if (is_numeric($selected) && ! $customers->contains('id', (int) $selected)) {
            $pinned = $ledger->customers()->find((int) $selected, ['id', 'name', 'email']);
            if ($pinned) {
                $customers->getCollection()->prepend($pinned);
            }
        }

        return $this->page($ledger, 'invoice-form', ['suggestion' => $suggestion, 'useTemplate' => $useTemplate, 'quickNumber' => $number, 'suggestedDue' => $due, 'invoice' => $record, 'customers' => $customers]);
    }

    public function save(Request $request, Ledger $ledger, ?int $invoice = null): RedirectResponse
    {
        return to_route('invoices.show', $ledger->saveInvoice($request->all(), $invoice))->with('status', 'Invoice saved.');
    }

    private function details(Ledger $ledger, int $invoice, bool $paged = false): array
    {
        $record = $ledger->balances()->where('i.id', $invoice)->first();
        abort_unless($record, 404);

        $record->items = Inventory::invoiceLines($invoice);

        $payments = DB::table('workspace_payments')->where('invoice_id', $invoice)->orderByDesc('paid_on')->latest('id');

        return ['invoice' => $record, 'payments' => $paged ? $payments->paginate(12, ['*'], 'receipt_page') : $payments->get()];
    }

    public function show(Ledger $ledger, int $invoice): View
    {
        return $this->page($ledger, 'invoice', $this->details($ledger, $invoice, true) + [
            'linked' => DB::table('accounting_links')->where('invoice_id', $invoice)->exists(),
            'hasRecovery' => DB::table('agency_cycles')->where('invoice_id', $invoice)->exists() || PaymentPlans::current($invoice) !== null || DB::table('workspace_recovery')->where('invoice_id', $invoice)->exists(),
            'expires' => DB::table('invoice_portals')->where('invoice_id', $invoice)->where('expires_at', '>', now())->value('expires_at'),
            'checkouts' => DB::table('invoice_checkouts')->where('invoice_id', $invoice)->latest('id')->paginate(12, ['*'], 'checkout_page'),
        ]);
    }

    public function pdf(Ledger $ledger, int $invoice): Response
    {
        $data = $this->details($ledger, $invoice);
        $pdf = new Dompdf;
        $pdf->loadHtml($this->page($ledger, 'pdf', $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="invoice-'.$data['invoice']->number.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function payment(Request $request, Ledger $ledger, int $invoice): RedirectResponse
    {
        $ledger->receive($invoice, $request->all());

        return to_route('invoices.show', $invoice)->with('status', 'Payment recorded.');
    }

    public function imports(Ledger $ledger): View
    {
        $limits = config('billing.plans.'.Agency::effectivePlan($ledger->workspace));
        $remaining = [];
        foreach (['customers', 'invoices'] as $type) {
            $remaining[$type] = max(0, $limits[$type] - Subscriptions::usage($ledger->workspace, $type));
        }

        return $this->page($ledger, 'imports', compact('remaining'));
    }

    public function template(): Response
    {
        return response(implode(',', InvoiceImport::HEADER)."\r\n", 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="invoices.csv"']);
    }

    public function upload(Request $request, Ledger $ledger, InvoiceImport $import): RedirectResponse|View
    {
        $prefix = 'invoice-preview:'.$request->user()->id.':'.$ledger->workspace->id.':'.$ledger->workspace->currency.':';
        if ($request->filled('confirmation')) {
            $key = $prefix.$request->validate(['confirmation' => 'required|uuid'])['confirmation'];
            $payload = Cache::pull($key);
            if (! $payload) {
                throw ValidationException::withMessages(['file' => 'Preview expired. Upload the file again.']);
            }
            $count = $import->process(Crypt::decrypt($payload), $ledger, false)['count'];

            return to_route('invoices')->with('status', "Imported $count invoices.");
        }
        $request->validate(['file' => 'required|file|extensions:csv,xlsx|max:2048']);
        if ($request->boolean('preview')) {
            $rows = $import->read($request->file('file'));
            $summary = $import->process($rows, $ledger, true);
            $token = (string) Str::uuid();
            Cache::put($prefix.$token, Crypt::encrypt($rows), 600);

            return $this->page($ledger, 'imports', compact('summary', 'token'));
        }
        $count = $import->run($request->file('file'), $ledger);

        return to_route('invoices')->with('status', "Imported $count invoices.");
    }
}
