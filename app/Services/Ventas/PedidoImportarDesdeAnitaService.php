<?php

namespace App\Services\Ventas;

use App\ApiAnita;
use App\Models\Stock\Articulo;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Pedido_Articulo;
use App\Models\Ventas\Pedido_Articulo_Caja;
use App\Models\Ventas\Pedido_Articulo_Estado;
use App\Models\Ventas\Transporte;
use App\Models\Ventas\Vendedor;
use App\Models\Ventas\Zonavta;
use App\Models\Ventas\Venta;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Ventas\ClienteDespachoSupport;
use App\Support\Ventas\KiloPedidoListadoFiltros;
use App\Support\Ventas\PedidoAnitaBonificacionSupport;
use App\Support\Ventas\PedidoDespachoAnitaCierreSupport;
use App\Support\Ventas\PedidoEstadoErpSupport;
use App\Support\Ventas\PedidoEstadosInterforming;
use App\Support\Ventas\PedidoFacturacionExclusivaSupport;
use App\Support\Ventas\PedidoOrigenSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Importa pedidos Anita (pendmae/pendmov) a ERP filtrados por fecha de entrega y transporte/reparto.
 * Solo EL BIERZO (letra X en Anita; penv_observacion no existe en este esquema).
 */
class PedidoImportarDesdeAnitaService
{
    private const LISTAPRECIO_DEFAULT = 1;

    private const MONEDA_DEFAULT = 1;

    public static function esElBierzo(): bool
    {
        return strtoupper((string) config('app.empresa')) === 'EL BIERZO';
    }

    public function assertElBierzo(): void
    {
        if (! self::esElBierzo()) {
            throw new RuntimeException('La importación de pedidos Anita solo aplica a EL BIERZO.');
        }
    }

    /**
     * @param  array{filtro_reparto: string, fecha_entrega_desde: string, fecha_entrega_hasta: string}  $filtros
     * @param  bool  $soloNuevos  Si true: protege nacidos en ERP (solo pesada); Anita-origin se marca a actualizar.
     * @return list<array<string, mixed>>
     */
    public function listarPreview(array $filtros, bool $soloNuevos = false): array
    {
        $this->assertElBierzo();

        $cabeceras = $this->listarCabecerasAnita($filtros);
        if ($cabeceras === []) {
            return [];
        }

        $codigos = [];
        foreach ($cabeceras as $cab) {
            $codigos[] = $this->codigoErpDesdeCabecera($cab);
        }

        $existentes = Pedido::query()
            ->whereIn('codigo', $codigos)
            ->get(['id', 'codigo', 'estado', 'estadopedido'])
            ->keyBy('codigo');

        $idsExistentes = $existentes->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $idsConFactura = $this->idsConFacturaEmitida($idsExistentes);

        $idsSinPesada = [];
        $idsNacidosErp = [];
        if ($soloNuevos && $existentes->isNotEmpty()) {
            $idsSinPesada = array_flip($this->idsPedidosConLineaSinPesada($idsExistentes));
            $idsNacidosErp = $this->idsPedidosNacidosEnErp($idsExistentes);
        }

        $clientesCache = [];
        $out = [];

        foreach ($cabeceras as $cab) {
            $codigo = $this->codigoErpDesdeCabecera($cab);
            $codigoCliente = ltrim(trim((string) ($cab->penm_cliente ?? '')), '0');
            $nombreCliente = $this->nombreCliente($codigoCliente, $clientesCache);
            $existente = $existentes->get($codigo);
            $existe = $existente !== null;
            $esDespacho = ClienteDespachoSupport::esCodigoAnita($codigoCliente);
            $estadoErp = 'nuevo';
            if ($this->esSuspendidoAnita($cab)) {
                $estadoErp = 'omitido_suspendido';
            } elseif ($esDespacho) {
                $estadoErp = 'omitido_despacho';
            } elseif ($existe && $this->motivoOmitirReimport($existente, $idsConFactura) !== null) {
                $estadoErp = 'omitido_facturado';
            } elseif ($existe && $soloNuevos && isset($idsNacidosErp[(int) $existente->id])) {
                // Nacido en ERP: no se reescriben líneas/bonificaciones.
                $estadoErp = isset($idsSinPesada[(int) $existente->id]) ? 'pesada' : 'omitido_existente';
            } elseif ($existe) {
                // Anita-origin (o modo completo): actualizará cabecera/líneas/bonificaciones.
                $estadoErp = 'existe';
            }

            $out[] = [
                'codigo' => $codigo,
                'sucursal' => (int) ($cab->penm_sucursal ?? 0),
                'nro' => (int) ($cab->penm_nro ?? 0),
                'letra' => trim((string) ($cab->penm_letra ?? 'X')),
                'codigo_cliente' => $codigoCliente,
                'nombre_cliente' => $nombreCliente,
                'fecha' => $this->formatearFechaAnita($cab->penm_fecha ?? null),
                'fecha_entrega' => $this->formatearFechaAnita($cab->penm_fecha_ent ?? null),
                'reparto' => (string) (int) ($cab->penm_expreso ?? 0),
                'estado_anita' => trim((string) ($cab->penm_estado ?? '')),
                'leyenda' => trim((string) ($cab->penm_leyenda ?? '')),
                'kg_reales' => self::floatDesdeAnita($cab->penm_kg_reales ?? null),
                'caja_reales' => self::enteroDesdeAnita($cab->penm_caja_reales ?? null),
                'estado_erp' => $estadoErp,
                'pedido_id' => $existe ? (int) $existente->id : null,
            ];
        }

        return $out;
    }

