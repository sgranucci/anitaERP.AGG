<?php

declare(strict_types=1);

namespace App\Exports\Caja;

use App\Models\Caja\Compensacion;
use App\Support\Caja\CompensacionListadoFiltros;
use App\Support\Configuracion\EmpresaLogoArchivo;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CompensacionListadoExport implements FromView, WithColumnFormatting, WithColumnWidths, WithEvents, WithStyles, WithTitle
{
    use Exportable;

    private const COL_ULTIMA = 'I';

    /** @var array<string, mixed> */
    private array $filtros = [];

    private bool $hayFilaLogos = false;

    private int $filaCabecerasExcel = 2;

    private int $filaPrimeraDatosExcel = 3;

    /** @var list<string> */
    private array $rutasLogosExcel = [];

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function parametros(array $filtros): self
    {
        $this->filtros = $filtros;

        return $this;
    }

    public function view(): View
    {
        $filas = $this->coleccion();
        foreach ($filas as $f) {
            $f->setAttribute('nombreempresa', $f->empresa->nombre ?? '');
        }
        $this->rutasLogosExcel = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion($filas);
        $this->hayFilaLogos = count($this->rutasLogosExcel) > 0;
        $this->filaCabecerasExcel = $this->hayFilaLogos ? 3 : 2;
        $this->filaPrimeraDatosExcel = $this->filaCabecerasExcel + 1;

        return view('exports.caja.compensacionindex', [
            'datas' => $filas,
            'reservarFilaLogoExcel' => $this->hayFilaLogos,
            'subtitulo' => $this->subtitulo(),
        ]);
    }

    public function title(): string
    {
        return 'Compensaciones';
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'E' => '#,##0.00',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 14, 'B' => 12, 'C' => 28, 'D' => 28,
            'E' => 14, 'F' => 8, 'G' => 10, 'H' => 12, 'I' => 18,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $filaLogo = 1;
                $filaTitulo = $this->hayFilaLogos ? 2 : 1;
                if ($this->hayFilaLogos) {
                    $sheet->getRowDimension($filaLogo)->setRowHeight(54);
                    $offsetX = 5;
                    foreach ($this->rutasLogosExcel as $ruta) {
                        if (! is_file($ruta)) {
                            continue;
                        }
                        $drawing = new Drawing;
                        $drawing->setPath($ruta);
                        $drawing->setHeight(48);
                        $drawing->setCoordinates('A'.$filaLogo);
                        $drawing->setOffsetX($offsetX);
                        $drawing->setWorksheet($sheet);
                        $offsetX += 90;
                    }
                }
                $sheet->mergeCells('A'.$filaTitulo.':'.self::COL_ULTIMA.$filaTitulo);
                $sheet->getStyle('A'.$filaTitulo)->getFont()->setName('Arial')->setSize(16)->setBold(true)
                    ->getColor()->setRGB('17202A');
                $sheet->getRowDimension($filaTitulo)->setRowHeight(28);

                $cab = $this->filaCabecerasExcel;
                $sheet->getStyle('A'.$cab.':'.self::COL_ULTIMA.$cab)->applyFromArray([
                    'font' => ['name' => 'Arial', 'size' => 11, 'bold' => true, 'color' => ['rgb' => '17202A']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '85C1E9']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
                $sheet->freezePane('A'.$this->filaPrimeraDatosExcel);
                $ultima = $sheet->getHighestRow();
                if ($ultima >= $this->filaPrimeraDatosExcel) {
                    $sheet->getStyle('E'.$this->filaPrimeraDatosExcel.':E'.$ultima)
                        ->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle('E'.$this->filaPrimeraDatosExcel.':E'.$ultima)
                        ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            },
        ];
    }

    /**
     * @return Collection<int, Compensacion>
     */
    private function coleccion(): Collection
    {
        $q = Compensacion::query()
            ->leftJoin('empresa', 'empresa.id', '=', 'compensacion.empresa_id')
            ->leftJoin('cliente', 'cliente.id', '=', 'compensacion.cliente_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'compensacion.proveedor_id')
            ->leftJoin('moneda', 'moneda.id', '=', 'compensacion.moneda_id')
            ->leftJoin('usuario', 'usuario.id', '=', 'compensacion.usuario_id')
            ->select([
                'compensacion.*',
                'empresa.nombre as nombreempresa',
                'cliente.codigo as codigocliente',
                'cliente.nombre as nombrecliente',
                'proveedor.codigo as codigoproveedor',
                'proveedor.nombre as nombreproveedor',
                'moneda.abreviatura as abreviaturamoneda',
                'usuario.nombre as nombreusuario',
            ])
            ->with([
                'cliente:id,codigo,nombre',
                'proveedor:id,codigo,nombre',
                'moneda:id,abreviatura',
                'empresa:id,nombre',
            ]);

        if (! empty($this->filtros['empresa_id'])) {
            $q->where('compensacion.empresa_id', (int) $this->filtros['empresa_id']);
        } elseif (! empty($this->filtros['empresa_ids']) && is_array($this->filtros['empresa_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $this->filtros['empresa_ids'])));
            if ($ids !== []) {
                $q->whereIn('compensacion.empresa_id', $ids);
            }
        }
        CompensacionListadoFiltros::aplicar($q, $this->filtros);

        return $q->get();
    }

    private function subtitulo(): string
    {
        $parts = [];
        if (! empty($this->filtros['estado'])) {
            $parts[] = 'Estado '.$this->filtros['estado'];
        }
        if (! empty($this->filtros['empresa_id'])) {
            $parts[] = 'Empresa #'.$this->filtros['empresa_id'];
        }
        if (CompensacionListadoFiltros::tieneCriteriosTexto($this->filtros)) {
            $parts[] = 'Consulta avanzada aplicada';
        }

        return implode(' · ', $parts);
    }
}
