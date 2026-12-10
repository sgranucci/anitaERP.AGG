<?php

declare(strict_types=1);

namespace App\Exports\Contable;

use App\Models\Contable\Calendario_Impositivo_Motivo;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoKpiService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

final class CalendarioImpositivoKpiExport implements WithMultipleSheets
{
    public function __construct(
        private readonly string $periodo,
        private readonly CalendarioImpositivoKpiService $kpi,
    ) {}

    public function sheets(): array
    {
        return [
            new CalendarioImpositivoKpiTableroSheet($this->periodo, $this->kpi),
            new CalendarioImpositivoKpiCasosSheet($this->periodo, $this->kpi),
        ];
    }
}

final class CalendarioImpositivoKpiTableroSheet implements FromArray, WithTitle
{
    public function __construct(
        private readonly string $periodo,
        private readonly CalendarioImpositivoKpiService $kpi,
    ) {}

    public function title(): string
    {
        return 'Tablero';
    }

    public function array(): array
    {
        $tablero = $this->kpi->tablero($this->periodo);
        $rows = [[
            '',
            'Pagos fuera de término',
            'Tareas fuera de término',
            'Pagos pedidos el día del vto',
            'Avance del mes',
            'Rutina del calendario',
        ]];

        foreach ($this->kpi->colaboradoras() as $c) {
            $k = $tablero[(string) $c->usuario_id] ?? $this->kpi->indicadores($this->periodo, (int) $c->usuario_id);
            $rows[] = array_merge([$c->hoja_nombre], $this->vals($k));
        }
        $rows[] = array_merge(['Sector'], $this->vals($tablero['Sector']));

        return $rows;
    }

    /** @param array<string, mixed> $k */
    private function vals(array $k): array
    {
        $pct = $this->kpi->pct((float) $k['hechas'], (float) $k['total']);
        $rut = $this->kpi->pct((float) $k['hs'], (float) $k['cap']);

        return [
            $k['fuera']->count(),
            $k['fuera_plan']->count(),
            count($k['sp_dia']),
            $pct === null ? '—' : round($pct).'%',
            $rut === null ? '—' : round($rut).'%',
        ];
    }
}

final class CalendarioImpositivoKpiCasosSheet implements FromArray, WithTitle
{
    public function __construct(
        private readonly string $periodo,
        private readonly CalendarioImpositivoKpiService $kpi,
    ) {}

    public function title(): string
    {
        return 'Casos';
    }

    public function array(): array
    {
        $k = $this->kpi->indicadores($this->periodo, null);
        $motivos = $this->kpi->motivosMap($this->periodo);
        $rows = [['Cuadro', 'Caso', 'Responsable', 'Detalle', 'Motivo']];

        foreach ($k['fuera'] as $t) {
            $f = $this->kpi->fechaCumplimiento($t);
            $rows[] = [
                'Pago fuera de término',
                $t->nombre,
                $t->usuario->nombre ?? $t->usuario->usuario ?? '',
                'Vto '.($t->vencimiento?->format('d/m') ?? '—').' · '.($f ? 'hecha '.substr($f, 8, 2).'/'.substr($f, 5, 2) : 'sin cerrar'),
                $motivos[$this->motivoKey(Calendario_Impositivo_Motivo::PAGO_FUERA_TERMINO, 'tarea', (string) $t->id)] ?? '',
            ];
        }

        foreach ($k['sp_dia'] as $item) {
            $sp = $item['sp'];
            $rows[] = [
                'Pago pedido el día del vto',
                'SP '.$sp->codigo.' '.$item['concepto'],
                '',
                'SP creada el día del vto '.($sp->fecha_vencimiento?->format('d/m') ?? ''),
                $motivos[$this->motivoKey(Calendario_Impositivo_Motivo::SP_DIA_VTO, 'sp', (string) $sp->codigo)] ?? '',
            ];
        }

        foreach ($k['fuera_plan'] as $t) {
            $f = $this->kpi->fechaCumplimiento($t);
            $motDemora = $t->motivoDemora?->nombre
                ?? ($motivos[$this->motivoKey(Calendario_Impositivo_Motivo::TAREA_FUERA_PLAN, 'tarea', (string) $t->id)] ?? '');
            $rows[] = [
                'Tarea fuera de término',
                $t->nombre,
                $t->usuario->nombre ?? $t->usuario->usuario ?? '',
                'Asignada '.$t->dia_asignado?->format('d/m').' · '.($f ? 'hecha '.substr($f, 8, 2).'/'.substr($f, 5, 2) : 'sin cerrar')
                    .($t->demora_estado ? ' · '.$t->demora_estado : ''),
                $motDemora,
            ];
        }

        return $rows;
    }

    private function motivoKey(string $tipo, string $casoTipo, string $casoId): string
    {
        return $tipo.'|'.$casoTipo.'|'.$casoId;
    }
}
