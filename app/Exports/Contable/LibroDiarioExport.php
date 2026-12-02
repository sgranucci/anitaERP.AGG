<?php

declare(strict_types=1);

namespace App\Exports\Contable;

use App\Services\Contable\LibroDiarioReporteService;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Contable\LibroDiario\LibroDiarioListadoFiltros;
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

class LibroDiarioExport implements FromView, WithColumnFormatting, WithColumnWidths, WithEvents, WithStyles, WithTitle
{
    use Exportable;

    /** @var array<string, mixed> */
    private array $filtros = [];

    private ?array $resultado = null;

    private bool $hayFilaLogos = false;

    private int $filaInicioMeta = 1;

    private int $filasMeta = 2;

    private int $filaCabecerasExcel = 2;

    private int $filaPrimeraDatosExcel = 3;

    /** @var list<string> */
    private array $rutasLogosExcel = [];

    /** @var list<int> */
    private array $filasCabeceraAsiento = [];

    /** @var list<int> */
    private array $filasTotalesAsiento = [];

    /** @var list<int> */
    private array $filasImporte = [];

    public function __construct(
        private readonly LibroDiarioReporteService $reporteService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, mixed>|null  $resultado
     */
    public function parametros(array $filtros, ?array $resultado = null): self
    {
        $this->filtros = $filtros;
        $this->resultado = $resultado;

        return $this;
    }

    public function view(): View
    {
        $resultado = $this->resultado ?? $this->reporteService->generarDesdeFiltros($this->filtros);
        $this->resultado = $resultado;

        $filasPlanas = $this->aplanar($resultado['bloques'] ?? []);
        $coleccion = collect($filasPlanas)->map(fn ($f) => (object) $f);
        $this->rutasLogosExcel = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion($coleccion);
        $this->hayFilaLogos = count($this->rutasLogosExcel) > 0;

        $subtitulo = (string) ($resultado['subtitulo'] ?? '');
        $this->filasMeta = 2;
        if (trim($subtitulo) !== '') {
            $this->filasMeta++;
        }
        $totales = $resultado['totales'] ?? [];
        if ($totales !== []) {
            $this->filasMeta++;
        }

        $offsetLogo = $this->hayFilaLogos ? 1 : 0;
        $this->filaInicioMeta = $offsetLogo + 1;
        $this->filaCabecerasExcel = $offsetLogo + $this->filasMeta + 1;
        $this->filaPrimeraDatosExcel = $this->filaCabecerasExcel + 1;

        $this->filasCabeceraAsiento = [];
        $this->filasTotalesAsiento = [];
        $this->filasImporte = [];
        $filaExcel = $this->filaPrimeraDatosExcel;
        foreach ($filasPlanas as $fila) {
            $tipo = $fila['tipo_fila'] ?? 'linea';
            if ($tipo === 'cabecera') {
                $this->filasCabeceraAsiento[] = $filaExcel;
            } elseif ($tipo === 'total') {
                $this->filasTotalesAsiento[] = $filaExcel;
                $this->filasImporte[] = $filaExcel;
            } elseif ($tipo === 'linea') {
                $this->filasImporte[] = $filaExcel;
            }
            $filaExcel++;
        }

        $titulo = (($this->filtros['tipo_informe'] ?? '') === LibroDiarioListadoFiltros::TIPO_DEFINITIVO)
            ? 'Libro Diario'
            : 'Asientos Borrador';

        return view('exports.contable.librodiarioindex', [
            'filas' => $filasPlanas,
            'titulo' => $titulo,
            'subtitulo' => $subtitulo,
            'totales' => $totales,
            'hayFilaLogos' => $this->hayFilaLogos,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $bloques
     * @return list<array<string, mixed>>
     */
    private function aplanar(array $bloques): array
    {
        $out = [];
        foreach ($bloques as $bloque) {
            if (($bloque['tipo'] ?? '') === 'header_empresa') {
                $out[] = [
                    'tipo_fila' => 'cabecera',
                    'nombreempresa' => (string) ($bloque['nombreempresa'] ?? ''),
                    'nro' => (string) ($bloque['nombreempresa'] ?? 'Empresa'),
                    'fecha' => '',
                    'codigo_cuenta' => '',
                    'nombre_cuenta' => '',
                    'debe' => null,
                    'haber' => null,
                    'descripcion' => '',
                    'comprobante' => '',
                    'moneda' => '',
                ];
                continue;
            }
            $nro = (int) ($bloque['nro_visual'] ?? 0);
            $fisico = (int) ($bloque['numero_fisico'] ?? 0);
            $nroTxt = ! empty($bloque['mostrar_fisico_entre_parentesis'])
                ? $nro.' ('.$fisico.')'
                : (string) $nro;
            if (! empty($bloque['virtual'])) {
                $nroTxt .= ' · '.($bloque['titulo_extra'] ?? 'Resumen');
            }
            $out[] = [
                'tipo_fila' => 'cabecera',
                'nombreempresa' => (string) ($bloque['nombreempresa'] ?? ''),
                'nro' => $nroTxt,
                'fecha' => $this->reporteService->formatearFechaVisual((string) ($bloque['fecha'] ?? '')),
                'codigo_cuenta' => '',
                'nombre_cuenta' => '',
                'debe' => null,
                'haber' => null,
                'descripcion' => (string) ($bloque['observacion'] ?? ''),
                'comprobante' => '',
                'moneda' => '',
            ];
            foreach ($bloque['lineas'] ?? [] as $linea) {
                $out[] = [
                    'tipo_fila' => 'linea',
                    'nombreempresa' => (string) ($bloque['nombreempresa'] ?? ''),
                    'nro' => '',
                    'fecha' => '',
                    'codigo_cuenta' => (string) ($linea['codigo_cuenta'] ?? ''),
                    'nombre_cuenta' => (string) ($linea['nombre_cuenta'] ?? ''),
                    'debe' => (float) ($linea['debe'] ?? 0) > 0 ? (float) $linea['debe'] : null,
                    'haber' => (float) ($linea['haber'] ?? 0) > 0 ? (float) $linea['haber'] : null,
                    'descripcion' => (string) ($linea['descripcion'] ?? ''),
                    'comprobante' => (string) ($linea['comprobante'] ?? ''),
                    'moneda' => (string) ($linea['abreviatura_moneda'] ?? ''),
                ];
            }
            $out[] = [
                'tipo_fila' => 'total',
                'nombreempresa' => (string) ($bloque['nombreempresa'] ?? ''),
                'nro' => 'Total '.$nro,
                'fecha' => '',
                'codigo_cuenta' => '',
                'nombre_cuenta' => '',
                'debe' => (float) ($bloque['total_debe'] ?? 0),
                'haber' => (float) ($bloque['total_haber'] ?? 0),
                'descripcion' => 'Moneda: '.((string) ($bloque['abreviatura_moneda'] ?? ''))
                    .'  Cotización: '.number_format((float) ($bloque['cotizacion'] ?? 1), 4, '.', ''),
                'comprobante' => '',
                'moneda' => (string) ($bloque['abreviatura_moneda'] ?? ''),
            ];
        }

        return $out;
    }

    public function title(): string
    {
        return 'Libro diario';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 18,
            'B' => 12,
            'C' => 14,
            'D' => 32,
            'E' => 14,
            'F' => 14,
            'G' => 36,
            'H' => 16,
            'I' => 10,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'E' => '#,##0.00',
            'F' => '#,##0.00',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $colUltima = 'I';

                if ($this->hayFilaLogos) {
                    $sheet->getRowDimension(1)->setRowHeight(54);
                    $offsetX = 5;
                    foreach ($this->rutasLogosExcel as $ruta) {
                        if (! is_readable($ruta)) {
                            continue;
                        }
                        $drawing = new Drawing;
                        $drawing->setPath($ruta);
                        $drawing->setHeight(48);
                        $drawing->setCoordinates('A1');
                        $drawing->setOffsetX($offsetX);
                        $drawing->setWorksheet($sheet);
                        $offsetX += 120;
                    }
                }

                for ($i = 0; $i < $this->filasMeta; $i++) {
                    $fila = $this->filaInicioMeta + $i;
                    $sheet->mergeCells('A'.$fila.':'.$colUltima.$fila);
                }
                $sheet->getStyle('A'.$this->filaInicioMeta)->getFont()->setName('Arial')->setSize(16)->setBold(true);
                $sheet->getStyle('A'.$this->filaInicioMeta)->getFont()->getColor()->setRGB('17202A');
                $sheet->getRowDimension($this->filaInicioMeta)->setRowHeight(28);

                $thead = 'A'.$this->filaCabecerasExcel.':'.$colUltima.$this->filaCabecerasExcel;
                $sheet->getStyle($thead)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('85C1E9');
                $sheet->getStyle($thead)->getFont()->setName('Arial')->setSize(11)->setBold(true)->getColor()->setRGB('17202A');
                $sheet->freezePane('A'.$this->filaPrimeraDatosExcel);

                foreach ($this->filasCabeceraAsiento as $fila) {
                    $sheet->getStyle('A'.$fila.':'.$colUltima.$fila)->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D6EAF8');
                    $sheet->getStyle('A'.$fila.':'.$colUltima.$fila)->getFont()->setBold(true);
                }
                foreach ($this->filasTotalesAsiento as $fila) {
                    $sheet->getStyle('A'.$fila.':'.$colUltima.$fila)->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('AED6F1');
                    $sheet->getStyle('A'.$fila.':'.$colUltima.$fila)->getFont()->setBold(true);
                }
                foreach ($this->filasImporte as $fila) {
                    foreach (['E', 'F'] as $col) {
                        $cell = $sheet->getCell($col.$fila);
                        $valor = $cell->getValue();
                        if ($valor === null || $valor === '') {
                            continue;
                        }
                        $cell->setValueExplicit((float) $valor, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($col.$fila)->getNumberFormat()->setFormatCode('#,##0.00');
                        $sheet->getStyle($col.$fila)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }
                }
            },
        ];
    }
}