    /**
     * @param  array{filtro_reparto: string, fecha_entrega_desde: string, fecha_entrega_hasta: string}  $filtros
     * @param  bool  $soloNuevos  Si true (cron/botón/pantalla): no pisa pedidos nacidos en el ERP (solo pesada faltante). Los nacidos en Anita sí se actualizan (líneas + bonificaciones). Crea faltantes.
     * @param  bool  $forzarPisar  Si true, pisa cabecera/líneas aunque el pedido esté facturado/transferido/anulado (no usar desde el index).
     * @return array{
     *   creados: int,
     *   actualizados: int,
     *   pesadas: int,
     *   omitidos: int,
     *   cerrados: int,
     *   errores: int,
     *   total: int,
     *   detalle: list<array{codigo: string, estado: string, mensaje: string|null}>
     * }
     */
    public function importar(array $filtros, ?int $usuarioId = null, bool $soloNuevos = false, bool $forzarPisar = false): array
    {
        $this->assertElBierzo();

        ini_set('max_execution_time', '600');
        ini_set('memory_limit', '512M');

        $usuarioId = $usuarioId ?: (int) (Auth::id() ?: 0);
        $cabeceras = $this->listarCabecerasAnita($filtros);

        $resumen = [
            'creados' => 0,
            'actualizados' => 0,
            'pesadas' => 0,
            'omitidos' => 0,
            'cerrados' => 0,
            'errores' => 0,
            'total' => count($cabeceras),
            'detalle' => [],
        ];

        foreach ($cabeceras as $cab) {
            $codigo = $this->codigoErpDesdeCabecera($cab);
            try {
                $resultado = $this->importarUno($cab, $usuarioId, $soloNuevos, $forzarPisar);
                if ($resultado['estado'] === 'creado') {
                    $resumen['creados']++;
                } elseif ($resultado['estado'] === 'actualizado') {
                    $resumen['actualizados']++;
                } elseif ($resultado['estado'] === 'pesada') {
                    $resumen['pesadas']++;
                } elseif ($resultado['estado'] === 'omitido') {
                    $resumen['omitidos']++;
                } elseif ($resultado['estado'] === 'cerrado') {
                    $resumen['cerrados']++;
                } else {
                    $resumen['errores']++;
                }
                $resumen['detalle'][] = [
                    'codigo' => $codigo,
                    'estado' => $resultado['estado'],
                    'mensaje' => $resultado['mensaje'],
                ];
            } catch (\Throwable $e) {
                $resumen['errores']++;
                $resumen['detalle'][] = [
                    'codigo' => $codigo,
                    'estado' => 'error',
                    'mensaje' => $e->getMessage(),
                ];
            }
        }

        return $resumen;
    }

