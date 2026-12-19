<?php

namespace App\Services;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountingSync
{
    public function __construct(private AccountingClient $client) {}

    public function sync(object $workspace, string $provider, ?array $tally = null): bool
    {
        $local = $provider === 'tally' && $tally !== null;
        abort_unless($local || AccountingClient::configured($workspace->id, $provider), 403);
        $settings = config("accounting.$provider", []);
        $identity = hash('sha256', json_encode([$settings['account'] ?? $workspace->id, $settings['region'] ?? null, $settings['sandbox'] ?? null], JSON_THROW_ON_ERROR));

        return Cache::lock("books-$provider-$identity", 1800)->get(function () use ($workspace, $provider, $identity, $local, $tally): bool {
            $key = ['workspace_id' => $workspace->id, 'provider' => $provider, 'identity' => $identity];
            $sources = DB::table('accounting_sources')->where($key);
            if (! $sources->exists()) {
                $sources->insert($key);
            }
            $source = $sources->first();
            $issues = [];
            $checked = $invoices = $receipts = 0;
            $complete = true;
            try {
                $page = $local ? ['rows' => $tally, 'more' => false] : $this->client->page($source);
                foreach ($page['rows'] as $index => $input) {
                    $checked++;
                    $label = 'Row '.($index + 1);
                    try {
                        $row = $local ? $input : $this->client->normalize($input);
                    } catch (ConnectionException|RequestException $exception) {
                        throw $exception;
                    } catch (Throwable) {
                        $issues[] = $label.' · Unsupported invoice or payment details';

                        continue;
                    }
                    try {
                        if (! $row) {
                            continue;
                        }
                        if (preg_match('/^[a-zA-Z0-9_-]{1,50}$/D', (string) $row['number'])) {
                            $label = $row['number'];
                        }
                        [$created,$posted] = $this->apply($workspace, $source, $row);
                        $invoices += $created;
                        $receipts += $posted;
                    } catch (ValidationException $e) {
                        $issues[] = $label.(isset($e->errors()['plan']) ? ' · Plan limit reached' : ' · Check dates, contact, number and precision');
                    } catch (DomainException $e) {
                        $issues[] = $label.' · '.$e->getMessage();
                    }
                }
                $sources->update(['page' => $page['more'] ? $source->page + 1 : 1]);
            } catch (Throwable) {
                $complete = false;
                $issues[] = 'Page interrupted. Check authorization, provider response and connectivity. Retry this page.';
            }
            DB::table('accounting_runs')->insert(compact('checked', 'invoices', 'receipts') + ['source_id' => $source->id, 'page' => $source->page, 'issues' => json_encode(array_slice($issues, 0, 100), JSON_THROW_ON_ERROR), 'created_at' => now()]);

            return $complete;
        });
    }

