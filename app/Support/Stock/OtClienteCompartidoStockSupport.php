<?php

namespace App\Support\Stock;

use App\Models\Ventas\Pedido_Combinacion;
use App\Support\Database\SqlDialectSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Varios clientes fabrican en la misma OT. Cada uno tiene sus pares.
 * Facturar y enviar a un cliente no saca del stock los pares que otro
 * cliente de esa OT anuló y pasó a STOCK.
 *
 * El alta a STOCK queda en el bucket de la OT (lote 0). La factura del
 * compañero graba «Consumo de OT» sobre ese mismo bucket: no se netea
 * y no se vuelve a grabar.
 */
final class OtClienteCompartidoStockSupport
{
    public const CONCEPTO_CONSUMO_OT = 'Consumo de OT';

    private static ?bool $hayConsumoSinMarca = null;

    /**
     * La línea es de un cliente que fabrica en esta OT, no es STOCK
     * y no se armó consumiendo otra OT de stock.
     */
    public static function esFacturaDeCompanero(Pedido_Combinacion $linea, int $otId): bool
    {
        if ($otId <= 0 || (int) ($linea->ot_id ?? 0) !== $otId) {
            return false;
        }

        $talles = DB::table('ordentrabajo_combinacion_talle as oct')
            ->join('pedido_combinacion_talle as pct', 'pct.id', '=', 'oct.pedido_combinacion_talle_id')
            ->where('pct.pedido_combinacion_id', (int) $linea->id)
            ->where('oct.ordentrabajo_id', $otId)
            ->get(['oct.cliente_id', 'oct.ordentrabajo_stock_id']);

        if ($talles->isEmpty()) {
            return false;
        }

        foreach ($talles as $talle) {
            if (ReporteStockOtSituacionSupport::esClienteStock($talle->cliente_id ?? 0)) {
                return false;
            }
            if ((int) ($talle->ordentrabajo_stock_id ?? 0) > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Saca del saldo disponible el consumo de la factura de un compañero.
     * El picking y el alta a STOCK de la misma OT siguen contando.
     *
     * Solo el primer consumo del renglón: esos pares se fabricaron para el
     * compañero y nunca entraron al stock. Si una NC (o quitar el picking) los
     * devuelve, la devolución suma y el consumo siguiente vuelve a restar.
     */
    public static function excluirConsumoFacturaCompanero(EloquentBuilder|QueryBuilder $query, string $alias = 'articulo_movimiento'): void
    {
        self::validarAlias($alias);
        $stockId = ReporteStockOtSituacionSupport::clienteStockId();

        if (! MovimientoStockClaveFerliSupport::columnasDisponibles()) {
            $query->whereNotExists(function ($sub) use ($alias, $stockId) {
                self::restringirAConsumoDeCompanero($sub, $alias, $stockId);
            });

            return;
        }

        // Con la marca ya completa, el OR con la historia correlacionada no descarta
        // ninguna fila y el reporte de stock paga esa subconsulta en cada movimiento.
        if (! self::hayConsumoSinMarca()) {
            $query->where($alias.'.consumo_companero', 0);

            return;
        }

        // Marca grabada al crear; las filas sin marca se deducen por historia.
        $query->where(function ($q) use ($alias, $stockId) {
            $q->where($alias.'.consumo_companero', 0)
                ->orWhere(function ($sinMarca) use ($alias, $stockId) {
                    $sinMarca->whereNull($alias.'.consumo_companero')
                        ->whereNotExists(function ($sub) use ($alias, $stockId) {
                            self::restringirAConsumoDeCompanero($sub, $alias, $stockId);
                        });
                });
        });
    }

    private static function hayConsumoSinMarca(): bool
    {
        if (self::$hayConsumoSinMarca === null) {
            self::$hayConsumoSinMarca = DB::table('articulo_movimiento')
                ->whereNull('consumo_companero')
                ->exists();
        }

        return self::$hayConsumoSinMarca;
    }

    /**
     * Decide al grabar si el movimiento es el consumo de compañero que no resta saldo.
     * Misma regla que `restringirAConsumoDeCompanero`, con la historia existente en ese momento.
     *
     * @param  int|null  $movimientoId  id propio al actualizar (solo cuentan los anteriores)
     */
    public static function esConsumoCompaneroAlGrabar(
        string $concepto,
        mixed $lote,
        int $pedidoCombinacionId,
        int $ordentrabajoId,
        ?int $movimientoId
    ): bool {
        $loteTxt = trim((string) ($lote ?? ''));
        if ($concepto !== self::CONCEPTO_CONSUMO_OT
            || ($loteTxt !== '' && $loteTxt !== '0')
            || $pedidoCombinacionId <= 0
            || $ordentrabajoId <= 0) {
            return false;
        }

        $linea = Pedido_Combinacion::query()->find($pedidoCombinacionId);
        if (! $linea || ! self::esFacturaDeCompanero($linea, $ordentrabajoId)) {
            return false;
        }

        $previos = DB::table('articulo_movimiento')
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where('ordentrabajo_id', $ordentrabajoId)
            ->when($movimientoId !== null, fn ($q) => $q->where('id', '<', $movimientoId));

        $hayConsumoPrevio = (clone $previos)
            ->where('concepto', self::CONCEPTO_CONSUMO_OT)
            ->where(fn ($q) => $q->whereNull('lote')->orWhere('lote', 0))
            ->exists();
        if ($hayConsumoPrevio) {
            return false;
        }

        return ! (clone $previos)
            ->where('concepto', PedidoPickingFerliSupport::CONCEPTO_DEVOLUCION_NC)
            ->where('cantidad', '>', 0)
            ->exists();
    }

    /**
     * Deja solo las devoluciones (NC o quitar picking) del consumo excluido de un compañero.
     * Esos pares suman al saldo: el control de stock los lista para revisarlos.
     */
    public static function soloDevolucionDeConsumoCompanero(EloquentBuilder|QueryBuilder $query, string $alias = 'articulo_movimiento'): void
    {
        self::validarAlias($alias);
        $stockId = ReporteStockOtSituacionSupport::clienteStockId();

        // La devolución apunta al consumo por id en el concepto («… #161197»).
        $idConsumoOrigen = SqlDialectSupport::castEntero(
            SqlDialectSupport::parteDelimitada($alias.'.concepto', '#', 2)
        );
        $query->where(function ($prefijo) use ($alias) {
            foreach (PedidoPickingFerliSupport::prefijosConceptoReversoConsumo() as $texto) {
                $prefijo->orWhere($alias.'.concepto', 'like', $texto.'%');
            }
        })
            ->whereExists(function ($sub) use ($stockId, $idConsumoOrigen) {
                $sub->select(DB::raw('1'))
                    ->from('articulo_movimiento as am_comp_orig')
                    ->whereRaw('am_comp_orig.id = '.$idConsumoOrigen);
                if (! MovimientoStockClaveFerliSupport::columnasDisponibles()) {
                    $sub->whereExists(function ($consumo) use ($stockId) {
                        self::restringirAConsumoDeCompanero($consumo, 'am_comp_orig', $stockId);
                    });

                    return;
                }
                $sub->where(function ($marca) use ($stockId) {
                    $marca->where('am_comp_orig.consumo_companero', 1)
                        ->orWhere(function ($sinMarca) use ($stockId) {
                            $sinMarca->whereNull('am_comp_orig.consumo_companero')
                                ->whereExists(function ($consumo) use ($stockId) {
                                    self::restringirAConsumoDeCompanero($consumo, 'am_comp_orig', $stockId);
                                });
                        });
                });
            });
    }

    /**
     * Ids que la regla por historia toma hoy como consumo de compañero (para completar la marca).
     *
     * @return list<int>
     */
    public static function idsConsumoCompaneroDeducido(): array
    {
        $stockId = ReporteStockOtSituacionSupport::clienteStockId();

        return DB::table('articulo_movimiento as am')
            ->whereExists(function ($sub) use ($stockId) {
                self::restringirAConsumoDeCompanero($sub, 'am', $stockId);
            })
            ->orderBy('am.id')
            ->pluck('am.id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    private static function validarAlias(string $alias): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new \InvalidArgumentException('Alias de articulo_movimiento inválido.');
        }
    }

    /**
     * Subconsulta que existe solo si el movimiento `$alias` es el consumo excluido de un compañero.
     */
    private static function restringirAConsumoDeCompanero($sub, string $alias, int $stockId): void
    {
        $sub->select(DB::raw('1'))
            ->from('pedido_combinacion as pc_comp')
            ->whereColumn('pc_comp.id', $alias.'.pedido_combinacion_id')
            ->whereColumn('pc_comp.ot_id', $alias.'.ordentrabajo_id')
            ->where('pc_comp.ot_id', '>', 0)
            ->where($alias.'.concepto', self::CONCEPTO_CONSUMO_OT)
            ->where(function ($lote) use ($alias) {
                $lote->whereNull($alias.'.lote')
                    ->orWhere($alias.'.lote', 0);
            })
            ->whereNotExists(function ($previo) use ($alias) {
                $previo->select(DB::raw('1'))
                    ->from('articulo_movimiento as am_comp_prev')
                    ->whereColumn('am_comp_prev.pedido_combinacion_id', $alias.'.pedido_combinacion_id')
                    ->whereColumn('am_comp_prev.ordentrabajo_id', $alias.'.ordentrabajo_id')
                    ->where('am_comp_prev.concepto', self::CONCEPTO_CONSUMO_OT)
                    ->where(function ($lote) {
                        $lote->whereNull('am_comp_prev.lote')
                            ->orWhere('am_comp_prev.lote', 0);
                    })
                    ->whereColumn('am_comp_prev.id', '<', $alias.'.id');
            })
            // Si una NC reingresó los pares (alta «Devolución NC» sin consumo de origen), el consumo
            // siguiente es la refactura: egresa stock real y debe restar, no se excluye.
            ->whereNotExists(function ($alta) use ($alias) {
                $alta->select(DB::raw('1'))
                    ->from('articulo_movimiento as am_comp_alta')
                    ->whereColumn('am_comp_alta.pedido_combinacion_id', $alias.'.pedido_combinacion_id')
                    ->whereColumn('am_comp_alta.ordentrabajo_id', $alias.'.ordentrabajo_id')
                    ->where('am_comp_alta.concepto', PedidoPickingFerliSupport::CONCEPTO_DEVOLUCION_NC)
                    ->where('am_comp_alta.cantidad', '>', 0)
                    ->whereColumn('am_comp_alta.id', '<', $alias.'.id');
            })
            ->whereExists(function ($oct) use ($alias) {
                $oct->select(DB::raw('1'))
                    ->from('ordentrabajo_combinacion_talle as oct_comp')
                    ->join('pedido_combinacion_talle as pct_comp', 'pct_comp.id', '=', 'oct_comp.pedido_combinacion_talle_id')
                    ->whereColumn('pct_comp.pedido_combinacion_id', 'pc_comp.id')
                    ->whereColumn('oct_comp.ordentrabajo_id', $alias.'.ordentrabajo_id');
            })
            ->whereNotExists(function ($propio) use ($alias, $stockId) {
                $propio->select(DB::raw('1'))
                    ->from('ordentrabajo_combinacion_talle as oct_prop')
                    ->join('pedido_combinacion_talle as pct_prop', 'pct_prop.id', '=', 'oct_prop.pedido_combinacion_talle_id')
                    ->whereColumn('pct_prop.pedido_combinacion_id', 'pc_comp.id')
                    ->whereColumn('oct_prop.ordentrabajo_id', $alias.'.ordentrabajo_id')
                    ->where(function ($motivo) use ($stockId) {
                        $motivo->where('oct_prop.cliente_id', $stockId)
                            ->orWhere('oct_prop.ordentrabajo_stock_id', '>', 0);
                    });
            });
    }
}
