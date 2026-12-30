<?php

declare(strict_types=1);

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Ventas\RemitoInterno;
use App\Models\Ventas\TurnoOperativoLocal;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Totales de remitos externos (REX) para cierres de Facturación Local.
 *
 * REX confirmados con cobro real (caja_movimiento / remito_interno_medio).
 * Sin venta ni asiento. Cuentan solo confirmados; borradores y anulados no.
 */
final class RemitoInternoCierreSupport
{
    /** Los remitos internos existen solo en el entorno Ferli. */
    public static function disponible(): bool
    {
        return EntornoEmpresaSupport::esFerli()
            && Schema::hasTable('remito_interno')
            && Schema::hasTable('remito_interno_linea');
    }

    /**
     * REX confirmados del local entre la apertura y el cierre del turno.
     *
     * @return array{
     *   cantidad_remitos: int,
     *   unidades: float,
     *   total: float,
     *   lineas_sin_precio: int,
     *   por_medio: list<array{cuentacaja_id:int,codigo:string,nombre:string,monto:float}>,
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
        $resumen = self::armarResumen($valorizados) + [
            'por_medio' => self::porMedioDesdeRemitos($remitos),
        ];
        $resumen['remitos'] = self::filasConsulta($turno, $valorizados, null);

        return $resumen;
    }

    /**
     * REX del turno para el modal de consulta del cierre (todos o un medio de pago).
     *
     * @return list<array<string, mixed>>
     */
    public static function remitosConsultaTurno(TurnoOperativoLocal $turno, int $cuentacajaId, bool $todos): array
    {
        if (! self::disponible() || $turno->apertura_en === null) {
            return [];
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

        $filtroMedio = $todos ? null : $cuentacajaId;

        return self::filasConsulta($turno, self::valorizar($remitos), $filtroMedio);
    }

    /**
     * Totales REX por cuentacaja en la ventana del turno (para columnas del cierre).
     *
     * @return array<int, float> cuentacaja_id => monto
     */
    public static function montosPorMedioTurno(TurnoOperativoLocal $turno): array
    {
        $resumen = self::resumenTurno($turno);
        $out = [];
        foreach ($resumen['por_medio'] ?? [] as $fila) {
            $ccId = (int) ($fila['cuentacaja_id'] ?? 0);
            if ($ccId <= 0) {
                continue;
            }
            $out[$ccId] = round((float) ($fila['monto'] ?? 0), 2);
        }

        return $out;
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
     * IDs de caja_movimiento generados por REX (para excluir de cobro_pago).
     *
     * @param  list<int>  $empresaIds
     * @return list<int>
     */
    public static function cajaMovimientoIdsPeriodo(array $empresaIds, string $desdeYmd, string $hastaYmd): array
    {
        if (! self::disponible() || ! Schema::hasColumn('remito_interno', 'caja_movimiento_id')) {
            return [];
        }

        $q = RemitoInterno::query()
            ->where('tipo', RemitoInternoTiposSupport::REX)
            ->where('estado', RemitoInternoEstadosSupport::CONFIRMADO)
            ->whereBetween('fecha', [$desdeYmd, $hastaYmd])
            ->whereNotNull('caja_movimiento_id')
            ->where('caja_movimiento_id', '>', 0);

        if ($empresaIds !== []) {
            $q->where(function (Builder $w) use ($empresaIds): void {
                $w->whereIn('empresa_id', $empresaIds)
                    ->orWhere(function (Builder $s) use ($empresaIds): void {
                        $s->whereNull('empresa_id')
                            ->whereHas('localVenta', static fn ($l) => $l->whereIn('empresa_id', $empresaIds));
                    });
            });
        }

        return $q->pluck('caja_movimiento_id')
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Excluye cobros REX (y compensatorios ANULA REX) de un query sobre caja_movimiento.
     * REX mueve caja sin venta, asiento ni Anita; no entra al control I/E ↔ tesmov/ctamov.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Caja\Caja_Movimiento>|\Illuminate\Database\Query\Builder  $query
     */
    public static function excluirCobrosRexDelQuery($query): void
    {
        if (! self::disponible() || ! Schema::hasColumn('remito_interno', 'caja_movimiento_id')) {
            return;
        }

        $incluyeOrigen = Schema::hasColumn('caja_movimiento', 'caja_movimiento_origen_id');

        $query->whereNotExists(function ($q) use ($incluyeOrigen): void {
            $q->selectRaw('1')
                ->from('remito_interno as ri')
                ->where('ri.tipo', RemitoInternoTiposSupport::REX)
                ->whereNotNull('ri.caja_movimiento_id')
                ->where('ri.caja_movimiento_id', '>', 0)
                ->where(function ($w) use ($incluyeOrigen): void {
                    $w->whereColumn('ri.caja_movimiento_id', 'caja_movimiento.id');
                    if ($incluyeOrigen) {
                        $w->orWhereColumn('ri.caja_movimiento_id', 'caja_movimiento.caja_movimiento_origen_id');
                    }
                });
        });
    }

    /**
     * @return Builder<RemitoInterno>
     */
    private static function consultaBase(): Builder
    {
        $with = ['lineas', 'movimientoStock:id,created_at', 'cajaMovimiento:id,caja_movimiento_revertido_por_id'];
        if (Schema::hasTable('remito_interno_medio')) {
            $with[] = 'medios.cuentacaja:id,codigo,nombre';
        }

        return RemitoInterno::query()
            ->with($with)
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
            $unidades = 0.0;
            $sinPrecio = 0;
            foreach ($remito->lineas as $linea) {
                $unidades += (float) $linea->cantidad;
                $precio = (float) ($linea->precio ?? 0);
                $importe = (float) ($linea->importe ?? 0);
                if ($precio <= 0.0 && $importe <= 0.0) {
                    $sinPrecio++;
                }
            }
            $total = round((float) ($remito->total ?? 0), 2);
            if ($total <= 0.0) {
                $totalLineas = 0.0;
                foreach ($remito->lineas as $linea) {
                    $imp = (float) ($linea->importe ?? 0);
                    if ($imp <= 0 && (float) ($linea->precio ?? 0) > 0) {
                        $imp = round((float) $linea->cantidad * (float) $linea->precio, 2);
                    }
                    $totalLineas += $imp;
                }
                $total = round($totalLineas, 2);
            }
            $out[] = [
                'remito' => $remito,
                'unidades' => round($unidades, 4),
                'total' => $total,
                'lineas_sin_precio' => $sinPrecio,
            ];
        }

        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, RemitoInterno>  $remitos
     * @return list<array{cuentacaja_id:int,codigo:string,nombre:string,monto:float}>
     */
    private static function porMedioDesdeRemitos($remitos): array
    {
        if (! Schema::hasTable('remito_interno_medio')) {
            return [];
        }

        /** @var array<int, array{cuentacaja_id:int,codigo:string,nombre:string,monto:float}> $por */
        $por = [];
        foreach ($remitos as $remito) {
            foreach ($remito->medios ?? [] as $medio) {
                $ccId = (int) $medio->cuentacaja_id;
                if ($ccId <= 0) {
                    continue;
                }
                $cot = (float) ($medio->cotizacion ?: 1);
                $monto = round((float) $medio->monto * ($cot > 0 ? $cot : 1), 2);
                if (! isset($por[$ccId])) {
                    $por[$ccId] = [
                        'cuentacaja_id' => $ccId,
                        'codigo' => (string) ($medio->cuentacaja->codigo ?? ''),
                        'nombre' => (string) ($medio->cuentacaja->nombre ?? ''),
                        'monto' => 0.0,
                    ];
                }
                $por[$ccId]['monto'] = round($por[$ccId]['monto'] + $monto, 2);
            }

            // Fallback: líneas de caja_movimiento si no hay medios cargados en el remito.
            if (($remito->medios === null || $remito->medios->isEmpty())
                && (int) ($remito->caja_movimiento_id ?: 0) > 0
            ) {
                $filas = DB::table('caja_movimiento_cuentacaja as cc')
                    ->leftJoin('cuentacaja as c', 'c.id', '=', 'cc.cuentacaja_id')
                    ->where('cc.caja_movimiento_id', (int) $remito->caja_movimiento_id)
                    ->get(['cc.cuentacaja_id', 'cc.monto', 'cc.cotizacion', 'c.codigo', 'c.nombre']);
                foreach ($filas as $fila) {
                    $ccId = (int) $fila->cuentacaja_id;
                    if ($ccId <= 0) {
                        continue;
                    }
                    $cot = (float) ($fila->cotizacion ?: 1);
                    $monto = round(abs((float) $fila->monto) * ($cot > 0 ? $cot : 1), 2);
                    if (! isset($por[$ccId])) {
                        $por[$ccId] = [
                            'cuentacaja_id' => $ccId,
                            'codigo' => (string) ($fila->codigo ?? ''),
                            'nombre' => (string) ($fila->nombre ?? ''),
                            'monto' => 0.0,
                        ];
                    }
                    $por[$ccId]['monto'] = round($por[$ccId]['monto'] + $monto, 2);
                }
            }
        }

        $list = array_values($por);
        usort($list, static fn (array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']));

        return $list;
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
                'medios' => self::etiquetaMedios($remito),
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
     * @param  list<array{remito:RemitoInterno,unidades:float,total:float,lineas_sin_precio:int}>  $valorizados
     * @return list<array<string, mixed>>
     */
    private static function filasConsulta(TurnoOperativoLocal $turno, array $valorizados, ?int $cuentacajaId): array
    {
        $permiteMoverTurno = $turno->estaAbierto()
            && $turno->cierre_en === null
            && can('cambiar-medio-pago-facturacion-local', false);
        $puedeVer = can('ver-remito-interno-facturacion-local', false);
        $puedePdf = can('pdf-remito-interno-facturacion-local', false);

        $out = [];
        foreach ($valorizados as $item) {
            /** @var RemitoInterno $remito */
            $remito = $item['remito'];
            $montos = self::montosPorMedioRemito($remito);
            if ($cuentacajaId !== null && $cuentacajaId > 0 && ! isset($montos[$cuentacajaId])) {
                continue;
            }
            if ($cuentacajaId !== null && $cuentacajaId <= 0 && $montos !== []) {
                continue;
            }

            $montoMedio = $item['total'];
            if ($cuentacajaId !== null && $cuentacajaId > 0) {
                $montoMedio = (float) ($montos[$cuentacajaId] ?? 0);
            }

            $cuando = '';
            $marca = $remito->movimientoStock?->created_at ?: $remito->created_at;
            if ($marca instanceof \DateTimeInterface) {
                $cuando = Carbon::parse($marca)->format('d/m/Y H:i');
            } elseif ($remito->fecha instanceof \DateTimeInterface) {
                $cuando = $remito->fecha->format('d/m/Y');
            }

            $urlVer = '';
            if ($puedeVer) {
                $urlVer = route('editar_remito_interno', [
                    'id' => (int) $remito->id,
                    'origen' => 'modal_consulta',
                    'vista' => 'consulta',
                ]);
            }
            $urlPdf = '';
            if ($puedePdf) {
                $urlPdf = route('pdf_remito_interno', (int) $remito->id);
            }

            $out[] = [
                'id' => (int) $remito->id,
                'numero' => (int) $remito->numero,
                'codigo' => 'REX '.$remito->numero,
                'fecha' => $remito->fecha instanceof \DateTimeInterface ? $remito->fecha->format('d/m/Y') : '',
                'cuando' => $cuando,
                'destinatario' => trim((string) ($remito->destinatario ?? '')),
                'unidades' => $item['unidades'],
                'total' => $item['total'],
                'monto_medio' => round((float) $montoMedio, 2),
                'lineas_sin_precio' => $item['lineas_sin_precio'],
                'medios' => self::etiquetaMedios($remito),
                'puede_cambiar_medio' => $permiteMoverTurno && RemitoInternoMedioPagoUiSupport::puedeCambiarMedioPago($remito),
                'url_ver' => $urlVer,
                'url_pdf' => $urlPdf,
            ];
        }

        usort($out, static fn (array $a, array $b): int => strcmp((string) $a['cuando'], (string) $b['cuando']));

        return $out;
    }

    /**
     * @return array<int, float> cuentacaja_id => monto
     */
    private static function montosPorMedioRemito(RemitoInterno $remito): array
    {
        $por = [];
        if (Schema::hasTable('remito_interno_medio')) {
            foreach ($remito->medios ?? [] as $medio) {
                $ccId = (int) $medio->cuentacaja_id;
                if ($ccId <= 0) {
                    continue;
                }
                $cot = (float) ($medio->cotizacion ?: 1);
                $monto = round((float) $medio->monto * ($cot > 0 ? $cot : 1), 2);
                $por[$ccId] = round(($por[$ccId] ?? 0) + $monto, 2);
            }
        }

        if ($por === [] && (int) ($remito->caja_movimiento_id ?: 0) > 0) {
            $filas = DB::table('caja_movimiento_cuentacaja')
                ->where('caja_movimiento_id', (int) $remito->caja_movimiento_id)
                ->get(['cuentacaja_id', 'monto', 'cotizacion']);
            foreach ($filas as $fila) {
                $ccId = (int) $fila->cuentacaja_id;
                if ($ccId <= 0) {
                    continue;
                }
                $cot = (float) ($fila->cotizacion ?: 1);
                $monto = round(abs((float) $fila->monto) * ($cot > 0 ? $cot : 1), 2);
                $por[$ccId] = round(($por[$ccId] ?? 0) + $monto, 2);
            }
        }

        return $por;
    }

    private static function etiquetaMedios(RemitoInterno $remito): string
    {
        $partes = [];
        if (Schema::hasTable('remito_interno_medio')) {
            foreach ($remito->medios ?? [] as $medio) {
                $etiqueta = trim((string) ($medio->cuentacaja->codigo ?? '').' '.(string) ($medio->cuentacaja->nombre ?? ''));
                if ($etiqueta !== '') {
                    $partes[] = $etiqueta;
                }
            }
        }
        if ($partes === [] && (int) ($remito->caja_movimiento_id ?: 0) > 0) {
            $filas = DB::table('caja_movimiento_cuentacaja as cc')
                ->leftJoin('cuentacaja as c', 'c.id', '=', 'cc.cuentacaja_id')
                ->where('cc.caja_movimiento_id', (int) $remito->caja_movimiento_id)
                ->get(['c.codigo', 'c.nombre']);
            foreach ($filas as $fila) {
                $etiqueta = trim((string) ($fila->codigo ?? '').' '.(string) ($fila->nombre ?? ''));
                if ($etiqueta !== '') {
                    $partes[] = $etiqueta;
                }
            }
        }

        return $partes === [] ? '—' : implode(' · ', array_unique($partes));
    }

    /**
     * @return array{cantidad_remitos:int,unidades:float,total:float,lineas_sin_precio:int,por_medio:list,remitos:list<array<string,mixed>>}
     */
    private static function vacio(): array
    {
        return [
            'cantidad_remitos' => 0,
            'unidades' => 0.0,
            'total' => 0.0,
            'lineas_sin_precio' => 0,
            'por_medio' => [],
            'remitos' => [],
        ];
    }
}
