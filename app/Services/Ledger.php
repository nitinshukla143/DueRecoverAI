<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Ledger
{
    public readonly object $workspace;

    public readonly string $today;

    public function __construct(Request $request, ?int $exportWorkspace = null)
    {
        $owned = DB::table('workspaces')->where('owner_id', $request->user()->id);
        if ($exportWorkspace !== null) {
            $this->workspace = $owned->find($exportWorkspace) ?? throw new \RuntimeException('Workspace access changed.');
        } else {
            $active = $request->session()->get('active_workspace');
            $this->workspace = ($active ? (clone $owned)->find($active) : null) ?? $owned->orderBy('id')->first()
                ?? throw new HttpResponseException(to_route('onboarding'));
        }
        app()->setLocale($this->workspace->locale);
        $this->today = now($this->workspace->timezone)->toDateString();
    }

    public function customers(): Builder
    {
        return DB::table('workspace_customers')->where('workspace_id', $this->workspace->id);
    }

    public function invoices(): Builder
    {
        return DB::table('workspace_invoices')->where('workspace_id', $this->workspace->id);
    }

    public function balances(): Builder
    {
        return self::workspaceBalances($this->workspace->id);
    }

    public static function workspaceBalances(int $workspace): Builder
    {
        $receipts = DB::table('workspace_payments')->whereIn('invoice_id', DB::table('workspace_invoices')->where('workspace_id', $workspace)->select('id'))->selectRaw('invoice_id, sum(amount) as received, count(*) as receipts')->groupBy('invoice_id');

        return DB::table('workspace_invoices as i')->join('workspace_customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.workspace_id', $workspace)->whereColumn('c.workspace_id', 'i.workspace_id')
            ->leftJoinSub($receipts, 'p', 'p.invoice_id', '=', 'i.id')
            ->select('i.*', 'c.name as customer', 'c.email')
            ->selectRaw('coalesce(p.received,0) as paid, coalesce(p.receipts,0) as receipts, i.total - i.settlement_credit - coalesce(p.received,0) as balance');
    }

    public function summary(): array
    {
        $rows = DB::query()->fromSub($this->balances(), 'b');
        $cutoff = fn (int $days): string => now($this->workspace->timezone)->subDays($days)->toDateString();
        $stats = (clone $rows)->selectRaw('currency, sum(balance) as outstanding, sum(paid) as paid, sum(receipts) as receipts,
            sum(case when balance > 0 then 1 else 0 end) as open_count,
            sum(case when due_on < ? then balance else 0 end) as overdue,
            sum(case when due_on < ? and balance > 0 then 1 else 0 end) as late_count', [$this->today, $this->today])
            ->selectRaw('sum(case when due_on >= ? and due_on < ? then balance else 0 end) as recent,
                sum(case when due_on >= ? and due_on < ? then balance else 0 end) as middle,
                sum(case when due_on < ? then balance else 0 end) as oldest',
                [$cutoff(30), $this->today, $cutoff(60), $cutoff(30), $cutoff(60)])
            ->groupBy('currency')->orderBy('currency')->get();
        $pending = $rows->where('balance', '>', 0)->orderBy('due_on')->limit(6)->get();

        $recovery = DB::table('workspace_recovery as r')
            ->joinSub($this->balances(), 'b', 'b.id', '=', 'r.invoice_id')
            ->whereNull('r.resolved_at')->whereIn('r.state', ['pending', 'confirmed'])
            ->selectRaw("sum(case when r.state = 'pending' then 1 else 0 end) as awaiting,
                sum(case when r.disputed = 1 then 1 else 0 end) as disputes,
                sum(case when r.state = 'confirmed' and r.promised_on < ?
                    and r.balance - b.balance < r.amount then 1 else 0 end) as missed", [$this->today])
            ->first();

        return compact('stats', 'pending', 'recovery');
    }

    private static function whole(string $currency): bool
    {
        return in_array($currency, ['JPY', 'KRW'], true);
    }

    public static function minor(string $amount, string $currency): int
    {
        $pattern = self::whole($currency) ? '/^\d{1,12}$/D' : '/^\d{1,12}(\.\d{1,2})?$/D';
        if (! preg_match($pattern, $amount) || ! preg_match('/[1-9]/', $amount)) {
            throw ValidationException::withMessages(['amount' => "Enter a positive $currency amount with up to 12 whole digits and ".(self::whole($currency) ? 'no decimals.' : 'at most two decimals.')]);
        }
        [$major,$fraction] = array_pad(explode('.', $amount), 2, '');

        return self::whole($currency) ? (int) $major : (int) $major * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function format(int|string $minor, string $currency, bool $group = true): string
    {
        $value = str_pad((string) $minor, 3, '0', STR_PAD_LEFT);
        $major = self::whole($currency) ? (string) $minor : substr($value, 0, -2);
        $suffix = self::whole($currency) ? '' : '.'.substr($value, -2);

        return ($group ? preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $major) : $major).$suffix;
    }

    public function invoiceFields(array $input, string $currency): array
    {
        return self::invoiceValues($input, $currency, $this->today);
    }

    public static function invoiceValues(array $input, string $currency, string $today): array
    {
        $values = Validator::make($input, [
            'number' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z0-9_-]+$/D'],
            'description' => ['required', 'string', 'max:255'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'amount' => ['required', 'string'],
        ])->validate();
        $values['currency'] = $currency;
        $values['total'] = self::minor($values['amount'], $currency);
        unset($values['amount']);
        $values['updated_at'] = now();

        return $values;
    }

    public function saveInvoice(array $input, ?int $id = null): int
    {
        return DB::transaction(function () use ($input, $id) {
            Subscriptions::lock($this->workspace->id);
            if ($id === null) {
                Subscriptions::check($this->workspace, 'invoices');
            }
            $existing = $id === null ? null : $this->invoices()->lockForUpdate()->find($id);
            abort_if($id !== null && ! $existing, 404);
            if ($existing && DB::table('inventory_lines')->where('invoice_id', $id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Catalog invoices are locked to preserve stock records.']);
            }
            if ($existing && ($existing->template_id || $existing->fee_for)) {
                throw ValidationException::withMessages(['invoice' => 'Generated invoices are locked. Change future billing from Invoice automation.']);
            }
            if ($existing && DB::table('agency_cycles')->where('invoice_id', $id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Issued agency invoices are locked. Update the agreement for future cycles.']);
            }
            if ($existing && PaymentPlans::current($id)) {
                throw ValidationException::withMessages(['invoice' => 'Close the payment proposal before editing.']);
            }
            if ($existing && DB::table('accounting_links')->where('invoice_id', $id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Manage linked invoices in the accounting system.']);
            }
            if ($existing && DB::table('workspace_payments')->where('invoice_id', $id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Invoices with receipts are locked.']);
            }
            if ($existing && DB::table('workspace_recovery')->where('invoice_id', $id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Invoices with recovery history are locked.']);
            }
            if ($existing && DB::table('invoice_checkouts')->where('invoice_id', $id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'Invoices with online checkout history are locked.']);
            }
            $scope = $this->workspace->id;
            $currency = $existing?->currency ?? Validator::make($input, ['currency' => ['sometimes', 'required', Rule::in(Regional::CURRENCIES)]])->validate()['currency'] ?? $this->workspace->currency;
            $values = $this->invoiceFields($input, $currency);
            $values = Regional::tax($input, $values['total']) + $values;
            self::minor(self::format($values['total'], $currency, false), $currency);
            if (! $existing && empty($input['customer_id']) && isset($input['new_name'])) {
                $new = Validator::make($input, ['new_name' => 'required|string|max:255', 'new_email' => 'required|email|max:255'])->validate();
                $email = strtolower($new['new_email']);
                if ($this->customers()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['new_email' => 'This email already belongs to a customer. Select the existing contact.']);
                }
                Subscriptions::check($this->workspace, 'customers');
                $input['customer_id'] = DB::table('workspace_customers')->insertGetId(['workspace_id' => $scope, 'email' => $email, 'name' => $new['new_name'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $links = Validator::make($input, [
                'customer_id' => ['required', 'integer', Rule::exists('workspace_customers', 'id')->where('workspace_id', $scope)],
                'number' => [Rule::unique('workspace_invoices', 'number')->where('workspace_id', $scope)->ignore($id)],
            ])->validate();
            $values['customer_id'] = $links['customer_id'];
            if (! $existing || $existing->customer_id != $links['customer_id'] || $values['total'] > $existing->total) {
                InvoiceAutomation::capacity($this, (int) $links['customer_id'], $currency, $values['total'], $id);
            }
            if ($existing) {
                DB::table('invoice_portals')->where('invoice_id', $id)->delete();
                if ($existing->customer_id != $links['customer_id'] && DB::table('team_events')->where('invoice_id', $id)->exists()) {
                    throw ValidationException::withMessages(['customer_id' => 'Keep the original customer on invoices with team history.']);
                }
                $this->invoices()->where('id', $id)->update($values);

                return $id;
            }

            return DB::table('workspace_invoices')->insertGetId($values + ['workspace_id' => $scope, 'created_at' => now()]);
        });
    }

    public function receive(int $id, array $input): void
    {
        DB::transaction(function () use ($id, $input) {
            $invoice = $this->invoices()->lockForUpdate()->find($id);
            abort_unless($invoice, 404);
            $values = Validator::make($input, [
                'reference' => ['required', 'string', 'max:80', 'not_regex:/^(online|acct)-/i', Rule::unique('workspace_payments')->where('invoice_id', $id)],
                'paid_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$invoice->issued_on, 'before_or_equal:'.$this->today],
                'amount' => ['required', 'string'],
            ])->validate();
            if (RecurringPayments::inFlight($id)) {
                throw ValidationException::withMessages(['amount' => 'Reconcile automatic payment before recording another receipt.']);
            }
            $values['amount'] = self::minor($values['amount'], $invoice->currency);
            $paid = DB::table('workspace_payments')->where('invoice_id', $id)->sum('amount');
            if ($values['amount'] > $invoice->total - $invoice->settlement_credit - $paid) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the remaining balance.']);
            }
            self::postReceipt($invoice, $values, $paid);
        });
    }

    /** @param array{amount:int,paid_on:string,reference:string} $values */
    public static function postReceipt(object $invoice, array $values, int $paid): void
    {
        $id = $invoice->id;
        if (($invoice->early_discount ?? 0) > 0 && ! $invoice->settlement_credit && $values['paid_on'] <= $invoice->discount_until
            && $paid + $values['amount'] === $invoice->total - $invoice->early_discount
            && ! PaymentPlans::current($id)
            && ! DB::table('workspace_payments')->where('invoice_id', $id)->where('paid_on', '>', $invoice->discount_until)->exists()) {
            $invoice->settlement_credit = $invoice->early_discount;
            DB::table('workspace_invoices')->where('id', $id)->update(['settlement_credit' => $invoice->early_discount, 'updated_at' => now()]);
        }
        DB::table('workspace_payments')->insert($values + ['invoice_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        PaymentPlans::receipt($invoice, $invoice->total - $invoice->settlement_credit - $paid - $values['amount']);
        DB::table('workspace_communications')
            ->whereIn('recovery_id', DB::table('workspace_recovery')->where('invoice_id', $id)->select('id'))
            ->where('status', 'scheduled')->update(['status' => 'cancelled', 'updated_at' => now(),
                'reason' => $values['amount'] == $invoice->total - $invoice->settlement_credit - $paid ? 'Invoice settled' : 'Balance changed. Approve a new draft.']);
    }
}
