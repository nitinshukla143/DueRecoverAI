<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StatementReconciliation
{
    public const HEADER = ['transaction_id', 'reference', 'currency', 'amount', 'posted_on', 'fee', 'description'];

    public function entries(int $workspace): Builder
    {
        return DB::table('bank_entries')->where('workspace_id', $workspace);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    /** @return array<string|int, array{transaction_id:string, reference:string, currency:string, amount:int, posted_on:string, fee:int, description:string}> */
    private function parse(UploadedFile $file, string $today): array
    {
        $rows = [];
        $line = 0;
        try {
            foreach (SpreadsheetRows::rows($file, ['E']) as $values) {
                $line++;
                $values = array_map(fn (mixed $value): string => trim((string) $value), $values);
                if ($line === 1) {
                    $values[0] = preg_replace('/^\xEF\xBB\xBF/', '', $values[0]);
                    if ($values !== self::HEADER) {
                        $this->reject('Use the seven columns in the bank template.');
                    }

                    continue;
                }
                if (implode('', $values) === '') {
                    continue;
                }
                if (count($values) !== 7 || ! mb_check_encoding($values, 'UTF-8') || count($rows) >= 500) {
                    $this->reject("Row $line must have seven UTF-8 columns. Limit each file to 500 transactions.");
                }
                $data = array_combine(self::HEADER, $values);
                $data['transaction_id'] = strtoupper($data['transaction_id']);
                $data['currency'] = strtoupper($data['currency']);
                if (Validator::make($data, [
                    'transaction_id' => ['required', 'regex:/^[A-Z0-9][A-Z0-9._:\/-]{0,99}$/D'],
                    'reference' => 'max:120', 'description' => 'max:255', 'currency' => 'in:'.implode(',', Regional::CURRENCIES),
                    'posted_on' => 'required|date_format:Y-m-d|before_or_equal:'.$today,
                    'amount' => ['required', 'regex:/^-?\d+(\.\d+)?$/D'],
                ])->fails() || isset($rows[$data['transaction_id']])) {
                    $this->reject("Check transaction ID, date, amount and currency on row $line. IDs must be unique.");
                }
                $negative = str_starts_with($data['amount'], '-');
                $data['amount'] = Ledger::minor(ltrim($data['amount'], '-'), $data['currency']) * ($negative ? -1 : 1);
                $data['fee'] = $data['fee'] === '' || preg_match('/^0+(?:\.0{1,2})?$/D', $data['fee']) ? 0 : Ledger::minor($data['fee'], $data['currency']);
                if ($negative && $data['fee'] >= abs($data['amount'])) {
                    $this->reject("Fee must be less than the debit on row $line.");
                }
                $rows[$data['transaction_id']] = $data;
            }
        } catch (ValidationException $error) {
            throw $error;
        } catch (\Throwable) {
            $this->reject('Unable to read statement. Use UTF-8 CSV or XLSX.');
        }
        if (! $rows) {
            $this->reject('Include at least one transaction.');
        }

        return $rows;
    }

    public function import(UploadedFile $file, Ledger $ledger, string $account): int
    {
        $rows = $this->parse($file, $ledger->today);
        $workspace = $ledger->workspace->id;

        if (str_starts_with($account, 'FEED-')) {
            $this->reject('FEED- aliases are reserved for connected accounts.');
        }

        return $this->ingest($workspace, $account, $rows);
    }

    public function ingest(int $workspace, string $account, array $rows): int
    {
        return DB::transaction(function () use ($workspace, $account, $rows): int {
            Subscriptions::lock($workspace);
            $existing = collect(array_chunk(array_keys($rows), 500))->flatMap(fn (array $ids) => $this->entries($workspace)->where('account', $account)->whereIn('transaction_id', $ids)->get());
            foreach ($existing as $entry) {
                foreach ($rows[$entry->transaction_id] as $key => $value) {
                    if ((string) $entry->$key !== (string) $value) {
                        $this->reject('A previous transaction has different details. Check the statement and account alias.');
                    }
                }
                unset($rows[$entry->transaction_id]);
            }
            $common = ['workspace_id' => $workspace, 'account' => $account, 'created_at' => now(), 'updated_at' => now()];
            $model = new TransactionClassifier;
            $model->train($workspace);
            foreach ($rows as $key => $row) {
                $rows[$key] += ['category' => $model->predict($row['description']), 'classified_by' => 'model'];
            }
            foreach (array_chunk($rows, 60) as $chunk) {
                DB::table('bank_entries')->insert(array_map(fn (array $row): array => $row + $common, $chunk));
            }
            $this->match($workspace);

            return count($rows);
        }, 3);
    }

    public function sources(int $workspace): Collection
    {
        $payments = DB::table('workspace_payments as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')->where('i.workspace_id', $workspace);
        $credits = (clone $payments)->selectRaw("'receipt' as source,p.id as source_id,p.reference,i.currency,p.amount,p.paid_on,i.number");
        $debits = $payments->join('payment_cases as f', 'f.payment_id', '=', 'p.id')->whereIn('f.state', ['succeeded', 'lost'])
            ->selectRaw('f.kind as source,f.id as source_id,coalesce(f.external_id,f.reference) as reference,i.currency,0 - cast(f.amount as signed) as amount,p.paid_on,i.number');
        $payouts = DB::table('agency_payouts as a')->join('agency_cycles as c', 'c.id', '=', 'a.cycle_id')->join('workspace_invoices as i', 'i.id', '=', 'c.invoice_id')
            ->where('a.home_id', $workspace)->where('i.workspace_id', $workspace)->where('a.state', 'paid')
            ->selectRaw("'payout' as source,a.id as source_id,coalesce(a.provider_id,a.proof,a.reference) as reference,i.currency,0 - cast(a.amount as signed) as amount,i.issued_on as paid_on,i.number");

        return $credits->unionAll($debits)->unionAll($payouts)->get()->keyBy(fn (object $row): string => $row->source.'-'.$row->source_id);
    }

    public function links(int $workspace): Collection
    {
        return DB::table('bank_links')->whereIn('entry_id', $this->entries($workspace)->select('id'))->get()->groupBy('entry_id');
    }

    public function available(int $workspace): Collection
    {
        return $this->sources($workspace)->except($this->links($workspace)->flatten(1)->map(fn (object $row): string => $row->source.'-'.$row->source_id)->all());
    }

    private function settle(object $entry, Collection $sources, ?int $owner): void
    {
        if ($sources->isEmpty() || $sources->sum('amount') !== $entry->amount + $entry->fee) {
            $this->reject('Selected settlement must equal bank amount plus fee.');
        }
        foreach ($sources as $source) {
            if ($source->currency !== $entry->currency || $source->paid_on > $entry->posted_on) {
                $this->reject('Check currency and posting date.');
            }
            DB::table('bank_links')->insert(['entry_id' => $entry->id, 'source' => $source->source, 'source_id' => $source->source_id, 'reference' => $source->reference, 'amount' => $source->amount]);
        }
        DB::table('bank_entries')->where('id', $entry->id)->update(['state' => $owner ? 'manual' : 'automatic', 'matched_at' => now(), 'reviewer' => $owner, 'updated_at' => now()]);
    }

    public function match(int $workspace): int
    {
        return DB::transaction(function () use ($workspace): int {
            Subscriptions::lock($workspace);
            $sources = $this->sources($workspace);
            $links = $this->links($workspace);
            $taken = [];
            foreach ($links as $id => $group) {
                foreach ($group as $link) {
                    $key = $link->source.'-'.$link->source_id;
                    $taken[$key] = true;
                    if (! isset($sources[$key]) || $sources[$key]->amount != $link->amount || $sources[$key]->reference !== $link->reference) {
                        $this->entries($workspace)->where('id', $id)->update(['state' => 'review', 'updated_at' => now()]);
                    }
                }
            }
            $keyFor = fn (object $row): string => json_encode([$row->currency, $row->reference, (int) $row->amount + ($row->fee ?? 0)], JSON_THROW_ON_ERROR);
            $index = $sources->groupBy($keyFor, true);
            $pending = $this->entries($workspace)->where('state', 'pending')->where('reference', '<>', '')->get()->groupBy($keyFor);
            $count = 0;
            foreach ($pending as $key => $group) {
                $options = $index->get($key);
                if ($group->count() !== 1 || ! $options || $options->count() !== 1 || isset($taken[$options->keys()->first()])) {
                    continue;
                }
                $entry = $group->first();
                if ($options->first()->paid_on > $entry->posted_on) {
                    continue;
                }
                $this->settle($entry, $options, null);
                $count++;
            }

            return $count;
        }, 3);
    }

    public function resolve(int $workspace, int $id, int $owner, array $selection): void
    {
        DB::transaction(function () use ($workspace, $id, $owner, $selection): void {
            Subscriptions::lock($workspace);
            $entry = $this->entries($workspace)->lockForUpdate()->find($id);
            abort_unless($entry, 404);
            if (! $selection) {
                abort_unless(in_array($entry->state, ['automatic', 'manual', 'review'], true), 409);
                DB::table('bank_links')->where('entry_id', $id)->delete();
                $this->entries($workspace)->where('id', $id)->update(['state' => 'held', 'matched_at' => null, 'reviewer' => $owner, 'updated_at' => now()]);

                return;
            }
            abort_unless(in_array($entry->state, ['pending', 'held'], true), 409);
            $sources = $this->available($workspace)->only($selection);
            abort_unless($sources->count() === count($selection), 409);
            $this->settle($entry, $sources, $owner);
        }, 3);
    }
}
