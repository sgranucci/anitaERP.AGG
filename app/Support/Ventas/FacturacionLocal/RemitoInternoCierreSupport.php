<?php

declare(strict_types=1);

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Ventas\RemitoInterno;
use App\Models\Ventas\TurnoOperativoLocal;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Total aparte de remitos externos (REX) para los cierres de Facturación Local:
 * cierre de turno del local y cierre de caja diaria.
 *
 * El REX no cobra nada: no genera caja_movimiento. Se informa aparte, sin mezclarlo
 * con cobros ni saldos, valorizado a precio de lista del local a la fecha del remito.
 * Cuentan solo los confirmados (con movimiento de stock); borradores y anulados no.
 */
final class RemitoInternoCierreSupport
{
    /** @var array<string, float> */
    private static array $cachePrecio = [];

    /** Los remitos internos existen solo en el entorno Ferli. */
    public static function disponible(): bool
    {
        return EntornoEmpresaSupport::esFerli()
            && Schema::hasTable('remito_interno')
            && Schema::hasTable('remito_interno_linea');
    }

    /**
     * REX confirmados del local entre la apertura y el cierre del turno
     * (momento en que se confirmó el remito, que es cuando salió el stock).
     *
     * @return array{
     *   cantidad_remitos: int,
     *   unidades: float,
     *   total: float,
     *   lineas_sin_precio: int,
     *   remitos: list<array{id:int,numero:int,fecha:string,destinatario:string,unidades:float,total:float,lineas_sin_precio:int}>
     * }
     */
    public static function resumenTurno(TurnoOperativoLocal $turno): array
    {
        if (! self::disponible() || $turno->apertura_en === null) {
            return self::vacio();
        }

        $desde = $turno->apertura_en;
        $hasta = $turno->cierre_en ?? Carbon::now();

        $remitos = self::consultaBase()
            ->where('local_venta_id', (int) $turno->local_venta_id)
            ->whereHas('movimientoStock', static function ($q) use ($desde, $hasta): void {
                $q->where('created_at', '>=', $desde)->where('created_at', '<=', $hasta);
            })
            ->orderBy('id')
            ->get();

        $valorizados = self::valorizar($remitos);

        return self::armarResumen($valorizados);
    }

