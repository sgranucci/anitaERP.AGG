<?php

namespace App\Exports\Caja;

use App\Support\Configuracion\EmpresaLogoArchivo;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class TesoreriaCrownMesaFillCreditExport implements FromView, WithColumnWidths, WithEvents
{
    use Exportable;

    private int $filaCabecerasExcel = 4;

    private int $filaPrimeraDatosExcel = 5;

    private int $filasMeta = 2;

    private int $offsetLogo = 0;

    /**
     * @param  array<string, mixed>  $informe
     */
    public function __construct(
        private readonly array $informe,
        private readonly string $titulo,
        private readonly string $subtitulo,
    ) {
    }

    public function view(): View
    {
        $logos = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion(collect());
        $hayFilaLogos = $logos !== [];
        $filasMeta = 2; // título + generado
        if (trim($this->subtitulo) !== '') {
            $filasMeta++;
        }
        $avisos = $this->informe['avisos'] ?? [];
        if (! empty($avisos['sin_estado_final']) || ! empty($avisos['sin_banca']) || ! empty($avisos['banca_sin_lineas'])) {
            $filasMeta++;
        }
        $this->filasMeta = $filasMeta;
        $this->offsetLogo = $hayFilaLogos ? 1 : 0;
        $this->filaCabecerasExcel = $this->offsetLogo + $filasMeta + 1;
        $this->filaPrimeraDatosExcel = $this->filaCabecerasExcel + 1;

        return view('exports.caja.tesoreria_crown_mesa_fill_creditindex', [
            'informe' => $this->informe,
            'titulo' => $this->titulo,
            'subtitulo' => $this->subtitulo,
            'logos' => $logos,
        ]);
    }

    public function columnWidths(): array
    {
        $widths = [
            'A' => 16,
            'B' => 14,
        ];
        foreach (range('C', 'Z') as $letra) {
            $widths[$letra] = 10;
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $filaInicioMeta = $this->offsetLogo + 1;
                $colUltima = 'H';
                for ($i = 0; $i < $this->filasMeta; $i++) {
                    $fila = $filaInicioMeta + $i;
                    $sheet->mergeCells('A'.$fila.':'.$colUltima.$fila);
                }
                $sheet->getStyle('A'.$filaInicioMeta)->getFont()->setName('Arial')->setSize(16)->setBold(true)->getColor()->setRGB('17202A');
                $sheet->getRowDimension($filaInicioMeta)->setRowHeight(28);
                for ($i = 1; $i < $this->filasMeta; $i++) {
                    $fila = $filaInicioMeta + $i;
                    $sheet->getStyle('A'.$fila)->getFont()->setName('Arial')->setSize(10)->setBold(true)->getColor()->setRGB('444444');
                    $sheet->getStyle('A'.$fila)->getAlignment()->setWrapText(true);
                }

                $highestRow = (int) $sheet->getHighestRow();
                for ($fila = 1; $fila <= $highestRow; $fila++) {
                    $valorA = strtoupper(trim((string) $sheet->getCell('A'.$fila)->getValue()));
                    if ($valorA === 'COLOR / CÓDIGO' || $valorA === 'COLOR / CODIGO') {
                        $highestCol = $sheet->getHighestColumn($fila);
                        $sheet->getStyle('A'.$fila.':'.$highestCol.$fila)->applyFromArray([
                            'fill' => [
                                'fillType' => Fill::FILL_SOLID,
                                'startColor' => ['rgb' => '85C1E9'],
                            ],
                            'font' => [
                                'bold' => true,
                                'color' => ['rgb' => '17202A'],
                                'name' => 'Arial',
                                'size' => 11,
                            ],
                            'alignment' => [
                                'horizontal' => Alignment::HORIZONTAL_CENTER,
                            ],
                        ]);
                    }
                    if ($valorA === 'TOTAL') {
                        $highestCol = $sheet->getHighestColumn($fila);
                        $sheet->getStyle('A'.$fila.':'.$highestCol.$fila)->applyFromArray([
                            'fill' => [
                                'fillType' => Fill::FILL_SOLID,
                                'startColor' => ['rgb' => 'AED6F1'],
                            ],
                            'font' => ['bold' => true],
                        ]);
                    }
                }

                $sheet->freezePane('A'.($filaInicioMeta + $this->filasMeta));
            },
        ];
    }
}
