<?php

namespace App\Exports\Ventas;

use App\Services\Ventas\EstadisticaVentasLineaArticulosReporteService;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Export\ExcelFormatoNumero;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EstadisticaVentasLineaArticulosExport implements FromView, ShouldAutoSize, WithColumnFormatting, WithColumnWidths, WithEvents, WithStyles, WithTitle
{
    use Exportable;

    private const COL_ULTIMA = 'F';

    /** @var array<string, mixed> */
    private array $filtros = [];

    private string $titulo = 'Estadística de ventas por línea y artículos';

    private string $subtitulo = '';

    private string $empresaNombre = '';

    private bool $esCsv = false;

    private bool $hayFilaLogos = false;

    private int $filaCabecerasExcel = 4;

    private int $filaPrimeraDatosExcel = 5;

    private int $filaTituloExcel = 2;

    /** @var list<string> */
    private array $rutasLogosExcel = [];

    /** @var list<int> */
    private array $filasCorteExcel = [];

    /** @var array<string, mixed> */
    private array $resultado = [];

    public function __construct(
        private readonly EstadisticaVentasLineaArticulosReporteService $reporteService,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function parametros(array $filtros, string $titulo, string $subtitulo, string $empresaNombre = '', bool $esCsv = false): self
    {
        $this->filtros = $filtros;
        $this->titulo = $titulo;
        $this->subtitulo = $subtitulo;
        $this->empresaNombre = trim($empresaNombre);
        $this->esCsv = $esCsv;

        return $this;
    }

    public function view(): View
    {
        $this->resultado = $this->reporteService->generar($this->filtros);
        $nombresEmpresa = $this->resultado['nombres_empresa'] ?? [];
        if ($nombresEmpresa === [] && $this->empresaNombre !== '') {
            $nombresEmpresa = [$this->empresaNombre];
        }
        $coleccionLogo = collect(array_map(
            static fn (string $nombre) => (object) ['nombreempresa' => $nombre],
            $nombresEmpresa,
        ));
        $this->rutasLogosExcel = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion($coleccionLogo);
        $this->hayFilaLogos = count($this->rutasLogosExcel) > 0;

        $filasMeta = 2; // título + generado
        if (trim($this->subtitulo) !== '') {
            $filasMeta++;
        }

        $this->filaTituloExcel = $this->hayFilaLogos ? 2 : 1;
        $this->filaCabecerasExcel = $this->filaTituloExcel + $filasMeta;
        $this->filaPrimeraDatosExcel = $this->filaCabecerasExcel + 1;

        $this->filasCorteExcel = [];
        $filaExcel = $this->filaPrimeraDatosExcel;
        foreach ($this->resultado['filas'] ?? [] as $fila) {
            $tipo = (string) ($fila['tipo_fila'] ?? 'detalle');
            if (in_array($tipo, ['subtotal_linea', 'total_origen', 'total_final', 'header_origen'], true)) {
                $this->filasCorteExcel[] = $filaExcel;
            }
            $filaExcel++;
        }

        return view('exports.ventas.estadistica_ventas_linea_articulosindex', [
            'resultado' => $this->resultado,
            'titulo' => $this->titulo,
            'subtitulo' => $this->subtitulo,
            'reservarFilaLogoExcel' => $this->hayFilaLogos,
            'esExcel' => true,
            'formatoNumero' => $this->formatoNumeroEfectivo(),
        ]);
    }

    private function formatoNumeroEfectivo(): string
    {
        $global = ExcelFormatoNumero::preferenciaGlobal();

        return $this->esCsv ? ExcelFormatoNumero::paraCsv($global) : $global;
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_TEXT,
            'E' => '#,##0.00',
            'F' => '#,##0.00',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 28,
            'C' => 16,
            'D' => 36,
            'E' => 12,
            'F' => 16,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            $this->filaCabecerasExcel => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => '17202A'],
                    'size' => 11,
                    'name' => 'Arial',
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'color' => ['rgb' => '85C1E9'],
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $colUltima = self::COL_ULTIMA;

                if ($this->hayFilaLogos && count($this->rutasLogosExcel) > 0) {
                    $sheet->getRowDimension(1)->setRowHeight(54);
                    $offsetXp = 6;
                    foreach ($this->rutasLogosExcel as $idx => $ruta) {
                        if (! is_string($ruta) || ! is_readable($ruta)) {
                            continue;
                        }
                        $drawing = new Drawing;
                        $drawing->setPath($ruta);
                        $drawing->setResizeProportional(true);
                        $drawing->setHeight(46);
                        $drawing->setCoordinates('A1');
                        $drawing->setOffsetX($offsetXp + $idx * 160);
                        $drawing->setOffsetY(4);
                        $drawing->setWorksheet($sheet);
                    }
                }

                $filaTit = $this->filaTituloExcel;
                $sheet->mergeCells('A'.$filaTit.':'.$colUltima.$filaTit);
                $sheet->getStyle('A'.$filaTit.':'.$colUltima.$filaTit)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16, 'name' => 'Arial', 'color' => ['rgb' => '17202A']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension($filaTit)->setRowHeight(28);

                $filaGen = $filaTit + 1;
                $sheet->mergeCells('A'.$filaGen.':'.$colUltima.$filaGen);
                $sheet->getStyle('A'.$filaGen)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'name' => 'Arial', 'color' => ['rgb' => '444444']],
                ]);

                if (trim($this->subtitulo) !== '') {
                    $filaSub = $filaGen + 1;
                    $sheet->mergeCells('A'.$filaSub.':'.$colUltima.$filaSub);
                    $sheet->getStyle('A'.$filaSub)->applyFromArray([
                        'font' => ['bold' => true, 'size' => 10, 'name' => 'Arial', 'color' => ['rgb' => '444444']],
                        'alignment' => ['wrapText' => true],
                    ]);
                    $sheet->getRowDimension($filaSub)->setRowHeight(42);
                }

                $numFilas = count($this->resultado['filas'] ?? []);
                $filaUltima = $this->filaPrimeraDatosExcel + max(0, $numFilas - 1);
                if ($numFilas > 0) {
                    for ($r = $this->filaPrimeraDatosExcel; $r <= $filaUltima; $r++) {
                        foreach (['E', 'F'] as $col) {
                            $raw = $sheet->getCell($col.$r)->getValue();
                            if ($raw === null || $raw === '') {
                                continue;
                            }
                            if (! is_numeric($raw)) {
                                continue;
                            }
                            $sheet->getCell($col.$r)->setValueExplicit((float) $raw, DataType::TYPE_NUMERIC);
                        }
                    }
                    $sheet->getStyle('E'.$this->filaPrimeraDatosExcel.':'.$colUltima.$filaUltima)->applyFromArray([
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                        'numberFormat' => ['formatCode' => '#,##0.00'],
                    ]);
                }

                foreach ($this->filasCorteExcel as $filaCorte) {
                    $sheet->getStyle('A'.$filaCorte.':'.$colUltima.$filaCorte)->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'color' => ['rgb' => 'D6EAF8'],
                        ],
                    ]);
                }

                $sheet->freezePane('A'.$this->filaPrimeraDatosExcel);
            },
        ];
    }

    public function title(): string
    {
        return 'Estadística ventas';
    }
}
