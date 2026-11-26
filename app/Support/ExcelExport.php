<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelExport
{
    /**
     * @param  array<int, array{header:string, width:float, format?:string, wrap?:bool}>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function download(string $filename, string $sheetTitle, array $columns, array $rows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($sheetTitle, 0, 31));

        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);

            $sheet->setCellValue($letter.'1', $column['header']);
            $sheet->getColumnDimension($letter)->setWidth($column['width'] ?? 18);

            if (! empty($column['format'])) {
                $sheet->getStyle($letter.'2:'.$letter.'50000')
                    ->getNumberFormat()
                    ->setFormatCode($column['format']);
            }
        }

        $rowNumber = 2;

        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->setCellValue($letter.$rowNumber, $value);
            }

            $rowNumber++;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $lastRow = max(1, $rowNumber - 1);

        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '5A3E2B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        if ($lastRow >= 1) {
            $sheet->getStyle('A1:'.$lastColumn.$lastRow)->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E3D8CA']]],
            ]);
        }

        foreach ($columns as $index => $column) {
            if (! empty($column['wrap'])) {
                $letter = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->getStyle($letter.'2:'.$letter.$lastRow)
                    ->getAlignment()
                    ->setWrapText(true)
                    ->setVertical(Alignment::VERTICAL_TOP);
            }
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:'.$lastColumn.$lastRow);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}