    /**
     * @return array{estado: string, mensaje: string|null, pedido_id: int|null}
     */
    private function importarUno(object $cab, int $usuarioId, bool $soloNuevos = false, bool $forzarPisar = false): array
    {
        $codigo = $this->codigoErpDesdeCabecera($cab);
        if ($this->esSuspendidoAnita($cab)) {
            return [
                'estado' => 'omitido',
                'mensaje' => 'Pedido suspendido en Anita (penm_estado=4): no se importa.',
                'pedido_id' => null,
            ];
        }

        $fechaAnita = (int) ($cab->penm_fecha ?? 0);
        if ($fechaAnita > 0 && $fechaAnita < 20230100) {
            return ['estado' => 'error', 'mensaje' => 'Fecha de pedido anterior a 2023.', 'pedido_id' => null];
        }

        $cliente = $this->resolverCliente(trim((string) ($cab->penm_cliente ?? '')));
        if (! $cliente) {
            return [
                'estado' => 'error',
                'mensaje' => 'Cliente Anita '.trim((string) ($cab->penm_cliente ?? '')).' no existe en ERP.',
                'pedido_id' => null,
            ];
        }

        if (ClienteDespachoSupport::es((int) $cliente->id)) {
            $cierre = PedidoDespachoAnitaCierreSupport::cerrarPorClave(
                PedidoDespachoAnitaCierreSupport::claveDesdeCabeceraAnita($cab)
            );
            if (! ($cierre['ok'] ?? false)) {
                return [
                    'estado' => 'error',
                    'mensaje' => $cierre['mensaje'] !== ''
                        ? $cierre['mensaje']
                        : 'No se pudo cerrar el pedido DESPACHO en Anita.',
                    'pedido_id' => null,
                ];
            }

            return [
                'estado' => 'cerrado',
                'mensaje' => 'Cliente DESPACHO: no se importa (circuito solo ERP). '
                    .(($cierre['cerrado'] ?? false)
                        ? 'Pedido cerrado en Anita.'
                        : (($cierre['existia'] ?? false)
                            ? 'Ya estaba cerrado en Anita.'
                            : 'No había pedido abierto en Anita.')),
                'pedido_id' => null,
            ];
        }

        $pedidoExistente = Pedido::query()->where('codigo', $codigo)->first();
        if ($pedidoExistente && ! $forzarPisar) {
            $motivo = $this->motivoOmitirReimport($pedidoExistente);
            if ($motivo !== null) {
                return [
                    'estado' => 'omitido',
                    'mensaje' => $motivo,
                    'pedido_id' => (int) $pedidoExistente->id,
                ];
            }
            // Blindaje: pedidos cargados en el ABM del ERP no se reescriben (bonificaciones, etc.).
            // Solo se completa pesada faltante. Los nacidos en Anita sí se actualizan con fl_bonif.
            if ($soloNuevos && $this->esPedidoNacidoEnErp($pedidoExistente)) {
                return $this->aplicarPesadaFaltante($pedidoExistente, $cab);
            }
        }

        $condicionventaId = (int) ($cab->penm_cond_vta ?? 0);
        if ($condicionventaId === 0) {
            $condicionventaId = 1;
        }
        if ($condicionventaId === 1) {
            $condicionventaId = 3;
        }

        $vendedorId = $this->resolverVendedorId(
            $cab->penm_vendedor ?? null,
            (int) ($cliente->vendedor_id ?? 0)
        );

        $transporte = Transporte::query()
            ->select('id', 'codigo')
            ->where('codigo', (string) (int) ($cab->penm_expreso ?? 0))
            ->first();

        $sucursal = (int) ($cab->penm_sucursal ?? 0);
        $mventaId = $sucursal > 5 ? 1 : max(1, $sucursal);

        $zonavtaId = $this->resolverZonavtaId($cab->penm_zonavta ?? null);

        // Pendiente de pesada/facturar. No pisar Generó remito / Facturado / Transferido / Anulado.
        $mapeoEstado = PedidoEstadoErpSupport::cabeceraPendiente();
        $conservarEstadoErp = $pedidoExistente !== null
            && (
                PedidoEstadoErpSupport::esCerradoComoFacturado(
                    $pedidoExistente->estado ?? null,
                    $pedidoExistente->estadopedido ?? null
                )
                || PedidoEstadoErpSupport::esTransferido(
                    $pedidoExistente->estado ?? null,
                    $pedidoExistente->estadopedido ?? null
                )
                || PedidoEstadoErpSupport::normalizarEstadoCabecera(
                    $pedidoExistente->estado ?? null,
                    $pedidoExistente->estadopedido ?? null
                ) === PedidoEstadoErpSupport::ANULADO
            );

        $campos = [
            'fecha' => $this->fechaAnitaACarbon($cab->penm_fecha ?? null),
            'fechaentrega' => $this->fechaAnitaACarbon($cab->penm_fecha_ent ?? null),
            'cliente_id' => (int) $cliente->id,
            'condicionventa_id' => $condicionventaId,
            'vendedor_id' => $vendedorId,
            'transporte_id' => $transporte?->id,
            'mventa_id' => $mventaId,
            'leyenda' => trim((string) ($cab->penm_leyenda ?? '')) ?: ' ',
            'descuento' => (float) ($cab->penm_dto ?? 0),
            'descuentointegrado' => (string) ($cab->penm_dto_integrado ?? ' '),
            'lugarentrega' => trim((string) ($cab->penm_entrega ?? '')),
            'codigo' => $codigo,
            'zonavta_id' => $zonavtaId,
        ];
        if (! $conservarEstadoErp) {
            $campos['estado'] = $mapeoEstado['estado'];
            $campos['estadopedido'] = $mapeoEstado['estadopedido'];
        }
        // Solo en alta: no pisar el usuario del pedido al reimportar desde el botón.
        if ($pedidoExistente === null) {
            $campos['usuario_id'] = $usuarioId > 0 ? $usuarioId : null;
        }

        $cajaRealesAnita = self::enteroDesdeAnita($cab->penm_caja_reales ?? null);
        if ($cajaRealesAnita > 0 || $pedidoExistente === null || $forzarPisar) {
            $campos['caja_reales'] = $cajaRealesAnita;
        }

        $lineasAnita = $this->leerPendmov(
            (string) ($cab->penm_tipo ?? 'PED'),
            (string) ($cab->penm_letra ?? 'X'),
            $sucursal,
            (int) ($cab->penm_nro ?? 0)
        );

        return DB::transaction(function () use ($codigo, $campos, $lineasAnita, $forzarPisar) {
            $pedido = Pedido::query()->where('codigo', $codigo)->first();
            $esNuevo = $pedido === null;

            if ($esNuevo) {
                $campos['origen'] = PedidoOrigenSupport::ANITA;
                $pedido = Pedido::query()->create($campos);
            } else {
                unset($campos['codigo']);
                $pedido->fill($campos);
                $pedido->save();
            }

            $facDesvinculadas = 0;
            if ($forzarPisar && ! $esNuevo) {
                $facDesvinculadas = $this->desvincularFacturasEmitidas((int) $pedido->id);
            }

            // Index forzado: no conservar pesada/estado de líneas ERP; traer Anita tal cual.
            // Pedido nacido en Anita: se pesa allá, la pesada de Anita manda (también en 0).
            $conservarPesadaErp = ! $esNuevo && ! $forzarPisar && $this->esPedidoNacidoEnErp($pedido);
            $pesada = $this->grabarLineas((int) $pedido->id, $lineasAnita, $conservarPesadaErp, $forzarPisar);

            Log::info('pedido.importar_anita.pedido', [
                'codigo' => $codigo,
                'estado' => $esNuevo ? 'creado' : 'actualizado',
                'forzar_pisar' => $forzarPisar,
                'fac_desvinculadas' => $facDesvinculadas,
                'lineas_anita' => count($lineasAnita),
                'pesada' => $pesada,
            ]);

            $mensaje = null;
            if ($pesada > 0) {
                $mensaje = 'Pesada Anita '.number_format($pesada, 2, ',', '.').' kg';
            }
            if ($facDesvinculadas > 0) {
                $extra = $facDesvinculadas.' FAC desvinculada'.($facDesvinculadas === 1 ? '' : 's');
                $mensaje = $mensaje !== null ? $mensaje.'; '.$extra : $extra;
            }

            return [
                'estado' => $esNuevo ? 'creado' : 'actualizado',
                'mensaje' => $mensaje,
                'pedido_id' => (int) $pedido->id,
            ];
        });
    }

    /**
     * Quita el vínculo pedido_id de FAC emitidas para permitir re-facturar tras import forzado.
     * No borra ni anula la venta: queda histórica sin pedido.
     */
    private function desvincularFacturasEmitidas(int $pedidoId): int
    {
        if ($pedidoId <= 0) {
            return 0;
        }

        $ids = Venta::query()
            ->where('pedido_id', $pedidoId)
            ->where('codigo', 'like', 'FAC%')
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if ($ids === []) {
            return 0;
        }

        $actualizados = 0;
        foreach ($ids as $ventaId) {
            $venta = Venta::query()->whereKey($ventaId)->first();
            if ($venta === null) {
                continue;
            }
            $venta->pedido_id = null;
            $venta->save();
            $actualizados++;
        }

        return $actualizados;
    }

