<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\ReceivablesReport;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request, Ledger $ledger, ReceivablesReport $report, ?string $format = null): View|Response|StreamedResponse
    {
        $currencies = $ledger->invoices()->distinct()->orderBy('currency')->pluck('currency')->all();
        $default = $ledger->workspace->currency;
        if (! $currencies) {
            $currencies = [$default];
        }
        $filters = $request->validate([
            'currency' => ['sometimes', 'string', Rule::in($currencies)],
            'months' => 'sometimes|integer|in:3,6,12', 'days' => 'sometimes|integer|in:30,60,90',
        ]);
        $currency = $filters['currency'] ?? (in_array($default, $currencies, true) ? $default : $currencies[0]);
        $data = DB::transaction(fn () => $report->build($ledger, $currency, (int) ($filters['months'] ?? 6), (int) ($filters['days'] ?? 30)));
        $data['tables'] = $report->tables($data);
        $filename = "receivables-$currency-$ledger->today";
        if ($format === 'pdf') {
            $pdf = new Dompdf;
            $pdf->loadHtml(view('reports.analytics', $data)->render(), 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();

            return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        if ($format === 'xlsx') {
            return response()->streamDownload(fn () => $this->excel($data), $filename.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store',
            ]);
        }

        return view('analytics', $data + compact('currencies'));
    }

    private function excel(array $data): void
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
        (new Xlsx($book))->save('php://output');
        $book->disconnectWorksheets();
    }
}
