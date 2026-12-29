<?php

namespace App\Support\Ventas;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Movimiento;
use App\Models\Stock\Articulo_Movimiento_Talle;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Depmae;
use App\Models\Stock\Lote;
use App\Models\Stock\Modulo;
use App\Models\Ventas\Ordentrabajo;
use App\Models\Ventas\Ordentrabajo_Combinacion_Talle;
use App\Models\Ventas\Pedido_Combinacion;
use App\Models\Ventas\Pedido_Combinacion_Talle;
use App\Models\Ventas\Pedido_Picking;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Emision;
use App\Repositories\Ventas\Pedido_Combinacion_TalleRepositoryInterface;
use App\Services\Stock\Articulo_MovimientoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\ArticuloCombinacionFotoSupport;
use App\Support\Stock\CurvaModuloPresentacionSupport;
use App\Support\Stock\DepmaeCanalSupport;
use App\Support\Stock\DepmaeDisponibleVentaSupport;
use App\Support\Stock\MovimientoStockFerliSupport;
use App\Support\Stock\OtBucketSaldoSupport;
use App\Support\Stock\OtBucketStockSupport;
use App\Support\Stock\OtClienteCompartidoStockSupport;
use App\Support\Stock\OtListaEntregaSupport;
use App\Support\Stock\ReporteStockOtSituacionSupport;
use App\Support\Stock\UnidadesCajaPiezaSupport;
use App\Support\Ventas\Ferli\FacturaMostradorStockLoteFerliSupport;
use App\Support\Ventas\Ferli\NotaCreditoLineasFacturadasFerliSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use RuntimeException;

/**
 * Marca de picking en línea de pedido cliente (Ferli).
 * Origen de mercadería: OT stock / fábrica (código en picking_lote_codigo) o lote importación.
 * Solo depósitos de fábrica: no se toma stock de locales ni de copias Anita «(local …)».
 */
final class PedidoPickingFerliSupport
{
    public const MARCADO = 'S';

    public const NO_MARCADO = 'N';

    public const FACTURADO = 'S';

    /** Filtro del modal de consulta de pickings. */
    public const ESTADO_PENDIENTES = 'pendientes';

    public const ESTADO_FACTURADOS = 'facturados';

    public const ESTADO_TODOS = 'todos';

    public const CONCEPTO_DEVOLUCION_NC_PICKING_PREFIJO = 'Devolución NC OT/lote #';

    /** Reverso al quitar picking (antes de facturar). */
    public const CONCEPTO_DEVOLUCION_PICKING_PREFIJO = 'Devolución picking #';

    public const CONCEPTO_DEVOLUCION_NC_PICKING_LEGADO_PREFIJO = 'Devolución NC picking #';

    /** Entrada de OT fabricada para el cliente (sin consumo previo). */
    public const CONCEPTO_DEVOLUCION_NC = 'Devolución NC';

    /** ND que cancela una NC: saca del stock la entrada de esa NC. */
    public const CONCEPTO_REVERSO_DEVOLUCION_NC_PREFIJO = 'Reverso Devolución NC #';

    /** @return list<string> */
    public static function prefijosConceptoReversoConsumo(): array
    {
        return [
            self::CONCEPTO_DEVOLUCION_PICKING_PREFIJO,
            self::CONCEPTO_DEVOLUCION_NC_PICKING_PREFIJO,
            self::CONCEPTO_DEVOLUCION_NC_PICKING_LEGADO_PREFIJO,
        ];
    }

    public const CONCEPTO_CONSUMO_OT = 'Consumo de OT';

    private const SESSION_PICKING_ACTIVO = 'picking_pedido_activo_id';

    public static function habilitado(): bool
    {
        return EntornoEmpresaSupport::esFerli()
            || MovimientoStockFerliSupport::esCalzadosFerli();
    }

    /**
     * Alta de OT: solo líneas que todavía hay que fabricar.
     * Picking ya sacó el par de stock; facturado no se vuelve a fabricar.
     */
    public static function restringirLineaPendienteDeFabricar($query): void
    {
        if (! self::habilitado()) {
            return;
        }

        $query->where(function ($w) {
            $w->whereNull('picking')
                ->orWhere('picking', '<>', self::MARCADO);
        });
        $query->where(function ($w) {
            $w->whereNull('picking_facturado')
                ->orWhere('picking_facturado', '<>', self::FACTURADO);
        });
    }

    /**
     * Mensaje si la línea ya se cumplió por picking y no corresponde una OT nueva.
     */
    public static function errorSiLineaNoGeneraOt(Pedido_Combinacion $linea): ?string
    {
        if (! self::habilitado()) {
            return null;
        }

        $texto = self::textoLineaParaOt($linea);

        if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
            return $texto.' ya está facturada. No se puede generar la OT.';
        }

        if (($linea->picking ?? self::NO_MARCADO) === self::MARCADO) {
            return $texto.' ya está en un picking y el par salió de stock. No se puede generar la OT.';
        }