    /**
     * Pedido ya en ERP: solo completa `pesada` en líneas que el ERP tiene en 0.
     * No toca cabecera (reparto, cliente, zona), bonificaciones ni kilos/cajas/piezas.
     * Si Anita renumeró ítems, matchea por artículo la primera línea ERP sin pesar.
     *
     * @return array{estado: string, mensaje: string|null, pedido_id: int|null}
     */
    private function aplicarPesadaFaltante(Pedido $pedido, object $cab): array
    {
        $pedidoId = (int) $pedido->id;
        $lineasErp = Pedido_Articulo::query()->where('pedido_id', $pedidoId)->get();
        $faltan = $lineasErp->filter(static fn (Pedido_Articulo $linea): bool => (float) $linea->pesada <= 0);
        if ($faltan->isEmpty()) {
            return [
                'estado' => 'omitido',
                'mensaje' => 'Ya existe en ERP y ya tiene pesada.',
                'pedido_id' => $pedidoId,
            ];
        }

        $lineasAnita = $this->leerPendmov(
            (string) ($cab->penm_tipo ?? 'PED'),
            (string) ($cab->penm_letra ?? 'X'),
            (int) ($cab->penm_sucursal ?? 0),
            (int) ($cab->penm_nro ?? 0)
        );
        $pesadasAnita = $this->pesadasAnitaPorLinea($lineasAnita);
        if ($pesadasAnita === []) {
            return [
                'estado' => 'omitido',
                'mensaje' => 'Ya existe en ERP; Anita aún no tiene pesada en las líneas sin pesar.',
                'pedido_id' => $pedidoId,
            ];
        }

        $aplicadas = 0;
        $kg = 0.0;
        DB::transaction(function () use ($faltan, $pesadasAnita, &$aplicadas, &$kg): void {
            $usadas = [];
            foreach ($faltan as $linea) {
                $pesadaAnita = $this->tomarPesadaAnitaParaLineaErp($linea, $pesadasAnita, $usadas);
                if ($pesadaAnita <= 0) {
                    continue;
                }
                $linea->pesada = $pesadaAnita;
                $linea->save();
                $aplicadas++;
                $kg += $pesadaAnita;
            }
        });

        if ($aplicadas === 0) {
            return [
                'estado' => 'omitido',
                'mensaje' => 'Ya existe en ERP; Anita aún no tiene pesada en las líneas sin pesar.',
                'pedido_id' => $pedidoId,
            ];
        }

        Log::info('pedido.importar_anita.pesada', [
            'codigo' => (string) $pedido->codigo,
            'lineas' => $aplicadas,
            'pesada' => $kg,
        ]);

        return [
            'estado' => 'pesada',
            'mensaje' => 'Pesada Anita '.number_format($kg, 2, ',', '.').' kg ('.$aplicadas.' líneas; cabecera/bonificaciones sin cambios)',
            'pedido_id' => $pedidoId,
        ];
    }

