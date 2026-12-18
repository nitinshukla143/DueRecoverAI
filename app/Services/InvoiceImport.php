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
            Subscriptions::lock($ledger->workspace->id);
            foreach ($rows as $line => $data) {
                try {
                    Validator::make($data, ['customer' => 'required|string|max:255', 'email' => 'required|email|max:255'])->validate();
                    $email = strtolower($data['email']);
                    $customer = $ledger->customers()->where('email', $email)->first();
                    if ($customer && $customer->name !== $data['customer']) {
                        throw ValidationException::withMessages(['customer' => 'The name conflicts with this customer email.']);
                    }
                    if (! $customer) {
                        Subscriptions::check($ledger->workspace, 'customers');
                    }
                    $data['customer_id'] = $customer?->id ?? DB::table('workspace_customers')->insertGetId([
                        'workspace_id' => $ledger->workspace->id, 'name' => $data['customer'], 'email' => $email, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $ledger->saveInvoice($data);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['file' => "Row $line: ".$e->validator->errors()->first().' Nothing imported.']);
                }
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
