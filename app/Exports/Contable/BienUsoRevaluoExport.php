<?php

declare(strict_types=1);

namespace App\Exports\Contable;

use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Contable\BienUsoRevaluoColumnas;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class BienUsoRevaluoExport implements FromView, WithColumnFormatting, WithColumnWidths, WithEvents, WithTitle
{
    use Exportable;

    /** Título, generado, filtros y contador. */
    private const FILAS_META = 4;

    /** @var list<array{key: string, label: string, tipo: string, total: bool, ancho: int}> */
    private array $columnas;

    /** @var list<string> */
    private array $rutasLogosExcel = [];

    private bool $hayFilaLogos = false;

    /**
     * @param  array{filas: list<array<string, mixed>>, totales: array<string, float>, meta?: array<string, mixed>}  $resultado
     * @param  array<string, mixed>  $filtros
     */
    public function __construct(
        private readonly array $resultado,
        private readonly array $filtros,
    ) {
        $this->columnas = BienUsoRevaluoColumnas::definiciones();
    }

    public function view(): View
    {
        $filas = $this->resultado['filas'] ?? [];
        $this->rutasLogosExcel = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion(
            collect($filas)->map(fn ($f) => (object) ['nombreempresa' => $f['nombre_empresa'] ?? ''])
        );
        $this->hayFilaLogos = count($this->rutasLogosExcel) > 0;

        return view('exports.contable.bien_uso_revaluoindex', [
            'columnas' => $this->columnas,
            'filas' => $filas,
            'totales' => $this->resultado['totales'] ?? [],
            'subtitulo' => BienUsoRevaluoColumnas::subtitulo($this->resultado['meta'] ?? []),
            'reservarFilaLogoExcel' => $this->hayFilaLogos,
        ]);
    }

    public function title(): string
    {
        return 'Revalúo bienes de uso';
    }

    public function columnWidths(): array
    {
        $anchos = [];
        foreach ($this->columnas as $idx => $col) {
            $anchos[Coordinate::stringFromColumnIndex($idx + 1)] = $col['ancho'];
        }

        return $anchos;
    }

    public function columnFormats(): array
    {
        $formatos = [];
        foreach ($this->columnas as $idx => $col) {
            $letra = Coordinate::stringFromColumnIndex($idx + 1);
            $formatos[$letra] = match ($col['tipo']) {
                BienUsoRevaluoColumnas::IMPORTE => '#,##0.00',
                BienUsoRevaluoColumnas::COEFICIENTE => '#,##0.000',
                BienUsoRevaluoColumnas::ENTERO => '0',
                default => NumberFormat::FORMAT_TEXT,
            };
        }

        return $formatos;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $colUltima = Coordinate::stringFromColumnIndex(count($this->columnas));
                $offsetLogo = $this->hayFilaLogos ? 1 : 0;
                $filaTitulo = $offsetLogo + 1;
                $filaCabecera = $offsetLogo + self::FILAS_META + 1;
                $filaPrimeraDatos = $filaCabecera + 1;
                $filaUltima = $sheet->getHighestRow();

                if ($this->hayFilaLogos) {
                    $sheet->getRowDimension(1)->setRowHeight(54);
                    foreach ($this->rutasLogosExcel as $idx => $ruta) {
                        if (! is_string($ruta) || ! is_readable($ruta)) {
                            continue;
                        }
                        $drawing = new Drawing;
                        $drawing->setName('Logo');
                        $drawing->setPath($ruta);
                        $drawing->setResizeProportional(true);
                        $drawing->setHeight(46);
                        $drawing->setCoordinates('A1');
                        $drawing->setOffsetX(6 + $idx * 160);
                        $drawing->setOffsetY(4);
                        $drawing->setWorksheet($sheet);
                    }
                }

                for ($fila = $filaTitulo; $fila < $filaCabecera; $fila++) {
                    $sheet->mergeCells('A'.$fila.':'.$colUltima.$fila);
                    $sheet->getStyle('A'.$fila)->applyFromArray([
                        'font' => ['bold' => true, 'name' => 'Arial', 'size' => 10, 'color' => ['rgb' => '444444']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                }
                $sheet->getRowDimension($filaTitulo)->setRowHeight(28);
                $sheet->getStyle('A'.$filaTitulo)->getFont()
                    ->setSize(16)->setBold(true)->getColor()->setRGB('17202A');

                $sheet->getStyle('A'.$filaCabecera.':'.$colUltima.$filaCabecera)->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '85C1E9']],
                    'font' => ['bold' => true, 'color' => ['rgb' => '17202A'], 'name' => 'Arial', 'size' => 11],
                    'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->freezePane('C'.$filaPrimeraDatos);

                if ($filaUltima >= $filaPrimeraDatos) {
                    foreach ($this->columnas as $idx => $col) {
                        if (! BienUsoRevaluoColumnas::esNumerica($col['tipo'])) {
                            continue;
                        }
                        $letra = Coordinate::stringFromColumnIndex($idx + 1);
                        $rango = $letra.$filaPrimeraDatos.':'.$letra.$filaUltima;
                        $sheet->getStyle($rango)->getNumberFormat()->setFormatCode($this->columnFormats()[$letra]);
                        $sheet->getStyle($rango)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }

                    if (! empty($this->resultado['totales'])) {
                        $sheet->getStyle('A'.$filaUltima.':'.$colUltima.$filaUltima)->applyFromArray([
                            'font' => ['bold' => true],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'AED6F1']],
                        ]);
                    }
                }
            },
        ];
    }
}