        return null;
    }

    private static function textoLineaParaOt(Pedido_Combinacion $linea): string
    {
        $pedido = $linea->pedidos;
        $codigo = $pedido->codigo ?? $linea->pedido_id;
        $nombre = trim((string) ($linea->articulos->descripcion ?? ''));

        if ($nombre !== '') {
            return 'La línea '.$nombre.' del pedido '.$codigo;
        }

        return 'La línea del pedido '.$codigo;
    }

    public static function crearPicking(?string $fechaYmd = null, ?string $observacion = null): Pedido_Picking
    {
        return DB::transaction(function () use ($fechaYmd, $observacion) {
            $codigo = (int) Pedido_Picking::query()->lockForUpdate()->max('codigo') + 1;
            $picking = Pedido_Picking::query()->create([
                'codigo' => $codigo,
                'fecha' => $fechaYmd ?: now()->toDateString(),
                'usuario_id' => Auth::id(),
                'observacion' => $observacion ? trim($observacion) : null,
            ]);
            self::setPickingActivoId((int) $picking->id);

            return $picking;
        });
    }

    public static function setPickingActivoId(?int $pickingId): void
    {
        if ($pickingId && $pickingId > 0) {
            Session::put(self::SESSION_PICKING_ACTIVO, $pickingId);
        } else {
            Session::forget(self::SESSION_PICKING_ACTIVO);
        }
    }

    public static function pickingActivoId(): ?int
    {
        $id = (int) Session::get(self::SESSION_PICKING_ACTIVO, 0);

        return $id > 0 ? $id : null;
    }

    public static function findPicking(?int $pickingId = null, ?int $codigo = null): ?Pedido_Picking
    {
        if ($pickingId && $pickingId > 0) {
            return Pedido_Picking::query()->find($pickingId);
        }
        if ($codigo && $codigo > 0) {
            return Pedido_Picking::query()->where('codigo', $codigo)->first();
        }

        return null;
    }

    /**
     * Consulta del workbench: manda el número escrito.
     * Un id oculto de una elección anterior no puede listar otro picking
     * mientras el campo sigue mostrando el número nuevo. Número vacío = todos.
     *
     * @return array{picking: ?Pedido_Picking, id: ?int, codigo: ?int}
     */
    public static function resolverPickingConsulta(?int $pickingId, ?int $codigo): array
    {
        $codigo = $codigo && $codigo > 0 ? $codigo : null;
        if ($codigo === null) {
            return ['picking' => null, 'id' => null, 'codigo' => null];
        }

        $pickingId = $pickingId && $pickingId > 0 ? $pickingId : null;
        if ($pickingId) {
            $porId = self::findPicking($pickingId, null);
            if ($porId && (int) $porId->codigo === $codigo) {
                return ['picking' => $porId, 'id' => (int) $porId->id, 'codigo' => $codigo];
            }
        }

        $porCodigo = self::findPicking(null, $codigo);

        return [
            'picking' => $porCodigo,
            'id' => $porCodigo ? (int) $porCodigo->id : null,
            'codigo' => $codigo,
        ];
    }

    /**
     * Resuelve cabecera: id/código pedido → sesión → crea nuevo del día.
     */
    public static function resolverPickingParaMarcar(?int $pickingId = null, ?int $codigo = null): Pedido_Picking
    {
        $picking = self::findPicking($pickingId, $codigo);
        if ($picking) {
            self::setPickingActivoId((int) $picking->id);

            return $picking;
        }

        $activoId = self::pickingActivoId();
        if ($activoId) {
            $activo = Pedido_Picking::query()->find($activoId);
            if ($activo) {
                return $activo;
            }
        }

        return self::crearPicking();
    }

    /**
     * Listado del modal de pickings.
     * - Nº numérico: por código (único) en cualquier fecha; incluye facturados (reimpresión).
     * - Estado pendientes: todas las fechas (no hace falta acordarse del día).
     * - Estado facturados / todos: filtra por la fecha indicada.
     *
     * @param  self::ESTADO_*|string|null  $estado
     * @return list<array<string, mixed>>
     */
    public static function listarPendientesDia(
        ?string $fechaYmd = null,
        ?string $texto = null,
        ?string $estado = null
    ): array {
        $fecha = $fechaYmd ?: now()->toDateString();
        $texto = trim((string) $texto);
        $buscaPorCodigo = $texto !== '' && ctype_digit($texto);
        $estado = self::normalizarEstadoConsulta($estado);

        $q = Pedido_Picking::query()->with(['usuario:id,nombre']);

        if ($buscaPorCodigo) {
            $q->where('codigo', (int) $texto);
        } else {
            if ($estado !== self::ESTADO_PENDIENTES) {
                $q->whereDate('fecha', $fecha);
            }

            $q->whereHas('lineas', function ($w) use ($estado) {
                $w->where('picking', self::MARCADO)
                    ->where(function ($e) {
                        $e->whereNull('estado')->orWhere('estado', '<>', 'A');
                    });

                if ($estado === self::ESTADO_PENDIENTES) {
                    $w->where(function ($f) {
                        $f->whereNull('picking_facturado')
                            ->orWhere('picking_facturado', '<>', self::FACTURADO);
                    });
                } elseif ($estado === self::ESTADO_FACTURADOS) {
                    $w->where('picking_facturado', self::FACTURADO);
                }
            });

            if ($texto !== '') {
                $q->where('observacion', 'like', '%'.$texto.'%');
            }
        }

        $q->orderByDesc('codigo');

        $filas = [];
        foreach ($q->get() as $picking) {
            $lineas = Pedido_Combinacion::query()
                ->with(['pedidos.clientes'])
                ->where('picking_id', $picking->id)
                ->where('picking', self::MARCADO)
                ->where(function ($e) {
                    $e->whereNull('estado')->orWhere('estado', '<>', 'A');
                })
                ->get();

            $lineasPendientes = $lineas->filter(
                static fn ($l) => ($l->picking_facturado ?? self::NO_MARCADO) !== self::FACTURADO
            );
            $lineasFacturadas = $lineas->count() - $lineasPendientes->count();

            if (! $buscaPorCodigo) {
                if ($estado === self::ESTADO_PENDIENTES && $lineasPendientes->isEmpty()) {
                    continue;
                }
                if ($estado === self::ESTADO_FACTURADOS && $lineasFacturadas === 0) {
                    continue;
                }
            }

            $lineasClientes = match (true) {
                $buscaPorCodigo, $estado === self::ESTADO_TODOS => $lineas,
                $estado === self::ESTADO_FACTURADOS => $lineas->filter(
                    static fn ($l) => ($l->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO
                ),
                default => $lineasPendientes,
            };

            $clientes = $lineasClientes->map(fn ($l) => (string) ($l->pedidos->clientes->nombre ?? ''))
                ->filter()
                ->unique()
                ->values();

            $estadoEtiqueta = $lineasPendientes->isEmpty()
                ? ($lineasFacturadas > 0 ? 'Facturado' : 'Vacío')
                : ($lineasFacturadas > 0 ? 'Parcial' : 'Pendiente');

            $filas[] = [
                'id' => (int) $picking->id,
                'codigo' => (int) $picking->codigo,
                'fecha' => $picking->fecha?->format('Y-m-d'),
                'usuario' => $picking->usuario->nombre ?? '',
                'observacion' => (string) ($picking->observacion ?? ''),
                'estado' => $estadoEtiqueta,
                'lineas_pendientes' => $lineasPendientes->count(),
                'lineas_facturadas' => $lineasFacturadas,
                'puede_borrar' => $lineasFacturadas === 0 && $lineas->isNotEmpty(),
                'clientes' => $clientes->count(),
                'clientes_nombres' => $clientes->take(4)->implode(', '),
            ];
        }

        return $filas;
    }

    /**
     * Pickings que todavía reciben tareas: tienen líneas sin facturar,
     * o es el picking de la sesión y aún no tiene líneas.
     * Uno facturado por completo no entra.
     *
     * @return list<array{id: int, codigo: int, fecha: string, lineas_pendientes: int, clientes: string, es_actual: bool}>
     */
    public static function pickingsAbiertosParaAsignar(): array
    {
        $conteo = Pedido_Combinacion::query()
            ->where('picking', self::MARCADO)
            ->whereNotNull('picking_id')
            ->where('picking_id', '>', 0)
            ->where(function ($q) {
                $q->whereNull('estado')->orWhere('estado', '<>', 'A');
            })
            ->groupBy('picking_id', 'picking_facturado')
            ->select(['picking_id', 'picking_facturado'])
            ->selectRaw('COUNT(*) as n')
            ->get();

        $pendientes = [];
        $totales = [];
        foreach ($conteo as $row) {
            $id = (int) $row->picking_id;
            $n = (int) $row->n;
            $totales[$id] = ($totales[$id] ?? 0) + $n;
            if (($row->picking_facturado ?? self::NO_MARCADO) !== self::FACTURADO) {
                $pendientes[$id] = ($pendientes[$id] ?? 0) + $n;
            }
        }

        $ids = array_keys($pendientes);
        $activoId = (int) (self::pickingActivoId() ?? 0);
        if ($activoId > 0 && ! isset($pendientes[$activoId]) && (int) ($totales[$activoId] ?? 0) === 0) {
            $ids[] = $activoId;
            $pendientes[$activoId] = 0;
        }

        $vaciosHoy = Pedido_Picking::query()
            ->where('fecha', now()->toDateString())
            ->whereDoesntHave('lineas')
            ->pluck('id');
        foreach ($vaciosHoy as $vacioId) {
            $vacioId = (int) $vacioId;
            if ($vacioId > 0 && ! isset($pendientes[$vacioId]) && (int) ($totales[$vacioId] ?? 0) === 0) {
                $ids[] = $vacioId;
                $pendientes[$vacioId] = 0;
            }
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        $nombres = DB::table('pedido_combinacion as pc')
            ->join('pedido as p', 'p.id', '=', 'pc.pedido_id')
            ->leftJoin('cliente as c', 'c.id', '=', 'p.cliente_id')
            ->whereIn('pc.picking_id', $ids)
            ->where('pc.picking', self::MARCADO)
            ->where(function ($q) {
                $q->whereNull('pc.estado')->orWhere('pc.estado', '<>', 'A');
            })
            ->where(function ($q) {
                $q->whereNull('pc.picking_facturado')
                    ->orWhere('pc.picking_facturado', '<>', self::FACTURADO);
            })
            ->select(['pc.picking_id', 'c.nombre'])
            ->distinct()
            ->get()
            ->groupBy('picking_id');

        $filas = [];
        $pickings = Pedido_Picking::query()->whereIn('id', $ids)->orderByDesc('codigo')->get();
        foreach ($pickings as $picking) {
            $id = (int) $picking->id;
            $clientes = ($nombres[$id] ?? collect())
                ->pluck('nombre')
                ->filter()
                ->unique()
                ->take(4)
                ->implode(', ');
            $filas[] = [
                'id' => $id,
                'codigo' => (int) $picking->codigo,
                'fecha' => $picking->fecha?->format('d/m/Y') ?? '',
                'lineas_pendientes' => (int) ($pendientes[$id] ?? 0),
                'clientes' => $clientes,
                'es_actual' => $id === $activoId,
            ];
        }

        return $filas;
    }

    /**
     * Pasa líneas ya preparadas a otro picking abierto. No toca el stock.
     *
     * @param  list<int>  $pedidoCombinacionIds
     * @return array{ok?: bool, error?: string, picking_id?: int, picking_codigo?: int, cantidad?: int, aviso?: string}
     */
    public static function cambiarPickingLineas(array $pedidoCombinacionIds, int $pickingDestinoId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $pedidoCombinacionIds), fn ($id) => $id > 0)));
        if ($ids === []) {
            return ['error' => 'Seleccione al menos una línea'];
        }
        if ($pickingDestinoId <= 0) {
            return ['error' => 'Elija el picking destino'];
        }

        $destino = Pedido_Picking::query()->find($pickingDestinoId);
        if (! $destino) {
            return ['error' => 'El picking destino no existe'];
        }

        $abiertos = collect(self::pickingsAbiertosParaAsignar())->keyBy('id');
        if (! $abiertos->has((int) $destino->id)) {
            return ['error' => 'El picking #'.$destino->codigo.' ya fue facturado o no está abierto'];
        }

        $lineas = Pedido_Combinacion::query()->whereIn('id', $ids)->get();
        if ($lineas->count() !== count($ids)) {
            return ['error' => 'Hay líneas inexistentes'];
        }

        foreach ($lineas as $linea) {
            if (($linea->estado ?? 'N') === 'A') {
                return ['error' => 'La línea '.$linea->id.' está anulada'];
            }
            if (($linea->picking ?? self::NO_MARCADO) !== self::MARCADO) {
                return ['error' => 'La línea '.$linea->id.' no está preparada'];
            }
            if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
                return ['error' => 'La línea '.$linea->id.' ya fue facturada'];
            }
            if ((int) $linea->picking_id === (int) $destino->id) {
                return ['error' => 'La línea ya está en el picking #'.$destino->codigo];
            }
        }

        DB::transaction(function () use ($lineas, $destino) {
            foreach ($lineas as $linea) {
                $linea->picking_id = $destino->id;
                $linea->save();
            }
            self::setPickingActivoId((int) $destino->id);
        });

        $cantidad = $lineas->count();

        return [
            'ok' => true,
            'picking_id' => (int) $destino->id,
            'picking_codigo' => (int) $destino->codigo,
            'cantidad' => $cantidad,
            'aviso' => $cantidad.' línea(s) pasaron al picking #'.$destino->codigo.'. El stock no se movió.',
        ];
    }

    /**
     * @return self::ESTADO_PENDIENTES|self::ESTADO_FACTURADOS|self::ESTADO_TODOS
     */
    public static function normalizarEstadoConsulta(?string $estado): string
    {
        $estado = strtolower(trim((string) $estado));

        return match ($estado) {
            self::ESTADO_FACTURADOS, 'facturado' => self::ESTADO_FACTURADOS,
            self::ESTADO_TODOS, 'all', 'todas' => self::ESTADO_TODOS,
            default => self::ESTADO_PENDIENTES,
        };
    }

    public static function marcar(
        int $pedidoCombinacionId,
        string $loteCodigo,
        ?int $depositoId = null,
        ?int $pickingId = null,
        ?int $pickingCodigo = null,
        ?int $ordentrabajoId = null
    ): array {
        $linea = Pedido_Combinacion::query()->with(['pedidos', 'pedido_combinacion_talles'])->find($pedidoCombinacionId);
        if (! $linea) {
            return ['error' => 'Línea de pedido inexistente'];
        }
        if (($linea->estado ?? 'N') === 'A') {
            return ['error' => 'La línea está anulada'];
        }
        if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
            return ['error' => 'La línea ya fue facturada desde picking'];
        }

        $loteCodigo = trim($loteCodigo);
        if ($loteCodigo === '' || $loteCodigo === '0') {
            return ['error' => 'Indique el número de OT stock / lote a preparar'];
        }

        $depositoId = $depositoId && $depositoId > 0 ? $depositoId : null;
        $ordentrabajoId = $ordentrabajoId && $ordentrabajoId > 0 ? $ordentrabajoId : null;
        $validacionStock = self::validarSaldoLoteDepositoParaMarcar(
            $linea,
            $loteCodigo,
            $depositoId,
            $ordentrabajoId
        );
        if (! empty($validacionStock['error'])) {
            return $validacionStock;
        }
        $depositoId = (int) ($validacionStock['deposito_id'] ?? 0);
        if ($depositoId <= 0) {
            return ['error' => 'No se pudo determinar el depósito del stock para ese lote/OT'];
        }

        $avisoOt = self::avisoSiOtNoListaParaVenta($loteCodigo, $ordentrabajoId, $depositoId);
        if ($avisoOt !== null) {
            return ['error' => $avisoOt];
        }

        if (($linea->picking ?? self::NO_MARCADO) === self::MARCADO) {
            return ['error' => 'La línea ya está preparada'];
        }

        $picking = self::resolverPickingParaMarcar($pickingId, $pickingCodigo);

        try {
            DB::transaction(function () use ($linea, $picking, $loteCodigo, $depositoId, $ordentrabajoId) {
                // Serializa dos preparaciones del mismo lote/OT. El saldo se vuelve a leer adentro.
                self::errorSiOtAsignadaAOtroPedido($linea, $loteCodigo, $ordentrabajoId, true);
                $revalida = self::validarSaldoLoteDepositoParaMarcar(
                    $linea,
                    $loteCodigo,
                    $depositoId,
                    $ordentrabajoId
                );
                if (! empty($revalida['error'])) {
                    throw new RuntimeException((string) $revalida['error']);
                }
                $avisoOt = self::avisoSiOtNoListaParaVenta($loteCodigo, $ordentrabajoId, $depositoId);
                if ($avisoOt !== null) {
                    throw new RuntimeException($avisoOt);
                }

                $linea->picking = self::MARCADO;
                $linea->picking_id = $picking->id;
                $linea->picking_lote_codigo = $loteCodigo;
                $linea->picking_deposito_id = $depositoId;
                $linea->picking_ordentrabajo_id = $ordentrabajoId;
                $linea->picking_at = now();
                $linea->picking_usuario_id = Auth::id();
                $linea->save();

                // Atrapa mercadería: sale del saldo al preparar (no espera la factura).
                self::grabarConsumoStock(
                    $linea->fresh(['articulos', 'combinaciones', 'pedido_combinacion_talles']),
                    now()->toDateString(),
                    0,
                    $loteCodigo,
                    $depositoId,
                    $ordentrabajoId
                );
            });
        } catch (RuntimeException $e) {
            return ['error' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['error' => 'No se pudo preparar: '.$e->getMessage()];
        }

        $linea->refresh();

        return [
            'ok' => true,
            'pedido_combinacion_id' => $linea->id,
            'picking' => $linea->picking,
            'picking_id' => (int) $picking->id,
            'picking_codigo' => (int) $picking->codigo,
            'picking_lote_codigo' => $linea->picking_lote_codigo,
            'picking_deposito_id' => $linea->picking_deposito_id,
            'picking_ordentrabajo_id' => $linea->picking_ordentrabajo_id,
            'aviso' => 'Línea preparada y stock descontado del lote/OT (queda reservado hasta facturar o quitar picking).',
        ];
    }

    /**
     * Texto histórico. El picking ya no frena por este motivo: otro cliente puede
     * llevar los pares que quedan si cada talle alcanza.
     */
    public static function mensajeOtAsignadaAOtroPedido(string $otCodigo, string $pedidoCodigo, string $clienteNombre): string
    {
        $clienteNombre = trim($clienteNombre);
        $quien = $clienteNombre !== '' ? ' ('.$clienteNombre.')' : '';

        return 'La OT '.$otCodigo.' ya está asignada al pedido '.$pedidoCodigo.$quien.'. No se puede usar en otro pedido.';
    }

    /**
     * No rechaza porque la OT ya salió hacia otro cliente.
     * Con $bloquear, toma lock de la OT para que dos preparaciones no descuenten el mismo saldo.
     *
     * @return null
     */
    public static function errorSiOtAsignadaAOtroPedido(
        Pedido_Combinacion $linea,
        string $loteCodigo,
        ?int $ordentrabajoId = null,
        bool $bloquear = false
    ): ?string {
        unset($linea);
        if (! $bloquear) {
            return null;
        }

        $ot = self::resolverOtProduccion($loteCodigo, $ordentrabajoId);
        if ($ot !== null) {
            Ordentrabajo::query()->whereKey($ot->id)->lockForUpdate()->first(['id']);
        }

        return null;
    }

    /**
     * El modal muestra el saldo que queda. No se oculta una OT porque otro cliente ya se llevó una parte.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    public static function marcarOtAsignadasAOtroPedido(array $filas, int $exceptoPedidoId): array
    {
        unset($exceptoPedidoId);

        return $filas;
    }

    private static function resolverOtProduccion(string $loteCodigo, ?int $ordentrabajoId): ?Ordentrabajo
    {
        $otId = (int) ($ordentrabajoId ?? 0);
        $codigo = trim($loteCodigo);
        $ot = null;
        if ($otId > 0) {
            $ot = Ordentrabajo::query()->find($otId, ['id', 'codigo']);
        }
        if ($ot === null && $codigo !== '' && $codigo !== '0') {
            $ot = Ordentrabajo::query()->where('codigo', $codigo)->first(['id', 'codigo']);
        }

        return $ot;
    }

    /**
     * La OT en producción o pendiente no sale a la venta. El texto es el mismo aviso de Stock por OT.
     */
    public static function avisoSiOtNoListaParaVenta(string $loteCodigo, ?int $ordentrabajoId, int $depositoId): ?string
    {
        $ot = self::resolverOtProduccion($loteCodigo, $ordentrabajoId);
        if ($ot === null) {
            return null;
        }

        $codigo = trim((string) ($ot->codigo ?? ''));

        return OtListaEntregaSupport::avisoDeIds(
            [(int) $ot->id],
            $depositoId,
            $codigo !== '' ? $codigo : trim($loteCodigo)
        );
    }

    /**
     * Exige depósito con saldo neto del bucket elegido (OT lote=0 o lote importado).
     *
     * @return array{error?: string, saldo?: float, deposito_id?: int}
     */
    public static function validarSaldoLoteDepositoParaMarcar(
        Pedido_Combinacion $linea,
        string $loteCodigo,
        ?int $depositoId,
        ?int $ordentrabajoId = null
    ): array {
        $articuloId = (int) ($linea->articulo_id ?? 0);
        $combinacionId = (int) ($linea->combinacion_id ?? 0);
        if ($articuloId <= 0 || $combinacionId <= 0) {
            return ['error' => 'La línea no tiene artículo/combinación para validar stock'];
        }

        if (! $depositoId || $depositoId <= 0) {
            $saldos = self::saldosNetosLotePorDeposito($articuloId, $combinacionId, $loteCodigo);
            $conSaldo = [];
            foreach ($saldos as $depId => $info) {
                if ((float) ($info['saldo'] ?? 0) > 0.0001) {
                    $conSaldo[(int) $depId] = $info;
                }
            }
            if (count($conSaldo) === 1) {
                $depositoId = (int) array_key_first($conSaldo);
            } else {
                $sugerencias = self::formatearSugerenciasDepositosConSaldo($saldos);
                $msg = "Elegí el lote/OT {$loteCodigo} con F1: el depósito sale del stock.";
                if ($sugerencias !== '') {
                    $msg .= ' Hay saldo en más de un depósito: '.$sugerencias.'.';
                }

                return ['error' => $msg, 'saldo' => 0.0, 'deposito_id' => 0];
            }
        }

        if ($errorDeposito = self::errorSiDepositoNoPermitidoParaPicking((int) $depositoId)) {
            return [
                'error' => $errorDeposito,
                'saldo' => 0.0,
                'deposito_id' => (int) $depositoId,
            ];
        }

        $bucket = self::resolverBucketConsumoAsignado(
            $articuloId,
            $combinacionId,
            $loteCodigo,
            $depositoId,
            $ordentrabajoId
        );
        $saldoElegido = (float) ($bucket['saldo'] ?? 0);
        $cantidadLinea = (float) ($linea->cantidad ?? 0);
        if ($cantidadLinea <= 0) {
            $cantidadLinea = (float) $linea->pedido_combinacion_talles->sum('cantidad');
        }

        if ($saldoElegido <= 0.0001) {
            $saldos = self::saldosNetosLotePorDeposito($articuloId, $combinacionId, $loteCodigo);
            $sugerencias = self::formatearSugerenciasDepositosConSaldo($saldos);
            $depTxt = self::etiquetaDeposito($depositoId);
            $msg = "El lote/OT {$loteCodigo} no tiene saldo en el depósito {$depTxt}.";
            if ($sugerencias !== '') {
                $msg .= ' Saldo disponible en: '.$sugerencias.'. Use F1 y Elegir.'
                    .' No cambie el depósito del alta de producción: si el lote ya fue reubicado, el alta sigue en el depósito original.';
            } else {
                $msg .= ' No hay saldo pendiente para ese lote/OT.';
            }

            return ['error' => $msg, 'saldo' => 0.0, 'deposito_id' => $depositoId];
        }

        if ($cantidadLinea > 0 && ($saldoElegido + 0.0001) < $cantidadLinea) {
            $depTxt = self::etiquetaDeposito($depositoId);
            $saldoFmt = self::textoPares($saldoElegido);
            $cantFmt = self::textoPares($cantidadLinea);
            $saldos = self::saldosNetosLotePorDeposito($articuloId, $combinacionId, $loteCodigo);
            $sugerencias = self::formatearSugerenciasDepositosConSaldo($saldos);
            $msg = "Saldo insuficiente del lote/OT {$loteCodigo} en {$depTxt}: hay {$saldoFmt} pares y la línea pide {$cantFmt}.";
            if ($sugerencias !== '') {
                $msg .= ' Saldo en: '.$sugerencias.'. Use F1 y Elegir ese depósito.'
                    .' No cambie el depósito del alta de producción: si el lote ya fue reubicado, el alta sigue en el depósito original.';
            }

            return [
                'error' => $msg,
                'saldo' => $saldoElegido,
                'deposito_id' => $depositoId,
            ];
        }

        $linea->loadMissing(['pedido_combinacion_talles.talles']);
        // Abierto o cerrado da igual: no se puede sacar de un talle más pares de los que hay.
        $numeracionSupera = self::mensajeSiNumeracionSuperaElLote(
            self::curvaDesdeTallesPedido($linea),
            $bucket['talles'] ?? []
        );
        if ($numeracionSupera !== null) {
            return [
                'error' => $numeracionSupera,
                'saldo' => $saldoElegido,
                'deposito_id' => $depositoId,
            ];
        }

        return ['saldo' => $saldoElegido, 'deposito_id' => $depositoId];
    }

    /**
     * Rechaza bajar pares de un lote/OT cuando el bucket que se va a grabar no los tiene.
     * El total y cada talle se miran por separado: alcanza el total y falta un talle, también corta.
     *
     * @param  array<string, float|int>  $tallesStock
     * @param  array<string, float|int>  $curvaPedido
     */
    public static function errorSiBucketNoAlcanza(
        float $saldo,
        array $tallesStock,
        float $paresPedidos,
        array $curvaPedido,
        string $loteCodigo,
        string $depositoTxt
    ): ?string {
        $loteCodigo = trim($loteCodigo);
        $ref = $loteCodigo !== '' && $loteCodigo !== '0' ? $loteCodigo : 'indicado';
        if ($paresPedidos <= 0.0001 && $curvaPedido === []) {
            return null;
        }
        // Un talle en negativo que la línea no pide no le resta pares: el control por talle
        // de abajo ya mira los que sí pide.
        $curvaNormalizada = self::normalizarCurvaNumeracion($curvaPedido);
        if ($curvaNormalizada !== []) {
            foreach (self::normalizarCurvaNumeracion($tallesStock) as $talle => $cantidad) {
                if ($cantidad < 0 && ! isset($curvaNormalizada[$talle])) {
                    $saldo -= $cantidad;
                }
            }
        }
        if ($saldo + 0.0001 < $paresPedidos) {
            if ($saldo <= 0.0001) {
                return 'El lote/OT '.$ref.' no tiene saldo en el depósito '.$depositoTxt.'.';
            }

            return 'Saldo insuficiente del lote/OT '.$ref.' en '.$depositoTxt
                .': hay '.self::textoPares($saldo)
                .' pares y se piden '.self::textoPares($paresPedidos).'.';
        }

        return self::mensajeSiNumeracionSuperaElLote($curvaPedido, $tallesStock);
    }

    /**
     * Saldo del bucket que recibe el egreso. Con `$grabaEnLote` el movimiento se graba
     * con `lote` = `$loteCodigo` (si ese código es una OT del mismo artículo y combinación,
     * cae en el bucket de la OT); sin él, con lote 0 y la OT `$otId` (o la del código).
     *
     * @param  array<string, float|int>  $curvaPorTalle
     */
    public static function errorSiEgresoBucketSuperaSaldo(
        int $articuloId,
        int $combinacionId,
        string $loteCodigo,
        int $depositoId,
        float $pares,
        array $curvaPorTalle,
        bool $grabaEnLote,
        int $otId = 0,
        int $excluirPedidoCombinacionId = 0,
        int $excluirMovimientoStockId = 0
    ): ?string {
        if ($articuloId <= 0 || $combinacionId <= 0 || $depositoId <= 0) {
            return 'Faltan artículo, combinación o depósito para validar el stock.';
        }

        $loteCodigo = trim($loteCodigo);
        if ($grabaEnLote) {
            $loteGrabar = $loteCodigo !== '' ? $loteCodigo : '0';
            $otGrabar = 0;
        } else {
            $loteGrabar = 0;
            $otGrabar = $otId;
            if ($otGrabar <= 0 && $loteCodigo !== '' && $loteCodigo !== '0') {
                $otGrabar = (int) (Ordentrabajo::query()->where('codigo', $loteCodigo)->value('id') ?? 0);
            }
        }

        $bucket = OtBucketSaldoSupport::saldoBucket(
            $articuloId,
            $combinacionId,
            $loteGrabar,
            $otGrabar,
            $depositoId,
            $excluirPedidoCombinacionId,
            $excluirMovimientoStockId
        );

        return self::errorSiBucketNoAlcanza(
            $bucket['saldo'],
            $bucket['talles'],
            $pares,
            $curvaPorTalle,
            $loteCodigo !== '' ? $loteCodigo : (string) $otGrabar,
            self::etiquetaDeposito($depositoId)
        );
    }

    /**
     * Consumo al armar una OT con stock de otra: el lote que se graba es el id/código de la OT origen.
     * Al regrabar la misma línea, sus pares ya descontados vuelven al disponible.
     */
    public static function errorSiConsumoOtStockSuperaSaldo(
        int $pedidoCombinacionId,
        string $loteCodigo,
        ?float $paresCabecera = null,
        ?int $depositoId = null
    ): ?string {
        $linea = Pedido_Combinacion::query()
            ->with(['pedido_combinacion_talles.talles'])
            ->find($pedidoCombinacionId);
        if (! $linea) {
            return 'La línea de pedido no existe para validar el stock.';
        }

        $curva = self::curvaDesdeTallesPedido($linea);
        $sumaTalles = 0.0;
        foreach ($curva as $cant) {
            $sumaTalles += (float) $cant;
        }
        $pide = $paresCabecera !== null ? (float) $paresCabecera : (float) ($linea->cantidad ?? 0);
        if ($pide <= 0.0001) {
            $pide = $sumaTalles;
        }

        $deposito = (int) ($depositoId ?? 0);
        if ($deposito <= 0) {
            $deposito = (int) Articulo_Movimiento::query()
                ->where('pedido_combinacion_id', $pedidoCombinacionId)
                ->where('deposito_id', '>', 0)
                ->orderByDesc('id')
                ->value('deposito_id');
        }
        if ($deposito <= 0) {
            $deposito = 1;
        }

        if (self::lineaYaEgresoLoQuePide(
            $pedidoCombinacionId,
            (int) $linea->articulo_id,
            (int) $linea->combinacion_id,
            trim($loteCodigo),
            $deposito,
            $curva,
            $pide
        )) {
            return null;
        }

        return self::errorSiEgresoBucketSuperaSaldo(
            (int) $linea->articulo_id,
            (int) $linea->combinacion_id,
            trim($loteCodigo),
            $deposito,
            $pide,
            $curva,
            true,
            0,
            $pedidoCombinacionId
        );
    }

    /**
     * La línea ya egresó ese artículo, combinación, lote y depósito, talle por talle, al menos lo que pide.
     * Regrabarla no saca pares nuevos: no se controla contra el saldo de hoy, que pudo quedar
     * negativo por movimientos posteriores de otros comprobantes.
     * Otro artículo o combinación no cuenta: ese consumo es de otro stock y se vuelve a controlar.
     *
     * @param  array<string, float>  $curva
     */
    private static function lineaYaEgresoLoQuePide(
        int $pedidoCombinacionId,
        int $articuloId,
        int $combinacionId,
        string $loteCodigo,
        int $depositoId,
        array $curva,
        float $pide
    ): bool {
        if ($pedidoCombinacionId <= 0 || $articuloId <= 0 || $combinacionId <= 0
            || $loteCodigo === '' || $loteCodigo === '0' || $depositoId <= 0) {
            return false;
        }

        $egresado = [];
        $rows = DB::table('articulo_movimiento as am')
            ->join('articulo_movimiento_talle as amt', 'amt.articulo_movimiento_id', '=', 'am.id')
            ->join('talle as t', 't.id', '=', 'amt.talle_id')
            ->where('am.pedido_combinacion_id', $pedidoCombinacionId)
            ->where('am.articulo_id', $articuloId)
            ->where('am.combinacion_id', $combinacionId)
            ->where('am.lote', $loteCodigo)
            ->where('am.deposito_id', $depositoId)
            ->groupBy('t.nombre')
            ->select(['t.nombre as talle', DB::raw('SUM(amt.cantidad) as cantidad')])
            ->get();
        foreach ($rows as $row) {
            $egresado[trim((string) $row->talle)] = -1 * (float) $row->cantidad;
        }
        $egresado = self::normalizarCurvaNumeracion($egresado);
        if ($egresado === []) {
            return false;
        }

        if (array_sum($egresado) + 0.0001 < $pide) {
            return false;
        }
        foreach (self::normalizarCurvaNumeracion($curva) as $talle => $cantidad) {
            if (($egresado[$talle] ?? 0) + 0.0001 < $cantidad) {
                return false;
            }
        }

        return true;
    }

    /**
     * Saldo neto por depósito del bucket preferido (lote importado vs OT lote=0).
     * No suma buckets distintos: el modal / Excel los muestran separados.
     *
     * @return array<int, array{saldo: float, talles: array<string, float>, codigo: string, nombre: string, lote: int|string, ordentrabajo_id: int}>
     */
    public static function saldosNetosLotePorDeposito(
        int $articuloId,
        int $combinacionId,
        string $loteCodigo
    ): array {
        $loteCodigo = trim($loteCodigo);
        if ($loteCodigo === '' || $loteCodigo === '0' || $articuloId <= 0 || $combinacionId <= 0) {
            return [];
        }

        $otId = (int) (Ordentrabajo::query()->where('codigo', $loteCodigo)->value('id') ?? 0);
        $porDeposito = self::bucketsSaldoLotePorDeposito($articuloId, $combinacionId, $loteCodigo, $otId, 0);
        $excluidos = array_fill_keys(self::idsDepositosExcluidosDePicking(), true);

        $out = [];
        foreach ($porDeposito as $depId => $info) {
            $depId = (int) $depId;
            if (isset($excluidos[$depId])) {
                continue;
            }
            if (self::nombreDepositoEsCopiaAnitaLocal((string) ($info['nombre'] ?? ''))) {
                continue;
            }
            $elegido = self::elegirBucketConsumoDesdeSaldos($info['buckets'], $loteCodigo, $otId);
            $out[$depId] = [
                'saldo' => (float) $elegido['saldo'],
                'talles' => $elegido['talles'],
                'codigo' => (string) ($info['codigo'] ?? ''),
                'nombre' => (string) ($info['nombre'] ?? ''),
                'lote' => $elegido['lote'],
                'ordentrabajo_id' => (int) $elegido['ordentrabajo_id'],
            ];
        }

        return $out;
    }

    /**
     * Elige el bucket donde realmente hay saldo visible (misma clave que Stock por OT / modal).
     * Prefiere OT con lote=0; si no, lote=código.
     *
     * @param  list<array{lote: int|string, ordentrabajo_id: int, saldo: float, talles?: array<string, float>}>  $buckets
     * @return array{lote: int|string, ordentrabajo_id: int, saldo: float, talles: array<string, float>}
     */
    public static function elegirBucketConsumoDesdeSaldos(array $buckets, string $loteCodigo, int $otId): array
    {
        $loteCodigo = trim($loteCodigo);
        $positivos = [];
        foreach ($buckets as $b) {
            if ((float) ($b['saldo'] ?? 0) > 0.0001) {
                $positivos[] = $b;
            }
        }

        $pick = null;
        if ($otId > 0) {
            foreach ($positivos as $b) {
                if ((int) ($b['ordentrabajo_id'] ?? 0) === $otId
                    && ! ReporteStockOtSituacionSupport::esLoteImportado($b['lote'] ?? 0)) {
                    $pick = $b;
                    break;
                }
            }
        }
        if ($pick === null) {
            foreach ($positivos as $b) {
                if (trim((string) ($b['lote'] ?? '')) === $loteCodigo) {
                    $pick = $b;
                    break;
                }
            }
        }
        if ($pick === null && $positivos !== []) {
            usort($positivos, static fn ($a, $b) => (float) ($b['saldo'] ?? 0) <=> (float) ($a['saldo'] ?? 0));
            $pick = $positivos[0];
        }

        if ($pick === null) {
            return [
                'lote' => $otId > 0 ? 0 : $loteCodigo,
                'ordentrabajo_id' => $otId,
                'saldo' => 0.0,
                'talles' => [],
            ];
        }

        $lote = $pick['lote'] ?? 0;
        if (! ReporteStockOtSituacionSupport::esLoteImportado($lote)) {
            $lote = 0;
        }

        return [
            'lote' => $lote,
            'ordentrabajo_id' => (int) ($pick['ordentrabajo_id'] ?? 0),
            'saldo' => (float) ($pick['saldo'] ?? 0),
            'talles' => is_array($pick['talles'] ?? null) ? $pick['talles'] : [],
        ];
    }

    /**
     * Bucket a consumir: el asignado en el modal (OT id) o lote importado; si tipeó a mano, heurística.
     *
     * @return array{lote: int|string, ordentrabajo_id: int, saldo: float, talles: array<string, float>}
     */
    public static function resolverBucketConsumoAsignado(
        int $articuloId,
        int $combinacionId,
        string $loteCodigo,
        int $depositoId,
        ?int $ordentrabajoIdAsignado = null
    ): array {
        $loteCodigo = trim($loteCodigo);
        $otAsignado = (int) ($ordentrabajoIdAsignado ?? 0);
        $otIdCodigo = (int) (Ordentrabajo::query()->where('codigo', $loteCodigo)->value('id') ?? 0);
        $porDeposito = self::bucketsSaldoLotePorDeposito($articuloId, $combinacionId, $loteCodigo, $otIdCodigo, 0);
        $buckets = $porDeposito[$depositoId]['buckets'] ?? [];

        // OT asignada: si el alta está en lote 0 y tiene saldo, se consume ahí
        // (convención desde el 24/09; el lector junta ese corte con el lote del código).
        // Si ese bucket no tiene pares, se toma el lote donde sí están (alta vieja o
        // devolución de una NC). Grabarlo en lote 0 lo deja fuera del Stock por OT
        // cuando el cliente no es STOCK, y el saldo del código queda sin netear.
        if ($otAsignado > 0) {
            return self::elegirBucketConsumoDesdeSaldos($buckets, $loteCodigo, $otAsignado);
        }

        // Modal eligió lote importado (u ot id vacío): bucket L:codigo.
        foreach ($buckets as $b) {
            if (trim((string) ($b['lote'] ?? '')) === $loteCodigo) {
                return [
                    'lote' => $loteCodigo,
                    'ordentrabajo_id' => (int) ($b['ordentrabajo_id'] ?? 0),
                    'saldo' => (float) ($b['saldo'] ?? 0),
                    'talles' => is_array($b['talles'] ?? null) ? $b['talles'] : [],
                ];
            }
        }

        // Tipeo manual sin origen: misma heurística (preferir OT con saldo).
        return self::elegirBucketConsumoDesdeSaldos($buckets, $loteCodigo, $otIdCodigo);
    }

    /**
     * @return array{lote: int|string, ordentrabajo_id: int, saldo: float, talles: array<string, float>}
     */
    public static function resolverBucketConsumoStock(
        int $articuloId,
        int $combinacionId,
        string $loteCodigo,
        int $depositoId
    ): array {
        return self::resolverBucketConsumoAsignado(
            $articuloId,
            $combinacionId,
            $loteCodigo,
            $depositoId,
            null
        );
    }

    /**
     * Buckets (lote importado vs OT) por depósito — mismos cortes que el reporte / modal.
     *
     * @return array<int, array{codigo: string, nombre: string, buckets: list<array{clave: string, lote: int|string, ordentrabajo_id: int, saldo: float, talles: array<string, float>}>}>
     */
    private static function bucketsSaldoLotePorDeposito(
        int $articuloId,
        int $combinacionId,
        string $loteCodigo,
        int $otId,
        int $excluirPedidoCombinacionId = 0
    ): array {
        return OtBucketSaldoSupport::porDeposito(
            $articuloId,
            $combinacionId,
            $loteCodigo,
            $otId,
            $excluirPedidoCombinacionId
        );
    }

    /**
     * @param  array<int, array{saldo: float, talles: array<string, float>, codigo: string, nombre: string}>  $saldos
     */
    private static function formatearSugerenciasDepositosConSaldo(array $saldos): string
    {
        $parts = [];
        foreach ($saldos as $depId => $info) {
            if ((float) ($info['saldo'] ?? 0) <= 0.0001) {
                continue;
            }
            $etiqueta = trim(($info['codigo'] ?? '').' — '.($info['nombre'] ?? ''), ' —');
            if ($etiqueta === '') {
                $etiqueta = '#'.$depId;
            }
            $parts[] = $etiqueta.' ('.number_format((float) $info['saldo'], 0, ',', '.').' pares)';
        }

        return implode('; ', $parts);
    }

    /** @var array<int, string> */
    private static array $etiquetaDeposito = [];

    private static function etiquetaDeposito(int $depositoId): string
    {
        if (isset(self::$etiquetaDeposito[$depositoId])) {
            return self::$etiquetaDeposito[$depositoId];
        }
        $dep = Depmae::query()->find($depositoId, ['id', 'codigo', 'nombre']);
        if (! $dep) {
            return self::$etiquetaDeposito[$depositoId] = '#'.$depositoId;
        }

        return self::$etiquetaDeposito[$depositoId] = trim(($dep->codigo ?? '').' — '.($dep->nombre ?? ''), ' —') ?: '#'.$depositoId;
    }

    /**
     * Depósitos que el picking no puede consumir: no vendibles + canal/tienda Local.
     *
     * @return list<int>
     */
    /** @var list<int>|null */
    private static ?array $idsDepositosExcluidosPicking = null;

    private static function idsDepositosExcluidosDePicking(): array
    {
        if (self::$idsDepositosExcluidosPicking === null) {
            self::$idsDepositosExcluidosPicking = array_values(array_unique(array_merge(
                DepmaeDisponibleVentaSupport::idsNoVendibles(),
                MovimientoStockFerliSupport::idsDepositosDeLocalVenta()
            )));
        }

        return self::$idsDepositosExcluidosPicking;
    }

    private static function nombreDepositoEsCopiaAnitaLocal(string $nombre): bool
    {
        return $nombre !== '' && stripos($nombre, '(local ') !== false;
    }

    /**
     * Solo fábrica (y vendible): sin canal LOCAL ni copias Anita «(local …)».
     */
    /** @var array<int, bool> */
    private static array $depositoPermitidoPicking = [];

    public static function depositoPermitidoParaPicking(int $depositoId): bool
    {
        if ($depositoId <= 0) {
            return false;
        }
        if (array_key_exists($depositoId, self::$depositoPermitidoPicking)) {
            return self::$depositoPermitidoPicking[$depositoId];
        }
        $ok = true;
        if (! DepmaeDisponibleVentaSupport::esVendible($depositoId)) {
            $ok = false;
        } elseif (DepmaeCanalSupport::esLocal($depositoId)
            || MovimientoStockFerliSupport::depositoEsDeLocalVenta($depositoId)) {
            // Canal LOCAL del maestro (tiendas + Junín local, etc.): nunca picking.
            $ok = false;
        } else {
            $nombre = (string) (Depmae::query()->whereKey($depositoId)->value('nombre') ?? '');
            $ok = ! self::nombreDepositoEsCopiaAnitaLocal($nombre);
        }
        self::$depositoPermitidoPicking[$depositoId] = $ok;

        return $ok;
    }

    public static function errorSiDepositoNoPermitidoParaPicking(int $depositoId): ?string
    {
        if (self::depositoPermitidoParaPicking($depositoId)) {
            return null;
        }
        if ($depositoId > 0 && ! DepmaeDisponibleVentaSupport::esVendible($depositoId)) {
            return 'El depósito elegido no está disponible para venta (ej. donación).';
        }
        if (DepmaeCanalSupport::esLocal($depositoId)) {
            return 'El picking no puede tomar stock de depósitos canal Local.';
        }

        return 'El picking solo puede tomar stock de depósitos de fábrica, no de locales.';
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private static function filtrarFilasLoteSoloFabrica(array $filas): array
    {
        $excluidos = array_fill_keys(self::idsDepositosExcluidosDePicking(), true);
        $out = [];
        foreach ($filas as $fila) {
            $depId = (int) ($fila['deposito_id'] ?? 0);
            if ($depId > 0 && isset($excluidos[$depId])) {
                continue;
            }
            $nombreDep = (string) ($fila['deposito_nombre'] ?? $fila['deposito'] ?? '');
            if (self::nombreDepositoEsCopiaAnitaLocal($nombreDep)) {
                continue;
            }
            $out[] = $fila;
        }

        return $out;
    }

    /**
     * Curva del pedido: talle => pares. Ignora cantidades en cero.
     *
     * @return array<string, float>
     */
    private static function curvaDesdeTallesPedido(Pedido_Combinacion $linea): array
    {
        $curva = [];
        foreach ($linea->pedido_combinacion_talles as $pct) {
            $need = (float) ($pct->cantidad ?? 0);
            if ($need <= 0.0001) {
                continue;
            }
            $nombre = trim((string) ($pct->talles->nombre ?? ''));
            if ($nombre === '') {
                continue;
            }
            $curva[$nombre] = (float) (($curva[$nombre] ?? 0) + $need);
        }

        return $curva;
    }

    /**
     * No deja sacar de un talle más pares de los que hay en el lote.
     * Abierto o cerrado da igual: alcanza con que cada talle del pedido
     * tenga al menos esa cantidad.
     *
     * @param  array<string, float|int>  $tallesPedido
     * @param  array<string, float|int>  $tallesStock
     */
    public static function mensajeSiNumeracionSuperaElLote(
        array $tallesPedido,
        array $tallesStock
    ): ?string {
        $pedido = self::normalizarCurvaNumeracion($tallesPedido);
        $stock = self::normalizarCurvaNumeracion($tallesStock);
        if ($pedido === []) {
            return null;
        }

        $faltantes = [];
        foreach (self::ordenarNombresTalle(array_keys($pedido)) as $nombre) {
            $pide = (float) ($pedido[$nombre] ?? 0);
            $hay = (float) ($stock[$nombre] ?? 0);
            if ($pide <= $hay + 0.0001) {
                continue;
            }
            $faltantes[] = $nombre.': pide '.self::textoPares($pide)
                .', hay '.self::textoPares($hay);
        }

        if ($faltantes === []) {
            return null;
        }

        return 'El lote no alcanza la numeración del pedido ('
            .implode('; ', $faltantes).').';
    }

    private static function textoPares(float $cantidad): string
    {
        if (abs($cantidad - round($cantidad)) <= 0.001) {
            return number_format(round($cantidad), 0, ',', '.');
        }

        return number_format($cantidad, 2, ',', '.');
    }

    /**
     * @param  list<string>  $nombres
     * @return list<string>
     */
    private static function ordenarNombresTalle(array $nombres): array
    {
        $nombres = array_values(array_unique($nombres));
        usort($nombres, static function (string $a, string $b): int {
            $na = is_numeric($a) ? (float) $a : null;
            $nb = is_numeric($b) ? (float) $b : null;
            if ($na !== null && $nb !== null && abs($na - $nb) > 0.0001) {
                return $na <=> $nb;
            }

            return strcmp($a, $b);
        });

        return $nombres;
    }

    /**
     * @param  array<string, float|int>  $curva
     * @return array<string, float>
     */
    private static function normalizarCurvaNumeracion(array $curva): array
    {
        $out = [];
        foreach ($curva as $nombre => $cantidad) {
            $nombre = trim((string) $nombre);
            $cantidad = (float) $cantidad;
            if ($nombre === '' || abs($cantidad) <= 0.0001) {
                continue;
            }
            $out[$nombre] = (float) (($out[$nombre] ?? 0) + $cantidad);
        }

        return $out;
    }

    public static function desmarcar(int $pedidoCombinacionId): array
    {
        $linea = Pedido_Combinacion::query()->find($pedidoCombinacionId);
        if (! $linea) {
            return ['error' => 'Línea de pedido inexistente'];
        }
        if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
            return ['error' => 'No se puede desmarcar: ya facturada'];
        }

        try {
            DB::transaction(function () use ($linea) {
                self::revertirConsumoStockPorLineaPicking((int) $linea->id);
                $linea->picking = self::NO_MARCADO;
                $linea->picking_id = null;
                $linea->picking_lote_codigo = null;
                $linea->picking_deposito_id = null;
                $linea->picking_ordentrabajo_id = null;
                $linea->picking_at = null;
                $linea->picking_usuario_id = null;
                $linea->save();
            });
        } catch (\Throwable $e) {
            return ['error' => 'No se pudo quitar el picking: '.$e->getMessage()];
        }

        return ['ok' => true, 'pedido_combinacion_id' => $linea->id];
    }

    /**
     * Borra un picking completo antes de facturar: quita todas las líneas preparadas
     * (devuelve stock) y elimina la cabecera. No permite si alguna línea ya facturó.
     *
     * @return array{ok?: bool, error?: string, codigo?: int, lineas_quitadas?: int}
     */
    public static function borrarPicking(?int $pickingId = null, ?int $codigo = null): array
    {
        $picking = self::findPicking($pickingId, $codigo);
        if (! $picking) {
            return ['error' => 'Picking inexistente'];
        }

        $tieneFacturadas = Pedido_Combinacion::query()
            ->where('picking_id', $picking->id)
            ->where('picking_facturado', self::FACTURADO)
            ->exists();
        if ($tieneFacturadas) {
            return [
                'error' => 'No se puede borrar el picking #'.$picking->codigo
                    .': ya tiene líneas facturadas. Quitá solo las pendientes una a una.',
            ];
        }

        $lineasIds = Pedido_Combinacion::query()
            ->where('picking_id', $picking->id)
            ->where('picking', self::MARCADO)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        try {
            DB::transaction(function () use ($picking, $lineasIds) {
                foreach ($lineasIds as $lineaId) {
                    $linea = Pedido_Combinacion::query()->lockForUpdate()->find($lineaId);
                    if (! $linea) {
                        continue;
                    }
                    if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
                        throw new RuntimeException('La línea #'.$lineaId.' ya fue facturada');
                    }
                    self::revertirConsumoStockPorLineaPicking((int) $linea->id);
                    $linea->picking = self::NO_MARCADO;
                    $linea->picking_id = null;
                    $linea->picking_lote_codigo = null;
                    $linea->picking_deposito_id = null;
                    $linea->picking_ordentrabajo_id = null;
                    $linea->picking_at = null;
                    $linea->picking_usuario_id = null;
                    $linea->save();
                }

                // Residuales con picking_id (p. ej. ya desmarcadas a mano).
                Pedido_Combinacion::query()
                    ->where('picking_id', $picking->id)
                    ->update([
                        'picking_id' => null,
                        'updated_at' => now(),
                    ]);

                $picking->delete();
            });
        } catch (\Throwable $e) {
            return ['error' => 'No se pudo borrar el picking: '.$e->getMessage()];
        }

        if (self::pickingActivoId() === (int) $picking->id) {
            self::setPickingActivoId(null);
        }

        return [
            'ok' => true,
            'codigo' => (int) $picking->codigo,
            'lineas_quitadas' => count($lineasIds),
            'aviso' => 'Picking #'.$picking->codigo.' borrado'
                .(count($lineasIds) > 0
                    ? '; '.count($lineasIds).' línea(s) despreparadas y stock devuelto.'
                    : '.'),
        ];
    }

    /**
     * ¿Se puede borrar la cabecera del picking activo? (ninguna línea facturada).
     */
    public static function puedeBorrarPicking(?int $pickingId): bool
    {
        if (! $pickingId || $pickingId <= 0) {
            return false;
        }

        if (! Pedido_Picking::query()->whereKey($pickingId)->exists()) {
            return false;
        }

        return ! Pedido_Combinacion::query()
            ->where('picking_id', $pickingId)
            ->where('picking_facturado', self::FACTURADO)
            ->exists();
    }

    /**
     * Devuelve al stock el consumo hecho al preparar (antes de facturar).
     */
    public static function revertirConsumoStockPorLineaPicking(int $pedidoCombinacionId, ?string $fecha = null): int
    {
        if ($pedidoCombinacionId <= 0) {
            return 0;
        }

        $fechaYmd = $fecha ? Carbon::parse($fecha)->format('Y-m-d') : now()->toDateString();
        $revertidos = 0;

        $movimientos = Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where('concepto', self::CONCEPTO_CONSUMO_OT)
            ->orderBy('id')
            ->get();

        foreach ($movimientos as $mov) {
            if (! self::esConsumoPickingRevertible($mov)) {
                continue;
            }
            if (self::yaTieneDevolucionConsumoPicking((int) $mov->id)) {
                continue;
            }

            $payload = self::payloadReversoConsumoPicking($mov, 0, $fechaYmd);
            if ($payload === null) {
                continue;
            }
            $payload['concepto'] = self::conceptoDevolucionPicking((int) $mov->id);
            $payload['venta_id'] = null;

            $reverso = Articulo_Movimiento::query()->create($payload);
            foreach ($mov->articulo_movimiento_talles as $talle) {
                Articulo_Movimiento_Talle::query()->create([
                    'articulo_movimiento_id' => $reverso->id,
                    'pedido_combinacion_talle_id' => $talle->pedido_combinacion_talle_id,
                    'talle_id' => $talle->talle_id,
                    'cantidad' => -1 * (float) $talle->cantidad,
                    'precio' => $talle->precio,
                ]);
            }
            $revertidos++;
        }

        return $revertidos;
    }

    public static function conceptoDevolucionPicking(int $movimientoOrigenId): string
    {
        return self::CONCEPTO_DEVOLUCION_PICKING_PREFIJO.$movimientoOrigenId;
    }

    public static function yaTieneDevolucionConsumoPicking(int $movimientoOrigenId): bool
    {
        if ($movimientoOrigenId <= 0) {
            return false;
        }

        $original = abs((float) Articulo_Movimiento::query()->whereKey($movimientoOrigenId)->value('cantidad'));
        if ($original <= 0.0001) {
            return false;
        }

        return self::paresDevueltosDeConsumo($movimientoOrigenId) + 0.0001 >= $original;
    }

    /**
     * Pares ya reingresados contra un consumo. Una devolución parcial no bloquea el resto.
     */
    public static function paresDevueltosDeConsumo(int $movimientoOrigenId): float
    {
        if ($movimientoOrigenId <= 0) {
            return 0.0;
        }

        $suma = 0.0;
        $candidatos = Articulo_Movimiento::query()
            ->where('cantidad', '>', 0)
            ->where(function ($q) use ($movimientoOrigenId) {
                $marca = '#'.$movimientoOrigenId;
                $q->where('concepto', 'like', '%'.$marca)
                    ->orWhere('concepto', 'like', '%'.$marca.' %')
                    ->orWhere('concepto', 'like', '%'.$marca.'/%');
            })
            ->get(['concepto', 'cantidad']);

        foreach ($candidatos as $mov) {
            if (self::conceptoApuntaAMovimiento((string) $mov->concepto, $movimientoOrigenId)) {
                $suma += (float) $mov->cantidad;
            }
        }

        return $suma;
    }

    public static function conceptoApuntaAMovimiento(string $concepto, int $movimientoOrigenId): bool
    {
        if ($movimientoOrigenId <= 0 || $concepto === '') {
            return false;
        }

        return preg_match('/#'.$movimientoOrigenId.'(?:\D|$)/', $concepto) === 1;
    }

    /**
     * Neto de pares salidos por picking de la línea (consumo − devoluciones).
     * Negativo = mercadería ya atrapada / egresada.
     */
    public static function netoConsumoStockPickingLinea(int $pedidoCombinacionId): float
    {
        if ($pedidoCombinacionId <= 0) {
            return 0.0;
        }

        return (float) Articulo_Movimiento::query()
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where(function ($q) {
                $q->where('concepto', self::CONCEPTO_CONSUMO_OT)
                    ->orWhere('concepto', 'like', self::CONCEPTO_DEVOLUCION_PICKING_PREFIJO.'%')
                    ->orWhere('concepto', 'like', self::CONCEPTO_DEVOLUCION_NC_PICKING_PREFIJO.'%')
                    ->orWhere('concepto', 'like', self::CONCEPTO_DEVOLUCION_NC_PICKING_LEGADO_PREFIJO.'%');
            })
            ->sum('cantidad');
    }

    /**
     * Pares que todavía faltan egresar respecto de la cantidad actual de la línea.
     * Cubre el caso: se preparó 1 módulo, después subieron a 3 y facturan sin re-picking.
     */
    public static function paresFaltantesConsumoPicking(Pedido_Combinacion $linea): float
    {
        $pcId = (int) $linea->id;
        if ($pcId <= 0) {
            return 0.0;
        }

        $linea->loadMissing(['pedido_combinacion_talles']);
        $pide = (float) ($linea->cantidad ?? 0);
        if ($pide <= 0.0001) {
            $pide = (float) $linea->pedido_combinacion_talles->sum('cantidad');
        }
        if ($pide <= 0.0001) {
            return 0.0;
        }

        $yaConsumido = abs(min(0.0, self::netoConsumoStockPickingLinea($pcId)));
        $faltante = round($pide - $yaConsumido, 6);

        return $faltante > 0.0001 ? $faltante : 0.0;
    }

    /**
     * No deja cambiar cantidad/numeración si la línea ya atrapó stock en picking.
     * Hay que quitar el picking (devuelve el stock) y volver a preparar.
     *
     * @param  array<int, array{talle_id?:int|string, cantidad?:float|int|string}|float|int>  $nuevaCantidadPorTalleId
     */
    public static function errorSiCambiaCantidadConPickingPreparada(
        Pedido_Combinacion $linea,
        float $nuevaCantidadPares,
        array $nuevaCantidadPorTalleId = []
    ): ?string {
        if (! self::habilitado()) {
            return null;
        }
        if (($linea->picking ?? self::NO_MARCADO) !== self::MARCADO) {
            return null;
        }
        if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
            return 'La línea ya está facturada por picking; no se puede cambiar la cantidad ni la numeración.';
        }

        $linea->loadMissing(['pedido_combinacion_talles']);
        $viejaCantidad = (float) ($linea->cantidad ?? 0);
        if ($viejaCantidad <= 0.0001) {
            $viejaCantidad = (float) $linea->pedido_combinacion_talles->sum('cantidad');
        }

        $cambioTotal = abs($viejaCantidad - $nuevaCantidadPares) > 0.0001;
        $cambioCurva = false;
        if ($nuevaCantidadPorTalleId !== []) {
            $viejos = [];
            foreach ($linea->pedido_combinacion_talles as $pct) {
                $tid = (int) ($pct->talle_id ?? 0);
                if ($tid <= 0) {
                    continue;
                }
                $viejos[$tid] = round((float) ($pct->cantidad ?? 0), 6);
            }
            $nuevos = [];
            foreach ($nuevaCantidadPorTalleId as $key => $valor) {
                if (is_array($valor)) {
                    $tid = (int) ($valor['talle_id'] ?? $key);
                    $cant = (float) ($valor['cantidad'] ?? 0);
                } else {
                    $tid = (int) $key;
                    $cant = (float) $valor;
                }
                if ($tid <= 0 || $cant <= 0.0001) {
                    continue;
                }
                $nuevos[$tid] = round(($nuevos[$tid] ?? 0) + $cant, 6);
            }
            $ids = array_unique(array_merge(array_keys($viejos), array_keys($nuevos)));
            foreach ($ids as $tid) {
                if (abs(($viejos[$tid] ?? 0.0) - ($nuevos[$tid] ?? 0.0)) > 0.0001) {
                    $cambioCurva = true;
                    break;
                }
            }
        }

        if (! $cambioTotal && ! $cambioCurva) {
            return null;
        }

        return 'La línea ya está preparada en picking ('.self::textoPares($viejaCantidad)
            .' pares reservados). No se pueden sumar ni cambiar pares: quitá el picking,'
            .' ajustá la cantidad y volvé a prepararla.';
    }

    /**
     * Al facturar: vincula venta_id a consumos previos y completa lo que falte
     * si después del picking aumentaron la cantidad de la línea.
     */
    public static function asegurarConsumoStockPickingAlFacturar(
        Pedido_Combinacion $linea,
        string $fecha,
        int $ventaId
    ): void {
        $pcId = (int) $linea->id;
        if ($pcId <= 0 || $ventaId <= 0) {
            return;
        }

        if (self::netoConsumoStockPickingLinea($pcId) < -0.0001) {
            Articulo_Movimiento::query()
                ->where('pedido_combinacion_id', $pcId)
                ->where('concepto', self::CONCEPTO_CONSUMO_OT)
                ->where(function ($q) {
                    $q->whereNull('venta_id')->orWhere('venta_id', 0);
                })
                ->update(['venta_id' => $ventaId, 'updated_at' => now()]);
        }

        $faltante = self::paresFaltantesConsumoPicking($linea);
        if ($faltante <= 0.0001) {
            return;
        }

        $linea->loadMissing(['articulos', 'combinaciones', 'pedido_combinacion_talles.talles']);
        self::grabarConsumoStock($linea, $fecha, $ventaId, null, null, null, $faltante);
    }

    public static function marcarFacturado(int $pedidoCombinacionId, int $ventaId): void
    {
        Pedido_Combinacion::query()->whereKey($pedidoCombinacionId)->update([
            'picking_facturado' => self::FACTURADO,
            'picking_venta_id' => $ventaId,
            'updated_at' => now(),
        ]);
    }

    /**
     * NC total Ferli: libera las líneas de esa FAC para un picking nuevo.
     * Quita facturado y la marca de picking (lote queda en stock vía reverso CONSUME_OT).
     */
    public static function reabrirFacturadoPorVenta(int $ventaId): int
    {
        if ($ventaId <= 0 || ! self::habilitado()) {
            return 0;
        }

        return Pedido_Combinacion::query()
            ->where('picking_venta_id', $ventaId)
            ->where('picking_facturado', self::FACTURADO)
            ->update([
                'picking_facturado' => self::NO_MARCADO,
                'picking_venta_id' => null,
                'picking' => self::NO_MARCADO,
                'picking_id' => null,
                'picking_lote_codigo' => null,
                'picking_deposito_id' => null,
                'picking_ordentrabajo_id' => null,
                'picking_at' => null,
                'picking_usuario_id' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * NC parcial: la línea vuelve a pendiente en el mismo picking.
     *
     * @param  list<int>  $pedidoCombinacionIds
     */
    public static function reabrirFacturadoDeLineas(array $pedidoCombinacionIds): int
    {
        $ids = array_values(array_filter(array_map('intval', $pedidoCombinacionIds), static fn (int $id) => $id > 0));
        if ($ids === [] || ! self::habilitado()) {
            return 0;
        }

        $lineas = Pedido_Combinacion::query()
            ->whereIn('id', $ids)
            ->where('picking_facturado', self::FACTURADO)
            ->get();

        $pedidos = [];
        foreach ($lineas as $linea) {
            $linea->picking_facturado = self::NO_MARCADO;
            $linea->picking_venta_id = null;
            $linea->save();
            $pedidoId = (int) ($linea->pedido_id ?? 0);
            if ($pedidoId > 0) {
                $pedidos[$pedidoId] = $pedidoId;
            }
        }

        foreach ($pedidos as $pedidoId) {
            PedidoEstadoCabeceraSupport::refrescar($pedidoId);
        }

        return $lineas->count();
    }

    public static function conceptoDevolucionNcPicking(int $movimientoOrigenId): string
    {
        return self::CONCEPTO_DEVOLUCION_NC_PICKING_PREFIJO.$movimientoOrigenId;
    }

    /**
     * ¿El movimiento es un consumo de lote/OT (salida) revertible para un picking nuevo?
     *
     * @param  object|array<string, mixed>  $mov
     */
    public static function esConsumoPickingRevertible($mov): bool
    {
        if ((float) self::valorMovimiento($mov, 'cantidad', 0) >= -0.0001) {
            return false;
        }

        $concepto = trim((string) self::valorMovimiento($mov, 'concepto', ''));
        if (str_starts_with($concepto, 'Devolución')) {
            return false;
        }

        return true;
    }

    /**
     * Entrada compensatoria con el mismo lote/OT del consumo de picking.
     *
     * @param  object|array<string, mixed>  $mov
     * @return array<string, mixed>|null
     */
    public static function payloadReversoConsumoPicking($mov, int $ventaNcId, string $fecha, int $depositoReingresoId = 0): ?array
    {
        if (! self::esConsumoPickingRevertible($mov)) {
            return null;
        }

        $fechaYmd = Carbon::parse($fecha)->format('Y-m-d');
        $otId = (int) self::valorMovimiento($mov, 'ordentrabajo_id', 0);
        $pcId = (int) self::valorMovimiento($mov, 'pedido_combinacion_id', 0);
        $loteImpId = (int) self::valorMovimiento($mov, 'loteimportacion_id', 0);
        $tipoVentaId = (int) self::valorMovimiento($mov, 'tipotransaccion_id', 0);
        $tipoStockId = (int) self::valorMovimiento($mov, 'tipotransaccion_stock_id', 0);
        $depositoId = $depositoReingresoId > 0
            ? $depositoReingresoId
            : (int) self::valorMovimiento($mov, 'deposito_id', 0);
        $moduloId = (int) self::valorMovimiento($mov, 'modulo_id', 0);
        $combinacionId = (int) self::valorMovimiento($mov, 'combinacion_id', 0);
        $listaprecioId = (int) self::valorMovimiento($mov, 'listaprecio_id', 0);
        $monedaId = (int) self::valorMovimiento($mov, 'moneda_id', 0);
        $colorId = (int) self::valorMovimiento($mov, 'color_id', 0);
        $talleId = (int) self::valorMovimiento($mov, 'talle_id', 0);

        $payload = [
            'fecha' => $fechaYmd,
            'fechajornada' => $fechaYmd,
            'tipotransaccion_id' => $tipoVentaId > 0 ? $tipoVentaId : null,
            'tipotransaccion_stock_id' => $tipoStockId > 0 ? $tipoStockId : null,
            'venta_id' => $ventaNcId > 0 ? $ventaNcId : null,
            'venta_emision_id' => null,
            'movimientostock_id' => null,
            'pedido_combinacion_id' => $pcId > 0 ? $pcId : null,
            'ordentrabajo_id' => $otId > 0 ? $otId : null,
            'lote' => self::loteVisibleEnReporteStock(
                trim((string) self::valorMovimiento($mov, 'lote', '')),
                $otId
            ),
            'articulo_id' => (int) self::valorMovimiento($mov, 'articulo_id', 0),
            'color_id' => $colorId > 0 ? $colorId : null,
            'talle_id' => $talleId > 0 ? $talleId : null,
            'numeroparte' => self::valorMovimiento($mov, 'numeroparte', null),
            'combinacion_id' => $combinacionId > 0 ? $combinacionId : null,
            'concepto' => self::conceptoDevolucionNcPicking((int) self::valorMovimiento($mov, 'id', 0)),
            'modulo_id' => $moduloId > 0 ? $moduloId : null,
            'cantidad' => -1 * (float) self::valorMovimiento($mov, 'cantidad', 0),
            'precio' => self::valorMovimiento($mov, 'precio', 0),
            'costo' => self::valorMovimiento($mov, 'costo', 0),
            'listaprecio_id' => $listaprecioId > 0 ? $listaprecioId : null,
            'incluyeimpuesto' => self::valorMovimiento($mov, 'incluyeimpuesto', null),
            'moneda_id' => $monedaId > 0 ? $monedaId : null,
            'descuento' => self::valorMovimiento($mov, 'descuento', null),
            'descuentointegrado' => self::valorMovimiento($mov, 'descuentointegrado', null),
            'deposito_id' => $depositoId > 0 ? $depositoId : 1,
            'loteimportacion_id' => $loteImpId > 0 ? $loteImpId : null,
        ];

        // caja/pieza solo EL BIERZO; en Ferli no existen en articulo_movimiento.
        if (UnidadesCajaPiezaSupport::articuloMovimientoTieneColumnas()) {
            $payload['caja'] = self::valorMovimiento($mov, 'caja', null);
            $payload['pieza'] = self::valorMovimiento($mov, 'pieza', null);
        }

        return $payload;
    }

    /**
     * @param  object|array<string, mixed>  $mov
     * @param  mixed  $default
     * @return mixed
     */
    private static function valorMovimiento($mov, string $campo, $default = null)
    {
        if (is_array($mov)) {
            return $mov[$campo] ?? $default;
        }

        return $mov->{$campo} ?? $default;
    }

    /**
     * El stock por OT no lista un consumo con lote 0 de una OT de cliente comercial.
     * La devolución usa el número de esa OT como lote para que los pares aparezcan.
     * Si la OT es de STOCK, o el lote ya es visible, se conserva para que netee en la misma fila.
     */
    private static function loteVisibleEnReporteStock(string $lote, int $ordentrabajoId): string
    {
        if (ReporteStockOtSituacionSupport::esLoteImportado($lote) || $ordentrabajoId <= 0) {
            return $lote;
        }

        $esStock = Ordentrabajo_Combinacion_Talle::query()
            ->where('ordentrabajo_id', $ordentrabajoId)
            ->where('cliente_id', ReporteStockOtSituacionSupport::clienteStockId())
            ->exists();
        if ($esStock) {
            return $lote;
        }

        $codigo = trim((string) (Ordentrabajo::query()->whereKey($ordentrabajoId)->value('codigo') ?? ''));
        if ($codigo !== '' && $codigo !== '0') {
            return $codigo;
        }

        return $lote;
    }

    /**
     * Devuelve al stock el lote/OT consumido al facturar picking o al armar la OT desde stock.
     */
    public static function revertirConsumoStockPorVenta(
        int $ventaOrigenId,
        int $ventaNcId = 0,
        ?string $fecha = null,
        int $depositoReingresoId = 0
    ): int {
        if ($ventaOrigenId <= 0 || ! self::habilitado()) {
            return 0;
        }

        if (self::notaYaGeneroEntrada($ventaNcId)) {
            return 0;
        }

        $fechaYmd = $fecha ? Carbon::parse($fecha)->format('Y-m-d') : now()->toDateString();

        return self::revertirMovimientosConsumo(
            self::movimientosConsumoDeFactura($ventaOrigenId),
            $ventaNcId,
            $fechaYmd,
            $depositoReingresoId
        );
    }

    /**
     * Devuelve los pares que la nota acredita, aunque sea una parte de la curva.
     * No pasa de lo que esa línea todavía tiene afuera de stock.
     */
    public static function devolverParesAcreditados(
        int $ventaNcId,
        ?string $fecha = null,
        int $depositoReingresoId = 0
    ): int {
        if ($ventaNcId <= 0 || ! self::habilitado() || self::notaYaGeneroEntrada($ventaNcId)) {
            return 0;
        }

        $fechaYmd = $fecha ? Carbon::parse($fecha)->format('Y-m-d') : now()->toDateString();
        $grupos = NotaCreditoLineasFacturadasFerliSupport::gruposDevolucion($ventaNcId);

        $revertidos = 0;
        foreach ($grupos as $pcId => $grupo) {
            // El neto puede dar cero si el alta y el consumo se compensan.
            // La mercadería igual vuelve: se repone lo descontado que esta nota todavía no devolvió.
            $pendiente = self::paresPendientesDeDevolver((int) $pcId);
            $aDevolver = min((float) $grupo['cantidad'], $pendiente);
            if ($aDevolver <= 0.0001) {
                continue;
            }
            $revertidos += self::acreditarDevolucionSobreConsumos(
                (int) $pcId,
                $aDevolver,
                $grupo['talles'],
                $ventaNcId,
                $fechaYmd,
                $depositoReingresoId
            );
        }

        return $revertidos;
    }

    /**
     * Pares de la línea que salieron de stock y ninguna devolución repuso todavía.
     */
    private static function paresPendientesDeDevolver(int $pedidoCombinacionId): float
    {
        if ($pedidoCombinacionId <= 0) {
            return 0.0;
        }

        $total = 0.0;
        $movimientos = Articulo_Movimiento::query()
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where('cantidad', '<', 0)
            ->get(['id', 'cantidad', 'concepto']);

        foreach ($movimientos as $mov) {
            if (! self::esConsumoPickingRevertible($mov)) {
                continue;
            }
            $pendiente = abs((float) $mov->cantidad) - self::paresDevueltosDeConsumo((int) $mov->id);
            if ($pendiente > 0.0001) {
                $total += $pendiente;
            }
        }

        return $total;
    }

    /**
     * Colapsa talles duplicados y no deja que la NC reinvente más pares que la línea del pedido.
     * El reparto entre líneas lo hace {@see NotaCreditoLineasFacturadasFerliSupport}; esto es el tope.
     *
     * @param  array{cantidad?: float, deposito_id?: int, talles?: list<array{pedido_combinacion_talle_id?: mixed, talle_id?: int, cantidad?: float, precio?: mixed}>}  $grupo
     * @return array{cantidad: float, deposito_id: int, talles: list<array{pedido_combinacion_talle_id: mixed, talle_id: int, cantidad: float, precio: mixed}>}
     */
    public static function acotarGrupoDevolucionNcAlPedido(array $grupo, float $cantidadPedido): array
    {
        $depositoId = (int) ($grupo['deposito_id'] ?? 0);
        $porTalle = [];
        foreach ($grupo['talles'] ?? [] as $talle) {
            if (! is_array($talle)) {
                continue;
            }
            $talleId = (int) ($talle['talle_id'] ?? 0);
            $cant = abs((float) ($talle['cantidad'] ?? 0));
            if ($talleId <= 0 || $cant <= 0.0001) {
                continue;
            }
            if (! isset($porTalle[$talleId])) {
                $porTalle[$talleId] = [
                    'pedido_combinacion_talle_id' => $talle['pedido_combinacion_talle_id'] ?? null,
                    'talle_id' => $talleId,
                    'cantidad' => 0.0,
                    'precio' => $talle['precio'] ?? 0,
                ];
            }
            $porTalle[$talleId]['cantidad'] += $cant;
        }

        $talles = array_values($porTalle);
        $sumaTalles = 0.0;
        foreach ($talles as $talle) {
            $sumaTalles += (float) $talle['cantidad'];
        }
        $cantidadGrupo = $sumaTalles > 0.0001
            ? $sumaTalles
            : abs((float) ($grupo['cantidad'] ?? 0));

        $objetivo = $cantidadPedido > 0.0001
            ? min($cantidadGrupo, $cantidadPedido)
            : $cantidadGrupo;

        if ($objetivo <= 0.0001) {
            return [
                'cantidad' => 0.0,
                'deposito_id' => $depositoId,
                'talles' => [],
            ];
        }

        // Proporcional: emisiones 2× (96) con tope pedido 48 → misma curva a la mitad.
        // No usar recorte guloso por talle (dejaría 8/16/24 y cero en el resto).
        if ($sumaTalles > $objetivo + 0.0001) {
            $factor = $objetivo / $sumaTalles;
            foreach ($talles as $i => $talle) {
                $talles[$i]['cantidad'] = round((float) $talle['cantidad'] * $factor, 6);
            }
            $talles = array_values(array_filter(
                $talles,
                static fn (array $t) => (float) $t['cantidad'] > 0.0001
            ));
        }

        return [
            'cantidad' => $objetivo,
            'deposito_id' => $depositoId,
            'talles' => $talles,
        ];
    }

    /**
     * La nota devuelve lo descontado. Si la OT se fabricó para el cliente y nunca
     * tuvo movimiento de stock, los pares acreditados entran igual: la mercadería vuelve.
     * El lote es el número de OT para que Stock por OT los liste.
     */
    public static function ingresarMercaderiaDevuelta(
        int $ventaNcId,
        ?string $fecha = null,
        int $depositoReingresoId = 0
    ): int {
        if ($ventaNcId <= 0 || ! self::habilitado()) {
            return 0;
        }

        $fechaYmd = $fecha ? Carbon::parse($fecha)->format('Y-m-d') : now()->toDateString();
        $grupos = NotaCreditoLineasFacturadasFerliSupport::gruposDevolucion($ventaNcId);
        if ($depositoReingresoId > 0) {
            foreach ($grupos as $pcId => $grupo) {
                $grupos[$pcId]['deposito_id'] = $depositoReingresoId;
            }
        }

        $topePorPc = [];
        if ($grupos !== []) {
            $topePorPc = Pedido_Combinacion::query()
                ->whereIn('id', array_keys($grupos))
                ->pluck('cantidad', 'id')
                ->all();
        }

        $ingresos = 0;
        foreach ($grupos as $pcId => $grupo) {
            $cantidadNc = (float) $grupo['cantidad'];
            $grupo = self::acotarGrupoDevolucionNcAlPedido(
                $grupo,
                (float) ($topePorPc[$pcId] ?? $topePorPc[(string) $pcId] ?? 0)
            );
            if ($grupo['cantidad'] + 0.0001 < $cantidadNc) {
                try {
                    Log::warning('ferli.nc.devolucion_supera_linea', [
                        'venta_nc_id' => $ventaNcId,
                        'pedido_combinacion_id' => (int) $pcId,
                        'pares_nc' => $cantidadNc,
                        'pares_ingresados' => (float) $grupo['cantidad'],
                    ]);
                } catch (\Throwable) {
                    // No tumbar la NC por fallo de log.
                }
            }
            if ($grupo['cantidad'] <= 0.0001) {
                continue;
            }

            $falta = (float) $grupo['cantidad'] - self::paresYaIngresadosPorNota($ventaNcId, (int) $pcId);
            if ($falta <= 0.0001) {
                continue;
            }

            $pendiente = self::paresPendientesDeDevolver((int) $pcId);
            if ($pendiente > 0.0001) {
                $ingresos += self::acreditarDevolucionSobreConsumos(
                    (int) $pcId,
                    min($falta, $pendiente),
                    $grupo['talles'],
                    $ventaNcId,
                    $fechaYmd,
                    $depositoReingresoId
                );
                $falta = (float) $grupo['cantidad'] - self::paresYaIngresadosPorNota($ventaNcId, (int) $pcId);
            }
            if ($falta <= 0.0001) {
                continue;
            }

            if (self::altaDevolucionSinMovimientoPrevio((int) $pcId, $grupo, $falta, $ventaNcId, $fechaYmd)) {
                $ingresos++;
            }
        }

        return $ingresos;
    }

    /**
     * Preview del alta que haría {@see ingresarMercaderiaDevuelta} (sin grabar).
     *
     * @return list<array<string, mixed>>
     */
    public static function previewIngresoMercaderiaDevuelta(int $ventaNcId): array
    {
        if ($ventaNcId <= 0 || ! self::habilitado()) {
            return [];
        }

        $filas = [];
        $grupos = NotaCreditoLineasFacturadasFerliSupport::gruposDevolucion($ventaNcId);

        $topePorPc = [];
        if ($grupos !== []) {
            $topePorPc = Pedido_Combinacion::query()
                ->whereIn('id', array_keys($grupos))
                ->pluck('cantidad', 'id')
                ->all();
        }

        foreach ($grupos as $pcId => $grupo) {
            $grupo = self::acotarGrupoDevolucionNcAlPedido(
                $grupo,
                (float) ($topePorPc[$pcId] ?? $topePorPc[(string) $pcId] ?? 0)
            );
            $ya = self::paresYaIngresadosPorNota($ventaNcId, (int) $pcId);
            $falta = (float) $grupo['cantidad'] - $ya;
            $pendiente = self::paresPendientesDeDevolver((int) $pcId);
            $linea = Pedido_Combinacion::query()->find((int) $pcId);
            $otId = (int) ($linea->ot_id ?? 0);
            $companero = $linea && OtClienteCompartidoStockSupport::esFacturaDeCompanero($linea, $otId);
            $tieneMovPc = Articulo_Movimiento::query()->where('pedido_combinacion_id', (int) $pcId)->exists();
            $accion = 'nada';
            if ($falta > 0.0001 && $pendiente > 0.0001) {
                $accion = 'reverso_consumo';
            } elseif ($falta > 0.0001 && ! $tieneMovPc && $companero) {
                $accion = 'alta_devolucion_nc';
            } elseif ($falta > 0.0001) {
                $accion = 'bloqueado';
            }

            $filas[] = [
                'pedido_combinacion_id' => (int) $pcId,
                'ordentrabajo_id' => $otId,
                'ot_codigo' => $otId > 0
                    ? (string) (Ordentrabajo::query()->whereKey($otId)->value('codigo') ?? '')
                    : '',
                'articulo_id' => (int) ($linea->articulo_id ?? 0),
                'combinacion_id' => (int) ($linea->combinacion_id ?? 0),
                'deposito_id' => (int) ($grupo['deposito_id'] ?: 1),
                'cantidad_nc' => (float) $grupo['cantidad'],
                'ya_ingresado' => $ya,
                'falta' => max(0.0, $falta),
                'pendiente_consumo' => $pendiente,
                'companero' => $companero,
                'accion' => $accion,
                'talles' => $grupo['talles'],
            ];
        }

        return $filas;
    }

    /**
     * ND que revierte NC: saca del stock las entradas que esa NC había generado.
     */
    public static function revertirEntradasDevolucionNcAlGrabarNd(
        int $ventaNcId,
        int $ventaNdId,
        ?string $fecha = null
    ): int {
        if ($ventaNcId <= 0 || $ventaNdId <= 0 || ! self::habilitado()) {
            return 0;
        }

        $fechaYmd = $fecha ? Carbon::parse($fecha)->format('Y-m-d') : now()->toDateString();
        $revertidos = 0;

        $entradas = Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->where('venta_id', $ventaNcId)
            ->where('cantidad', '>', 0)
            ->orderBy('id')
            ->get();

        foreach ($entradas as $entrada) {
            if (self::yaTieneReversoEntradaDevolucionNc((int) $entrada->id)) {
                continue;
            }
            $payload = self::payloadReversoEntradaDevolucionNc($entrada, $ventaNdId, $fechaYmd);
            if ($payload === null) {
                continue;
            }

            $reverso = Articulo_Movimiento::query()->create($payload);
            foreach ($entrada->articulo_movimiento_talles as $talle) {
                $cant = abs((float) $talle->cantidad);
                if ($cant <= 0.0001) {
                    continue;
                }
                Articulo_Movimiento_Talle::query()->create([
                    'articulo_movimiento_id' => $reverso->id,
                    'pedido_combinacion_talle_id' => $talle->pedido_combinacion_talle_id,
                    'talle_id' => $talle->talle_id,
                    'cantidad' => -1 * $cant,
                    'precio' => $talle->precio,
                ]);
            }
            $revertidos++;
        }

        return $revertidos;
    }

    public static function conceptoReversoEntradaDevolucionNc(int $movimientoEntradaId): string
    {
        return self::CONCEPTO_REVERSO_DEVOLUCION_NC_PREFIJO.$movimientoEntradaId;
    }

    public static function yaTieneReversoEntradaDevolucionNc(int $movimientoEntradaId): bool
    {
        if ($movimientoEntradaId <= 0) {
            return false;
        }

        return Articulo_Movimiento::query()
            ->where('cantidad', '<', 0)
            ->where('concepto', self::conceptoReversoEntradaDevolucionNc($movimientoEntradaId))
            ->exists();
    }

    /**
     * @param  object|array<string, mixed>  $mov
     * @return array<string, mixed>|null
     */
    public static function payloadReversoEntradaDevolucionNc($mov, int $ventaNdId, string $fecha): ?array
    {
        $cantidad = (float) self::valorMovimiento($mov, 'cantidad', 0);
        if ($cantidad <= 0.0001) {
            return null;
        }

        $fechaYmd = Carbon::parse($fecha)->format('Y-m-d');
        $otId = (int) self::valorMovimiento($mov, 'ordentrabajo_id', 0);
        $pcId = (int) self::valorMovimiento($mov, 'pedido_combinacion_id', 0);
        $loteImpId = (int) self::valorMovimiento($mov, 'loteimportacion_id', 0);
        $tipoVentaId = (int) self::valorMovimiento($mov, 'tipotransaccion_id', 0);
        $tipoStockId = (int) self::valorMovimiento($mov, 'tipotransaccion_stock_id', 0);
        $depositoId = (int) self::valorMovimiento($mov, 'deposito_id', 0);
        $moduloId = (int) self::valorMovimiento($mov, 'modulo_id', 0);
        $combinacionId = (int) self::valorMovimiento($mov, 'combinacion_id', 0);
        $listaprecioId = (int) self::valorMovimiento($mov, 'listaprecio_id', 0);
        $monedaId = (int) self::valorMovimiento($mov, 'moneda_id', 0);
        $colorId = (int) self::valorMovimiento($mov, 'color_id', 0);
        $talleId = (int) self::valorMovimiento($mov, 'talle_id', 0);
        $entradaId = (int) self::valorMovimiento($mov, 'id', 0);

        // Preferir CONOT (salida) si la entrada no trae tipo; si trae tipo stock/venta, se conserva.
        if ($tipoStockId <= 0 && $tipoVentaId <= 0) {
            $tipoVentaId = (int) config('consprod.TIPOTRANSACCION_CONSUME_OT');
        }

        $payload = [
            'fecha' => $fechaYmd,
            'fechajornada' => $fechaYmd,
            'tipotransaccion_id' => $tipoVentaId > 0 ? $tipoVentaId : null,
            'tipotransaccion_stock_id' => $tipoStockId > 0 ? $tipoStockId : null,
            'venta_id' => $ventaNdId > 0 ? $ventaNdId : null,
            'venta_emision_id' => null,
            'movimientostock_id' => null,
            'pedido_combinacion_id' => $pcId > 0 ? $pcId : null,
            'ordentrabajo_id' => $otId > 0 ? $otId : null,
            'lote' => self::loteVisibleEnReporteStock(
                trim((string) self::valorMovimiento($mov, 'lote', '')),
                $otId
            ),
            'articulo_id' => (int) self::valorMovimiento($mov, 'articulo_id', 0),
            'color_id' => $colorId > 0 ? $colorId : null,
            'talle_id' => $talleId > 0 ? $talleId : null,
            'numeroparte' => self::valorMovimiento($mov, 'numeroparte', null),
            'combinacion_id' => $combinacionId > 0 ? $combinacionId : null,
            'concepto' => self::conceptoReversoEntradaDevolucionNc($entradaId),
            'modulo_id' => $moduloId > 0 ? $moduloId : null,
            'cantidad' => -1 * $cantidad,
            'precio' => self::valorMovimiento($mov, 'precio', 0),
            'costo' => self::valorMovimiento($mov, 'costo', 0),
            'listaprecio_id' => $listaprecioId > 0 ? $listaprecioId : null,
            'incluyeimpuesto' => self::valorMovimiento($mov, 'incluyeimpuesto', null),
            'moneda_id' => $monedaId > 0 ? $monedaId : null,
            'descuento' => self::valorMovimiento($mov, 'descuento', null),
            'descuentointegrado' => self::valorMovimiento($mov, 'descuentointegrado', null),
            'deposito_id' => $depositoId > 0 ? $depositoId : 1,
            'loteimportacion_id' => $loteImpId > 0 ? $loteImpId : null,
        ];

        if (UnidadesCajaPiezaSupport::articuloMovimientoTieneColumnas()) {
            $payload['caja'] = self::valorMovimiento($mov, 'caja', null);
            $payload['pieza'] = self::valorMovimiento($mov, 'pieza', null);
        }

        return $payload;
    }

    private static function paresYaIngresadosPorNota(int $ventaNcId, int $pedidoCombinacionId): float
    {
        if ($ventaNcId <= 0 || $pedidoCombinacionId <= 0) {
            return 0.0;
        }

        return (float) Articulo_Movimiento::query()
            ->where('venta_id', $ventaNcId)
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where('cantidad', '>', 0)
            ->sum('cantidad');
    }

    /**
     * @param  array{cantidad: float, deposito_id: int, talles: list<array{pedido_combinacion_talle_id: mixed, talle_id: int, cantidad: float, precio: mixed}>}  $grupo
     */
    private static function altaDevolucionSinMovimientoPrevio(
        int $pedidoCombinacionId,
        array $grupo,
        float $falta,
        int $ventaNcId,
        string $fechaYmd
    ): bool {
        if (Articulo_Movimiento::query()->where('pedido_combinacion_id', $pedidoCombinacionId)->exists()) {
            return false;
        }

        $linea = Pedido_Combinacion::query()->find($pedidoCombinacionId);
        if (! $linea) {
            return false;
        }

        $otId = (int) ($linea->ot_id ?? 0);
        if (! OtClienteCompartidoStockSupport::esFacturaDeCompanero($linea, $otId)) {
            return false;
        }

        $codigoOt = trim((string) (Ordentrabajo::query()->whereKey($otId)->value('codigo') ?? ''));
        if ($codigoOt === '' || $codigoOt === '0') {
            return false;
        }

        $talles = $grupo['talles'];
        $sumaTalles = 0.0;
        foreach ($talles as $talle) {
            $sumaTalles += (float) ($talle['cantidad'] ?? 0);
        }
        if ($sumaTalles > $falta + 0.0001) {
            $talles = self::consumirTallesAcreditados($talles, $falta);
        }
        if ($talles === []) {
            return false;
        }

        $cantidad = 0.0;
        $dataTalle = [];
        foreach ($talles as $talle) {
            $cant = abs((float) ($talle['cantidad'] ?? 0));
            if ($cant <= 0.0001) {
                continue;
            }
            $talleId = (int) ($talle['talle_id'] ?? 0);
            $pctId = $talleId > 0
                ? (int) (Pedido_Combinacion_Talle::query()
                    ->where('pedido_combinacion_id', $pedidoCombinacionId)
                    ->where('talle_id', $talleId)
                    ->value('id') ?? 0)
                : 0;
            $dataTalle[] = [
                'id' => $pctId > 0 ? $pctId : null,
                'talle_id' => $talleId,
                'cantidad' => $cant,
                'precio' => $talle['precio'] ?? $linea->precio,
            ];
            $cantidad += $cant;
        }
        if ($cantidad <= 0.0001 || $dataTalle === []) {
            return false;
        }

        $depositoId = (int) ($grupo['deposito_id'] ?? 0);
        if ($depositoId <= 0) {
            $depositoId = 1;
        }

        app(Articulo_MovimientoService::class)->guardaArticuloMovimiento('create', [
            'fecha' => $fechaYmd,
            'fechajornada' => $fechaYmd,
            'tipotransaccion_id' => config('consprod.TIPOTRANSACCION_ALTA_PRODUCCION'),
            'venta_id' => $ventaNcId,
            'pedido_combinacion_id' => $linea->id,
            'ordentrabajo_id' => $otId,
            'lote' => $codigoOt,
            'articulo_id' => $linea->articulo_id,
            'combinacion_id' => $linea->combinacion_id,
            'modulo_id' => $linea->modulo_id,
            'concepto' => self::CONCEPTO_DEVOLUCION_NC,
            'cantidad' => $cantidad,
            'precio' => $linea->precio,
            'costo' => 0,
            'descuento' => $linea->descuento,
            'descuentointegrado' => $linea->descuentointegrado,
            'moneda_id' => $linea->moneda_id,
            'incluyeimpuesto' => $linea->incluyeimpuesto,
            'listaprecio_id' => $linea->listaprecio_id,
            'deposito_id' => $depositoId,
        ], $dataTalle);

        return true;
    }

    /**
     * @param  list<array{pedido_combinacion_talle_id:mixed, talle_id:int, cantidad:float, precio:mixed}>  $tallesNc
     */
    private static function acreditarDevolucionSobreConsumos(
        int $pedidoCombinacionId,
        float $aDevolver,
        array $tallesNc,
        int $ventaNcId,
        string $fechaYmd,
        int $depositoReingresoId = 0
    ): int {
        $movimientos = Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where('cantidad', '<', 0)
            ->orderBy('id')
            ->get();

        $restante = $aDevolver;
        $revertidos = 0;
        foreach ($movimientos as $mov) {
            if ($restante <= 0.0001) {
                break;
            }
            if (! self::esConsumoPickingRevertible($mov)) {
                continue;
            }
            $pendiente = abs((float) $mov->cantidad) - self::paresDevueltosDeConsumo((int) $mov->id);
            if ($pendiente <= 0.0001) {
                continue;
            }
            $take = min($pendiente, $restante);
            $talles = self::consumirTallesAcreditados($tallesNc, $take);
            if ($talles === []) {
                $talles = null;
            }
            if (self::entradaPorConsumo($mov, $ventaNcId, $fechaYmd, $take, $talles, $depositoReingresoId)) {
                $restante -= $take;
                $revertidos++;
            }
        }

        return $revertidos;
    }

    private static function notaYaGeneroEntrada(int $ventaNcId): bool
    {
        if ($ventaNcId <= 0) {
            return false;
        }

        return Articulo_Movimiento::query()
            ->where('venta_id', $ventaNcId)
            ->where('cantidad', '>', 0)
            ->exists();
    }

    /**
     * NC parcial: devuelve el lote/OT solo de las líneas acreditadas por completo.
     *
     * @param  list<int>  $pedidoCombinacionIds
     */
    public static function revertirConsumoStockDeLineas(array $pedidoCombinacionIds, int $ventaNcId = 0, ?string $fecha = null): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $pedidoCombinacionIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === [] || ! self::habilitado()) {
            return 0;
        }

        $fechaYmd = $fecha ? Carbon::parse($fecha)->format('Y-m-d') : now()->toDateString();
        $movimientos = Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->whereIn('pedido_combinacion_id', $ids)
            ->orderBy('id')
            ->get();

        return self::revertirMovimientosConsumo($movimientos, $ventaNcId, $fechaYmd);
    }

    /**
     * @param  Collection<int, Articulo_Movimiento>|iterable<int, Articulo_Movimiento>  $movimientos
     */
    private static function revertirMovimientosConsumo(
        $movimientos,
        int $ventaNcId,
        string $fechaYmd,
        int $depositoReingresoId = 0
    ): int {
        $revertidos = 0;

        foreach ($movimientos as $mov) {
            if (! self::esConsumoPickingRevertible($mov)) {
                continue;
            }
            $pendiente = abs((float) $mov->cantidad) - self::paresDevueltosDeConsumo((int) $mov->id);
            if ($pendiente <= 0.0001) {
                continue;
            }
            if (self::entradaPorConsumo($mov, $ventaNcId, $fechaYmd, $pendiente, null, $depositoReingresoId)) {
                $revertidos++;
            }
        }

        return $revertidos;
    }

    /**
     * @param  list<array{pedido_combinacion_talle_id:mixed, talle_id:int, cantidad:float, precio:mixed}>|null  $talles
     */
    private static function entradaPorConsumo(
        $mov,
        int $ventaNcId,
        string $fechaYmd,
        float $cantidad,
        ?array $talles,
        int $depositoReingresoId = 0
    ): bool {
        if ($cantidad <= 0.0001) {
            return false;
        }

        $payload = self::payloadReversoConsumoPicking($mov, $ventaNcId, $fechaYmd, $depositoReingresoId);
        if ($payload === null) {
            return false;
        }

        $totalMov = abs((float) self::valorMovimiento($mov, 'cantidad', 0));
        $yaDevuelto = self::paresDevueltosDeConsumo((int) self::valorMovimiento($mov, 'id', 0));
        $esTotal = $yaDevuelto < 0.0001 && abs($cantidad - $totalMov) < 0.0001;
        $payload['cantidad'] = $cantidad;
        if (! $esTotal) {
            $payload['concepto'] = self::conceptoDevolucionNcPicking((int) self::valorMovimiento($mov, 'id', 0))
                .' / NC '.$ventaNcId;
        }

        $reverso = Articulo_Movimiento::query()->create($payload);
        foreach ($talles ?? self::tallesProporcionales($mov, $cantidad) as $talle) {
            $cantTalle = abs((float) ($talle['cantidad'] ?? 0));
            if ($cantTalle <= 0.0001) {
                continue;
            }
            Articulo_Movimiento_Talle::query()->create([
                'articulo_movimiento_id' => $reverso->id,
                'pedido_combinacion_talle_id' => $talle['pedido_combinacion_talle_id'] ?? null,
                'talle_id' => $talle['talle_id'],
                'cantidad' => $cantTalle,
                'precio' => $talle['precio'] ?? 0,
            ]);
        }

        return true;
    }

    /**
     * @param  list<array{pedido_combinacion_talle_id:mixed, talle_id:int, cantidad:float, precio:mixed}>  $talles
     * @return list<array{pedido_combinacion_talle_id:mixed, talle_id:int, cantidad:float, precio:mixed}>
     */
    private static function consumirTallesAcreditados(array &$talles, float $take): array
    {
        $suma = 0.0;
        foreach ($talles as $talle) {
            $suma += (float) ($talle['cantidad'] ?? 0);
        }
        if ($suma + 0.0001 < $take) {
            return [];
        }

        $out = [];
        $falta = $take;
        foreach ($talles as $i => $talle) {
            if ($falta <= 0.0001) {
                break;
            }
            $disp = (float) ($talle['cantidad'] ?? 0);
            if ($disp <= 0.0001) {
                continue;
            }
            $usar = min($disp, $falta);
            $out[] = [
                'pedido_combinacion_talle_id' => $talle['pedido_combinacion_talle_id'] ?? null,
                'talle_id' => $talle['talle_id'],
                'cantidad' => $usar,
                'precio' => $talle['precio'] ?? 0,
            ];
            $talles[$i]['cantidad'] = $disp - $usar;
            $falta -= $usar;
        }

        return $out;
    }

    /**
     * @return list<array{pedido_combinacion_talle_id:mixed, talle_id:int, cantidad:float, precio:mixed}>
     */
    private static function tallesProporcionales($mov, float $cantidad): array
    {
        $original = abs((float) self::valorMovimiento($mov, 'cantidad', 0));
        $talles = $mov->articulo_movimiento_talles ?? [];
        if ($original <= 0.0001 || count($talles) === 0) {
            return [];
        }

        $factor = $cantidad / $original;
        $out = [];
        $acum = 0.0;
        $items = collect($talles)->values();
        $last = $items->count() - 1;
        foreach ($items as $i => $talle) {
            $base = abs((float) $talle->cantidad);
            if ($i === $last) {
                $cant = round($cantidad - $acum, 4);
            } else {
                $cant = round($base * $factor, 4);
                $acum += $cant;
            }
            if ($cant <= 0.0001) {
                continue;
            }
            $out[] = [
                'pedido_combinacion_talle_id' => $talle->pedido_combinacion_talle_id,
                'talle_id' => $talle->talle_id,
                'cantidad' => $cant,
                'precio' => $talle->precio,
            ];
        }

        return $out;
    }

    /**
     * Consumos de picking (venta_id) y de OT armada desde stock (pedido_combinacion / OT de la FAC).
     *
     * @return Collection<int, Articulo_Movimiento>
     */
    public static function movimientosConsumoDeFactura(int $ventaOrigenId): Collection
    {
        $pcIds = [];
        $otIds = [];

        foreach (Venta_Emision::query()
            ->where('venta_id', $ventaOrigenId)
            ->get(['pedido_combinacion_id', 'ordentrabajo_id']) as $emision
        ) {
            $pcId = (int) ($emision->pedido_combinacion_id ?? 0);
            if ($pcId > 0) {
                $pcIds[$pcId] = $pcId;
            }
            $otId = (int) ($emision->ordentrabajo_id ?? 0);
            if ($otId > 0) {
                $otIds[$otId] = $otId;
            }
        }

        foreach (Pedido_Combinacion::query()
            ->where('picking_venta_id', $ventaOrigenId)
            ->get(['id', 'ot_id']) as $linea
        ) {
            $pcId = (int) $linea->id;
            if ($pcId > 0) {
                $pcIds[$pcId] = $pcId;
            }
            $otId = (int) ($linea->ot_id ?? 0);
            if ($otId > 0) {
                $otIds[$otId] = $otId;
            }
        }

        // Lote de mostrador que es una OT: su consumo ya lleva el venta_id de esta factura.
        // Buscarlo por OT traería también los pares de ese lote vendidos en otras facturas.
        if ($otIds !== []) {
            $otMostrador = Articulo_Movimiento::query()
                ->where('venta_id', $ventaOrigenId)
                ->where('concepto', FacturaMostradorStockLoteFerliSupport::CONCEPTO_CONSUMO)
                ->whereIn('ordentrabajo_id', array_values($otIds))
                ->pluck('ordentrabajo_id');
            foreach ($otMostrador as $otId) {
                unset($otIds[(int) $otId]);
            }
        }

        $pcIds = array_values($pcIds);
        $otIds = array_values($otIds);

        return Articulo_Movimiento::query()
            ->with('articulo_movimiento_talles')
            ->where(function ($q) use ($ventaOrigenId, $pcIds, $otIds) {
                $q->where('venta_id', $ventaOrigenId);
                if ($pcIds !== []) {
                    $q->orWhereIn('pedido_combinacion_id', $pcIds);
                } elseif ($otIds !== []) {
                    $q->orWhereIn('ordentrabajo_id', $otIds);
                }
            })
            ->orderBy('id')
            ->get()
            ->unique('id')
            ->values();
    }

    /**
     * OT/lote asignado a la línea: picking, OT stock de origen, o código de la OT facturada.
     */
    public static function loteAsignadoParaStock(Pedido_Combinacion $linea, int $ordentrabajoId = 0): string
    {
        $picking = trim((string) ($linea->picking_lote_codigo ?? ''));
        if ($picking !== '' && $picking !== '0') {
            return $picking;
        }

        $otId = $ordentrabajoId > 0 ? $ordentrabajoId : (int) ($linea->ot_id ?? 0);
        if ($otId <= 0) {
            return '';
        }

        $stockCodigo = Ordentrabajo_Combinacion_Talle::query()
            ->where('ordentrabajo_id', $otId)
            ->whereNotNull('ordentrabajo_stock_id')
            ->where('ordentrabajo_stock_id', '<>', 0)
            ->orderBy('id')
            ->value('ordentrabajo_stock_id');
        $stockCodigo = trim((string) ($stockCodigo ?? ''));
        if ($stockCodigo !== '' && $stockCodigo !== '0') {
            return $stockCodigo;
        }

        $codigoOt = trim((string) (Ordentrabajo::query()->whereKey($otId)->value('codigo') ?? ''));
        if ($codigoOt !== '' && $codigoOt !== '0') {
            return $codigoOt;
        }

        return '';
    }

    public static function netCantidadPorLotePedidoCombinacion(int $pedidoCombinacionId, string $lote): float
    {
        $lote = trim($lote);
        if ($pedidoCombinacionId <= 0 || $lote === '' || $lote === '0') {
            return 0.0;
        }

        $movimientos = Articulo_Movimiento::query()
            ->where('pedido_combinacion_id', $pedidoCombinacionId)
            ->where(function ($q) {
                $q->where('concepto', self::CONCEPTO_CONSUMO_OT);
                foreach (self::prefijosConceptoReversoConsumo() as $prefijo) {
                    $q->orWhere('concepto', 'like', $prefijo.'%');
                }
            })
            ->get(['lote', 'ordentrabajo_id', 'articulo_id', 'combinacion_id', 'cantidad']);
        if ($movimientos->isEmpty()) {
            return 0.0;
        }

        // El consumo del lote puede estar grabado como lote = código o como lote 0 y la OT:
        // los dos caen en el mismo bucket.
        $primero = $movimientos->first();
        $articuloId = (int) $primero->articulo_id;
        $combinacionId = (int) $primero->combinacion_id;
        $otLote = (int) (Ordentrabajo::query()->where('codigo', $lote)->value('id') ?? 0);
        $claveLote = OtBucketStockSupport::claveBucket($lote, $otLote, $articuloId, $combinacionId);

        $neto = 0.0;
        foreach ($movimientos as $mov) {
            $claveMov = OtBucketStockSupport::claveBucket(
                $mov->lote,
                (int) ($mov->ordentrabajo_id ?? 0),
                (int) $mov->articulo_id,
                (int) $mov->combinacion_id
            );
            if ($claveMov === $claveLote) {
                $neto += (float) $mov->cantidad;
            }
        }

        return $neto;
    }

    /**
     * Al facturar OT (sin picking): consume el lote/OT asignado si todavía no salió de stock.
     * Evita doble consumo cuando la OT ya se armó desde stock; sí consume tras una NC o en OT de producción.
     *
     * @param  list<int>  $pedidoCombinacionIds
     * @param  list<int>  $ordentrabajoIds
     */
    public static function grabarConsumoStockOtAlFacturar(
        array $pedidoCombinacionIds,
        array $ordentrabajoIds,
        string $fecha,
        int $ventaId,
        int $depositoId = 0
    ): void {
        if (! self::habilitado()) {
            return;
        }

        $ids = array_values(array_filter(array_map('intval', $pedidoCombinacionIds), fn ($id) => $id > 0));
        if ($ids === []) {
            return;
        }

        $lineas = Pedido_Combinacion::query()
            ->with(['articulos', 'combinaciones', 'pedido_combinacion_talles'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        foreach (array_values($pedidoCombinacionIds) as $off => $pedidoCombinacionId) {
            $linea = $lineas->get((int) $pedidoCombinacionId);
            if (! $linea) {
                continue;
            }
            if (($linea->picking ?? self::NO_MARCADO) === self::MARCADO) {
                continue;
            }
            $otId = (int) ($ordentrabajoIds[$off] ?? ($linea->ot_id ?? 0));
            // Compañero de la misma OT: sus pares se fabricaron y se enviaron.
            // No consumen el alta a STOCK de otro cliente de esa OT.
            if (OtClienteCompartidoStockSupport::esFacturaDeCompanero($linea, $otId)) {
                // Salvo que una NC los haya reingresado (alta «Devolución NC»): al refacturar
                // esos pares vuelven a salir. Sin este egreso quedan como stock fantasma.
                self::consumirReingresoNcAlRefacturarCompanero($linea, $otId, $fecha, $ventaId, $depositoId);

                continue;
            }
            $lote = self::loteAsignadoParaStock($linea, $otId);
            if ($lote === '') {
                continue;
            }
            if (self::netCantidadPorLotePedidoCombinacion((int) $linea->id, $lote) < 0) {
                continue;
            }

            self::grabarConsumoStock($linea, $fecha, $ventaId, $lote, $depositoId > 0 ? $depositoId : null, $otId);
        }
    }

    /**
     * Línea de compañero refacturada tras una NC: la NC reingresó los pares (alta
     * «Devolución NC» en el lote/OT) y la nueva factura los entrega de nuevo.
     * Solo egresa si la línea entera quedó reingresada y sin salida posterior;
     * una NC parcial se deja para revisión manual (se avisa en el log).
     */
    private static function consumirReingresoNcAlRefacturarCompanero(
        Pedido_Combinacion $linea,
        int $otId,
        string $fecha,
        int $ventaId,
        int $depositoId
    ): void {
        $codigoOt = trim((string) (Ordentrabajo::query()->whereKey($otId)->value('codigo') ?? ''));
        if ($codigoOt === '' || $codigoOt === '0') {
            return;
        }

        // Todos los movimientos de esta línea en su OT (alta «Devolución NC», consumos y reversos).
        // netCantidadPorLotePedidoCombinacion no sirve: ignora el alta de la NC sin consumo previo.
        $neto = (float) Articulo_Movimiento::query()
            ->where('pedido_combinacion_id', (int) $linea->id)
            ->where('ordentrabajo_id', $otId)
            ->sum('cantidad');
        if ($neto <= 0.0001) {
            return;
        }

        $pide = (float) ($linea->cantidad ?? 0);
        // Egresa el neto reingresado (puede ser < pide si la NC fue parcial, o > pide
        // si venta_emision trajo curvas duplicadas). No dejar fantasma en Stock por OT.
        $aConsumir = $neto;
        if ($pide > 0.0001 && $neto + 0.0001 < $pide) {
            try {
                Log::warning('ferli.refactura_companero.reingreso_parcial', [
                    'pedido_combinacion_id' => (int) $linea->id,
                    'ordentrabajo_id' => $otId,
                    'venta_id' => $ventaId,
                    'reingresado' => $neto,
                    'factura' => $pide,
                    'a_consumir' => $aConsumir,
                ]);
            } catch (\Throwable) {
                // No tumbar la factura por fallo de log.
            }
        }

        self::grabarConsumoStock(
            $linea,
            $fecha,
            $ventaId,
            $codigoOt,
            $depositoId > 0 ? $depositoId : null,
            $otId,
            $aConsumir
        );

        try {
            Log::info('ferli.refactura_companero.consumo_reingreso_nc', [
                'pedido_combinacion_id' => (int) $linea->id,
                'ordentrabajo_id' => $otId,
                'venta_id' => $ventaId,
                'pares' => $aConsumir,
            ]);
        } catch (\Throwable) {
            // No tumbar la factura por fallo de log.
        }
    }

    /**
     * Consume de stock (tipo 4) al preparar picking — atrapa el lote/OT.
     * Al facturar, {@see asegurarConsumoStockPickingAlFacturar} vincula venta_id y
     * completa pares si la línea creció después del picking (`$cantidadConsumo`).
     * Patrón PedidoServiceFerli::generaMovimientoStock.
     */
    public static function grabarConsumoStock(
        Pedido_Combinacion $linea,
        string $fecha,
        int $ventaId = 0,
        ?string $loteCodigo = null,
        ?int $depositoId = null,
        ?int $ordentrabajoId = null,
        ?float $cantidadConsumo = null
    ): void {
        $linea->loadMissing(['articulos', 'combinaciones', 'pedido_combinacion_talles.talles']);

        $articulo = $linea->articulos;
        $combinacion = $linea->combinaciones;
        if (! $articulo || ! $combinacion) {
            throw new RuntimeException('Artículo/combinación inexistente para consumo de picking');
        }

        $loteCodigo = trim((string) ($loteCodigo ?? $linea->picking_lote_codigo ?? ''));
        if ($loteCodigo === '' || $loteCodigo === '0') {
            throw new RuntimeException('Falta lote/OT de picking para consumo de stock');
        }

        $depositoId = (int) ($depositoId ?? $linea->picking_deposito_id ?? 0);
        if ($depositoId <= 0) {
            $depositoId = 1;
        }

        // Defensa en profundidad: marcar() ya corta locales; acá no puede egresar
        // canal LOCAL aunque otro camino (factura/top-up) traiga picking_deposito_id viejo.
        $errorDeposito = self::errorSiDepositoNoPermitidoParaPicking($depositoId);
        if ($errorDeposito !== null) {
            throw new RuntimeException($errorDeposito);
        }

        // Bucket del modal (picking_ordentrabajo_id) o, si tipeó a mano, heurística.
        $otAsignado = $ordentrabajoId !== null
            ? (int) $ordentrabajoId
            : (int) ($linea->picking_ordentrabajo_id ?? 0);
        $bucket = self::resolverBucketConsumoAsignado(
            (int) $articulo->id,
            (int) $combinacion->id,
            $loteCodigo,
            $depositoId,
            $otAsignado > 0 ? $otAsignado : null
        );
        $loteMovimiento = $bucket['lote'];
        $otId = (int) $bucket['ordentrabajo_id'];

        $curva = self::curvaDesdeTallesPedido($linea);
        $sumaTalles = 0.0;
        foreach ($curva as $cantTalle) {
            $sumaTalles += (float) $cantTalle;
        }
        $pide = $cantidadConsumo !== null ? (float) $cantidadConsumo : (float) ($linea->cantidad ?? 0);
        if ($pide <= 0.0001) {
            $pide = $sumaTalles;
        }
        if ($pide <= 0.0001) {
            throw new RuntimeException('Cantidad de consumo de OT inválida');
        }

        // Residual (corrección NC): escala la curva del pedido al neto a egresar.
        if ($cantidadConsumo !== null && $sumaTalles > 0.0001 && abs($sumaTalles - $pide) > 0.0001) {
            $factor = $pide / $sumaTalles;
            foreach ($curva as $nombre => $cantTalle) {
                $curva[$nombre] = round((float) $cantTalle * $factor, 6);
            }
        }

        $errorSaldo = self::errorSiBucketNoAlcanza(
            (float) ($bucket['saldo'] ?? 0),
            is_array($bucket['talles'] ?? null) ? $bucket['talles'] : [],
            $pide,
            $curva,
            $loteCodigo,
            self::etiquetaDeposito($depositoId)
        );
        if ($errorSaldo !== null) {
            throw new RuntimeException($errorSaldo);
        }

        $dataArticuloMovimiento = [
            'fecha' => $fecha,
            'fechajornada' => $fecha,
            'tipotransaccion_id' => config('consprod.TIPOTRANSACCION_CONSUME_OT'),
            'pedido_combinacion_id' => $linea->id,
            'ordentrabajo_id' => $otId,
            'venta_id' => $ventaId > 0 ? $ventaId : null,
            'lote' => $loteMovimiento,
            'articulo_id' => $articulo->id,
            'combinacion_id' => $combinacion->id,
            'modulo_id' => $linea->modulo_id,
            'concepto' => self::CONCEPTO_CONSUMO_OT,
            'cantidad' => $pide,
            'precio' => $linea->precio,
            'costo' => 0,
            'descuento' => $linea->descuento,
            'descuentointegrado' => $linea->descuentointegrado,
            'moneda_id' => $linea->moneda_id,
            'incluyeimpuesto' => $linea->incluyeimpuesto,
            'listaprecio_id' => $linea->listaprecio_id,
            'deposito_id' => $depositoId,
        ];

        /** @var Pedido_Combinacion_TalleRepositoryInterface $talleRepo */
        $talleRepo = app(Pedido_Combinacion_TalleRepositoryInterface::class);
        $talles = $talleRepo->findporpedido_combinacion($linea->id);
        if ($cantidadConsumo !== null) {
            $lista = $talles instanceof Collection ? $talles->all() : (is_array($talles) ? $talles : []);
            $sumaPct = 0.0;
            foreach ($lista as $talle) {
                $sumaPct += abs((float) (is_array($talle) ? ($talle['cantidad'] ?? 0) : ($talle->cantidad ?? 0)));
            }
            if ($sumaPct > 0.0001 && abs($sumaPct - $pide) > 0.0001) {
                $factor = $pide / $sumaPct;
                $tallesEscalados = [];
                foreach ($lista as $talle) {
                    if (is_array($talle)) {
                        $fila = $talle;
                    } else {
                        $fila = [
                            'id' => $talle->id ?? null,
                            'talle_id' => $talle->talle_id ?? 0,
                            'cantidad' => $talle->cantidad ?? 0,
                            'precio' => $talle->precio ?? $linea->precio,
                        ];
                    }
                    $fila['cantidad'] = round(abs((float) ($fila['cantidad'] ?? 0)) * $factor, 6);
                    if ($fila['cantidad'] > 0.0001) {
                        $tallesEscalados[] = $fila;
                    }
                }
                $talles = $tallesEscalados;
            }
        }

        /** @var Articulo_MovimientoService $movService */
        $movService = app(Articulo_MovimientoService::class);
        $movService->guardaArticuloMovimiento('create', $dataArticuloMovimiento, $talles);
    }

    /**
     * Líneas marcadas de picking (workbench / excel).
     *
     * @param  self::ESTADO_*|string|null  $estado  Si null, usa $incluirFacturadas (compat).
     * @return Collection<int, Pedido_Combinacion>
     */
    public static function lineasPendientes(
        ?int $clienteId = null,
        ?int $depositoId = null,
        ?string $loteDesde = null,
        ?string $loteHasta = null,
        ?int $pickingId = null,
        ?int $pickingCodigo = null,
        bool $incluirFacturadas = false,
        ?string $estado = null
    ): Collection {
        $estadoNorm = $estado !== null && $estado !== ''
            ? self::normalizarEstadoConsulta($estado)
            : ($incluirFacturadas ? self::ESTADO_TODOS : self::ESTADO_PENDIENTES);

        $q = Pedido_Combinacion::query()
            ->with([
                'pedidos.clientes',
                'articulos.lineas',
                'combinaciones',
                'modulos',
                'pedido_combinacion_talles.talles',
                'lotes',
                'pickingCabecera',
                'pickingDeposito',
                'pickingVenta.tipotransacciones',
                'pickingVenta.puntoventas',
            ])
            ->where('picking', self::MARCADO)
            ->where(function ($w) {
                $w->whereNull('estado')->orWhere('estado', '<>', 'A');
            });

        if ($estadoNorm === self::ESTADO_PENDIENTES) {
            $q->where(function ($w) {
                $w->whereNull('picking_facturado')
                    ->orWhere('picking_facturado', '<>', self::FACTURADO);
            });
        } elseif ($estadoNorm === self::ESTADO_FACTURADOS) {
            $q->where('picking_facturado', self::FACTURADO);
        }

        if ($pickingId && $pickingId > 0) {
            $q->where('picking_id', $pickingId);
        } elseif ($pickingCodigo && $pickingCodigo > 0) {
            $q->whereHas('pickingCabecera', fn ($p) => $p->where('codigo', $pickingCodigo));
        }

        if ($clienteId && $clienteId > 0) {
            $q->whereHas('pedidos', fn ($p) => $p->where('cliente_id', $clienteId));
        }
        if ($depositoId && $depositoId > 0) {
            $q->where('picking_deposito_id', $depositoId);
        }
        if ($loteDesde !== null && $loteDesde !== '') {
            $q->where('picking_lote_codigo', '>=', $loteDesde);
        }
        if ($loteHasta !== null && $loteHasta !== '') {
            $q->where('picking_lote_codigo', '<=', $loteHasta);
        }

        return $q->orderBy('picking_id')->orderBy('picking_at')->orderBy('id')->get();
    }

    /**
     * Filas para Excel de picking (Linea, Art, Descripcion, Cliente, Pedido, talles, T, QM, TT, Precio, Situacion, OT, deposito, Observacion, Bultos).
     *
     * @param  Collection<int, Pedido_Combinacion>  $lineas
     * @return list<array<string, mixed>>
     */
    public static function filasExcelFragola(Collection $lineas): array
    {
        $depositos = Depmae::query()->get()->keyBy('id');
        $filas = [];
        $nombreEmpresa = trim((string) config('app.empresa'));
        $situaciones = self::situacionesRealesPorLinea($lineas);

        foreach ($lineas as $linea) {
            $medidas = [];
            foreach ($linea->pedido_combinacion_talles as $talle) {
                $nombre = (string) ($talle->talles->nombre ?? $talle->talle_id);
                $cant = (float) $talle->cantidad;
                $medidas[$nombre] = ($medidas[$nombre] ?? 0) + $cant;
            }

            $depositoTxt = '';
            if ($linea->picking_deposito_id && isset($depositos[$linea->picking_deposito_id])) {
                $dep = $depositos[$linea->picking_deposito_id];
                $depositoTxt = trim(($dep->codigo ?? '').'-'.($dep->nombre ?? ''), '-');
            }

            $loteTxt = (string) ($linea->picking_lote_codigo ?? '');
            if ($linea->lote_id && $linea->lotes) {
                $nroDespacho = (string) ($linea->lotes->numerodespacho ?? '');
                if ($nroDespacho !== '' && $loteTxt === '') {
                    $loteTxt = 'Lote '.$nroDespacho;
                } elseif ($nroDespacho !== '' && ! str_contains($loteTxt, 'Lote')) {
                    $loteTxt = $loteTxt.' / Lote '.$nroDespacho;
                }
            }

            $sku = (string) ($linea->articulos->sku ?? '');
            $codigoComb = (string) ($linea->combinaciones->codigo ?? '');
            $fotoNombre = (string) ($linea->combinaciones->foto ?? '');
            $fechaPicking = $linea->pickingCabecera?->fecha?->format('d/m/Y') ?? '';
            // La impresión no parte la numeración: una fila con todos los talles.
            // Si el precio cambia, cada tramo va en su columna (27/33, 34/40).
            $curvas = self::preciosPorCurva($linea);
            $precios = self::preciosParaImpresion(
                $curvas,
                count($curvas) <= 1 ? self::precioUnitarioLinea($linea) : null
            );
            $presentacion = CurvaModuloPresentacionSupport::presentar($medidas);
            $fotoPath = ArticuloCombinacionFotoSupport::rutaAbsoluta($fotoNombre, $sku, $codigoComb);
            $precioUnico = count($precios) === 1 ? (float) $precios[0]['precio'] : 0.0;

            $filas[] = [
                'pedido_combinacion_id' => $linea->id,
                'pedido_id' => $linea->pedido_id,
                'pedido_codigo' => $linea->pedidos->codigo ?? '',
                'cliente' => $linea->pedidos->clientes->nombre ?? '',
                'nombrelinea' => $linea->articulos->lineas->nombre ?? '',
                'sku' => $sku,
                'descripcion' => $linea->combinaciones->nombre ?? ($linea->articulos->descripcion ?? ''),
                'medidas' => $presentacion['medidas'],
                'total' => $presentacion['total'],
                'pares_modulo' => $presentacion['pares_modulo'],
                'cantidad_modulos' => $presentacion['modulos'],
                'cantidadmodulo' => $presentacion['pares_modulo'],
                'precio' => $precioUnico,
                'precios' => $precios,
                'situacion' => $situaciones[(int) $linea->id]['situacion'],
                'en_produccion' => $situaciones[(int) $linea->id]['en_produccion'],
                'numero_ot' => $loteTxt,
                'deposito' => $depositoTxt,
                'observacion' => trim((string) ($linea->observacion ?? '')),
                'factura' => self::etiquetaFacturaDesdeVenta($linea->pickingVenta),
                'picking_codigo' => (int) ($linea->pickingCabecera->codigo ?? 0),
                'fecha_picking' => $fechaPicking,
                'modulo_id' => $linea->modulo_id,
                'nombreempresa' => $nombreEmpresa,
                'foto_path' => $fotoPath,
            ];
        }

        return $filas;
    }

    /**
     * Situación de la OT asignada a cada línea, con la misma regla que Stock por OT.
     * Si el número no es una OT (lote de importación), queda entrega inmediata.
     *
     * @param  Collection<int, Pedido_Combinacion>  $lineas
     * @return array<int, array{situacion: string, en_produccion: bool}>
     */
    private static function situacionesRealesPorLinea(Collection $lineas): array
    {
        $entrega = [
            'situacion' => ReporteStockOtSituacionSupport::ENTREGA_INMEDIATA,
            'en_produccion' => false,
        ];
        $otIdPorLinea = [];
        $codigos = [];
        foreach ($lineas as $linea) {
            $otId = (int) ($linea->picking_ordentrabajo_id ?? 0);
            if ($otId > 0) {
                $otIdPorLinea[(int) $linea->id] = $otId;

                continue;
            }
            $codigo = trim((string) ($linea->picking_lote_codigo ?? ''));
            if ($codigo !== '' && $codigo !== '0') {
                $codigos[$codigo] = $codigo;
            }
        }

        if ($codigos !== []) {
            $porCodigo = [];
            $ots = Ordentrabajo::query()
                ->whereIn('codigo', array_values($codigos))
                ->get(['id', 'codigo']);
            foreach ($ots as $ot) {
                $porCodigo[trim((string) $ot->codigo)][] = (int) $ot->id;
            }
            $idsLookup = [];
            foreach ($porCodigo as $ids) {
                foreach ($ids as $id) {
                    $idsLookup[] = $id;
                }
            }
            $articuloPorOt = self::articuloCombinacionPorOt($idsLookup);

            foreach ($lineas as $linea) {
                $lineaId = (int) $linea->id;
                if (isset($otIdPorLinea[$lineaId])) {
                    continue;
                }
                $codigo = trim((string) ($linea->picking_lote_codigo ?? ''));
                $candidatos = $porCodigo[$codigo] ?? [];
                $otIdPorLinea[$lineaId] = self::elegirOtDelCodigo(
                    $candidatos,
                    (int) ($linea->articulo_id ?? 0),
                    (int) ($linea->combinacion_id ?? 0),
                    $articuloPorOt,
                    $codigo
                );
            }
        }

        $metas = ReporteStockOtSituacionSupport::situacionesPorOrdentrabajoIds(array_values($otIdPorLinea));
        $out = [];
        foreach ($lineas as $linea) {
            $lineaId = (int) $linea->id;
            $otId = (int) ($otIdPorLinea[$lineaId] ?? 0);
            if ($otId <= 0) {
                $out[$lineaId] = $entrega;

                continue;
            }
            $ev = OtListaEntregaSupport::evaluar(
                $otId,
                (int) ($linea->picking_deposito_id ?? 0),
                $metas[$otId] ?? null
            );
            $out[$lineaId] = [
                'situacion' => $ev['situacion'],
                'en_produccion' => $ev['en_produccion'],
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $ordentrabajoIds
     * @return array<int, array{articulo_id: int, combinacion_id: int}>
     */
    private static function articuloCombinacionPorOt(array $ordentrabajoIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ordentrabajoIds))));
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('ordentrabajo_combinacion_talle as oct')
            ->join('pedido_combinacion_talle as pct', 'pct.id', '=', 'oct.pedido_combinacion_talle_id')
            ->join('pedido_combinacion as pc', 'pc.id', '=', 'pct.pedido_combinacion_id')
            ->whereIn('oct.ordentrabajo_id', $ids)
            ->get(['oct.ordentrabajo_id', 'pc.articulo_id', 'pc.combinacion_id']);

        $out = [];
        foreach ($rows as $row) {
            $otId = (int) $row->ordentrabajo_id;
            if (! isset($out[$otId])) {
                $out[$otId] = [
                    'articulo_id' => (int) $row->articulo_id,
                    'combinacion_id' => (int) $row->combinacion_id,
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $candidatos
     * @param  array<int, array{articulo_id: int, combinacion_id: int}>  $articuloPorOt
     */
    private static function elegirOtDelCodigo(
        array $candidatos,
        int $articuloId,
        int $combinacionId,
        array $articuloPorOt,
        string $codigo
    ): int {
        $candidatos = array_values(array_unique(array_filter(array_map('intval', $candidatos))));
        if ($candidatos === []) {
            return 0;
        }
        if (count($candidatos) === 1) {
            return $candidatos[0];
        }

        if ($articuloId > 0 && $combinacionId > 0) {
            foreach ($candidatos as $otId) {
                $art = $articuloPorOt[$otId] ?? null;
                if ($art
                    && (int) $art['articulo_id'] === $articuloId
                    && (int) $art['combinacion_id'] === $combinacionId
                ) {
                    return $otId;
                }
            }
        }

        $codigoNum = (int) $codigo;
        if ($codigoNum > 0 && in_array($codigoNum, $candidatos, true)) {
            return $codigoNum;
        }

        return $candidatos[0];
    }

    /**
     * Encabezado del Excel: título + datos del picking (cliente, fecha, pedido, factura si hay).
     *
     * @param  list<array<string, mixed>>  $filas
     * @return array{titulo: string, lineas: list<string>}
     */
    public static function encabezadoExcel(array $filas, ?Pedido_Picking $picking = null, string $filtrosExtra = ''): array
    {
        $codigo = $picking ? (int) $picking->codigo : (int) ($filas[0]['picking_codigo'] ?? 0);
        $titulo = $codigo > 0 ? 'PICKING #'.$codigo : 'PICKING';

        $fecha = '';
        if ($picking && $picking->fecha) {
            $fecha = $picking->fecha->format('d/m/Y');
        } else {
            $fechas = self::valoresUnicosFilas($filas, 'fecha_picking');
            $fecha = $fechas === [] ? '' : implode(', ', $fechas);
        }

        $lineas = [];
        if ($fecha !== '') {
            $lineas[] = 'Fecha: '.$fecha;
        }
        $clientes = self::valoresUnicosFilas($filas, 'cliente');
        if ($clientes !== []) {
            $lineas[] = 'Cliente: '.implode(', ', $clientes);
        }
        $pedidos = self::valoresUnicosFilas($filas, 'pedido_codigo');
        if ($pedidos !== []) {
            $lineas[] = 'Pedido origen: '.implode(', ', $pedidos);
        }
        $facturas = self::valoresUnicosFilas($filas, 'factura');
        if ($facturas !== []) {
            $lineas[] = 'Factura: '.implode(', ', $facturas);
        }
        $obsPicking = trim((string) ($picking->observacion ?? ''));
        if ($obsPicking !== '') {
            $lineas[] = 'Observación picking: '.$obsPicking;
        }
        $filtrosExtra = trim($filtrosExtra);
        if ($filtrosExtra !== '') {
            $lineas[] = $filtrosExtra;
        }

        return [
            'titulo' => $titulo,
            'lineas' => $lineas,
        ];
    }

    public static function etiquetaFacturaDesdeVenta(?Venta $venta): string
    {
        if (! $venta) {
            return '';
        }

        $codigo = trim((string) ($venta->codigo ?? ''));
        if ($codigo !== '') {
            return $codigo;
        }

        $abrev = trim((string) ($venta->tipotransacciones?->abreviatura ?? ''));
        $pv = str_pad((string) ($venta->puntoventas?->codigo ?? 0), 5, '0', STR_PAD_LEFT);
        $nro = str_pad((string) ((int) ($venta->numerocomprobante ?? 0)), 8, '0', STR_PAD_LEFT);
        $etiqueta = trim($abrev.' '.$pv.'-'.$nro);

        return $etiqueta === '00000-00000000' ? '' : $etiqueta;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<string>
     */
    private static function valoresUnicosFilas(array $filas, string $clave): array
    {
        $valores = [];
        foreach ($filas as $fila) {
            $valor = trim((string) ($fila[$clave] ?? ''));
            if ($valor !== '' && $valor !== '0') {
                $valores[$valor] = true;
            }
        }

        return array_keys($valores);
    }

    public static function etiquetaLoteImportacion(?int $loteId): string
    {
        if (! $loteId) {
            return '';
        }
        $lote = Lote::query()->find($loteId);

        return $lote ? (string) ($lote->numerodespacho ?? '') : '';
    }

    /**
     * Lotes/OT con saldo > 0 para el artículo+combinación de la línea (modal picking).
     *
     * @return array{
     *     filas: list<array<string,mixed>>,
     *     error?: string,
     *     articulo_id?: int,
     *     combinacion_id?: int,
     *     modulo_id?: int|null,
     *     articulo_sku?: string,
     *     articulo_descripcion?: string,
     *     combinacion_nombre?: string,
     *     modulo_nombre?: string,
     *     pares_modulo?: int|null
     * }
     */
    public static function consultaLotesStockPendientes(
        int $articuloId,
        int $combinacionId,
        ?int $moduloId = null,
        ?string $texto = null,
        int $exceptoPedidoId = 0
    ): array {
        if ($articuloId <= 0 || $combinacionId <= 0) {
            return ['error' => 'Seleccione artículo y combinación de la línea', 'filas' => []];
        }

        /** @var Articulo_MovimientoService $movService */
        $movService = app(Articulo_MovimientoService::class);
        $filas = $movService->leeLotesStockPendientes(
            $articuloId,
            $combinacionId,
            $moduloId && $moduloId > 0 ? $moduloId : null,
            $texto
        );
        $filas = self::filtrarFilasLoteSoloFabrica($filas);

        $articulo = Articulo::query()->find($articuloId, ['id', 'sku', 'descripcion']);
        $combinacion = Combinacion::query()->find($combinacionId, ['id', 'codigo', 'nombre']);
        $moduloNombre = '';
        $paresModulo = null;
        if ($moduloId && $moduloId > 0) {
            $modulo = Modulo::query()->find($moduloId, ['id', 'codigo', 'nombre']);
            if ($modulo) {
                $moduloNombre = trim((string) (($modulo->codigo ?? '').' '.($modulo->nombre ?? '')));
                $paresModulo = (int) DB::table('modulo_talle')
                    ->where('modulo_id', $moduloId)
                    ->sum('cantidad');
            }
        }

        $filas = self::marcarOtAsignadasAOtroPedido($filas, $exceptoPedidoId);

        return [
            'filas' => $filas,
            'articulo_id' => $articuloId,
            'combinacion_id' => $combinacionId,
            'modulo_id' => $moduloId && $moduloId > 0 ? $moduloId : null,
            'articulo_sku' => (string) ($articulo->sku ?? ''),
            'articulo_descripcion' => (string) ($articulo->descripcion ?? ''),
            'combinacion_nombre' => trim((string) (($combinacion->codigo ?? '').' '.($combinacion->nombre ?? ''))),
            'modulo_nombre' => $moduloNombre,
            'pares_modulo' => $paresModulo,
        ];
    }

    /**
     * Precio que se muestra en el picking y el que se factura.
     * Si todos los talles con cantidad comparten un precio, ese manda.
     * La cabecera de la línea puede quedar desactualizada (se copia el precio
     * de la línea anterior si la pantalla no espera la lista).
     * Con precios distintos entre talles no hay un único precio de línea:
     * la pantalla los lista por curva y la impresión abre una columna por tramo.
     */
    public static function precioUnitarioLinea(object $linea): float
    {
        $precios = [];
        foreach ($linea->pedido_combinacion_talles ?? [] as $talle) {
            if ((float) ($talle->cantidad ?? 0) == 0.0) {
                continue;
            }
            $precios[] = $talle->precio ?? 0;
        }

        $unico = self::precioUnicoPositivo($precios);
        if ($unico !== null) {
            return $unico;
        }

        return (float) ($linea->precio ?? 0);
    }

    /**
     * Curvas de la línea agrupadas por precio de talle (un grupo por precio).
     * Con un solo precio devuelve un único grupo. El talle sin precio usa el de la cabecera.
     *
     * @return list<array{precio: float, medidas: array<string, float>, talles: list<string>}>
     */
    public static function preciosPorCurva(object $linea): array
    {
        $cabecera = round((float) ($linea->precio ?? 0), 4);
        $grupos = [];
        foreach ($linea->pedido_combinacion_talles ?? [] as $talle) {
            $cant = (float) ($talle->cantidad ?? 0);
            if ($cant == 0.0) {
                continue;
            }
            $precio = round((float) ($talle->precio ?? 0), 4);
            if ($precio <= 0) {
                $precio = $cabecera;
            }
            $nombre = (string) ($talle->talles->nombre ?? $talle->talle_id);
            $clave = number_format($precio, 4, '.', '');
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = ['precio' => $precio, 'medidas' => [], 'talles' => []];
            }
            $grupos[$clave]['medidas'][$nombre] = ($grupos[$clave]['medidas'][$nombre] ?? 0) + $cant;
            $grupos[$clave]['talles'][] = $nombre;
        }

        return array_values($grupos);
    }

    /**
     * Columnas de precio de la impresión del picking.
     * Un solo precio: la columna «Precio». Varios: una columna por tramo (27/33, 34/40).
     * La pantalla y la factura siguen partiendo por curva; esto es solo el ticket.
     *
     * @param  list<array{precio: float, medidas?: array<string, float>, talles?: list<string>}>  $curvas
     * @return list<array{etiqueta: string, precio: float}>
     */
    public static function preciosParaImpresion(array $curvas, ?float $precioSiUnico = null): array
    {
        if (count($curvas) <= 1) {
            $precio = count($curvas) === 1
                ? (float) ($curvas[0]['precio'] ?? 0)
                : (float) ($precioSiUnico ?? 0);

            return [['etiqueta' => 'Precio', 'precio' => $precio]];
        }

        $out = [];
        foreach ($curvas as $curva) {
            $talles = $curva['talles'] ?? array_keys($curva['medidas'] ?? []);
            $out[] = [
                'etiqueta' => self::etiquetaTramoTalles(is_array($talles) ? $talles : []),
                'precio' => (float) ($curva['precio'] ?? 0),
            ];
        }

        usort($out, static function (array $a, array $b): int {
            return ((int) $a['etiqueta']) <=> ((int) $b['etiqueta'])
                ?: strcmp($a['etiqueta'], $b['etiqueta']);
        });

        return $out;
    }

    /**
     * Encabezados de precio del ticket, de menor talle a mayor.
     * «Precio» queda primero cuando hay filas de un solo importe.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<string>
     */
    public static function etiquetasPrecioImpresion(array $filas): array
    {
        $out = [];
        foreach ($filas as $fila) {
            foreach ($fila['precios'] ?? [] as $precio) {
                if (! is_array($precio)) {
                    continue;
                }
                $etiqueta = trim((string) ($precio['etiqueta'] ?? ''));
                if ($etiqueta !== '' && ! in_array($etiqueta, $out, true)) {
                    $out[] = $etiqueta;
                }
            }
        }

        if ($out === []) {
            return ['Precio'];
        }

        usort($out, static function (string $a, string $b): int {
            if ($a === 'Precio') {
                return -1;
            }
            if ($b === 'Precio') {
                return 1;
            }

            return ((int) $a) <=> ((int) $b) ?: strcmp($a, $b);
        });

        return $out;
    }

    /**
     * @param  list<int|string>  $talles
     */
    public static function etiquetaTramoTalles(array $talles): string
    {
        $numeros = [];
        $textos = [];
        foreach ($talles as $talle) {
            $nombre = trim((string) $talle);
            if ($nombre === '') {
                continue;
            }
            if (is_numeric($nombre)) {
                $numeros[] = (int) $nombre;
            } else {
                $textos[] = $nombre;
            }
        }

        if ($numeros !== []) {
            sort($numeros);
            $desde = $numeros[0];
            $hasta = $numeros[count($numeros) - 1];

            return $desde === $hasta ? (string) $desde : $desde.'/'.$hasta;
        }

        if ($textos === []) {
            return 'Precio';
        }

        sort($textos);
        $desde = $textos[0];
        $hasta = $textos[count($textos) - 1];

        return $desde === $hasta ? $desde : $desde.'/'.$hasta;
    }

    /**
     * @param  list<float|int|string|null>  $precios
     */
    public static function precioUnicoPositivo(array $precios): ?float
    {
        $unicos = [];
        foreach ($precios as $precio) {
            $numero = round((float) $precio, 4);
            if ($numero <= 0) {
                continue;
            }
            $unicos[number_format($numero, 4, '.', '')] = $numero;
        }

        if (count($unicos) !== 1) {
            return null;
        }

        return (float) array_values($unicos)[0];
    }

    /**
     * Prefactura / factura OT: el precio grabado en el talle del pedido manda.
     * La lista solo aporta si el talle no tiene precio (y el flag de impuesto).
     *
     * @param  list<array{precio:mixed,listaprecio_id?:mixed,moneda_id?:mixed,incluyeimpuesto?:mixed}>|array{0?:array{precio:mixed}}  $precioLista
     * @return list<array{precio:mixed,listaprecio_id?:mixed,moneda_id?:mixed,incluyeimpuesto?:mixed}>|array{0?:array{precio:mixed}}
     */
    public static function preferirPrecioTallePedido(array $precioLista, mixed $precioTalle): array
    {
        $precioPedido = round((float) $precioTalle, 4);
        if ($precioPedido <= 0 || ! isset($precioLista[0]) || ! is_array($precioLista[0])) {
            return $precioLista;
        }

        $precioLista[0]['precio'] = $precioPedido;

        return $precioLista;
    }

    /**
     * Descuentos del modal de factura picking.
     * El pie sale del cliente (igual que la prefactura Ferli). Si el cliente está en cero,
     * usa el descuento del pedido cuando todas las líneas coinciden.
     * La línea sale de la combinación cuando todas coinciden y no es cero.
     *
     * @param  list<float|int|string|null>  $descuentosPedido
     * @param  list<float|int|string|null>  $descuentosLinea
     * @return array{descuentopie: float, descuentolinea: float|null}
     */
    public static function descuentosModalFactura(mixed $descuentoCliente, array $descuentosPedido, array $descuentosLinea): array
    {
        $pie = self::descuentoNumero($descuentoCliente);
        if ($pie == 0.0) {
            $unicosPedido = self::descuentosUnicos($descuentosPedido);
            if (count($unicosPedido) === 1) {
                $pie = $unicosPedido[0];
            }
        }

        $unicosLinea = self::descuentosUnicos($descuentosLinea);
        $linea = null;
        if (count($unicosLinea) === 1 && $unicosLinea[0] != 0.0) {
            $linea = $unicosLinea[0];
        }

        return [
            'descuentopie' => $pie,
            'descuentolinea' => $linea,
        ];
    }

    /**
     * @param  list<float|int|string|null>  $valores
     * @return list<float>
     */
    private static function descuentosUnicos(array $valores): array
    {
        $unicos = [];
        foreach ($valores as $valor) {
            $numero = self::descuentoNumero($valor);
            $unicos[number_format($numero, 4, '.', '')] = $numero;
        }

        return array_values($unicos);
    }

    private static function descuentoNumero(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }

        return round((float) $valor, 4);
    }

    /**
     * Payload para el modal de facturación OT (mismos campos que creaferli.js).
     *
     * @param  list<int>  $ids
     * @return array{pedido_combinacion_ids: list<int>, ordentrabajo_ids: list<int>, filas: list<array<string,mixed>>, descuentopie?: float, descuentolinea?: float|null, error?: string}
     */
    public static function payloadModalFactura(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn ($id) => $id > 0));
        if ($ids === []) {
            return ['error' => 'Seleccione al menos una línea', 'pedido_combinacion_ids' => [], 'ordentrabajo_ids' => [], 'filas' => []];
        }

        $lineas = Pedido_Combinacion::query()
            ->with(['pedidos.clientes', 'pedido_combinacion_talles.talles', 'articulos', 'combinaciones', 'modulos'])
            ->whereIn('id', $ids)
            ->where('picking', self::MARCADO)
            ->get();

        if ($lineas->count() !== count($ids)) {
            return ['error' => 'Hay líneas no marcadas para picking o inexistentes', 'pedido_combinacion_ids' => [], 'ordentrabajo_ids' => [], 'filas' => []];
        }

        $clienteIds = $lineas->map(fn ($l) => (int) ($l->pedidos->cliente_id ?? 0))->unique()->values();
        if ($clienteIds->count() > 1) {
            return ['error' => 'Seleccione líneas del mismo cliente', 'pedido_combinacion_ids' => [], 'ordentrabajo_ids' => [], 'filas' => []];
        }

        $pedidoCombinacionIds = [];
        $ordentrabajoIds = [];
        $filas = [];
        foreach ($lineas as $linea) {
            if (($linea->picking_facturado ?? self::NO_MARCADO) === self::FACTURADO) {
                return ['error' => 'La línea '.$linea->id.' ya fue facturada', 'pedido_combinacion_ids' => [], 'ordentrabajo_ids' => [], 'filas' => []];
            }
            $pedidoCombinacionIds[] = (int) $linea->id;
            $otId = (int) ($linea->ot_id ?? 0);
            $ordentrabajoIds[] = $otId > 0 ? $otId : 0;
            $talles = [];
            $pares = 0.0;
            foreach ($linea->pedido_combinacion_talles as $talle) {
                $cantTalle = (float) $talle->cantidad;
                if ($cantTalle == 0.0) {
                    continue;
                }
                $pares += $cantTalle;
                // Precio del talle del pedido (el que se factura); sin precio, el de la cabecera.
                $precioTalle = round((float) ($talle->precio ?? 0), 4);
                if ($precioTalle <= 0) {
                    $precioTalle = round((float) ($linea->precio ?? 0), 4);
                }
                $talles[] = [
                    'nombre' => (string) ($talle->talles->nombre ?? $talle->talle_id),
                    'cantidad' => $cantTalle,
                    'talle_id' => (int) $talle->talle_id,
                    'precio' => $precioTalle,
                ];
            }
            usort($talles, static fn (array $a, array $b) => (float) $a['nombre'] <=> (float) $b['nombre']);
            $cantidad = (float) ($linea->cantidad ?: $pares);

            $filas[] = [
                'pedido_combinacion_id' => (int) $linea->id,
                'ordentrabajo_id' => $otId > 0 ? $otId : 0,
                'picking_lote_codigo' => (string) ($linea->picking_lote_codigo ?? ''),
                'cliente' => $linea->pedidos->clientes->nombre ?? '',
                'sku' => $linea->articulos->sku ?? '',
                'combinacion' => $linea->combinaciones->nombre ?? '',
                'cantidad' => $cantidad,
                'talles' => $talles,
            ];
        }

        $totalPares = 0.0;
        foreach ($filas as $fila) {
            $totalPares += (float) ($fila['cantidad'] ?? 0);
        }

        $cliente = $lineas->first()->pedidos->clientes ?? null;
        $pedido = $lineas->first()->pedidos ?? null;
        $descuentos = self::descuentosModalFactura(
            $cliente?->descuento ?? 0,
            $lineas->map(fn ($linea) => $linea->pedidos->descuento ?? 0)->all(),
            $lineas->map(fn ($linea) => $linea->descuento ?? 0)->all(),
        );

        return [
            'pedido_combinacion_ids' => $pedidoCombinacionIds,
            'ordentrabajo_ids' => $ordentrabajoIds,
            'filas' => $filas,
            'total_pares' => $totalPares,
            'nombrecliente' => $cliente?->nombre ?? '',
            'cliente_id' => (int) ($lineas->first()->pedidos->cliente_id ?? 0),
            'cliente_entrega_id' => (int) ($pedido->cliente_entrega_id ?? 0) ?: null,
            'lugarentrega' => trim((string) ($pedido->lugarentrega ?? '')),
            'descuentopie' => $descuentos['descuentopie'],
            'descuentolinea' => $descuentos['descuentolinea'],
        ];
    }
}
