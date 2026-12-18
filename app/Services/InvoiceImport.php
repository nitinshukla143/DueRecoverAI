<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use ZipArchive;

class InvoiceImport
{
    public const HEADER = ['customer', 'email', 'number', 'description', 'issued_on', 'due_on', 'amount'];

    private function rows(UploadedFile $file): iterable
    {
        $path = $file->getPathname();
        if (strtolower($file->getClientOriginalExtension()) === 'csv') {
            $stream = fopen($path, 'rb');
            try {
                while (($row = fgetcsv($stream, escape: '')) !== false) {
                    yield $row;
                }
            } finally {
                fclose($stream);
            }

            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'Invalid Excel workbook.']);
        }
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $bytes += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($bytes > 8000000) {
            throw ValidationException::withMessages(['file' => 'Expanded workbook exceeds 8 MB.']);
        }
        $reader = new Xlsx;
        $info = $reader->listWorksheetInfo($path);
        if (count($info) !== 1 || $info[0]['totalRows'] > 501 || $info[0]['totalColumns'] > 7) {
            throw ValidationException::withMessages(['file' => 'Use one worksheet with seven columns and up to 500 invoices.']);
        }
        $sheet = $reader->load($path)->getSheet(0);
        foreach ($sheet->getRowIterator() as $row) {
            $values = [];
            foreach ($row->getCellIterator('A', 'G') as $cell) {
                if ($cell->isFormula()) {
                    throw ValidationException::withMessages(['file' => 'Replace formulas with values before importing.']);
                }
                $value = $cell->getValue();
                if (in_array($cell->getColumn(), ['E', 'F']) && is_numeric($value) && Date::isDateTime($cell)) {
                    $value = Date::excelToDateTimeObject($value)->format('Y-m-d');
                }
                $values[] = (string) $value;
            }
            yield $values;
        }
    }

    public function run(UploadedFile $file, Ledger $ledger): int
    {
        try {
            $rows = iterator_to_array($this->limited($file));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Unable to read this file. Use UTF-8 CSV or XLSX.']);
        }

        return DB::transaction(function () use ($rows, $ledger) {
            $workspace = $ledger->workspace;
            Subscriptions::lock($workspace->id);
            Subscriptions::check($workspace, 'invoices', count($rows));
            $emails = array_unique(array_map('strtolower', array_column($rows, 'email')));
            $contacts = $ledger->customers()->whereIn('email', $emails)->get(['email', 'name'])->pluck('name', 'email')->all();
            $existing = $ledger->invoices()->whereIn('number', array_column($rows, 'number'))->pluck('number');
            $seen = array_fill_keys(array_map('strtolower', $existing->all()), true);
            $new = [];
            $bills = [];
            $common = ['workspace_id' => $workspace->id, 'created_at' => now()];
            foreach ($rows as $line => $data) {
                try {
                    Validator::make($data, ['customer' => 'required|string|max:255', 'email' => 'required|email|max:255'])->validate();
                    $email = strtolower($data['email']);
                    if (isset($contacts[$email]) && $contacts[$email] !== $data['customer']) {
                        throw ValidationException::withMessages(['customer' => 'The name conflicts with this customer email.']);
                    }
                    if (! isset($contacts[$email])) {
                        $contacts[$email] = $data['customer'];
                        $new[] = $common + ['email' => $email, 'name' => $data['customer'], 'updated_at' => now()];
                    }
                    $number = strtolower($data['number']);
                    if (isset($seen[$number])) {
                        throw ValidationException::withMessages(['number' => 'Duplicate invoice number.']);
                    }
                    $seen[$number] = true;
                    $bills[$line] = $common + $ledger->invoiceFields($data, $workspace->currency);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['file' => "Row $line: ".$e->validator->errors()->first().' Nothing imported.']);
                }
            }
            if ($new) {
                try {
                    Subscriptions::check($workspace, 'customers', count($new));
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['file' => $e->validator->errors()->first().' Nothing imported.']);
                }
                foreach (array_chunk($new, 100) as $chunk) {
                    DB::table('workspace_customers')->insert($chunk);
                }
            }
            $ids = $ledger->customers()->whereIn('email', $emails)->pluck('id', 'email');
            foreach ($bills as $line => $bill) {
                $bills[$line]['customer_id'] = $ids[strtolower($rows[$line]['email'])];
            }
            foreach (array_chunk($bills, 80) as $chunk) {
                DB::table('workspace_invoices')->insert($chunk);
            }

            return count($rows);
        });
    }

    private function limited(UploadedFile $file): iterable
    {
        $line = 0;
        $count = 0;
        foreach ($this->rows($file) as $row) {
            $line++;
            $row = array_map(fn ($value) => trim((string) $value), $row);
            if ($line === 1) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
                if ($row !== self::HEADER) {
                    throw ValidationException::withMessages(['file' => 'Use the exact column headers from the template.']);
                }

                continue;
            }
            if (implode('', $row) === '') {
                continue;
            }
            if (++$count > 500 || count($row) !== 7 || ! mb_check_encoding($row, 'UTF-8')) {
                throw ValidationException::withMessages(['file' => "Check row $line. Use seven UTF-8 columns and at most 500 invoices."]);
            }
            yield $line => array_combine(self::HEADER, $row);
        }
        if (! $count) {
            throw ValidationException::withMessages(['file' => 'Include at least one invoice.']);
        }
    }
}
