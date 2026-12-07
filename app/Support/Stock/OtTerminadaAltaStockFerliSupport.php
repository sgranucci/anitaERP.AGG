<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo_Movimiento;
use App\Models\Stock\Depmae;
use App\Models\Stock\Talle;
use App\Models\Ventas\Ordentrabajo;
use App\Repositories\Ventas\Ordentrabajo_Combinacion_TalleRepositoryInterface;
use App\Repositories\Ventas\Pedido_CombinacionRepositoryInterface;
use App\Services\Stock\Articulo_MovimientoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ferli: al terminar (tarea 32) solo las OT del cliente STOCK entran a stock (ALTAP).
 * OT de clientes comerciales no van al stock.
 *
 * Colegial: al fin de empaque (tarea 34) o terminada (32), el saldo disponible de la OT
 * se mueve al lote único artículo+combinación (SKU×100+código). Si aún no había alta,
 * se genera directo en ese lote.
 */
final class OtTerminadaAltaStockFerliSupport
{
    public const CONCEPTO_ALTA_COLEGIAL = 'Alta de produccion lote colegial';

    public const CONCEPTO_SALIDA_COLEGIAL = 'Fin empaque colegial (salida OT)';

    public const CONCEPTO_ENTRADA_COLEGIAL = 'Fin empaque colegial (alta lote unico)';

    public function __construct(
        private Articulo_MovimientoService $articuloMovimientoService,
        private Ordentrabajo_Combinacion_TalleRepositoryInterface $ordentrabajoCombinacionTalleRepository,
        private Pedido_CombinacionRepositoryInterface $pedidoCombinacionRepository,
    ) {
    }

    public function alTerminar(Ordentrabajo $ordentrabajo): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        $octs = $this->ordentrabajoCombinacionTalleRepository->findPorOrdenTrabajoId($ordentrabajo->id);
        if (! $this->esOtClienteStock($octs)) {
            Log::notice(
                'Ferli OT '.$ordentrabajo->codigo.' terminada sin ALTAP (no es cliente STOCK)'
            );

            return;
        }

        if ($this->otTieneArticuloColegial($octs)) {
            $this->disponibilizarColegial($ordentrabajo, $octs);

            return;
        }

        if ($this->yaTieneMovimientoStock($ordentrabajo)) {
            return;
        }