    /**
     * @param  list<int>  $pedidoIds
     * @return list<int>
     */
    private function idsPedidosConLineaSinPesada(array $pedidoIds): array
    {
        if ($pedidoIds === []) {
            return [];
        }

        return Pedido_Articulo::query()
            ->whereIn('pedido_id', $pedidoIds)
            ->where(function ($q) {
                $q->whereNull('pesada')->orWhere('pesada', '<=', 0);
            })
            ->distinct()
            ->pluck('pedido_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Pesadas Anita por renglón (orden + artículo), solo con kilos reales > 0.
     *
     * @param  list<object>  $lineasAnita
     * @return list<array{clave: string, articulo_id: int, pesada: float}>
     */
    private function pesadasAnitaPorLinea(array $lineasAnita): array
    {
        $out = [];
        $i = 0;
        $n = count($lineasAnita);
        while ($i < $n) {
            $row = $lineasAnita[$i];
            $skuRaw = trim((string) ($row->penv_articulo ?? ''));
            if ($skuRaw === '' || stripos($skuRaw, 'texto') === 0) {
                $i++;
                continue;
            }
            $articulo = $this->resolverArticulo($skuRaw);
            if (! $articulo) {
                $i++;
                continue;
            }
            $numeroitem = (int) ($row->penv_orden ?? ($i + 1));
            $ordenActual = $numeroitem;
            $pesadaAnita = 0.0;
            while ($i < $n && (int) ($lineasAnita[$i]->penv_orden ?? $ordenActual) === $ordenActual) {
                $pesadaAnita += self::floatDesdeAnita($lineasAnita[$i]->penv_kilos_reales ?? 0);
                $i++;
            }
            if ($pesadaAnita > 0) {
                $articuloId = (int) $articulo->id;
                $out[] = [
                    'clave' => $this->claveLinea($numeroitem, $articuloId),
                    'articulo_id' => $articuloId,
                    'pesada' => $pesadaAnita,
                ];
            }
        }

        return $out;
    }

    /**
     * Preferir clave numeroitem+artículo; si Anita renumeró, primera pesada del mismo artículo no usada.
     *
     * @param  list<array{clave: string, articulo_id: int, pesada: float}>  $pesadasAnita
     * @param  array<int, true>  $usadas
     */
    private function tomarPesadaAnitaParaLineaErp(
        Pedido_Articulo $linea,
        array $pesadasAnita,
        array &$usadas
    ): float {
        $clave = $this->claveLinea((int) $linea->numeroitem, (int) $linea->articulo_id);
        foreach ($pesadasAnita as $idx => $fila) {
            if (isset($usadas[$idx])) {
                continue;
            }
            if ($fila['clave'] === $clave) {
                $usadas[$idx] = true;

                return (float) $fila['pesada'];
            }
        }

        $articuloId = (int) $linea->articulo_id;
        foreach ($pesadasAnita as $idx => $fila) {
            if (isset($usadas[$idx])) {
                continue;
            }
            if ((int) $fila['articulo_id'] === $articuloId) {
                $usadas[$idx] = true;

                return (float) $fila['pesada'];
            }
        }

        return 0.0;
    }

    /**
     * @param  list<object>  $lineasAnita
     */
    private function grabarLineas(int $pedidoId, array $lineasAnita, bool $conservarPesadaErp, bool $forzarEstadoPendiente = false): float
    {
        $existentes = Pedido_Articulo::query()
            ->where('pedido_id', $pedidoId)
            ->get();
        $porClave = [];
        /** @var array<int, list<Pedido_Articulo>> */
        $porArticulo = [];
        foreach ($existentes as $existente) {
            $porClave[$this->claveLinea((int) $existente->numeroitem, (int) $existente->articulo_id)] = $existente;
            $artId = (int) $existente->articulo_id;
            $porArticulo[$artId][] = $existente;
        }

        $idsConservar = [];
        $idsUsados = [];
        $pesadaTotal = 0.0;
        $pendientes = $this->normalizarLineasAnitaConBonificacion($lineasAnita);

        foreach ($pendientes as $linea) {
            $articulo = $linea['articulo'];
            $numeroitem = (int) $linea['numeroitem'];
            $pieza = (float) $linea['pieza'];
            $kilo = (float) $linea['kilo'];
            $pesadaAnita = (float) $linea['pesada'];
            $precio = (float) $linea['precio'];
            $descuento = (float) $linea['descuento'];
            $incluyeimpuesto = (string) $linea['incluyeimpuesto'];
            $monedaId = (int) $linea['moneda_id'];
            $observacion = (string) ($linea['observacion'] ?? '');
            $descuentoventaId = $linea['descuentoventa_id'];

            $uxenv = (float) ($articulo->unidadesxenvase ?? 0);
            $caja = ($uxenv > 0 && $pieza > 0) ? round($pieza / $uxenv, 6) : 0.0;
            $articuloId = (int) $articulo->id;
            $clave = $this->claveLinea($numeroitem, $articuloId);
            $existente = $this->resolverLineaExistente(
                $porClave[$clave] ?? null,
                $porArticulo[$articuloId] ?? [],
                $idsUsados
            );

            // Anita sin kilos reales: conservar pesada ERP (también si Anita renumeró el ítem).
            $pesada = $pesadaAnita;
            if ($pesada <= 0 && $conservarPesadaErp && $existente && (float) $existente->pesada > 0) {
                $pesada = (float) $existente->pesada;
            }
            $pesadaTotal += $pesada;

            if ($descuentoventaId === null && $existente && (int) ($existente->descuentoventa_id ?? 0) > 0) {
                $descuentoventaId = (int) $existente->descuentoventa_id;
            }

            $campos = [
                'pedido_id' => $pedidoId,
                'articulo_id' => $articuloId,
                'numeroitem' => $numeroitem,
                'caja' => $caja,
                'pieza' => $pieza,
                'kilo' => $kilo,
                'pesada' => $pesada,
                'precio' => $precio,
                'listaprecio_id' => self::LISTAPRECIO_DEFAULT,
                'incluyeimpuesto' => $incluyeimpuesto,
                'moneda_id' => $monedaId,
                'descuento' => $descuento,
                'descuentoventa_id' => $descuentoventaId,
                'observacion' => $observacion !== '' ? $observacion : null,
                'unidadmedida_id' => $articulo->unidadmedida_id ?? null,
                'estado' => ($forzarEstadoPendiente || $existente === null)
                    ? PedidoEstadoErpSupport::PENDIENTE
                    : (string) ($existente->estado ?? PedidoEstadoErpSupport::PENDIENTE),
            ];

            if ($existente) {
                $existente->fill($campos);
                $existente->save();
                $idsConservar[] = (int) $existente->id;
                $idsUsados[(int) $existente->id] = true;
            } else {
                $nuevo = Pedido_Articulo::query()->create($campos);
                $idsConservar[] = (int) $nuevo->id;
                $idsUsados[(int) $nuevo->id] = true;
            }
        }

        // Red de seguridad: si Anita renumeró y aún quedó una línea huérfana con pesada,
        // pasarla a una línea nueva del mismo artículo sin pesar (antes de borrar).
        if ($conservarPesadaErp) {
            $this->transferirPesadasHuerfanas($existentes, $idsConservar);
        }

        $aBorrar = $existentes->filter(
            static fn (Pedido_Articulo $item): bool => ! in_array((int) $item->id, $idsConservar, true)
        );
        if ($aBorrar->isNotEmpty()) {
            $idsBorrar = $aBorrar->pluck('id')->map(static fn ($id) => (int) $id)->all();
            EloquentAuditDeleteSupport::each(
                Pedido_Articulo_Caja::query()->whereIn('pedido_articulo_id', $idsBorrar)
            );
            EloquentAuditDeleteSupport::each(
                Pedido_Articulo_Estado::query()->whereIn('pedido_articulo_id', $idsBorrar)
            );
            EloquentAuditDeleteSupport::each(
                Pedido_Articulo::query()->whereIn('id', $idsBorrar)
            );
        }

        return $pesadaTotal;
    }

    /**
     * Preferir clave numeroitem+artículo; si Anita renumeró, reutilizar la línea ERP
     * del mismo artículo aún no usada (conserva pesada, cajas y estado).
     *
     * @param  list<Pedido_Articulo>  $candidatosArticulo
     * @param  array<int, true>  $idsUsados
     */
    private function resolverLineaExistente(
        ?Pedido_Articulo $porClave,
        array $candidatosArticulo,
        array $idsUsados
    ): ?Pedido_Articulo {
        if ($porClave !== null && ! isset($idsUsados[(int) $porClave->id])) {
            return $porClave;
        }

        foreach ($candidatosArticulo as $candidato) {
            if (isset($idsUsados[(int) $candidato->id])) {
                continue;
            }

            return $candidato;
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Pedido_Articulo>  $existentes
     * @param  list<int>  $idsConservar
     */
    private function transferirPesadasHuerfanas($existentes, array $idsConservar): void
    {
        $huerfanas = $existentes->filter(
            static fn (Pedido_Articulo $item): bool => ! in_array((int) $item->id, $idsConservar, true)
                && (float) $item->pesada > 0
        );
        if ($huerfanas->isEmpty()) {
            return;
        }

        $destinoPorArt = Pedido_Articulo::query()
            ->whereIn('id', $idsConservar)
            ->where(function ($q): void {
                $q->whereNull('pesada')->orWhere('pesada', '<=', 0);
            })
            ->get()
            ->groupBy(static fn (Pedido_Articulo $l): int => (int) $l->articulo_id);

        foreach ($huerfanas as $huerfana) {
            $artId = (int) $huerfana->articulo_id;
            $cola = $destinoPorArt->get($artId);
            if ($cola === null || $cola->isEmpty()) {
                continue;
            }
            /** @var Pedido_Articulo $destino */
            $destino = $cola->shift();
            $destinoPorArt->put($artId, $cola);
            $destino->pesada = (float) $huerfana->pesada;
            $destino->save();
        }
    }

    /**
     * Agrupa por penv_orden y fusiona el renglón de bonificación Anita (fl_bonif)
     * del mismo artículo en la línea paga, resolviendo descuentoventa_id.
     *
     * @param  list<object>  $lineasAnita
     * @return list<array{
     *     articulo: Articulo,
     *     numeroitem: int,
     *     pieza: float,
     *     kilo: float,
     *     pesada: float,
     *     precio: float,
     *     descuento: float,
     *     incluyeimpuesto: string,
     *     moneda_id: int,
     *     observacion: string,
     *     descuentoventa_id: int|null
     * }>
     */
    private function normalizarLineasAnitaConBonificacion(array $lineasAnita): array
    {
        $grupos = [];
        $i = 0;
        $n = count($lineasAnita);
        while ($i < $n) {
            $row = $lineasAnita[$i];
            $skuRaw = trim((string) ($row->penv_articulo ?? ''));
            if ($skuRaw === '' || stripos($skuRaw, 'texto') === 0) {
                $i++;
                continue;
            }

            $articulo = $this->resolverArticulo($skuRaw);
            if (! $articulo) {
                $i++;
                continue;
            }

            $numeroitem = (int) ($row->penv_orden ?? ($i + 1));
            $ordenActual = $numeroitem;
            $pieza = 0.0;
            $kilo = 0.0;
            $pesada = 0.0;
            $precio = self::floatDesdeAnita($row->penv_precio ?? 0);
            $descuento = self::floatDesdeAnita($row->penv_dto_art ?? 0);
            $incluyeimpuesto = trim((string) ($row->penv_incl_impuesto ?? 'N')) ?: 'N';
            $monedaId = (int) ($row->penv_cod_mon ?? 0);
            if ($monedaId <= 0) {
                $monedaId = self::MONEDA_DEFAULT;
            }
            $observacion = trim((string) ($row->penv_observacion ?? ''));
            $esBonif = PedidoAnitaBonificacionSupport::esLineaBonificacionAnita($row);

            while ($i < $n && (int) ($lineasAnita[$i]->penv_orden ?? $ordenActual) === $ordenActual) {
                $r = $lineasAnita[$i];
                $pieza += self::floatDesdeAnita($r->penv_pieza ?? 0);
                $kilo += self::floatDesdeAnita($r->penv_cantidad ?? 0);
                $pesada += self::floatDesdeAnita($r->penv_kilos_reales ?? 0);
                if (! PedidoAnitaBonificacionSupport::esLineaBonificacionAnita($r)
                    && self::floatDesdeAnita($r->penv_precio ?? 0) > 0) {
                    $precio = self::floatDesdeAnita($r->penv_precio ?? 0);
                }
                $i++;
            }

            $grupos[] = [
                'articulo' => $articulo,
                'articulo_id' => (int) $articulo->id,
                'numeroitem' => $numeroitem,
                'pieza' => $pieza,
                'kilo' => $kilo,
                'pesada' => $pesada,
                'precio' => $precio,
                'descuento' => $descuento,
                'incluyeimpuesto' => $incluyeimpuesto,
                'moneda_id' => $monedaId,
                'observacion' => $observacion,
                'es_bonif' => $esBonif,
            ];
        }

        $out = [];
        foreach ($grupos as $grupo) {
            $esBonif = (bool) $grupo['es_bonif'];
            if ($esBonif && $out !== []) {
                $ultimo = count($out) - 1;
                $piezaPaga = (float) $out[$ultimo]['pieza'];
                $piezaBonif = (float) $grupo['pieza'];
                $dtoId = PedidoAnitaBonificacionSupport::descuentoventaIdSiFusiona(
                    true,
                    (int) $grupo['articulo_id'],
                    (int) $out[$ultimo]['articulo_id'],
                    (bool) $out[$ultimo]['es_bonif'],
                    $piezaPaga,
                    $piezaBonif
                );
                if ($dtoId !== null) {
                    $out[$ultimo]['pieza'] = $piezaPaga + $piezaBonif;
                    $out[$ultimo]['kilo'] = (float) $out[$ultimo]['kilo'] + (float) $grupo['kilo'];
                    $out[$ultimo]['pesada'] = (float) $out[$ultimo]['pesada'] + (float) $grupo['pesada'];
                    $out[$ultimo]['descuentoventa_id'] = $dtoId;
                    continue;
                }
            }

            // Otro artículo / ratio raro / sin línea paga previa: regalo ERP (precio 0).
            $out[] = [
                'articulo' => $grupo['articulo'],
                'articulo_id' => $grupo['articulo_id'],
                'numeroitem' => $grupo['numeroitem'],
                'pieza' => $grupo['pieza'],
                'kilo' => $grupo['kilo'],
                'pesada' => $grupo['pesada'],
                'precio' => PedidoAnitaBonificacionSupport::precioParaImport($esBonif, (float) $grupo['precio']),
                'descuento' => $grupo['descuento'],
                'incluyeimpuesto' => $grupo['incluyeimpuesto'],
                'moneda_id' => $grupo['moneda_id'],
                'observacion' => $grupo['observacion'],
                'es_bonif' => $esBonif,
                'descuentoventa_id' => null,
            ];
        }

        return $out;
    }

    private function claveLinea(int $numeroitem, int $articuloId): string
    {
        return $numeroitem.':'.$articuloId;
    }

    /**
     * Anita Suspendido (penm_estado=4 / S): no crear ni actualizar en ERP.
     * Evita el doble pedido cuando el activo ya está cargado y el de Anita quedó suspendido.
     */
    private function esSuspendidoAnita(object $cab): bool
    {
        $raw = strtoupper(trim((string) ($cab->penm_estado ?? '')));
        if ($raw === 'S') {
            return true;
        }

        return PedidoEstadosInterforming::normalizarCodigoCabecera($raw) === PedidoEstadosInterforming::CAB_SUSPENDIDO;
    }

    /**
     * @param  array{filtro_reparto: string, fecha_entrega_desde: string, fecha_entrega_hasta: string}  $filtros
     * @return list<object>
     */
    private function listarCabecerasAnita(array $filtros): array
    {
        $desde = $this->fechaYmdAAnita((string) ($filtros['fecha_entrega_desde'] ?? ''));
        $hasta = $this->fechaYmdAAnita((string) ($filtros['fecha_entrega_hasta'] ?? ''));
        if ($desde <= 0 || $hasta <= 0) {
            return [];
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        // El Bierzo graba pedidos Anita con letra X (no A).
        $where = " WHERE penm_tipo='PED' AND penm_letra='X'"
            ." AND penm_fecha_ent BETWEEN {$desde} AND {$hasta}";
        $where .= $this->whereRepartoAnita((string) ($filtros['filtro_reparto'] ?? ''));

        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'campos' => '
                penm_cliente, penm_tipo, penm_letra, penm_sucursal, penm_nro,
                penm_fecha, penm_fecha_ent, penm_cond_vta, penm_vendedor, penm_zonavta,
                penm_entrega, penm_dto, penm_expreso, penm_estado, penm_leyenda,
                penm_dto_integrado, penm_caja_reales, penm_kg_reales
            ',
            'whereArmado' => $where,
        ];

        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if (($parsed['error_lectura'] ?? null) !== null) {
            throw new RuntimeException('No se pudieron leer cabeceras Anita: '.$parsed['error_lectura']);
        }

        return $parsed['filas'];
    }

    private function whereRepartoAnita(string $filtroReparto): string
    {
        $filtroReparto = trim($filtroReparto);
        if ($filtroReparto === '') {
            return '';
        }

        [$desde, $hasta] = KiloPedidoListadoFiltros::normalizarRangoRepartos($filtroReparto, '');

        if (KiloPedidoListadoFiltros::esListaRepartos($desde)) {
            $codigos = KiloPedidoListadoFiltros::parseListaRepartos($desde);
            $nums = [];
            foreach ($codigos as $c) {
                $n = KiloPedidoListadoFiltros::codigoRepartoANumero($c);
                if ($n !== null) {
                    $nums[] = $n;
                }
            }
            $nums = array_values(array_unique($nums));
            if ($nums === []) {
                return '';
            }

            return ' AND penm_expreso IN ('.implode(',', $nums).')';
        }

        $desdeNum = KiloPedidoListadoFiltros::codigoRepartoANumero($desde);
        $hastaNum = KiloPedidoListadoFiltros::codigoRepartoANumero($hasta);

        if ($desdeNum === null) {
            return '';
        }

        if ($hasta === '' || $hastaNum === null || KiloPedidoListadoFiltros::esRepartoHastaAbierto($hasta)) {
            return ' AND penm_expreso = '.$desdeNum;
        }

        if ($desdeNum > $hastaNum) {
            [$desdeNum, $hastaNum] = [$hastaNum, $desdeNum];
        }

        return " AND penm_expreso BETWEEN {$desdeNum} AND {$hastaNum}";
    }

    /**
     * @return list<object>
     */
    private function leerPendmov(string $tipo, string $letra, int $sucursal, int $nro): array
    {
        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmov',
            'campos' => '
                penv_cliente, penv_tipo, penv_letra, penv_sucursal, penv_nro, penv_orden,
                penv_articulo, penv_cantidad, penv_precio, penv_dto_art, penv_incl_impuesto,
                penv_cod_mon, penv_pieza, penv_kilos_reales, penv_piezas_reales,
                penv_reparto, penv_fl_bonif
            ',
            'whereArmado' => " WHERE penv_tipo='".$this->esc($tipo)."' AND penv_letra='".$this->esc($letra)
                ."' AND penv_sucursal=".$sucursal.' AND penv_nro='.$nro.' ',
        ];
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if (($parsed['error_lectura'] ?? null) !== null) {
            throw new RuntimeException('No se pudieron leer líneas Anita: '.$parsed['error_lectura']);
        }
        $rows = $parsed['filas'];

        usort($rows, static function ($a, $b) {
            return ((int) ($a->penv_orden ?? 0)) <=> ((int) ($b->penv_orden ?? 0));
        });

        return $rows;
    }

    /**
     * Pedido dado de alta desde el ABM del ERP (POST /ventas/pedido), no importado desde Anita.
     * Sin audit de created (p. ej. cron) = origen Anita / bridge.
     */
    private function esPedidoNacidoEnErp(Pedido $pedido): bool
    {
        $ids = $this->idsPedidosNacidosEnErp([(int) $pedido->id]);

        return isset($ids[(int) $pedido->id]);
    }

    /**
     * @param  list<int>  $pedidoIds
     * @return array<int, true> pedido_id => true
     */
    private function idsPedidosNacidosEnErp(array $pedidoIds): array
    {
        return PedidoOrigenSupport::idsNacidosEnErp($pedidoIds);
    }

    /**
     * No reescribir un pedido que el ERP ya procesó (factura, transferido o anulado).
     *
     * @param  array<int, true>|null  $idsConFactura  mapa pedido_id => true; null consulta la venta
     */
    private function motivoOmitirReimport(Pedido $pedido, ?array $idsConFactura = null): ?string
    {
        $estado = PedidoEstadoErpSupport::normalizarEstadoCabecera(
            $pedido->estado ?? null,
            $pedido->estadopedido ?? null
        );
        if ($estado === PedidoEstadoErpSupport::FACTURADO) {
            return 'Ya está facturado en ERP; no se pisa.';
        }
        if ($estado === PedidoEstadoErpSupport::TRANSFERIDO) {
            return 'Ya fue transferido al despacho; no se pisa.';
        }
        if ($estado === PedidoEstadoErpSupport::ANULADO) {
            return 'Está anulado en ERP; no se pisa.';
        }

        $pedidoId = (int) $pedido->id;
        $tieneFactura = $idsConFactura === null
            ? PedidoFacturacionExclusivaSupport::tieneFacturaEmitida($pedidoId)
            : isset($idsConFactura[$pedidoId]);
        if ($tieneFactura) {
            return 'Ya tiene factura en ERP; no se pisa.';
        }

        return null;
    }

    /**
     * @param  list<int>  $pedidoIds
     * @return array<int, true>
     */
    private function idsConFacturaEmitida(array $pedidoIds): array
    {
        if ($pedidoIds === []) {
            return [];
        }

        $ids = Venta::query()
            ->whereIn('pedido_id', $pedidoIds)
            ->where('codigo', 'like', 'FAC%')
            ->distinct()
            ->pluck('pedido_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        return array_fill_keys($ids, true);
    }

    private function codigoErpDesdeCabecera(object $cab): string
    {
        $tipo = trim((string) ($cab->penm_tipo ?? 'PED')) ?: 'PED';
        $letra = trim((string) ($cab->penm_letra ?? 'X')) ?: 'X';

        return $tipo.'-'.$letra.'-'
            .str_pad((string) (int) ($cab->penm_sucursal ?? 0), 5, '0', STR_PAD_LEFT).'-'
            .str_pad((string) (int) ($cab->penm_nro ?? 0), 8, '0', STR_PAD_LEFT);
    }

    private function resolverCliente(string $codigoAnita): ?Cliente
    {
        $codigo = ltrim(trim($codigoAnita), '0');
        $codigoAnita = trim($codigoAnita);
        if ($codigo === '' && $codigoAnita === '') {
            return null;
        }

        $cliente = $this->buscarClientePorCodigoAnita($codigo, $codigoAnita);
        if ($cliente) {
            return $cliente;
        }

        // Si falta en ERP, traer de climae (mismo patrón que artículos vía traerRegistroDeAnita).
        $codigoSync = $codigoAnita !== '' ? $codigoAnita : $codigo;
        try {
            app(ClienteAnitaSyncService::class)->traerRegistroDeAnita($codigoSync);
        } catch (\Throwable $e) {
            Log::warning('Pedido Anita: no se pudo traer cliente '.$codigoSync.': '.$e->getMessage());

            return null;
        }

        return $this->buscarClientePorCodigoAnita($codigo, $codigoAnita);
    }

    private function buscarClientePorCodigoAnita(string $codigo, string $codigoAnita): ?Cliente
    {
        return Cliente::query()
            ->where(function ($q) use ($codigo, $codigoAnita) {
                if ($codigo !== '') {
                    $q->where('codigo', $codigo);
                }
                if ($codigoAnita !== '' && $codigoAnita !== $codigo) {
                    $q->orWhere('codigo', $codigoAnita);
                }
            })
            ->first();
    }

    private function resolverArticulo(string $skuRaw): ?Articulo
    {
        $sku = ltrim(trim($skuRaw), '0');
        $skuPad = trim($skuRaw);
        $articulo = Articulo::query()
            ->select('id', 'sku', 'unidadesxenvase', 'unidadmedida_id')
            ->where(function ($q) use ($sku, $skuPad) {
                if ($sku !== '') {
                    $q->where('sku', $sku);
                }
                if ($skuPad !== '' && $skuPad !== $sku) {
                    $q->orWhere('sku', $skuPad);
                }
            })
            ->first();

        if ($articulo) {
            return $articulo;
        }

        $modelo = new Articulo();
        $modelo->traerRegistroDeAnita($skuPad !== '' ? $skuPad : $sku, true);

        return Articulo::query()
            ->select('id', 'sku', 'unidadesxenvase', 'unidadmedida_id')
            ->where(function ($q) use ($sku, $skuPad) {
                if ($sku !== '') {
                    $q->where('sku', $sku);
                }
                if ($skuPad !== '' && $skuPad !== $sku) {
                    $q->orWhere('sku', $skuPad);
                }
            })
            ->first();
    }

    private function resolverVendedorId(mixed $vendedorAnita, int $vendedorClienteId): int
    {
        $codigo = trim((string) $vendedorAnita);
        $codigoNum = (string) (int) $codigo;
        $idAnita = (int) $codigo;

        if ($codigo !== '' && $codigo !== '0') {
            $vendedor = Vendedor::query()
                ->select('id')
                ->where(function ($q) use ($codigo, $codigoNum) {
                    $q->where('codigo', $codigo);
                    if ($codigoNum !== '0' && $codigoNum !== $codigo) {
                        $q->orWhere('codigo', $codigoNum);
                    }
                })
                ->first();

            if ($vendedor) {
                return (int) $vendedor->id;
            }

            // Fallback: Anita a veces alinea id ERP con el código numérico.
            if ($idAnita > 0 && Vendedor::query()->whereKey($idAnita)->exists()) {
                return $idAnita;
            }
        }

        if ($vendedorClienteId > 0 && Vendedor::query()->whereKey($vendedorClienteId)->exists()) {
            return $vendedorClienteId;
        }

        return 1;
    }

    private function resolverZonavtaId(mixed $zonavtaAnita): ?int
    {
        $codigo = (string) (int) $zonavtaAnita;
        if ($codigo === '0') {
            return null;
        }

        $zona = Zonavta::query()
            ->where(function ($q) use ($codigo, $zonavtaAnita) {
                $q->where('codigo', $codigo)
                    ->orWhere('id', (int) $zonavtaAnita);
            })
            ->first();

        return $zona ? (int) $zona->id : null;
    }

    /**
     * @param  array<string, string>  $cache
     */
    private function nombreCliente(string $codigoCliente, array &$cache): string
    {
        if ($codigoCliente === '') {
            return '';
        }
        if (array_key_exists($codigoCliente, $cache)) {
            return $cache[$codigoCliente];
        }
        $nombre = (string) (Cliente::query()->where('codigo', $codigoCliente)->value('nombre') ?? '');
        $cache[$codigoCliente] = $nombre;

        return $nombre;
    }

    private function fechaYmdAAnita(string $ymd): int
    {
        $ymd = trim($ymd);
        if ($ymd === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return 0;
        }

        return (int) str_replace('-', '', $ymd);
    }

    private function fechaAnitaACarbon(mixed $fechaAnita): ?Carbon
    {
        $n = (int) $fechaAnita;
        if ($n < 19000101) {
            return null;
        }
        $s = str_pad((string) $n, 8, '0', STR_PAD_LEFT);

        return Carbon::createFromFormat('Ymd', $s)->startOfDay();
    }

    private function formatearFechaAnita(mixed $fechaAnita): string
    {
        $c = $this->fechaAnitaACarbon($fechaAnita);

        return $c ? $c->format('Y-m-d') : '';
    }

    private function esc(string $v): string
    {
        return str_replace("'", "''", $v);
    }

    /**
     * Anita Informix puede devolver enteros en notación científica (1.0, 2.2e+01).
     * No hay penv_cajas_reales en pendmov; el dato de bultos finales es penm_caja_reales.
     */
    private static function enteroDesdeAnita(mixed $valor): int
    {
        return max(0, (int) round(self::floatDesdeAnita($valor)));
    }

    /**
     * Kilos reales / cantidades Anita (Informix a veces manda 0 como 0.000e+00).
     */
    private static function floatDesdeAnita(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }

        return (float) $valor;
    }
}