    /**
     * REX confirmados por fecha del remito, agrupados por local, para el cierre de caja diaria.
     *
     * @param  list<int>  $empresaIds  vacío = todas
     * @return array{
     *   cantidad_remitos: int,
     *   unidades: float,
     *   total: float,
     *   lineas_sin_precio: int,
     *   por_local: list<array{local_venta_id:int,codigo:string,nombre:string,cantidad_remitos:int,unidades:float,total:float}>
     * }
     */
    public static function resumenPeriodo(array $empresaIds, string $desdeYmd, string $hastaYmd): array
    {
        $vacio = self::vacio() + ['por_local' => []];
        if (! self::disponible()) {
            return $vacio;
        }

        $q = self::consultaBase()
            ->with('localVenta:id,codigo,nombre,empresa_id')
            ->whereBetween('fecha', [$desdeYmd, $hastaYmd])
            ->whereNotNull('movimientostock_id');

        if ($empresaIds !== []) {
            $q->where(function (Builder $w) use ($empresaIds): void {
                $w->whereIn('empresa_id', $empresaIds)
                    ->orWhere(function (Builder $s) use ($empresaIds): void {
                        $s->whereNull('empresa_id')
                            ->whereHas('localVenta', static fn ($l) => $l->whereIn('empresa_id', $empresaIds));
                    });
            });
        }

        $valorizados = self::valorizar($q->orderBy('fecha')->orderBy('id')->get());
        $resumen = self::armarResumen($valorizados);

        $porLocal = [];
        foreach ($valorizados as $item) {
            /** @var RemitoInterno $remito */
            $remito = $item['remito'];
            $localId = (int) $remito->local_venta_id;
            if (! isset($porLocal[$localId])) {
                $porLocal[$localId] = [
                    'local_venta_id' => $localId,
                    'codigo' => (string) ($remito->localVenta->codigo ?? ''),
                    'nombre' => (string) ($remito->localVenta->nombre ?? ('Local '.$localId)),
                    'cantidad_remitos' => 0,
                    'unidades' => 0.0,
                    'total' => 0.0,
                ];
            }
            $porLocal[$localId]['cantidad_remitos']++;
            $porLocal[$localId]['unidades'] = round($porLocal[$localId]['unidades'] + $item['unidades'], 4);
            $porLocal[$localId]['total'] = round($porLocal[$localId]['total'] + $item['total'], 2);
        }

        usort($porLocal, static fn (array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']));

        return [
            'cantidad_remitos' => $resumen['cantidad_remitos'],
            'unidades' => $resumen['unidades'],
            'total' => $resumen['total'],
            'lineas_sin_precio' => $resumen['lineas_sin_precio'],
            'por_local' => array_values($porLocal),
        ];
    }

    /**
     * @return Builder<RemitoInterno>
     */
    private static function consultaBase(): Builder
    {
        return RemitoInterno::query()
            ->with('lineas')
            ->where('tipo', RemitoInternoTiposSupport::REX)
            ->where('estado', RemitoInternoEstadosSupport::CONFIRMADO);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, RemitoInterno>  $remitos
     * @return list<array{remito:RemitoInterno,unidades:float,total:float,lineas_sin_precio:int}>
     */
    private static function valorizar($remitos): array
    {
        $out = [];
        foreach ($remitos as $remito) {
            $fecha = $remito->fecha instanceof \DateTimeInterface
                ? $remito->fecha->format('Y-m-d')
                : null;
            $unidades = 0.0;
            $total = 0.0;
            $sinPrecio = 0;
            foreach ($remito->lineas as $linea) {
                $cantidad = (float) $linea->cantidad;
                $precio = self::precioLinea(
                    (int) $remito->local_venta_id,
                    (int) $linea->articulo_id,
                    (int) ($linea->combinacion_id ?? 0),
                    (int) ($linea->talle_id ?? 0),
                    $fecha,
                );
                $unidades += $cantidad;
                if ($precio <= 0.0) {
                    $sinPrecio++;

                    continue;
                }
                $total += $cantidad * $precio;
            }
            $out[] = [
                'remito' => $remito,
                'unidades' => round($unidades, 4),
                'total' => round($total, 2),
                'lineas_sin_precio' => $sinPrecio,
            ];
        }

        return $out;
    }

    private static function precioLinea(int $localId, int $articuloId, int $combinacionId, int $talleId, ?string $fechaYmd): float
    {
        $clave = $localId.'|'.$articuloId.'|'.$combinacionId.'|'.$talleId.'|'.($fechaYmd ?? '');
        if (! isset(self::$cachePrecio[$clave])) {
            $precio = FacturacionLocalPrecioArticuloSupport::paraLocal(
                $localId,
                $articuloId,
                $combinacionId,
                $talleId,
                $fechaYmd,
            );
            self::$cachePrecio[$clave] = (float) ($precio['precio'] ?? 0);
        }

        return self::$cachePrecio[$clave];
    }

    /**
     * @param  list<array{remito:RemitoInterno,unidades:float,total:float,lineas_sin_precio:int}>  $valorizados
     * @return array{
     *   cantidad_remitos: int,
     *   unidades: float,
     *   total: float,
     *   lineas_sin_precio: int,
     *   remitos: list<array{id:int,numero:int,fecha:string,destinatario:string,unidades:float,total:float,lineas_sin_precio:int}>
     * }
     */
    private static function armarResumen(array $valorizados): array
    {
        $unidades = 0.0;
        $total = 0.0;
        $sinPrecio = 0;
        $remitos = [];
        foreach ($valorizados as $item) {
            /** @var RemitoInterno $remito */
            $remito = $item['remito'];
            $unidades += $item['unidades'];
            $total += $item['total'];
            $sinPrecio += $item['lineas_sin_precio'];
            $remitos[] = [
                'id' => (int) $remito->id,
                'numero' => (int) $remito->numero,
                'fecha' => $remito->fecha instanceof \DateTimeInterface ? $remito->fecha->format('d/m/Y') : '',
                'destinatario' => trim((string) ($remito->destinatario ?? '')),
                'unidades' => $item['unidades'],
                'total' => $item['total'],
                'lineas_sin_precio' => $item['lineas_sin_precio'],
            ];
        }

        return [
            'cantidad_remitos' => count($valorizados),
            'unidades' => round($unidades, 4),
            'total' => round($total, 2),
            'lineas_sin_precio' => $sinPrecio,
            'remitos' => $remitos,
        ];
    }

    /**
     * @return array{cantidad_remitos:int,unidades:float,total:float,lineas_sin_precio:int,remitos:list<array<string,mixed>>}
     */
    private static function vacio(): array
    {
        return [
            'cantidad_remitos' => 0,
            'unidades' => 0.0,
            'total' => 0.0,
            'lineas_sin_precio' => 0,
            'remitos' => [],
        ];
    }
}
