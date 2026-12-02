<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Sp_Parametro;
use App\Models\Solicitudpago\Sector_Solicitudpago;
use App\Models\Solicitudpago\Solicitudpago;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport;
use App\Support\Solicitudpago\SolicitudpagoEstados;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class CalendarioImpositivoSpService
{
    public function __construct(
        private readonly CalendarioImpositivoConfigService $config,
    ) {}

    public function sectorImpuestosId(): int
    {
        return (int) (Sector_Solicitudpago::query()
            ->where('nombre', 'Impuestos')
            ->value('id') ?? 1);
    }

    /** @return Collection<int, Calendario_Impositivo_Sp_Parametro> */
    public function parametros(): Collection
    {
        return Calendario_Impositivo_Sp_Parametro::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->get();
    }

    /**
     * @return array{usuario_id: ?int, es_excepcion: bool, matched: bool}
     */
    public function resolverConcepto(string $concepto): array
    {
        $conceptoUp = mb_strtoupper($concepto);
        foreach ($this->parametros() as $p) {
            $patron = mb_strtoupper(trim((string) $p->concepto_patron));
            if ($patron !== '' && str_contains($conceptoUp, $patron)) {
                return [
                    'usuario_id' => $p->usuario_id ? (int) $p->usuario_id : null,
                    'es_excepcion' => (bool) $p->es_excepcion,
                    'matched' => true,
                ];
            }
        }

        return ['usuario_id' => null, 'es_excepcion' => false, 'matched' => false];
    }

    public function vencimientoMalCargado(Solicitudpago $sp): bool
    {
        if (! $sp->fecha || ! $sp->fecha_vencimiento) {
            return false;
        }
        $creacion = Carbon::parse($sp->fecha)->startOfDay();
        $vto = Carbon::parse($sp->fecha_vencimiento)->startOfDay();

        // Más de 60 días antes de la fecha de creación
        return $vto->lt($creacion->copy()->subDays(60));
    }

    public function estadoEvaluable(Solicitudpago $sp): bool
    {
        $estado = strtoupper(trim((string) $sp->estado));
        if (in_array($estado, [SolicitudpagoEstados::SUSPENDIDA, SolicitudpagoEstados::RECHAZADA], true)) {
            return false;
        }
        // "Anulada" no es estado ERP estándar; por si llega como texto
        if (str_contains($estado, 'ANULAD')) {
            return false;
        }
        if ($this->vencimientoMalCargado($sp)) {
            return false;
        }

        return true;
    }

    /**
     * SP del sector Impuestos creadas en el período (por fecha de documento).
     *
     * @return Collection<int, Solicitudpago>
     */
    public function delPeriodo(string $periodo): Collection
    {
        $desde = CalendarioImpositivoPeriodoSupport::primerDia($periodo)->toDateString();
        $hasta = CalendarioImpositivoPeriodoSupport::ultimoDia($periodo)->toDateString();
        $medirDesde = $this->config->medirDesde();

        $q = Solicitudpago::query()
            ->with([
                'empresas:id,nombre',
                'conceptos:id,codigo,nombre',
            ])
            ->where('sector_solicitudpago_id', $this->sectorImpuestosId())
            ->whereBetween('fecha', [$desde, $hasta]);

        if ($medirDesde) {
            $q->whereDate('fecha', '>=', $medirDesde->toDateString());
        }

        return $q->orderBy('fecha')->get();
    }

    /**
     * SP evaluables del período con responsable y flags.
     *
     * @return list<array{
     *   sp: Solicitudpago,
     *   usuario_id: ?int,
     *   es_excepcion: bool,
     *   pedida_dia_vto: bool,
     *   concepto: string,
     *   empresa: string
     * }>
     */
    public function evaluablesDelPeriodo(string $periodo): array
    {
        $out = [];
        foreach ($this->delPeriodo($periodo) as $sp) {
            if (! $this->estadoEvaluable($sp)) {
                continue;
            }
            $concepto = (string) ($sp->conceptos->nombre ?? $sp->detalle ?? '');
            $meta = $this->resolverConcepto($concepto);
            if ($meta['usuario_id'] === null) {
                // Sin responsable → no cuenta en KPI
                continue;
            }
            $fecha = Carbon::parse($sp->fecha)->toDateString();
            $vto = $sp->fecha_vencimiento
                ? Carbon::parse($sp->fecha_vencimiento)->toDateString()
                : null;
            $pedidaDiaVto = $vto !== null && $fecha >= $vto && ! $meta['es_excepcion'];

            $out[] = [
                'sp' => $sp,
                'usuario_id' => $meta['usuario_id'],
                'es_excepcion' => $meta['es_excepcion'],
                'pedida_dia_vto' => $pedidaDiaVto,
                'concepto' => $concepto,
                'empresa' => (string) ($sp->empresas->nombre ?? ''),
            ];
        }

        return $out;
    }
}