    private function requireMatch(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new DomainException($message);
        }
    }

    /** @return array{int,int} */
    private function apply(object $workspace, object $source, array $row): array
    {
        $currency = $workspace->currency;
        $today = now($workspace->timezone)->toDateString();
        $this->requireMatch($currency === $row['currency'], 'Currency differs from workspace');
        $tally = $source->provider === 'tally';
        Validator::make($row, ['customer' => 'required|string|max:255', 'email' => $tally ? 'nullable' : 'required|email:filter|max:255', 'remote' => 'required|string|max:255'])->validate();
        $key = hash('sha256', $row['remote']);
        $fields = Ledger::invoiceValues(['number' => $row['number'], 'amount' => (string) $row['total'], 'issued_on' => $row['issued'], 'due_on' => $row['due'], 'description' => (AccountingClient::PROVIDERS[$source->provider] ?? 'Tally').' · '.$row['number']], $currency, $today);
        $payments = [];
        $sum = 0;
        foreach ($row['payments'] as $payment) {
            Validator::make($payment, ['id' => 'required|string|max:255', 'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$row['issued'], 'before_or_equal:'.$today]])->validate();
            $reference = 'acct-'.hash('sha256', json_encode([$source->id, $key, $payment['id']], JSON_THROW_ON_ERROR));
            $this->requireMatch(! isset($payments[$reference]), 'Duplicate payment allocation');
            $amount = Ledger::minor((string) $payment['amount'], $currency);
            $payments[$reference] = compact('reference', 'amount') + ['paid_on' => $payment['date']];
            $sum += $amount;
        }
        $this->requireMatch($sum <= $fields['total'], 'Payment exceeds total');
        if (! $tally) {
            $balance = (string) $row['balance'];
            $remaining = preg_match('/^0(?:\.0{1,2})?$/D', $balance) ? 0 : Ledger::minor($balance, $currency);
            $this->requireMatch($remaining === $fields['total'] - $sum, 'Check payment allocations, credits or adjustments');
        }

        return DB::transaction(function () use ($workspace, $source, $row, $fields, $payments, $key, $tally): array {
            Subscriptions::lock($workspace->id);
            $scope = ['workspace_id' => $workspace->id];
            $query = DB::table('workspace_invoices')->where($scope);
            $link = DB::table('accounting_links')->where(['source_id' => $source->id, 'remote_key' => $key])->first();
            $contact = DB::table('workspace_customers')->where($scope);
            if ($tally) {
                $matches = $contact->where('name', $row['customer'])->limit(2)->get();
                $this->requireMatch($matches->count() === 1, 'Match the party ledger to one existing customer name');
                $customer = $matches->first();
            } else {
                $email = strtolower($row['email']);
                $customer = $contact->where('email', $email)->first();
                if (! $customer) {
                    $this->requireMatch(! $link, 'Contact changed');
                    Subscriptions::check($workspace, 'customers');
                    $id = DB::table('workspace_customers')->insertGetId($scope + ['name' => $row['customer'], 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
                    $customer = DB::table('workspace_customers')->find($id);
                }
            }
            $this->requireMatch($customer->name === $row['customer'], 'Conflicting customer name');
            if (! $link) {
                $this->requireMatch(! (clone $query)->whereRaw('lower(number) = ?', [strtolower($fields['number'])])->exists(), 'Invoice number already exists without this link');
                Subscriptions::check($workspace, 'invoices');
                $id = DB::table('workspace_invoices')->insertGetId($fields + $scope + ['customer_id' => $customer->id, 'created_at' => now()]);
                DB::table('accounting_links')->insert(['invoice_id' => $id, 'source_id' => $source->id, 'remote_key' => $key]);
            } else {
                $id = $link->invoice_id;
            }
            $invoice = $query->lockForUpdate()->find($id);
            $this->requireMatch($invoice && $invoice->customer_id === $customer->id && $invoice->number === $fields['number'] && $invoice->currency === $fields['currency'], 'Invoice identity changed');
            $existing = DB::table('workspace_payments')->where('invoice_id', $id)->lockForUpdate()->get();
            if ($invoice->total != $fields['total'] || $invoice->issued_on !== $fields['issued_on'] || $invoice->due_on !== $fields['due_on']) {
                $this->requireMatch(! PaymentPlans::current($id), 'Review existing payment plan');
                $this->requireMatch($existing->isEmpty(), 'Paid document changed');
                foreach (['team_events', 'workspace_recovery', 'invoice_portals', 'invoice_checkouts'] as $table) {
                    $this->requireMatch(! DB::table($table)->where('invoice_id', $id)->lockForUpdate()->first(), 'Document with activity changed');
                }
                DB::table('workspace_invoices')->where('id', $id)->update($fields);
                $invoice->total = $fields['total'];
            }
            foreach ($existing as $receipt) {
                $match = $payments[$receipt->reference] ?? null;
                $this->requireMatch($match && $match['amount'] == $receipt->amount && $match['paid_on'] === $receipt->paid_on, 'Local receipt, reversal or changed payment needs review');
                unset($payments[$receipt->reference]);
            }
            if ($payments) {
                $checkout = DB::table('invoice_checkouts')->where('invoice_id', $id)->whereIn('status', ['opening', 'pending', 'unknown', 'review'])->lockForUpdate()->get();
                $this->requireMatch(! $checkout->contains(fn (object $order): bool => in_array($order->status, ['review', 'unknown'], true) || $order->expires_at > now()->toDateTimeString()), 'Check online payment before importing receipts');
            }
            $paid = (int) $existing->sum('amount');
            foreach ($payments as $payment) {
                Ledger::postReceipt($invoice, $payment, $paid);
                $paid += $payment['amount'];
            }

            return [$link ? 0 : 1, count($payments)];
        }, 3);
    }
}
