<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use ZipArchive;

class SpreadsheetRows
{
    /** @param list<string> $dates */
    public static function rows(UploadedFile $file, array $dates, bool $mapDates = false): iterable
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
            throw ValidationException::withMessages(['file' => 'Use one worksheet with seven columns and up to 500 records.']);
        }
        $sheet = $reader->load($path)->getSheet(0);
        foreach ($sheet->getRowIterator() as $row) {
            $values = [];
            foreach ($row->getCellIterator('A', 'G') as $cell) {
                if ($cell->isFormula()) {
                    throw ValidationException::withMessages(['file' => 'Replace formulas with values before importing.']);
                }
                $value = $cell->getValue();
                if (in_array($cell->getColumn(), $dates) && is_numeric($value) && Date::isDateTime($cell)) {
                    $value = Date::excelToDateTimeObject($value)->format('Y-m-d');
                }
                $values[] = (string) $value;
            }
            if ($mapDates && $row->getRowIndex() === 1) {
                $dates = [];
                foreach ($values as $index => $heading) {
                    if (in_array(strtolower(trim($heading)), ['issued_on', 'due_on', 'issue date', 'due date'], true)) {
                        $dates[] = chr(65 + $index);
                    }
                }
            }
            yield $values;
        }
    }
}
