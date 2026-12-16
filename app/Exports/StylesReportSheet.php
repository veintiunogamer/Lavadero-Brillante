<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait StylesReportSheet
{
    private function formatReportSheet(Worksheet $sheet, string $lastColumn, int $lastRow): void
    {
        $header = $sheet->getStyle('C1:C3');
        $header->getFont()->setBold(true)->setSize(16);
        $header->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        foreach ([1 => 30, 2 => 28, 3 => 28, 4 => 20, 5 => 10, 6 => 36] as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        $sheet->freezePane('A7');
        $sheet->setAutoFilter("A6:{$lastColumn}6");
        $table = $sheet->getStyle("A6:{$lastColumn}{$lastRow}");
        $table->getFont()->setSize(16);
        $table->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        for ($row = 7; $row <= $lastRow; $row++) {
            $sheet->getRowDimension($row)->setRowHeight(34);
        }
    }

    public function styles(Worksheet $sheet)
    {
        return [
            6 => [
                'font' => ['color' => ['rgb' => 'FFFFFF'], 'bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '000000']
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}
