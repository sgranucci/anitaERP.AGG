<?php

declare(strict_types=1);

namespace App\Exports\Ventas;

use App\Services\Ventas\LibroViajantesReporteService;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Ventas\LibroViajantesReporteCacheSupport;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LibroViajantesListadoExport implements FromView, WithColumnFormatting, WithColumnWidths, WithEvents, WithStyles, WithTitle
{
    use Exportable;

    /** @var array<string, mixed> */
    private array $filtros = [];

    /** @var array<string, float|int> */
    private array $totales = [];

    private int $totalLineas = 0;

    private bool $hayFilaLogos = false;

    private int $filasMetaEncabezado = 2;

    private int $filaInicioMeta = 1;

    private int $filaCabecerasExcel = 2;

    private int $filaPrimeraDatosExcel = 3;

    /** @var list<string> */
    private array $rutasLogosExcel = [];

    /** @var list<int> */
    private array $filasCorteExcel = [];

    private string $colUltima = 'J';

    private string $titulo = 'Libro de viajantes - Ley 14546 Art.10';

    private string $subtitulo = '';

    public function __construct(
        private readonly LibroViajantesReporteService $reporteService,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function parametros(array $filtros, string $titulo = '', string $subtitulo = ''): self
    {
        $this->filtros = $filtros;
        if ($titulo !== '') {
            $this->titulo = $titulo;
        }
        $this->subtitulo = $subtitulo;

        return $this;
    }

    public function view(): View
    {
        $resultado = LibroViajantesReporteCacheSupport::recuperar($this->filtros);
        if ($resultado === null) {
            $resultado = $this->reporteService->generar($this->filtros);
            LibroViajantesReporteCacheSupport::guardar($this->filtros, $resultado);
        }
        $filas = $resultado['filas'];
        $this->totales = $resultado['totales'];
        $this->totalLineas = (int) ($this->totales['cantidad_detalle'] ?? 0);

        $this->rutasLogosExcel = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion(collect($filas));
        $this->hayFilaLogos = count($this->rutasLogosExcel) > 0;
        $this->filasMetaEncabezado = $this->contarFilasMetaEncabezado();
        $offsetLogo = $this->hayFilaLogos ? 1 : 0;
        $this->filaInicioMeta = $offsetLogo + 1;
        $this->filaCabecerasExcel = $offsetLogo + $this->filasMetaEncabezado + 1;
        $this->filaPrimeraDatosExcel = $this->filaCabecerasExcel + 1;

        $this->filasCorteExcel = [];
        $filaExcel = $this->filaPrimeraDatosExcel;
        foreach ($filas as $fila) {
            $tipo = (string) ($fila['tipo_fila'] ?? '');
            if (in_array($tipo, ['header_vendedor', 'header_seccion', 'subtotal_seccion', 'subtotal_vendedor', 'total_final'], true)) {
                $this->filasCorteExcel[] = $filaExcel;
            }
            $filaExcel++;
        }

        return view('exports.ventas.libroviajantesindex', [
            'filas' => $filas,
            'filtros' => $this->filtros,
            'titulo' => $this->titulo,
            'subtitulo' => $this->subtitulo,
            'totales' => $this->totales,
            'total_lineas' => $this->totalLineas,
            'reservarFilaLogoExcel' => $this->hayFilaLogos,
            'para_excel' => true,
            'para_pdf' => true,
            'puede_ver_venta' => false,
            'puede_ver_cliente' => false,
            'puede_ver_cobranza' => false,
            'puede_ver_vendedor' => false,
        ]);
    }

    public function columnFormats(): array
    {
        return [
            'F' => '#,##0.00',
            'G' => '#,##0.00',
            'H' => '#,##0.00',
            'I' => '#,##0.00',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 10,
            'C' => 32,
            'D' => 6,
            'E' => 16,
            'F' => 14,
            'G' => 14,
            'H' => 8,
            'I' => 14,
            'J' => 14,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [];
    }

    public function title(): string
    {
        return 'Libro viajantes';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $ultima = $this->colUltima;

                if ($this->hayFilaLogos) {
                    $sheet->getRowDimension(1)->setRowHeight(54);
                    $offsetX = 5;
                    foreach ($this->rutasLogosExcel as $rutaLogo) {
                        if (! is_file($rutaLogo)) {
                            continue;
                        }
                        $drawing = new Drawing;
                        $drawing->setPath($rutaLogo);
                        $drawing->setHeight(48);
                        $drawing->setCoordinates('A1');
                        $drawing->setOffsetX($offsetX);
                        $drawing->setOffsetY(4);
                        $drawing->setWorksheet($sheet);
                        $offsetX += 120;
                    }
                }

                for ($i = 0; $i < $this->filasMetaEncabezado; $i++) {
                    $fila = $this->filaInicioMeta + $i;
                    $sheet->mergeCells('A'.$fila.':'.$ultima.$fila);
                }

                $sheet->getStyle('A'.$this->filaInicioMeta)->getFont()->setName('Arial')->setSize(16)->setBold(true)->getColor()->setRGB('17202A');
                $sheet->getRowDimension($this->filaInicioMeta)->setRowHeight(28);

                for ($i = 1; $i < $this->filasMetaEncabezado; $i++) {
                    $fila = $this->filaInicioMeta + $i;
                    $sheet->getStyle('A'.$fila)->getFont()->setName('Arial')->setSize(10)->setBold(true)->getColor()->setRGB('444444');
                    $sheet->getStyle('A'.$fila)->getAlignment()->setWrapText(true);
                    $sheet->getRowDimension($fila)->setRowHeight($i === 2 ? 42 : 18);
                }

                $rangoCab = 'A'.$this->filaCabecerasExcel.':'.$ultima.$this->filaCabecerasExcel;
                $sheet->getStyle($rangoCab)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('85C1E9');
                $sheet->getStyle($rangoCab)->getFont()->setName('Arial')->setSize(11)->setBold(true)->getColor()->setRGB('17202A');
                $sheet->freezePane('A'.$this->filaPrimeraDatosExcel);

                $ultimaFila = $sheet->getHighestRow();
                if ($ultimaFila >= $this->filaPrimeraDatosExcel) {
                    foreach (['F', 'G', 'H', 'I'] as $col) {
                        $rango = $col.$this->filaPrimeraDatosExcel.':'.$col.$ultimaFila;
                        $sheet->getStyle($rango)->getNumberFormat()->setFormatCode('#,##0.00');
                        $sheet->getStyle($rango)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        for ($r = $this->filaPrimeraDatosExcel; $r <= $ultimaFila; $r++) {
                            $val = $sheet->getCell($col.$r)->getValue();
                            if ($val === null || $val === '') {
                                continue;
                            }
                            if (! is_numeric($val)) {
                                continue;
                            }
                            $sheet->setCellValueExplicit($col.$r, (float) $val, DataType::TYPE_NUMERIC);
                        }
                    }
                }

                foreach ($this->filasCorteExcel as $filaCorte) {
                    $sheet->getStyle('A'.$filaCorte.':'.$ultima.$filaCorte)->getFont()->setBold(true);
                    $sheet->getStyle('A'.$filaCorte.':'.$ultima.$filaCorte)->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('D6EAF8');
                }
            },
        ];
    }

    private function contarFilasMetaEncabezado(): int
    {
        $filasMeta = 2;
        if (trim($this->subtitulo) !== '') {
            $filasMeta++;
        }
        if ($this->totales !== []) {
            $filasMeta++;
        }
        if ($this->totalLineas > 0) {
            $filasMeta++;
        }

        return $filasMeta;
    }
}
