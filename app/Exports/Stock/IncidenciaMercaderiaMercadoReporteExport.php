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

class IncidenciaMercaderiaMercadoReporteExport implements FromView, WithEvents, WithTitle
{
    use Exportable;

    private int $filaCabecerasExcel = 5;

    private int $filaPrimeraDatosExcel = 6;

    private int $filaUltimaDatosExcel = 6;

    private int $cantidadColumnas = 4;

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  list<array<string, mixed>>  $columnas
     * @param  array<string, mixed>  $totales
     */
    public function __construct(
        private array $filas,
        private array $columnas,
        private string $titulo,
        private string $subtitulo = '',
        private array $totales = [],
    ) {}

    public function view(): \Illuminate\Contracts\View\View
    {
        $pares = 1;
        if ($this->filas !== []) {
            $pares = max(1, count($this->filas[0]['celdas'] ?? []));
        } elseif (count($this->columnas) > 1 || (($this->columnas[0]['nombre'] ?? '') !== '')) {
            $pares = count($this->columnas) + 1;
        }
        $this->cantidadColumnas = 2 + ($pares * 2);

        $this->filaCabecerasExcel = 5;
        $this->filaPrimeraDatosExcel = 6;
        $this->filaUltimaDatosExcel = max(6, 5 + count($this->filas));

        return view('exports.stock.incidencia_mercaderia_mercadoindex', [
            'filas' => $this->filas,
            'columnas' => $this->columnas,
            'titulo' => $this->titulo,
            'subtitulo' => $this->subtitulo,
            'totales' => $this->totales,
        ]);
    }

    public function title(): string
    {
        return 'Incidencia';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                /** @var Worksheet $sheet */
                $sheet = $event->sheet->getDelegate();
                $ultima = $this->columnaExcel($this->cantidadColumnas);
                $cab = $this->filaCabecerasExcel;
                $datos = $this->filaPrimeraDatosExcel;
                $fin = max($datos, $datos + count($this->filas) - 1);
                $this->filaUltimaDatosExcel = $fin;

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

                $sheet->getColumnDimension('A')->setWidth(16);
                $sheet->getColumnDimension('B')->setWidth(36);
                for ($i = 3; $i <= $this->cantidadColumnas; $i++) {
                    $sheet->getColumnDimension($this->columnaExcel($i))->setWidth(12);
                }

                if ($fin >= $datos) {
                    $sheet->getStyle('A'.$datos.':A'.$fin)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                    for ($c = 3; $c <= $this->cantidadColumnas; $c++) {
                        $col = $this->columnaExcel($c);
                        $esPorc = ($c % 2) === 0;
                        $sheet->getStyle($col.$datos.':'.$col.$fin)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        for ($r = $datos; $r <= $fin; $r++) {
                            $valor = $sheet->getCell($col.$r)->getValue();
                            if ($valor === null || $valor === '') {
                                continue;
                            }
                            if (is_numeric($valor)) {
                                $sheet->getCell($col.$r)->setValueExplicit((float) $valor, DataType::TYPE_NUMERIC);
                            }
                        }
                        $sheet->getStyle($col.$datos.':'.$col.$fin)->getNumberFormat()
                            ->setFormatCode($esPorc ? '0"%"' : '#,##0');
                    }
                }
            },
        ];
    }

    private function columnaExcel(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $n--;
            $s = chr(65 + ($n % 26)).$s;
            $n = intdiv($n, 26);
        }

        return $s;
    }
}