        $this->altaProduccionEstandar($ordentrabajo, $octs);
    }

    /**
     * Fin de empaque (tarea 34 / OPERACION_FIN): solo colegial.
     * El resto de artículos sigue entrando a stock en terminada (32).
     */
    public function alFinalizarEmpaque(Ordentrabajo $ordentrabajo): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        $octs = $this->ordentrabajoCombinacionTalleRepository->findPorOrdenTrabajoId($ordentrabajo->id);
        if (! $this->esOtClienteStock($octs) || ! $this->otTieneArticuloColegial($octs)) {
            return;
        }

        $this->disponibilizarColegial($ordentrabajo, $octs);
    }

    /**
     * @param  iterable<int, object>  $octs
     */
    private function disponibilizarColegial(Ordentrabajo $ordentrabajo, iterable $octs): void
    {
        $porPedidoCombinacion = $this->agruparTallesPorPedidoCombinacion($octs);
        if ($porPedidoCombinacion === []) {
            throw new RuntimeException(
                'OT '.$ordentrabajo->codigo.' colegial sin renglones para lote único.'
            );
        }

        $ahora = Carbon::now();
        $tipoAlta = (int) config('consprod.TIPOTRANSACCION_ALTA_PRODUCCION', 3);
        $tipoConot = (int) config('consprod.TIPOTRANSACCION_CONSUME_OT', 4);
        $depositoFabricaId = $this->depositoFabricaId();
        $movimientos = 0;

        foreach ($porPedidoCombinacion as $pedidoCombinacionId => $talles) {
            $pedidoCombinacion = $this->pedidoCombinacionRepository->find($pedidoCombinacionId);
            if (! $pedidoCombinacion) {
                throw new RuntimeException(
                    'OT '.$ordentrabajo->codigo.' sin pedido combinación '.$pedidoCombinacionId.' para lote colegial.'
                );
            }

            $articuloId = (int) $pedidoCombinacion->articulo_id;
            $combinacionId = (int) $pedidoCombinacion->combinacion_id;
            if (! FerliLoteUnicoColegialSupport::esArticuloColegial($articuloId)) {
                continue;
            }

            $loteUnico = FerliLoteUnicoColegialSupport::loteUnicoDeArticuloCombinacion(
                $articuloId,
                $combinacionId
            );

            $tallesOt = $this->tallesProduccionOt($talles, (float) ($pedidoCombinacion->precio ?? 0));
            $paresProduccion = 0.0;
            foreach ($tallesOt as $t) {
                $paresProduccion += (float) $t['cantidad'];
            }

            $saldosOt = OtBucketSaldoSupport::saldosBucketPorDeposito(
                $articuloId,
                $combinacionId,
                0,
                (int) $ordentrabajo->id
            );
            $paresBucket = 0.0;
            foreach ($saldosOt as $info) {
                $paresBucket += max(0.0, (float) ($info['saldo'] ?? 0));
            }

            $yaAlta = $this->yaTieneAltaColegial(
                $ordentrabajo->id,
                $articuloId,
                $combinacionId,
                $loteUnico
            );

            // Si el bucket de la OT quedó inflado por ajustes viejos, se anula entero
            // y al lote único entra la curva real de la OT (o el saldo si es menor).
            if ($paresBucket > 0.0001) {
                $movimientos += $this->anularSaldoBucketOt(
                    $ordentrabajo,
                    $articuloId,
                    $combinacionId,
                    $saldosOt,
                    (float) ($pedidoCombinacion->precio ?? 0),
                    $pedidoCombinacion->modulo_id,
                    $tipoConot,
                    $ahora
                );
            }

            if ($yaAlta || $paresProduccion <= 0.0001) {
                continue;
            }

            $tallesAlta = $tallesOt;
            $cantidadAlta = $paresProduccion;
            if ($paresBucket > 0.0001 && $paresBucket + 0.0001 < $paresProduccion) {
                // Ya se consumió parte del stock de la OT: solo pasa lo que quedaba.
                $tallesAlta = $this->tallesDesdeSaldoBucket(
                    $saldosOt,
                    (float) ($pedidoCombinacion->precio ?? 0)
                );
                $cantidadAlta = 0.0;
                foreach ($tallesAlta as $t) {
                    $cantidadAlta += (float) $t['cantidad'];
                }
            }
            if ($cantidadAlta <= 0.0001 || $tallesAlta === []) {
                continue;
            }

            $this->articuloMovimientoService->guardaArticuloMovimiento('create', [
                'fecha' => $ahora,
                'fechajornada' => $ahora,
                'tipotransaccion_id' => $tipoAlta,
                'pedido_combinacion_id' => $pedidoCombinacion->id,
                'ordentrabajo_id' => $ordentrabajo->id,
                'lote' => $loteUnico,
                'articulo_id' => $articuloId,
                'combinacion_id' => $combinacionId,
                'modulo_id' => $pedidoCombinacion->modulo_id,
                'concepto' => $paresBucket > 0.0001
                    ? self::CONCEPTO_ENTRADA_COLEGIAL
                    : self::CONCEPTO_ALTA_COLEGIAL,
                'cantidad' => $cantidadAlta,
                'precio' => $pedidoCombinacion->precio,
                'costo' => 0,
                'descuento' => $pedidoCombinacion->descuento,
                'descuentointegrado' => $pedidoCombinacion->descuentointegrado,
                'moneda_id' => $pedidoCombinacion->moneda_id,
                'incluyeimpuesto' => $pedidoCombinacion->incluyeimpuesto,
                'listaprecio_id' => $pedidoCombinacion->listaprecio_id,
                'deposito_id' => $paresBucket > 0.0001
                    ? $this->depositoMayorSaldo($saldosOt, $depositoFabricaId)
                    : $depositoFabricaId,
            ], $tallesAlta);
            $movimientos++;
        }

        Log::notice(
            'Ferli colegial disponibilizado OT '.$ordentrabajo->id
            .' codigo '.$ordentrabajo->codigo
            .' movimientos='.$movimientos
        );
    }

    /**
     * Anula el saldo positivo del bucket OT (sin subir al lote único).
     *
     * @param  array<int, array{clave: string, saldo: float, talles: array<string, float>, codigo: string, nombre: string}>  $saldosOt
     */
    private function anularSaldoBucketOt(
        Ordentrabajo $ordentrabajo,
        int $articuloId,
        int $combinacionId,
        array $saldosOt,
        float $precioFallback,
        mixed $moduloId,
        int $tipoConot,
        Carbon $ahora
    ): int {
        $talleIds = Talle::query()
            ->whereIn('nombre', $this->nombresTalleDeSaldos($saldosOt))
            ->pluck('id', 'nombre');

        $hechos = 0;
        foreach ($saldosOt as $depositoId => $info) {
            $talles = [];
            $cant = 0.0;
            foreach ($info['talles'] as $nombre => $cantidadTalle) {
                $cantidadTalle = (float) $cantidadTalle;
                if ($cantidadTalle <= 0.0001) {
                    continue;
                }
                $talleId = (int) ($talleIds[$nombre] ?? 0);
                if ($talleId <= 0) {
                    throw new RuntimeException(
                        'OT '.$ordentrabajo->codigo.' colegial: talle "'.$nombre.'" sin id para anular bucket.'
                    );
                }
                $talles[] = [
                    'id' => null,
                    'talle_id' => $talleId,
                    'cantidad' => $cantidadTalle,
                    'precio' => $precioFallback,
                ];
                $cant += $cantidadTalle;
            }
            if ($cant <= 0.0001 || $talles === []) {
                continue;
            }

            $this->articuloMovimientoService->guardaArticuloMovimiento('create', [
                'fecha' => $ahora,
                'fechajornada' => $ahora,
                'tipotransaccion_id' => $tipoConot,
                'concepto' => self::CONCEPTO_SALIDA_COLEGIAL,
                'pedido_combinacion_id' => null,
                'ordentrabajo_id' => $ordentrabajo->id,
                'lote' => 0,
                'articulo_id' => $articuloId,
                'combinacion_id' => $combinacionId,
                'modulo_id' => ((int) $moduloId) > 0 ? $moduloId : null,
                'cantidad' => $cant,
                'precio' => $precioFallback,
                'costo' => 0,
                'descuento' => null,
                'descuentointegrado' => null,
                'moneda_id' => null,
                'incluyeimpuesto' => null,
                'listaprecio_id' => null,
                'deposito_id' => (int) $depositoId,
            ], $talles);
            $hechos++;
        }

        return $hechos;
    }

    /**
     * @param  list<object>  $tallesPct
     * @return list<array{id: null, talle_id: int, cantidad: float, precio: float}>
     */
    private function tallesProduccionOt(array $tallesPct, float $precio): array
    {
        $porTalle = [];
        foreach ($tallesPct as $talle) {
            $talleId = (int) ($talle->talle_id ?? 0);
            $cant = (float) ($talle->cantidad ?? 0);
            if ($talleId <= 0 || $cant <= 0.0001) {
                continue;
            }
            if (! isset($porTalle[$talleId])) {
                $porTalle[$talleId] = [
                    'id' => null,
                    'talle_id' => $talleId,
                    'cantidad' => 0.0,
                    'precio' => $precio,
                ];
            }
            $porTalle[$talleId]['cantidad'] += $cant;
        }

        return array_values($porTalle);
    }

    /**
     * @param  array<int, array{talles: array<string, float>}>  $saldosOt
     * @return list<array{id: null, talle_id: int, cantidad: float, precio: float}>
     */
    private function tallesDesdeSaldoBucket(array $saldosOt, float $precio): array
    {
        $talleIds = Talle::query()
            ->whereIn('nombre', $this->nombresTalleDeSaldos($saldosOt))
            ->pluck('id', 'nombre');
        $porTalle = [];
        foreach ($saldosOt as $info) {
            foreach ($info['talles'] as $nombre => $cantidadTalle) {
                $cantidadTalle = (float) $cantidadTalle;
                if ($cantidadTalle <= 0.0001) {
                    continue;
                }
                $talleId = (int) ($talleIds[$nombre] ?? 0);
                if ($talleId <= 0) {
                    continue;
                }
                if (! isset($porTalle[$talleId])) {
                    $porTalle[$talleId] = [
                        'id' => null,
                        'talle_id' => $talleId,
                        'cantidad' => 0.0,
                        'precio' => $precio,
                    ];
                }
                $porTalle[$talleId]['cantidad'] += $cantidadTalle;
            }
        }

        return array_values($porTalle);
    }

    /**
     * @param  array<int, array{saldo: float}>  $saldosOt
     */
    private function depositoMayorSaldo(array $saldosOt, int $fallback): int
    {
        $elegido = 0;
        $mayor = 0.0001;
        foreach ($saldosOt as $depId => $info) {
            $saldo = (float) ($info['saldo'] ?? 0);
            if ($saldo > $mayor) {
                $mayor = $saldo;
                $elegido = (int) $depId;
            }
        }

        return $elegido > 0 ? $elegido : $fallback;
    }

    /**
     * @param  array<int, array{talles: array<string, float>}>  $saldosOt
     * @return list<string>
     */
    private function nombresTalleDeSaldos(array $saldosOt): array
    {
        $nombres = [];
        foreach ($saldosOt as $info) {
            foreach (array_keys($info['talles'] ?? []) as $nombre) {
                $nombre = trim((string) $nombre);
                if ($nombre !== '') {
                    $nombres[$nombre] = $nombre;
                }
            }
        }

        return array_values($nombres);
    }

    /**
     * @param  iterable<int, object>  $octs
     */
    private function altaProduccionEstandar(Ordentrabajo $ordentrabajo, iterable $octs): void
    {
        $tallesPorPedidoCombinacion = $this->agruparTallesPorPedidoCombinacion($octs);
        if ($tallesPorPedidoCombinacion === []) {
            throw new RuntimeException(
                'OT '.$ordentrabajo->codigo.' terminada sin renglones para alta de stock.'
            );
        }

        $depositoId = $this->depositoFabricaId();
        $ahora = Carbon::now();
        $tipoAlta = (int) config('consprod.TIPOTRANSACCION_ALTA_PRODUCCION', 3);

        foreach ($tallesPorPedidoCombinacion as $pedidoCombinacionId => $talles) {
            $pedidoCombinacion = $this->pedidoCombinacionRepository->find($pedidoCombinacionId);
            if (! $pedidoCombinacion) {
                throw new RuntimeException(
                    'OT '.$ordentrabajo->codigo.' sin pedido combinación '.$pedidoCombinacionId.' para alta de stock.'
                );
            }

            $cantidad = 0.0;
            foreach ($talles as $talle) {
                $cantidad += (float) $talle->cantidad;
            }
            if ($cantidad == 0.0) {
                $cantidad = (float) $pedidoCombinacion->cantidad;
            }

            $this->articuloMovimientoService->guardaArticuloMovimiento('create', [
                'fecha' => $ahora,
                'fechajornada' => $ahora,
                'tipotransaccion_id' => $tipoAlta,
                'pedido_combinacion_id' => $pedidoCombinacion->id,
                'ordentrabajo_id' => $ordentrabajo->id,
                'lote' => 0,
                'articulo_id' => $pedidoCombinacion->articulo_id,
                'combinacion_id' => $pedidoCombinacion->combinacion_id,
                'modulo_id' => $pedidoCombinacion->modulo_id,
                'concepto' => 'Alta de produccion',
                'cantidad' => $cantidad,
                'precio' => $pedidoCombinacion->precio,
                'costo' => 0,
                'descuento' => $pedidoCombinacion->descuento,
                'descuentointegrado' => $pedidoCombinacion->descuentointegrado,
                'moneda_id' => $pedidoCombinacion->moneda_id,
                'incluyeimpuesto' => $pedidoCombinacion->incluyeimpuesto,
                'listaprecio_id' => $pedidoCombinacion->listaprecio_id,
                'deposito_id' => $depositoId,
            ], $talles);
        }

        Log::notice('Ferli ALTAP al terminar OT '.$ordentrabajo->id.' codigo '.$ordentrabajo->codigo);
    }

    /**
     * @param  iterable<int, object>  $octs
     * @return array<int, list<object>>
     */
    private function agruparTallesPorPedidoCombinacion(iterable $octs): array
    {
        $out = [];
        foreach ($octs as $oct) {
            $pct = $oct->pedido_combinacion_talles;
            if (! $pct) {
                continue;
            }
            $pcId = (int) $pct->pedido_combinacion_id;
            if ($pcId <= 0) {
                continue;
            }
            $out[$pcId][] = $pct;
        }

        return $out;
    }

    /**
     * @param  iterable<int, object>  $octs
     */
    private function otTieneArticuloColegial(iterable $octs): bool
    {
        foreach ($octs as $oct) {
            $pct = $oct->pedido_combinacion_talles;
            if (! $pct) {
                continue;
            }
            $pc = $this->pedidoCombinacionRepository->find((int) $pct->pedido_combinacion_id);
            if ($pc && FerliLoteUnicoColegialSupport::esArticuloColegial((int) $pc->articulo_id)) {
                return true;
            }
        }

        return false;
    }

    private function yaTieneAltaColegial(int $ordentrabajoId, int $articuloId, int $combinacionId, int $loteUnico): bool
    {
        return Articulo_Movimiento::query()
            ->where('ordentrabajo_id', $ordentrabajoId)
            ->where('articulo_id', $articuloId)
            ->where('combinacion_id', $combinacionId)
            ->where('lote', $loteUnico)
            ->whereIn('concepto', [self::CONCEPTO_ALTA_COLEGIAL, self::CONCEPTO_ENTRADA_COLEGIAL])
            ->exists();
    }

    private function yaTieneMovimientoStock(Ordentrabajo $ordentrabajo): bool
    {
        return Articulo_Movimiento::query()
            ->where('ordentrabajo_id', $ordentrabajo->id)
            ->exists();
    }

    /**
     * @param  iterable<int, object>  $octs
     */
    private function esOtClienteStock(iterable $octs): bool
    {
        $vioCliente = false;
        foreach ($octs as $oct) {
            $clienteId = (int) ($oct->cliente_id ?? 0);
            if ($clienteId <= 0) {
                continue;
            }
            $vioCliente = true;
            if (! ReporteStockOtSituacionSupport::esClienteStock($clienteId)) {
                return false;
            }
        }

        return $vioCliente;
    }

    private function depositoFabricaId(): int
    {
        $dep = Depmae::query()
            ->where('codigo', '1')
            ->orderBy('id')
            ->first();

        return $dep ? (int) $dep->id : 1;
    }
}
