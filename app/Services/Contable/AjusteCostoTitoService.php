<?php

declare(strict_types=1);

namespace App\Services\Contable;

use App\Models\Contable\AjusteCostoTito;
use App\Models\Contable\AjusteCostoTitoCom;
use App\Models\Contable\AjusteCostoTitoTra;
use App\Models\Contable\Asiento;
use App\Models\Contable\Cuentacontable;
use App\Models\Stock\Articulo;
use App\Models\Stock\Transferencia_Mercaderia_Articulo;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Services\Stock\AjusteCostoTitoRecepcionPrecioService;
use App\Services\Stock\TransferenciaMercaderiaTitoRecalculoService;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Stock\ArticuloPrecioPromedioCompraSupport;
use App\Support\Stock\TransferenciaMercaderiaEstados;
use App\Support\Stock\TransferenciaMercaderiaLineaContableSupport;
use App\Support\Stock\TransferenciaMercaderiaTitoRecalculoSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Proceso Contable: ajuste de costo TITO (COM + asiento + TRA del mes de la fecha).
 */
final class AjusteCostoTitoService
{
    public const SENTIDO_BAJA = 'baja';

    public const SENTIDO_ALTA = 'alta';

    public const ESTADO_APLICADO = 'APLICADO';

    public const ESTADO_ANULADO = 'ANULADO';

    public function __construct(
        private readonly AjusteCostoTitoRecepcionPrecioService $precioComService,
        private readonly TransferenciaMercaderiaTitoRecalculoService $titoRecalculoService,
        private readonly AsientoRepositoryInterface $asientoRepository,
        private readonly Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private readonly TipoasientoRepositoryInterface $tipoasientoRepository,
    ) {
    }

    /**
     * @return array{debe_id: int|null, haber_id: int|null, debe: array|null, haber: array|null}
     */
    public function sugerirCuentas(int $empresaId, int $articuloId): array
    {
        $debeId = CuentaAutomaticaResolver::resolverId(
            $empresaId,
            CuentaAutomaticaClaves::RECEPCION_PROVISION_FACTURAS
        );
        $haberId = null;
        $articulo = Articulo::query()->with('articulo_cuentacontables')->find($articuloId);
        if ($articulo instanceof Articulo) {
            $haberId = TransferenciaMercaderiaLineaContableSupport::resolverCuentaCompraId($articulo, $empresaId) ?: null;
        }

        return [
            'debe_id' => $debeId,
            'haber_id' => $haberId,
            'debe' => $this->etiquetaCuenta($debeId),
            'haber' => $this->etiquetaCuenta($haberId),
        ];
    }

