<?php

namespace App\Exports;

use App\Services\OrderReportService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class ReportSalesExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles, WithCustomStartCell, WithDrawings, WithEvents, WithColumnWidths
{
    use StylesReportSheet;

    private Collection $orders;
    private OrderReportService $reportService;
    private array $company;
    private string $periodLabel;
    private array $summary;
    private bool $isDaily;
    private bool $hideDate;

    public function __construct(Collection $orders, OrderReportService $reportService, array $company, string $periodLabel, array $summary = [], bool $isDaily = false, bool $hideDate = false)
    {
        $this->orders = $orders;
        $this->reportService = $reportService;
        $this->company = $company;
        $this->periodLabel = $periodLabel;
        $this->summary = $summary;
        $this->isDaily = $isDaily;
        $this->hideDate = $hideDate;
    }

    public function collection(): Collection
    {
        return $this->orders;
    }

    public function headings(): array
    {
        $headings = [
            'Fecha', 'Entrada', 'Salida', 'Nombre', 'Teléfono', 'Matrícula',
            'Categoría', 'Flota', 'Servicios', 'Importe', 'IVA', 'Descuento',
            'Estado de pago', 'Forma de pago', 'Estado', 'Total',
        ];
        if ($this->hideDate) {
            array_shift($headings);
        }
        return array_map(static fn ($heading) => mb_strtoupper($heading, 'UTF-8'), $headings);
    }

    public function startCell(): string
    {
        return 'A6';
    }

    /**
     * Fila de datos: los campos del informe en el orden de los encabezados.
     * Los importes se devuelven como números (sin símbolos monetarios) para
     * que Excel los almacene como celdas numéricas.
     */
    public function map($order): array
    {
        $row = array_values($this->reportService->row($order));
        array_splice($row, 16, 1); // Observaciones: bloque inferior.
        array_splice($row, 8, 1);  // Detallador: bloque inferior.
        if (!empty($row[0]) && $row[0] !== '--') {
            $date = \DateTime::createFromFormat('!d/m/Y', $row[0]);
            if ($date !== false) {
                $row[0] = ExcelDate::PHPToExcel($date);
            }
        }

        $hours = array_splice($row, 1, 1)[0] ?? '--';
        $parts = explode(' - ', $hours, 2);
        $entry = $this->excelTime($parts[0] ?? '--');
        $exit = $this->excelTime($parts[1] ?? '--');
        array_splice($row, 1, 0, [$entry, $exit]);
        $row[6] = optional($order->client)->brand ?: '--';
        if ($this->hideDate) {
            array_shift($row);
        }
        return $row;
    }

    private function excelTime(string $time): string|float
    {
        $value = \DateTime::createFromFormat('!H:i', $time);
        return $value === false ? $time : ExcelDate::PHPToExcel($value);
    }

    public function drawings(): array
    {
        if (empty($this->company['logo']) || !file_exists($this->company['logo'])) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setName('Logo');
        $drawing->setDescription('Lavadero Brillante');
        $drawing->setPath($this->company['logo']);
        $drawing->setResizeProportional(true);
        $drawing->setHeight(76);
        $drawing->setCoordinates('A1');
        $drawing->setOffsetX(8);
        $drawing->setOffsetY(22);

        return [$drawing];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $dataEndRow = 6 + $this->orders->count();
                $summaryStartRow = $dataEndRow + 2;

                $lastColumn = $this->hideDate ? 'O' : 'P';

                $sheet->mergeCells('A1:B4');
                $sheet->mergeCells("C1:{$lastColumn}1");
                $sheet->mergeCells("C2:{$lastColumn}2");
                $sheet->mergeCells("C3:{$lastColumn}3");

                $sheet->setCellValue('C1', $this->company['name'] ?? 'Lavadero Brillante');
                $sheet->setCellValue('C2', ($this->company['nif'] ?? '') . ' | ' . ($this->company['address'] ?? '') . ' | ' . ($this->company['city'] ?? ''));
                $sheet->setCellValue('C3', 'Fecha: ' . $this->periodLabel);

                $this->formatReportSheet($sheet, $lastColumn, $dataEndRow);
                $sheet->getSheetView()->setZoomScale(90);

                $lastDataRow = max(7, $dataEndRow);
                $dateColumn = $this->hideDate ? null : 'A';
                $entryColumn = $this->hideDate ? 'A' : 'B';
                $exitColumn = $this->hideDate ? 'B' : 'C';
                $phoneColumn = $this->hideDate ? 'D' : 'E';
                $sheet->getStyle("{$phoneColumn}7:{$phoneColumn}{$lastDataRow}")
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                if ($dateColumn !== null) {
                    $sheet->getStyle("{$dateColumn}7:{$dateColumn}{$lastDataRow}")
                        ->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                }
                $sheet->getStyle("{$entryColumn}7:{$entryColumn}{$lastDataRow}")->getNumberFormat()->setFormatCode('hh:mm');
                $sheet->getStyle("{$exitColumn}7:{$exitColumn}{$lastDataRow}")->getNumberFormat()->setFormatCode('hh:mm');

                $sheet->mergeCells("A{$summaryStartRow}:{$lastColumn}{$summaryStartRow}");
                $sheet->setCellValue("A{$summaryStartRow}", 'RESUMEN DEL REPORTE');
                $sheet->getStyle("A{$summaryStartRow}:{$lastColumn}{$summaryStartRow}")->getFont()->setBold(true)->setSize(16);
                $sheet->getStyle("A{$summaryStartRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle("A{$summaryStartRow}:{$lastColumn}{$summaryStartRow}")->getFill()->setFillType(Fill::FILL_SOLID);
                $sheet->getStyle("A{$summaryStartRow}:{$lastColumn}{$summaryStartRow}")->getFill()->getStartColor()->setRGB('DBEAFE');
                $sheet->getRowDimension($summaryStartRow)->setRowHeight(30);

                $summaryRows = [
                    ['label' => 'Efectivo', 'value' => $this->summary['cash'] ?? 0],
                    ['label' => 'TPV', 'value' => $this->summary['card'] ?? 0],
                    ['label' => 'Transferencia', 'value' => $this->summary['transfer'] ?? 0],
                    ['label' => 'Otros gastos', 'value' => 0],
                    ['label' => $this->isDaily ? 'Total día' : 'Total facturado', 'value' => $this->summary['total'] ?? 0],
                    ['label' => 'Total órdenes', 'value' => $this->summary['orders'] ?? 0],
                ];

                $row = $summaryStartRow + 1;
                foreach ($summaryRows as $item) {
                    $sheet->mergeCells("A{$row}:E{$row}");
                    $sheet->mergeCells("F{$row}:{$lastColumn}{$row}");
                    $sheet->setCellValue("A{$row}", $item['label']);
                    $sheet->setCellValue("F{$row}", is_numeric($item['value'])
                        ? ($item['label'] === 'Total órdenes'
                            ? number_format((float) $item['value'], 0, ',', '.')
                            : number_format((float) $item['value'], 2, ',', '.') . ' €')
                        : $item['value']);

                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFont()->setBold(true)->setSize(16);
                    $sheet->getRowDimension($row)->setRowHeight(34);
                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getAlignment()
                        ->setVertical(Alignment::VERTICAL_CENTER)
                        ->setIndent(1);
                    $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getBorders()->getAllBorders()
                        ->setBorderStyle(Border::BORDER_THIN)
                        ->getColor()->setRGB('D1D5DB');

                    if ($item['label'] === 'Total órdenes') {
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()->setFillType(Fill::FILL_SOLID);
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()->getStartColor()->setRGB('DBEAFE');
                    } else {
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()->setFillType(Fill::FILL_SOLID);
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()->getStartColor()->setRGB('F8FAFC');
                    }

                    $row++;
                }

                // Observaciones fuera de la tabla filtrable, después del resumen.
                // Deja dos filas vacías entre el resumen de totales y el detalle.
                $detailsStartRow = $row + 3;
                $sheet->mergeCells("A{$detailsStartRow}:C{$detailsStartRow}");
                $sheet->setCellValue("A{$detailsStartRow}", 'NOMBRE');
                $observationsEndColumn = $this->hideDate ? 'G' : 'H';
                $sheet->mergeCells("D{$detailsStartRow}:{$observationsEndColumn}{$detailsStartRow}");
                $sheet->setCellValue("D{$detailsStartRow}", 'OBSERVACIONES');
                $sheet->getStyle("A{$detailsStartRow}:{$observationsEndColumn}{$detailsStartRow}")->getFont()
                    ->setBold(true)->setSize(16)->getColor()->setRGB('FFFFFF');
                $sheet->getStyle("A{$detailsStartRow}:{$observationsEndColumn}{$detailsStartRow}")->getFill()->setFillType(Fill::FILL_SOLID);
                $sheet->getStyle("A{$detailsStartRow}:{$observationsEndColumn}{$detailsStartRow}")->getFill()->getStartColor()->setRGB('000000');
                $sheet->getStyle("A{$detailsStartRow}:{$observationsEndColumn}{$detailsStartRow}")->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
                $sheet->getRowDimension($detailsStartRow)->setRowHeight(34);

                $detailsRow = $detailsStartRow + 1;
                foreach ($this->orders as $order) {
                    $name = optional($order->client)->name ?? '--';
                    $observations = trim((string) ($order->vehicle_notes ?? '')) ?: '--';
                    $sheet->mergeCells("A{$detailsRow}:C{$detailsRow}");
                    $sheet->setCellValue("A{$detailsRow}", $name);
                    $sheet->mergeCells("D{$detailsRow}:{$observationsEndColumn}{$detailsRow}");
                    $sheet->setCellValue("D{$detailsRow}", $observations);
                    $sheet->getStyle("A{$detailsRow}:{$observationsEndColumn}{$detailsRow}")->getBorders()->getAllBorders()
                        ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
                    $sheet->getStyle("A{$detailsRow}:{$observationsEndColumn}{$detailsRow}")->getFont()->setSize(16);
                    $sheet->getStyle("A{$detailsRow}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$detailsRow}:{$observationsEndColumn}{$detailsRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
                    $sheet->getStyle("A{$detailsRow}:{$observationsEndColumn}{$detailsRow}")->getAlignment()->setIndent(1);
                    $sheet->getRowDimension($detailsRow)->setRowHeight(48);
                    $detailsRow++;
                }

                // Horas de entrada y salida centradas.
                $hoursColumns = $this->hideDate ? 'A7:B' : 'B7:C';
                $sheet->getStyle($hoursColumns . max(7, $dataEndRow))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $ordersRow = $summaryStartRow + 6;
                $sheet->getStyle("A{$ordersRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("F{$ordersRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            },
        ];
    }

    public function columnWidths(): array
    {
        $widths = [
            21, // Fecha
            20, // Entrada
            16, // Salida
            60, // Nombre
            26, // Teléfono
            24, // Matrícula
            32, // Categoría
            16, // Flota
            80, // Servicios
            22, // Importe
            18, // IVA
            25, // Descuento
            32, // Estado de pago
            32, // Forma de pago
            24, // Estado
            22, // Total
        ];

        if ($this->hideDate) {
            array_shift($widths);
        }

        $columns = range('A', chr(ord('A') + count($widths) - 1));
        return array_combine($columns, $widths);
    }
}
