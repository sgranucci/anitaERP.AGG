<?php

namespace App\Exports\Stock;

use App\Support\Configuracion\EmpresaLogoArchivo;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StkmovIntAgrupacionReporteExport implements FromView, WithEvents, WithTitle
{
    use Exportable;

    private const COL_ULTIMA = 'H';

    /** @var array<int, string> */
    private array $filasCorteExcel = [];

    private int $filaCabecerasExcel = 5;

    private int $filaPrimeraDatosExcel = 6;

    private int $filaUltimaDatosExcel = 6;

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  array<string, mixed>  $totales
     */
    public function __construct(
        private array $filas,
        private string $titulo,
        private string $subtitulo = '',
        private array $totales = [],
    ) {}

    public function view(): \Illuminate\Contracts\View\View
    {
        $this->filaCabecerasExcel = 5;
        $this->filaPrimeraDatosExcel = 6;
        $this->filasCorteExcel = [];
        $n = $this->filaPrimeraDatosExcel;
        foreach ($this->filas as $fila) {
            $tipo = (string) ($fila['tipo'] ?? '');
            if (in_array($tipo, ['grupo', 'total_grupo', 'total'], true)) {
                $this->filasCorteExcel[$n] = $tipo;
            }
            $n++;
        }
        $this->filaUltimaDatosExcel = max($this->filaPrimeraDatosExcel, $n - 1);

        return view('exports.stock.stkmov_int_agrupacion_reporteindex', [
            'filas' => $this->filas,
            'titulo' => $this->titulo,
            'subtitulo' => $this->subtitulo,
            'totales' => $this->totales,
        ]);
    }

    public function title(): string
    {
        return 'Kilos vendidos';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                /** @var Worksheet $sheet */
                $sheet = $event->sheet->getDelegate();
                $ultima = self::COL_ULTIMA;
                $cab = $this->filaCabecerasExcel;
                $datos = $this->filaPrimeraDatosExcel;
                $fin = $this->filaUltimaDatosExcel;

                foreach (EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion([]) as $i => $ruta) {
                    $drawing = new Drawing;
                    $drawing->setPath($ruta);
                    $drawing->setHeight(48);
                    $drawing->setCoordinates('A1');
                    $drawing->setOffsetX(8 + ($i * 120));
                    $drawing->setWorksheet($sheet);
                }
                $sheet->getRowDimension(1)->setRowHeight(54);

                foreach (['A2', 'A3', 'A4'] as $celda) {
                    $sheet->mergeCells($celda.':'.$ultima.substr($celda, 1));
                }
                $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(16)->setName('Arial')->getColor()->setRGB('17202A');
                $sheet->getStyle('A3:A4')->getFont()->setBold(true)->setSize(10)->setName('Arial')->getColor()->setRGB('444444');
                $sheet->getRowDimension(2)->setRowHeight(28);
                $sheet->getRowDimension(4)->setRowHeight(32);
                $sheet->getStyle('A4')->getAlignment()->setWrapText(true);

                $sheet->getStyle('A'.$cab.':'.$ultima.$cab)->applyFromArray([
                    'font' => ['bold' => true, 'name' => 'Arial', 'size' => 11, 'color' => ['rgb' => '17202A']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '85C1E9']],
                ]);
                $sheet->freezePane('A'.$datos);

                $anchos = ['A' => 28, 'B' => 18, 'C' => 36, 'D' => 14, 'E' => 14, 'F' => 14, 'G' => 14, 'H' => 18];
                foreach ($anchos as $col => $ancho) {
                    $sheet->getColumnDimension($col)->setWidth($ancho);
                }

                if ($fin >= $datos) {
                    $sheet->getStyle('B'.$datos.':B'.$fin)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                    foreach (['D'] as $col) {
                        $sheet->getStyle($col.$datos.':'.$col.$fin)->getNumberFormat()->setFormatCode('#,##0.00');
                        $sheet->getStyle($col.$datos.':'.$col.$fin)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        for ($r = $datos; $r <= $fin; $r++) {
                            $valor = $sheet->getCell($col.$r)->getValue();
                            if ($valor === null || $valor === '') {
                                continue;
                            }
                            $sheet->getCell($col.$r)->setValueExplicit((float) $valor, DataType::TYPE_NUMERIC);
                        }
                    }
                    foreach (['E', 'F', 'G'] as $col) {
                        $sheet->getStyle($col.$datos.':'.$col.$fin)->getNumberFormat()->setFormatCode('#,##0.0000');
                        $sheet->getStyle($col.$datos.':'.$col.$fin)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        for ($r = $datos; $r <= $fin; $r++) {
                            $valor = $sheet->getCell($col.$r)->getValue();
                            if ($valor === null || $valor === '') {
                                continue;
                            }
                            $sheet->getCell($col.$r)->setValueExplicit((float) $valor, DataType::TYPE_NUMERIC);
                        }
                    }
                }

                foreach ($this->filasCorteExcel as $fila => $tipo) {
                    $color = $tipo === 'total' ? 'AED6F1' : 'D6EAF8';
                    $sheet->getStyle('A'.$fila.':'.$ultima.$fila)->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                    ]);
                }
            },
        ];
    }
}
