<?php

namespace App\Exports\Compras;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class AuditoriaRetencionGananciasPagosExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithTitle
{
    /**
     * @param  list<array<string, mixed>>  $filas
     */
    public function __construct(private readonly array $filas)
    {
    }

    public function array(): array
    {
        return array_map(fn (array $f) => [
            $f['empresa'],
            $f['op'],
            $f['fecha'],
            $f['codigo'],
            $f['cuit'],
            $f['proveedor'],
            round((float) $f['neto_periodo'], 2),
            round((float) $f['retencion'], 2),
            $f['faltante_mes'] !== null ? round((float) $f['faltante_mes'], 2) : null,
            $f['regimen'],
            $f['origen'],
            $f['abm_posterior'],
        ], $this->filas);
    }

    public function headings(): array
    {
        return [
            'Empresa', 'OP', 'Fecha', 'Código', 'CUIT', 'Proveedor',
            'Neto período', 'Retención', 'Faltante mes', 'Régimen', 'Origen', 'ABM posterior',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'G' => '#,##0.00',
            'H' => '#,##0.00',
            'I' => '#,##0.00',
        ];
    }

    public function title(): string
    {
        return 'Auditoría ganancias';
    }
}
