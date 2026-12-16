<?php

namespace Tests\Feature;

use App\Exports\ReportClientsExport;
use App\Exports\ReportSalesExport;
use App\Models\Order;
use App\Services\OrderReportService;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

class ReportSheetStyleTest extends TestCase
{
    public function test_exported_report_layouts(): void
    {
        $client = (object) ['name' => 'Ana', 'phone' => '600000001', 'fleet' => 0, 'last_order_date' => null];
        $order = (new Order)->setRelation('client', $client)
            ->setRelation('user', (object) ['name' => 'Operador'])
            ->setRelation('vehicleType', null)
            ->setRelation('payments', collect())
            ->setRelation('services', collect());
        $order->vehicle_notes = 'Prueba';
        $service = new OrderReportService([], [], []);
        $exports = [
            'H' => new ReportClientsExport(collect([$client]), [], 'Hoy'),
            'P' => new ReportSalesExport(collect([$order]), $service, [], 'Hoy'),
            'O' => new ReportSalesExport(collect([$order]), $service, [], 'Hoy', [], true, true),
        ];

        foreach ($exports as $last => $export) {
            $file = tempnam(sys_get_temp_dir(), 'report');
            try {
                file_put_contents($file, Excel::raw($export, 'Xlsx'));
                $sheet = (new Xlsx)->load($file)->getActiveSheet();
            } finally {
                unlink($file);
            }

            foreach (['C1', 'C2', 'C3'] as $cell) {
                $style = $sheet->getStyle($cell);
                $this->assertTrue($style->getFont()->getBold());
                $this->assertEquals(16, $style->getFont()->getSize());
                $this->assertSame('center', $style->getAlignment()->getHorizontal());
            }
            foreach (range('A', $last) as $column) {
                $this->assertSame('center', $sheet->getStyle($column.'6')->getAlignment()->getHorizontal());
                $this->assertEquals(16, $sheet->getStyle($column.'7')->getFont()->getSize());
            }
            $this->assertGreaterThan(30, $sheet->getRowDimension(7)->getRowHeight());
            if ($last === 'H') {
                $this->assertSame('left', $sheet->getStyle('B7')->getAlignment()->getHorizontal());
                $this->assertGreaterThan(16, $sheet->getColumnDimension('G')->getWidth());
                continue;
            }

            [$name, $phone] = $last === 'P' ? ['D', 'E'] : ['C', 'D'];
            $this->assertGreaterThan(44, $sheet->getColumnDimension($name)->getWidth());
            $this->assertSame('left', $sheet->getStyle($phone.'7')->getAlignment()->getHorizontal());
            $this->assertSame('center', $sheet->getStyle('A9')->getAlignment()->getHorizontal());
            $this->assertSame('right', $sheet->getStyle('A15')->getAlignment()->getHorizontal());
            $this->assertSame('Ana', $sheet->getCell('A20')->getValue());
            $this->assertSame('Prueba', $sheet->getCell('D20')->getValue());
            foreach (['A9', 'A19', 'D19', 'A20', 'D20'] as $cell) {
                $this->assertEquals(16, $sheet->getStyle($cell)->getFont()->getSize());
            }
        }
    }
}