    /**
     * @param  array{
     *     empresa_id: int,
     *     articulo_id: int,
     *     fecha: string,
     *     importe: float,
     *     sentido: string,
     *     cuentacontable_debe_id: int,
     *     cuentacontable_haber_id: int,
     *     com_linea_ids?: list<int>,
     *     tra_linea_ids?: list<int>,
     *     observacion?: string|null
     * }  $input
     * @return array<string, mixed>
     */
    public function preview(array $input): array
    {
        $ctx = $this->validarCabecera($input);
        $articulo = Articulo::query()->findOrFail($ctx['articulo_id']);
        if (! (bool) ($articulo->fl_precio_promedio_transferencia ?? false)) {
            throw new RuntimeException(
                'El artículo '.$articulo->sku.' no tiene «Precio promedio transferencia TRCONT» (TITO).'
            );
        }

        $candidatas = $this->precioComService->listarComCandidatas($ctx['empresa_id'], $ctx['articulo_id']);
        if ($candidatas === []) {
            throw new RuntimeException('No hay COM confirmadas con precio para este artículo/empresa.');
        }

        $seleccionIds = array_values(array_filter(array_map(
            'intval',
            $input['com_linea_ids'] ?? []
        )));
        if ($seleccionIds === []) {
            $seleccionIds = array_map(static fn ($c) => (int) $c['linea_id'], $candidatas);
        }

        $seleccionadas = array_values(array_filter(
            $candidatas,
            static fn ($c) => in_array((int) $c['linea_id'], $seleccionIds, true)
        ));
        if ($seleccionadas === []) {
            throw new RuntimeException('Ninguna COM seleccionada es válida.');
        }

        $baseTotal = array_sum(array_map(static fn ($c) => (float) $c['importe_pesos'], $seleccionadas));
        if ($baseTotal <= 0) {
            throw new RuntimeException('Las COM seleccionadas no tienen importe base para prorratear.');
        }

        $partes = [];
        $resto = round($ctx['importe'], 2);
        foreach ($seleccionadas as $i => $com) {
            $esUltima = $i === count($seleccionadas) - 1;
            $parte = $esUltima
                ? $resto
                : round($ctx['importe'] * ((float) $com['importe_pesos'] / $baseTotal), 2);
            $resto = round($resto - $parte, 2);
            $partes[] = [
                'linea_id' => (int) $com['linea_id'],
                'importe_ajuste' => $parte,
            ];
        }

        $calculados = $this->precioComService->calcularNuevosPrecios($partes, $ctx['sentido']);
        $comsUi = [];
        foreach ($calculados as $c) {
            $comsUi[] = [
                'linea_id' => $c['linea_id'],
                'recepcion_id' => $c['recepcion_id'],
                'com' => $c['com'],
                'fecha' => $c['fecha'],
                'cantidad' => $c['cantidad'],
                'importe_ajuste' => $c['importe_ajuste'],
                'precio_antes' => $c['precio_antes'],
                'precio_despues' => $c['precio_despues'],
                'precio_unitario_pesos_antes' => $c['precio_unitario_pesos_antes'],
                'precio_unitario_pesos_despues' => $c['precio_unitario_pesos_despues'],
                'importe_pesos_antes' => $c['importe_pesos_antes'],
                'importe_pesos_despues' => $c['importe_pesos_despues'],
                'moneda' => $c['moneda'],
                'cotizacion' => $c['cotizacion'],
                'fuente' => $c['fuente'],
                'seleccionada' => true,
            ];
        }

        $promedioAntes = ArticuloPrecioPromedioCompraSupport::resolverPorArticulo($articulo);
        // Simular promedio: no persistimos; estimamos con precios pesos nuevos en las 3 últimas.
        $promedioDespuesEstimado = $this->estimarPromedioTrasAjuste($articulo, $calculados);

        $rangoTra = $this->rangoMesFecha($ctx['fecha']);
        $tras = $this->listarTraMes($ctx['empresa_id'], $ctx['articulo_id'], $rangoTra, (float) ($promedioDespuesEstimado['precio'] ?? 0));

        $traSeleccionIds = array_values(array_filter(array_map(
            'intval',
            $input['tra_linea_ids'] ?? []
        )));
        $defaultTra = $traSeleccionIds === []
            ? array_values(array_map(
                static fn ($t) => (int) $t['linea_id'],
                array_filter($tras, static fn ($t) => ! empty($t['requiere_cambio']))
            ))
            : $traSeleccionIds;

        foreach ($tras as &$tra) {
            $tra['seleccionada'] = in_array((int) $tra['linea_id'], $defaultTra, true);
        }
        unset($tra);

        $debeEsProvision = $ctx['sentido'] === self::SENTIDO_BAJA;
        $asientoLineas = [
            [
                'cuentacontable_id' => $debeEsProvision ? $ctx['cuentacontable_debe_id'] : $ctx['cuentacontable_haber_id'],
                'd_h' => 'D',
                'importe' => $ctx['importe'],
                'cuenta' => $this->etiquetaCuenta(
                    $debeEsProvision ? $ctx['cuentacontable_debe_id'] : $ctx['cuentacontable_haber_id']
                ),
            ],
            [
                'cuentacontable_id' => $debeEsProvision ? $ctx['cuentacontable_haber_id'] : $ctx['cuentacontable_debe_id'],
                'd_h' => 'H',
                'importe' => $ctx['importe'],
                'cuenta' => $this->etiquetaCuenta(
                    $debeEsProvision ? $ctx['cuentacontable_haber_id'] : $ctx['cuentacontable_debe_id']
                ),
            ],
        ];

        return [
            'cabecera' => [
                'empresa_id' => $ctx['empresa_id'],
                'articulo_id' => $ctx['articulo_id'],
                'sku' => (string) ($articulo->sku ?? ''),
                'descripcion' => (string) ($articulo->descripcion ?? ''),
                'fecha' => $ctx['fecha'],
                'importe' => $ctx['importe'],
                'sentido' => $ctx['sentido'],
                'observacion' => $ctx['observacion'],
                'cuentacontable_debe_id' => $ctx['cuentacontable_debe_id'],
                'cuentacontable_haber_id' => $ctx['cuentacontable_haber_id'],
            ],
            'coms_candidatas' => $candidatas,
            'coms' => $comsUi,
            'promedio_antes' => $promedioAntes,
            'promedio_despues' => $promedioDespuesEstimado,
            'tra_rango' => $rangoTra,
            'tras' => $tras,
            'tra_linea_ids_default' => $defaultTra,
            'asiento' => [
                'lineas' => $asientoLineas,
                'total' => $ctx['importe'],
            ],
            'aviso_mes_cerrado' => 'Las COM de meses cerrados solo cambian el precio (fuente del promedio). '
                .'Las TRA listadas son del mes de la fecha del ajuste (mes abierto típico).',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ajuste_id: int, asiento_id: int, numeroasiento: string, coms: int, tras: int}
     */
    public function aplicar(array $input, int $usuarioId): array
    {
        $preview = $this->preview($input);
        $ctx = $this->validarCabecera($input);
        $traIds = array_values(array_filter(array_map(
            'intval',
            $input['tra_linea_ids'] ?? $preview['tra_linea_ids_default'] ?? []
        )));

        $partes = array_map(static fn ($c) => [
            'linea_id' => (int) $c['linea_id'],
            'importe_ajuste' => (float) $c['importe_ajuste'],
        ], $preview['coms']);

        $calculados = $this->precioComService->calcularNuevosPrecios($partes, $ctx['sentido']);

        return DB::transaction(function () use ($ctx, $calculados, $preview, $traIds, $usuarioId) {
            $this->precioComService->aplicarPrecios($calculados);

            $asiento = $this->crearAsiento($ctx, $preview, $usuarioId);

            $ajuste = AjusteCostoTito::query()->create([
                'empresa_id' => $ctx['empresa_id'],
                'articulo_id' => $ctx['articulo_id'],
                'fecha' => $ctx['fecha'],
                'importe' => $ctx['importe'],
                'sentido' => $ctx['sentido'],
                'cuentacontable_debe_id' => $ctx['cuentacontable_debe_id'],
                'cuentacontable_haber_id' => $ctx['cuentacontable_haber_id'],
                'asiento_id' => (int) $asiento->id,
                'usuario_id' => $usuarioId > 0 ? $usuarioId : null,
                'estado' => self::ESTADO_APLICADO,
                'observacion' => $ctx['observacion'],
            ]);

            foreach ($calculados as $c) {
                AjusteCostoTitoCom::query()->create([
                    'ajuste_costo_tito_id' => (int) $ajuste->id,
                    'recepcion_proveedor_id' => (int) $c['recepcion_id'],
                    'recepcion_proveedor_articulo_id' => (int) $c['linea_id'],
                    'cantidad' => (float) $c['cantidad'],
                    'importe_ajuste' => (float) $c['importe_ajuste'],
                    'precio_antes' => (float) $c['precio_antes'],
                    'precio_despues' => (float) $c['precio_despues'],
                    'precio_unitario_pesos_antes' => (float) $c['precio_unitario_pesos_antes'],
                    'precio_unitario_pesos_despues' => (float) $c['precio_unitario_pesos_despues'],
                    'moneda_id' => $c['moneda_id'],
                    'cotizacion' => $c['cotizacion'],
                ]);
            }

            $trasAplicadas = 0;
            if ($traIds !== []) {
                $preciosAntesTra = [];
                foreach ($traIds as $lineaId) {
                    $precio = Transferencia_Mercaderia_Articulo::query()
                        ->whereKey($lineaId)
                        ->value('precio_costo_origen');
                    $preciosAntesTra[$lineaId] = (float) ($precio ?? 0);
                }

                $recepcionId = (int) ($calculados[0]['recepcion_id'] ?? 0);
                if ($recepcionId <= 0) {
                    throw new RuntimeException('No hay recepción de referencia para recalcular TRA.');
                }
                $resTra = $this->titoRecalculoService->aplicar($recepcionId, $traIds, $ctx['fecha']);
                $trasAplicadas = (int) ($resTra['lineas_actualizadas'] ?? 0);

                $precioNuevo = (float) (($preview['promedio_despues']['precio'] ?? 0) ?: 0);
                foreach ($traIds as $lineaId) {
                    $despues = Transferencia_Mercaderia_Articulo::query()
                        ->whereKey($lineaId)
                        ->value('precio_costo_origen');
                    AjusteCostoTitoTra::query()->create([
                        'ajuste_costo_tito_id' => (int) $ajuste->id,
                        'transferencia_mercaderia_articulo_id' => $lineaId,
                        'precio_antes' => (float) ($preciosAntesTra[$lineaId] ?? 0),
                        'precio_despues' => $despues !== null
                            ? (float) $despues
                            : ($precioNuevo > 0 ? $precioNuevo : 0.0),
                        'aplicado' => true,
                    ]);
                }
            }

            return [
                'ajuste_id' => (int) $ajuste->id,
                'asiento_id' => (int) $asiento->id,
                'numeroasiento' => (string) $asiento->numeroasiento,
                'coms' => count($calculados),
                'tras' => $trasAplicadas,
            ];
        });
    }

    public function anular(int $ajusteId, int $usuarioId): AjusteCostoTito
    {
        if ($ajusteId <= 0) {
            throw new InvalidArgumentException('Ajuste inválido.');
        }

        return DB::transaction(function () use ($ajusteId, $usuarioId) {
            $ajuste = AjusteCostoTito::query()
                ->with(['coms', 'tras'])
                ->lockForUpdate()
                ->find($ajusteId);
            if (! $ajuste) {
                throw new RuntimeException('El ajuste no existe.');
            }
            if ((string) $ajuste->estado === self::ESTADO_ANULADO) {
                throw new RuntimeException('El ajuste ya está anulado.');
            }
            if ((string) $ajuste->estado !== self::ESTADO_APLICADO) {
                throw new RuntimeException('Solo se pueden anular ajustes en estado APLICADO.');
            }

            $restaurarCom = [];
            foreach ($ajuste->coms as $com) {
                $restaurarCom[] = [
                    'linea_id' => (int) $com->recepcion_proveedor_articulo_id,
                    'precio' => (float) $com->precio_antes,
                ];
            }
            if ($restaurarCom !== []) {
                $this->precioComService->restaurarPreciosLineas($restaurarCom);
            }

            $mapaTra = [];
            foreach ($ajuste->tras as $tra) {
                if (! $tra->aplicado) {
                    continue;
                }
                $mapaTra[(int) $tra->transferencia_mercaderia_articulo_id] = (float) $tra->precio_antes;
            }
            if ($mapaTra !== []) {
                $this->titoRecalculoService->restaurarPreciosFijos($mapaTra);
            }

            $asientoId = (int) ($ajuste->asiento_id ?? 0);
            if ($asientoId > 0) {
                $this->asientoRepository->delete($asientoId);
                $ajuste->asiento_id = null;
            }

            $obs = trim((string) ($ajuste->observacion ?? ''));
            $marca = 'Anulado '.now()->format('d/m/Y H:i')
                .($usuarioId > 0 ? ' u#'.$usuarioId : '');
            $ajuste->observacion = mb_substr(
                ($obs !== '' ? $obs.' — ' : '').$marca,
                0,
                255
            );
            $ajuste->estado = self::ESTADO_ANULADO;
            $ajuste->save();

            return $ajuste->fresh(['coms', 'tras', 'articulo', 'empresa', 'cuentaDebe', 'cuentaHaber']);
        });
    }

    public function actualizarObservacion(int $ajusteId, string $observacion): AjusteCostoTito
    {
        $ajuste = AjusteCostoTito::query()->findOrFail($ajusteId);
        $ajuste->observacion = mb_substr(trim($observacion), 0, 255) ?: null;
        $ajuste->save();

        return $ajuste->fresh();
    }

    public function eliminar(int $ajusteId): void
    {
        $ajuste = AjusteCostoTito::query()->with(['coms', 'tras'])->findOrFail($ajusteId);
        if ((string) $ajuste->estado !== self::ESTADO_ANULADO) {
            throw new RuntimeException('Solo se pueden eliminar ajustes anulados. Anule primero.');
        }
        if ((int) ($ajuste->asiento_id ?? 0) > 0) {
            throw new RuntimeException('El ajuste aún tiene asiento vinculado.');
        }

        DB::transaction(function () use ($ajuste) {
            foreach ($ajuste->tras as $tra) {
                $tra->delete();
            }
            foreach ($ajuste->coms as $com) {
                $com->delete();
            }
            $ajuste->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     empresa_id: int,
     *     articulo_id: int,
     *     fecha: string,
     *     importe: float,
     *     sentido: string,
     *     cuentacontable_debe_id: int,
     *     cuentacontable_haber_id: int,
     *     observacion: string|null
     * }
     */
    private function validarCabecera(array $input): array
    {
        $empresaId = (int) ($input['empresa_id'] ?? 0);
        $articuloId = (int) ($input['articulo_id'] ?? 0);
        $fecha = trim((string) ($input['fecha'] ?? ''));
        $importe = round(abs((float) ($input['importe'] ?? 0)), 2);
        $sentido = strtolower(trim((string) ($input['sentido'] ?? self::SENTIDO_BAJA)));
        $debeId = (int) ($input['cuentacontable_debe_id'] ?? 0);
        $haberId = (int) ($input['cuentacontable_haber_id'] ?? 0);
        $obs = trim((string) ($input['observacion'] ?? ''));

        if ($empresaId <= 0) {
            throw new InvalidArgumentException('Empresa obligatoria.');
        }
        if ($articuloId <= 0) {
            throw new InvalidArgumentException('Artículo obligatorio.');
        }
        if ($fecha === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new InvalidArgumentException('Fecha inválida.');
        }
        if ($importe < 0.01) {
            throw new InvalidArgumentException('Importe inválido.');
        }
        if (! in_array($sentido, [self::SENTIDO_BAJA, self::SENTIDO_ALTA], true)) {
            throw new InvalidArgumentException('Sentido inválido (baja/alta).');
        }
        if ($debeId <= 0 || $haberId <= 0) {
            throw new InvalidArgumentException('Cuentas Debe y Haber obligatorias.');
        }
        if ($debeId === $haberId) {
            throw new InvalidArgumentException('Debe y Haber no pueden ser la misma cuenta.');
        }

        return [
            'empresa_id' => $empresaId,
            'articulo_id' => $articuloId,
            'fecha' => $fecha,
            'importe' => $importe,
            'sentido' => $sentido,
            'cuentacontable_debe_id' => $debeId,
            'cuentacontable_haber_id' => $haberId,
            'observacion' => $obs !== '' ? mb_substr($obs, 0, 255) : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $calculados
     * @return array{precio: float|null, origen: string|null, compras: list<array<string, mixed>>}
     */
    private function estimarPromedioTrasAjuste(Articulo $articulo, array $calculados): array
    {
        $actual = ArticuloPrecioPromedioCompraSupport::resolverPorArticulo($articulo);
        if (($actual['origen'] ?? null) !== ArticuloPrecioPromedioCompraSupport::ORIGEN_ERP_COM) {
            return $actual;
        }

        $compras = $actual['compras'] ?? [];
        $precios = [];
        $comprasOut = [];
        foreach ($compras as $compra) {
            $precio = (float) ($compra['precio'] ?? 0);
            $comNro = (int) ($compra['com'] ?? 0);
            foreach ($calculados as $c) {
                if ((int) $c['com'] === $comNro) {
                    $precio = (float) $c['precio_unitario_pesos_despues'];
                    break;
                }
            }
            if ($precio <= 0) {
                return $actual;
            }
            $precios[] = $precio;
            $comprasOut[] = array_merge($compra, ['precio' => $precio]);
        }
        if (count($precios) !== ArticuloPrecioPromedioCompraSupport::CANTIDAD) {
            return $actual;
        }

        return [
            'precio' => round(array_sum($precios) / ArticuloPrecioPromedioCompraSupport::CANTIDAD, 6),
            'origen' => ArticuloPrecioPromedioCompraSupport::ORIGEN_ERP_COM,
            'compras' => $comprasOut,
        ];
    }

    /**
     * @param  array{desde: string, hasta: string}  $rango
     * @return list<array<string, mixed>>
     */
    private function listarTraMes(int $empresaId, int $articuloId, array $rango, float $precioNuevo): array
    {
        $lineas = Transferencia_Mercaderia_Articulo::query()
            ->select('transferencia_mercaderia_articulo.*')
            ->join('transferencia_mercaderia as tm', 'tm.id', '=', 'transferencia_mercaderia_articulo.transferencia_mercaderia_id')
            ->where('tm.empresa_id', $empresaId)
            ->where('tm.estado', TransferenciaMercaderiaEstados::CONFIRMADA)
            ->whereBetween('tm.fecha', [$rango['desde'], $rango['hasta']])
            ->where('transferencia_mercaderia_articulo.articulo_origen_id', $articuloId)
            ->with(['transferencias', 'articuloOrigen'])
            ->orderBy('tm.fecha')
            ->orderBy('tm.id')
            ->get();

        $out = [];
        foreach ($lineas as $linea) {
            $tm = $linea->transferencias;
            $precioAntes = (float) $linea->precio_costo_origen;
            $cant = (float) $linea->cantidad_origen;
            $fecha = '';
            if ($tm && $tm->fecha) {
                $fecha = is_string($tm->fecha) ? substr((string) $tm->fecha, 0, 10) : $tm->fecha->format('Y-m-d');
            }
            $requiere = $precioNuevo > 0
                && TransferenciaMercaderiaTitoRecalculoSupport::precioRequiereCambio($precioAntes, $precioNuevo);

            $out[] = [
                'linea_id' => (int) $linea->id,
                'tm_id' => (int) ($tm->id ?? 0),
                'numero' => (string) ($tm->numero ?? $tm->id ?? ''),
                'fecha' => $fecha,
                'sku' => (string) (optional($linea->articuloOrigen)->sku ?? ''),
                'cantidad' => $cant,
                'precio_antes' => $precioAntes,
                'precio_despues' => $precioNuevo,
                'importe_antes' => round($precioAntes * $cant, 2),
                'importe_despues' => round($precioNuevo * $cant, 2),
                'requiere_cambio' => $requiere,
            ];
        }

        return $out;
    }

    /**
     * @return array{desde: string, hasta: string}
     */
    private function rangoMesFecha(string $fechaYmd): array
    {
        $ref = Carbon::parse($fechaYmd);

        return [
            'desde' => $ref->copy()->startOfMonth()->toDateString(),
            'hasta' => $ref->copy()->endOfMonth()->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $preview
     */
    private function crearAsiento(array $ctx, array $preview, int $usuarioId): Asiento
    {
        $tipoAsiento = $this->tipoasientoRepository->findPorAbreviatura('CONT');
        if (! $tipoAsiento) {
            throw new RuntimeException('No existe el tipo de asiento CONT.');
        }

        $sku = (string) ($preview['cabecera']['sku'] ?? '');
        $obs = 'Ajuste costo TITO'
            .($sku !== '' ? ' '.$sku : '')
            .' — '.Carbon::parse($ctx['fecha'])->format('d/m/Y')
            .' — $'.number_format($ctx['importe'], 2, ',', '.');
        if (! empty($ctx['observacion'])) {
            $obs .= ' — '.$ctx['observacion'];
        }
        $obs = mb_substr($obs, 0, 255);

        $lineas = $preview['asiento']['lineas'] ?? [];
        $payloadMov = [
            'cuentacontable_ids' => [],
            'centrocosto_ids' => [],
            'moneda_ids' => [],
            'debes' => [],
            'haberes' => [],
            'cotizaciones' => [],
            'observaciones' => [],
        ];
        foreach ($lineas as $lin) {
            $payloadMov['cuentacontable_ids'][] = (int) $lin['cuentacontable_id'];
            $payloadMov['centrocosto_ids'][] = null;
            $payloadMov['moneda_ids'][] = 1;
            $payloadMov['debes'][] = ($lin['d_h'] ?? '') === 'D' ? (float) $lin['importe'] : '';
            $payloadMov['haberes'][] = ($lin['d_h'] ?? '') === 'H' ? (float) $lin['importe'] : '';
            $payloadMov['cotizaciones'][] = 1;
            $payloadMov['observaciones'][] = $obs;
        }

        $payloadAsiento = array_merge($payloadMov, [
            'empresa_id' => $ctx['empresa_id'],
            'tipoasiento_id' => (int) $tipoAsiento->id,
            'fecha' => $ctx['fecha'],
            'numeroasiento' => '',
            'observacion' => $obs,
            'usuario_id' => $usuarioId,
        ]);

        $asiento = $this->asientoRepository->create($payloadAsiento);
        if (! $asiento || $asiento === 'Error') {
            throw new RuntimeException('No se pudo crear el asiento del ajuste.');
        }
        $this->asientoMovimientoRepository->create($payloadMov, (int) $asiento->id);

        $asiento = $this->asientoRepository->find((int) $asiento->id);
        if (! $asiento instanceof Asiento) {
            throw new RuntimeException('Asiento creado no legible.');
        }

        return $asiento;
    }

    /**
     * @return array{id: int, codigo: string, nombre: string}|null
     */
    private function etiquetaCuenta(?int $id): ?array
    {
        if ($id === null || $id <= 0) {
            return null;
        }
        $c = Cuentacontable::query()->find($id, ['id', 'codigo', 'nombre']);
        if (! $c) {
            return null;
        }

        return [
            'id' => (int) $c->id,
            'codigo' => (string) $c->codigo,
            'nombre' => (string) $c->nombre,
        ];
    }
}
