<?php

namespace App\Services;

use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AnalyticsFiles
{
    public function data(Ledger $ledger, string $currency, int $months, int $days, bool $export = true): array
    {
        $report = app(ReceivablesReport::class);
        $data = DB::transaction(fn () => $report->build($ledger, $currency, $months, $days));
        $data['tables'] = $report->tables($export ? $data : ['customers' => []] + $data);

        return $data;
    }

    public function pdf(array $data): string
    {
        $pdf = new Dompdf;
        $pdf->loadHtml(view('reports.analytics', $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public function excel(array $data, string $path = 'php://output'): void
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $number = $data['scale'] === 1 ? '#,##0' : '#,##0.00';
        foreach ($data['tables'] as $name => $rows) {
            $sheet = $book->createSheet()->setTitle($name);
            $end = Coordinate::stringFromColumnIndex(count($rows[0]));
            $sheet->mergeCells("A1:{$end}1")->mergeCells("A2:{$end}2");
            $sheet->setCellValueExplicit('A1', $name.' · '.$data['currency'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('A2', $data['workspace']->name.' · '.$data['today'].' · '.$data['workspace']->timezone, DataType::TYPE_STRING);
            foreach ($rows as $offset => $row) {
                foreach ($row as $index => $value) {
                    $column = Coordinate::stringFromColumnIndex($index + 1);
                    $address = $column.($offset + 4);
                    if ($offset === 0) {
                        $sheet->getColumnDimension($column)->setWidth($index === 0 ? 38 : 20);
                    }
                    if (is_int($value) && ReceivablesReport::moneyColumn($name, $index)) {
                        $value = Ledger::format($value, $data['currency'], false);
                        if (strlen(str_replace('.', '', $value)) <= 15) {
                            $value = (float) $value;
                        }
                        $sheet->getStyle($address)->getNumberFormat()->setFormatCode($number);
                    }
                    $sheet->setCellValueExplicit($address, $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                }
            }
            $sheet->getStyle("A1:{$end}1")->getFont()->setSize(16)->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle("A1:{$end}1")->getFill()->setFillType('solid')->getStartColor()->setRGB('4338CA');
            $sheet->getRowDimension(1)->setRowHeight(28);
            $sheet->getStyle("A4:{$end}4")->getFont()->setBold(true);
            $sheet->getStyle("A4:{$end}4")->getFill()->setFillType('solid')->getStartColor()->setRGB('E0E7FF');
            $sheet->getStyle('A2:A'.(count($rows) + 3))->getAlignment()->setWrapText(true);
            $sheet->freezePane('B5');
            if ($name === 'Customers' && count($rows) > 1) {
                $sheet->setAutoFilter('A4:G'.(count($rows) + 3));
            }
        }
        $book->setActiveSheetIndex(0);
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }
}
