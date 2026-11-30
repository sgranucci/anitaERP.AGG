<?php

namespace App\Services\Compras;

use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Concepto;
use App\Models\Compras\Comprobante_Proveedor_Cuota;
use App\Models\Compras\Comprobante_Proveedor_Estado;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Compras\Condicionpago;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Pagoproveedor_Estado;
use App\Models\Compras\Proveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Models\Compras\Tipotransaccion_Compra;
use App\Models\Configuracion\Empresa;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportAplmovpSupport;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportBridgeReader;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportClaveSupport;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportExistenciaSupport;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportFormapagoSupport;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportOpaSupport;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportSinCcSupport;
use App\Support\Compras\AnitaImport\ProveedorCuentacorrienteAnitaImportCcGuardSupport;
use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ComprobanteProveedorOrigenEntrada;
use App\Support\Compras\ComprobanteProveedorProvinciaDestinoSupport;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasCuitSupport;
use App\Support\Stock\RecepcionProveedorAnitaImportSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Importa comprobantes, CC (promov) y aplicaciones (aplmovp) Anita → ERP.
 * No escribe Anita. Las facturas ya cargadas en ERP se omiten (salvo completar conceptos IVA).
 *
 * Deuda: solo crea CC por el pendiente Anita (monto − t_pagado aplicable). Factura
 * saldada o sin promov → documento sin CC (no infla deuda del proveedor).
 *
 * Con $sinCuentaCorriente: solo documentos consultables (comprobante + conceptos +
 * cuotas; OPA como cabecera pagoproveedor). No crea proveedor_cuentacorriente ni
 * aplicaciones — la deuda se trae en una etapa posterior.
 */
class ComprobanteProveedorImportarDesdeAnitaService
{
    /** @var array<string, array{nombre:string,signo:string,codigoafip:string}> */
    private const TIPOS_SEMILLA = [
        'FAC' => ['nombre' => 'Factura', 'signo' => 'S', 'codigoafip' => '001'],
        'FAS' => ['nombre' => 'Factura saldo', 'signo' => 'S', 'codigoafip' => '001'],
        'FAJ' => ['nombre' => 'Factura ajuste', 'signo' => 'S', 'codigoafip' => '001'],
        'FAL' => ['nombre' => 'Factura', 'signo' => 'S', 'codigoafip' => '001'],
        'FAI' => ['nombre' => 'Factura importación', 'signo' => 'S', 'codigoafip' => '001'],
        'FAM' => ['nombre' => 'Factura M', 'signo' => 'S', 'codigoafip' => '001'],
        'FAN' => ['nombre' => 'Factura N', 'signo' => 'S', 'codigoafip' => '001'],
        'FAF' => ['nombre' => 'Factura F', 'signo' => 'S', 'codigoafip' => '001'],
        'DTC' => ['nombre' => 'Despacho / DTC', 'signo' => 'S', 'codigoafip' => '066'],
        'NCD' => ['nombre' => 'Nota de crédito', 'signo' => 'R', 'codigoafip' => '003'],
        'NCF' => ['nombre' => 'Nota de crédito', 'signo' => 'R', 'codigoafip' => '003'],
        'NCB' => ['nombre' => 'Nota de crédito B', 'signo' => 'R', 'codigoafip' => '008'],
        'NCS' => ['nombre' => 'Nota de crédito', 'signo' => 'R', 'codigoafip' => '003'],
        'NCI' => ['nombre' => 'Nota de crédito interna', 'signo' => 'R', 'codigoafip' => '003'],
        'NCA' => ['nombre' => 'Nota de crédito A', 'signo' => 'R', 'codigoafip' => '003'],
        'NCN' => ['nombre' => 'Nota de crédito N', 'signo' => 'R', 'codigoafip' => '003'],
        'NDF' => ['nombre' => 'Nota de débito', 'signo' => 'S', 'codigoafip' => '002'],
        'NDB' => ['nombre' => 'Nota de débito B', 'signo' => 'S', 'codigoafip' => '007'],
        'NDS' => ['nombre' => 'Nota de débito', 'signo' => 'S', 'codigoafip' => '002'],
        'NDR' => ['nombre' => 'Nota de débito', 'signo' => 'S', 'codigoafip' => '002'],
    ];

    /** @var array<string, int|null> */
    private array $cacheEmpresa = [];

    /** @var array<string, Tipotransaccion_Compra|null> */
    private array $cacheTipo = [];

    /** @var array<int, int|null> */
    private array $cacheCondicionpago = [];

    /** @var array<int, int|null> */
    private array $cacheConcepto = [];

    /** @var array<string, int|null> */
    private array $cacheTipoCaja = [];

    public function __construct(
        private readonly ComprobanteProveedorAnitaImportBridgeReader $reader = new ComprobanteProveedorAnitaImportBridgeReader,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function importar(
        string $codigoProveedor,
        bool $dryRun = true,
        ?string $desdeIso = null,
        ?string $hastaIso = null,
        ?int $empresaCodigo = null,
        int $usuarioId = 1,
        ?int $limite = null,
        bool $sinCuentaCorriente = false,
        bool $filtrarPorFechaIva = false,
        bool $completarConceptos = true,
        ?int $nroInterno = null,
    ): array {
        $codigo = trim($codigoProveedor);
        if ($codigo === '') {
            throw new RuntimeException('Indique el código de proveedor.');
        }

        if (! $dryRun) {
            $this->asegurarTiposBasicos();
        }

        $desdeYmd = $desdeIso ? ComprobanteProveedorAnitaImportClaveSupport::fechaAnitaDesdeIso($desdeIso) : null;
        $hastaYmd = $hastaIso ? ComprobanteProveedorAnitaImportClaveSupport::fechaAnitaDesdeIso($hastaIso) : null;

        $proveedor = $this->resolverProveedor($codigo);
        if ($proveedor === null) {
            if ($this->esCodigoProveedorGenericoBancario($codigo)) {
                return $this->importarGastosBancariosProveedorGenerico(
                    $codigo,
                    $dryRun,
                    $desdeYmd,
                    $hastaYmd,
                    $empresaCodigo,
                    $usuarioId,
                    $limite,
                    $filtrarPorFechaIva,
                );
            }

            throw new RuntimeException(
                'Proveedor '.$codigo.' no está en el ERP. Corra primero proveedor:sincronizar-anita --codigo='.$codigo
            );
        }

        $compras = $this->reader->listarCompra($codigo, $desdeYmd, $hastaYmd, $empresaCodigo, $filtrarPorFechaIva);
        // Con solo documentos + filtro IVA no hace falta promov histórico (cuota default desde compra).
        $promovs = ($sinCuentaCorriente && $filtrarPorFechaIva)
            ? []
            : $this->reader->listarPromov($codigo, $desdeYmd, $hastaYmd, $empresaCodigo);
        $aplmovps = $sinCuentaCorriente
            ? []
            : $this->reader->listarAplmovp($codigo, $desdeYmd, $hastaYmd);
        if ($nroInterno !== null && $nroInterno > 0) {
            $compras = array_values(array_filter(
                $compras,
                static fn (array $compra) => (int) ($compra['com_nro_interno'] ?? 0) === $nroInterno,
            ));
            $promovs = array_values(array_filter(
                $promovs,
                static fn (array $promov) => (int) ($promov['prov_nro_interno'] ?? 0) === $nroInterno,
            ));
            // Un interno no arrastra aplicaciones ni adelantos de otros comprobantes del rango.
            $aplmovps = [];
        }

        $nrosInternos = [];
        foreach ($compras as $compra) {
            $nro = (int) ($compra['com_nro_interno'] ?? 0);
            if ($nro > 0) {
                $nrosInternos[] = $nro;
            }
        }
        $concmov = $this->reader->listarConcmovPorInternos($nrosInternos);

        $signoPorTipo = $this->mapaSignoTipos();
        $indice = ComprobanteProveedorAnitaImportExistenciaSupport::indexarProveedor((int) $proveedor->id);
        $cuitProveedor = ComprobanteProveedorUnicidadSupport::normalizarCuitDigitos(
            is_string($proveedor->nroinscripcion) ? $proveedor->nroinscripcion : null
        );

        $promovPorClave = [];
        foreach ($promovs as $promov) {
            $promovPorClave[ComprobanteProveedorAnitaImportClaveSupport::claveDesdePromov($promov)][] = $promov;
        }

        $stats = $this->statsVacios((int) $proveedor->id, (string) $proveedor->nombre);
        $stats['sin_cuenta_corriente'] = $sinCuentaCorriente;
        $stats['filtrar_por_fecha_iva'] = $filtrarPorFechaIva;
        $stats['anita_compra'] = count($compras);
        $stats['anita_promov'] = count($promovs);
        $stats['anita_aplmovp'] = count($aplmovps);
        $stats['anita_concmov'] = array_sum(array_map('count', $concmov));

        $plan = [];
        $planConceptos = [];
        $clavesLote = [];
        foreach ($compras as $compra) {
            $preparado = $this->prepararCompra(
                $compra,
                $proveedor,
                $cuitProveedor,
                $indice,
                $promovPorClave,
                $concmov,
                $empresaCodigo,
                $completarConceptos,
            );
            if ($preparado['estado'] === 'omitida') {
                $stats['omitidas_ya_en_erp']++;
                $stats['omitidas_detalle'][] = $preparado['omitida'];

                continue;
            }
            if ($preparado['estado'] === 'completar_conceptos') {
                $planConceptos[] = $preparado;
                $stats['a_completar_conceptos']++;
                $stats['conceptos'] += count($preparado['conceptos']);

                continue;
            }
            if ($preparado['estado'] !== 'ok') {
                $stats[$preparado['estado']] = ($stats[$preparado['estado']] ?? 0) + 1;
                if (! empty($preparado['error'])) {
                    $stats['errores'][] = $preparado['error'];
                }

                continue;
            }
            $claveFiscal = $preparado['empresa_id'].'|'
                .(int) $proveedor->id.'|'
                .((int) $preparado['tipo']->id).'|'
                .ComprobanteProveedorAnitaImportClaveSupport::letra((string) ($preparado['compra']['com_letra'] ?? '')).'|'
                .((int) ($preparado['compra']['com_sucursal'] ?? 0)).'|'
                .((int) ($preparado['compra']['com_nro'] ?? 0)).'|'
                .$preparado['cuit'];
            if (isset($clavesLote[$claveFiscal])) {
                $stats['duplicadas_lote']++;
                $stats['errores'][] = 'Duplicada en Anita (misma clave fiscal, otro nro interno): '
                    .$preparado['resumen']['etiqueta']
                    .' nro interno '.$preparado['nro_interno']
                    .' (ya planificada nro interno '.$clavesLote[$claveFiscal].')';

                continue;
            }
            $clavesLote[$claveFiscal] = $preparado['nro_interno'];
            $plan[] = $preparado;
            if ($limite !== null && $limite > 0 && count($plan) >= $limite) {
                break;
            }
        }

        $stats['a_crear'] = count($plan);
        foreach ($plan as $item) {
            $stats['cuotas'] += count($item['cuotas']);
            $stats['conceptos'] += count($item['conceptos']);
        }
        $stats['muestra'] = array_map(static fn (array $i) => $i['resumen'], array_slice($plan, 0, 20));
        $stats['muestra_conceptos'] = array_map(
            static fn (array $i) => $i['resumen'],
            array_slice($planConceptos, 0, 20)
        );

        $pares = ComprobanteProveedorAnitaImportAplmovpSupport::paresDesdeFilas($aplmovps, $signoPorTipo);
        $stats['aplicaciones_anita'] = count($pares);

        $adelantosPlan = $sinCuentaCorriente
            ? ['a_crear' => [], 'omitidos' => 0, 'errores' => []]
            : $this->prepararAdelantos(
                $promovs,
                (int) $proveedor->id,
                (string) $proveedor->codigo,
                $empresaCodigo
            );
        $stats['adelantos_anita'] = $sinCuentaCorriente ? 0 : count(array_filter(
            $promovs,
            static fn (array $p) => ComprobanteProveedorAnitaImportOpaSupport::esTipoAdelanto((string) ($p['prov_tipo'] ?? ''))
        ));
        $stats['adelantos_a_crear'] = count($adelantosPlan['a_crear']);
        $stats['adelantos_omitidos_ya_en_erp'] = $adelantosPlan['omitidos'];
        $stats['muestra_adelantos'] = array_map(
            static fn (array $i) => $i['resumen'],
            array_slice($adelantosPlan['a_crear'], 0, 20)
        );
        $stats['errores'] = array_merge($stats['errores'], $adelantosPlan['errores']);

        if ($dryRun) {
            $stats = ComprobanteProveedorAnitaImportSinCcSupport::aplicarDryRun($stats, $pares, $sinCuentaCorriente);
            $stats['modo'] = 'dry-run';

            return $stats;
        }

        return DB::transaction(function () use (
            $plan,
            $planConceptos,
            $pares,
            $adelantosPlan,
            $stats,
            $proveedor,
            $usuarioId,
            $signoPorTipo,
            $sinCuentaCorriente,
        ) {
            foreach ($planConceptos as $item) {
                $stats['conceptos_completados'] += $this->persistirConceptosFaltantes($item);
            }

            $ccPorClave = $sinCuentaCorriente
                ? []
                : $this->indexarCcExistente(
                    (int) $proveedor->id,
                    (string) $proveedor->codigo
                );
            foreach ($plan as $item) {
                $creado = $this->persistirComprobante(
                    $item,
                    $proveedor,
                    $usuarioId,
                    $signoPorTipo,
                    $sinCuentaCorriente,
                );
                $stats['creadas']++;
                $stats['cc'] += count($creado['cc_ids']);
                foreach ($creado['cc_por_clave'] as $clave => $ccs) {
                    foreach ($ccs as $cc) {
                        $ccPorClave[$clave][] = $cc;
                    }
                }
            }

            foreach ($adelantosPlan['a_crear'] as $adelanto) {
                if ($sinCuentaCorriente) {
                    $this->persistirAdelantoDocumento($adelanto, $proveedor, $usuarioId);
                    $stats['adelantos_creados']++;

                    continue;
                }
                $creado = $this->persistirAdelanto($adelanto, $proveedor, $usuarioId);
                $stats['adelantos_creados']++;
                $stats['cc']++;
                $ccPorClave[$adelanto['clave']][] = $creado;
            }

            if ($sinCuentaCorriente) {
                $stats['aplicaciones'] = 0;
                $stats['aplicaciones_pago_sintetico'] = 0;
                $stats['aplicaciones_omitidas'] = count($pares);
            } else {
                $apl = $this->persistirAplicaciones($pares, $ccPorClave, (int) $proveedor->id);
                $stats['aplicaciones'] = $apl['creadas'];
                $stats['aplicaciones_pago_sintetico'] = $apl['pagos_sinteticos'];
                $stats['aplicaciones_omitidas'] = $apl['omitidas'];
                $stats['errores'] = array_merge($stats['errores'], $apl['errores']);
            }
            $stats['modo'] = 'ejecutar';

            return $stats;
        });
    }

    /**
     * @param  array<string, mixed>  $compra
     * @param  array{por_interno: array<int, int>, por_clave: array<string, int>, ids: list<int>}  $indice
     * @param  array<string, list<array<string, mixed>>>  $promovPorClave
     * @param  array<int, list<array{concepto: int, importe: float}>>  $concmov
     * @return array<string, mixed>
     */
    private function prepararCompra(
        array $compra,
        Proveedor $proveedor,
        string $cuitProveedor,
        array $indice,
        array $promovPorClave,
        array $concmov,
        ?int $empresaCodigoFiltro,
        bool $completarConceptos = true,
    ): array {
        $tipoAbrev = ComprobanteProveedorAnitaImportClaveSupport::tipo((string) ($compra['com_tipo'] ?? ''));
        $tipo = $this->resolverTipo($tipoAbrev, permitirStub: true);
        if ($tipo === null) {
            return [
                'estado' => 'sin_tipo',
                'error' => 'Sin tipotransaccion_compra para '.$tipoAbrev.' '
                    .ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $empresaCodigo = (int) ($compra['com_empresa'] ?? 0);
        if ($empresaCodigoFiltro && $empresaCodigo > 0 && $empresaCodigo !== $empresaCodigoFiltro) {
            return ['estado' => 'sin_empresa', 'error' => null];
        }
        $empresaId = $this->resolverEmpresaId($empresaCodigo);
        if (! $empresaId) {
            return [
                'estado' => 'sin_empresa',
                'error' => 'Empresa Anita '.$empresaCodigo.' no mapeada. '
                    .ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $cuit = ComprobanteProveedorAnitaImportClaveSupport::cuitDigitos((string) ($compra['com_cuit_prov'] ?? ''))
            ?: $cuitProveedor;

        $existente = ComprobanteProveedorAnitaImportExistenciaSupport::buscarEnIndice(
            $indice,
            $compra,
            $empresaId,
            (int) $proveedor->id,
            (int) ($tipo->id ?: 0),
            $cuit,
        );

        $fecha = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($compra['com_fecha'] ?? '');
        $fechaIva = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($compra['com_fecha_iva'] ?? '') ?: $fecha;
        if ($fecha === '') {
            return [
                'estado' => 'sin_fecha',
                'error' => 'Fecha inválida en '.ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $clave = ComprobanteProveedorAnitaImportClaveSupport::claveDesdeCompra($compra);
        $cuotasAnita = $promovPorClave[$clave] ?? [];
        $nroInterno = (int) ($compra['com_nro_interno'] ?? 0);
        $monedaId = RecepcionProveedorAnitaImportSupport::monedaIdDesdeCodigoAnita($compra['com_cod_mon'] ?? 1);
        $cotizacion = (float) ($compra['com_cotizacion'] ?? 1) ?: 1.0;
        $total = round((float) ($compra['com_monto'] ?? 0), 4);
        $vtoCab = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($compra['com_fecha_prox_vto'] ?? '') ?: $fecha;

        $conceptos = [];
        $orden = 1;
        foreach ($concmov[$nroInterno] ?? [] as $linea) {
            $conceptoId = $this->resolverConceptoId((int) ($linea['concepto'] ?? 0));
            if (! $conceptoId) {
                continue;
            }
            $conceptos[] = [
                'concepto_ivacompra_id' => $conceptoId,
                'orden' => $orden++,
                'monto' => (float) ($linea['importe'] ?? 0),
            ];
        }

        if ($existente !== null) {
            $cpId = (int) ($existente['id'] ?? 0);
            if ($completarConceptos && $cpId > 0 && $conceptos !== []) {
                $yaTiene = Comprobante_Proveedor_Concepto::query()
                    ->where('comprobante_proveedor_id', $cpId)
                    ->exists();
                if (! $yaTiene) {
                    return [
                        'estado' => 'completar_conceptos',
                        'comprobante_proveedor_id' => $cpId,
                        'conceptos' => $conceptos,
                        'nro_interno' => $nroInterno,
                        'resumen' => [
                            'etiqueta' => ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
                            'fecha' => $fechaIva,
                            'total' => $total,
                            'conceptos' => count($conceptos),
                            'nro_interno' => $nroInterno,
                            'empresa_id' => $empresaId,
                            'cp_id' => $cpId,
                        ],
                    ];
                }
            }

            return [
                'estado' => 'omitida',
                'omitida' => $existente,
            ];
        }

        $cuotas = [];
        if ($cuotasAnita === []) {
            // Sin promov: documento sí, deuda no (no inventar CC/impago).
            $cuotas[] = [
                'numero_cuota' => 1,
                // fecha CC = fecha contable (IVA), no la impresa del comprobante.
                'fecha' => $fechaIva,
                'fechavencimiento' => $vtoCab,
                'monto' => abs($total),
                'moneda_id' => $monedaId,
                'cotizacion' => $cotizacion,
                'total_pagado' => 0.0,
                'tiene_promov' => false,
            ];
        } else {
            foreach ($cuotasAnita as $cuota) {
                $fechaCc = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($cuota['prov_fecha'] ?? '') ?: $fechaIva;
                $vto = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($cuota['prov_fecha_vto'] ?? '') ?: $fechaCc;
                $montoCuota = abs((float) ($cuota['prov_monto'] ?? 0));
                $pagadoCuota = ProveedorCuentacorrienteAnitaImportCcGuardSupport::pagadoAplicableACuota(
                    $montoCuota,
                    (float) ($cuota['prov_t_pagado'] ?? 0),
                );
                $cuotas[] = [
                    'numero_cuota' => (int) ($cuota['prov_nro_cuota'] ?? 1) ?: 1,
                    // CC usa prov_fecha (= fecha IVA/contable en Anita); com_fecha queda en el comprobante.
                    'fecha' => $fechaCc,
                    'fechavencimiento' => $vto,
                    'monto' => $montoCuota,
                    'moneda_id' => RecepcionProveedorAnitaImportSupport::monedaIdDesdeCodigoAnita($cuota['prov_cod_mon'] ?? $compra['com_cod_mon'] ?? 1),
                    'cotizacion' => (float) ($cuota['prov_cotizacion'] ?? $cotizacion) ?: $cotizacion,
                    'total_pagado' => $pagadoCuota,
                    'tiene_promov' => true,
                ];
            }
        }

        $subtotal = $conceptos !== []
            ? round(array_sum(array_column($conceptos, 'monto')), 4)
            : $total;

        return [
            'estado' => 'ok',
            'compra' => $compra,
            'clave' => $clave,
            'empresa_id' => $empresaId,
            'tipo' => $tipo,
            'cuit' => $cuit,
            'fecha' => $fecha,
            'fechaiva' => $fechaIva,
            'fechavencimiento' => $vtoCab,
            'total' => $total,
            'subtotal' => $subtotal,
            'moneda_id' => $monedaId,
            'cotizacion' => $cotizacion,
            'cuotas' => $cuotas,
            'conceptos' => $conceptos,
            'nro_interno' => $nroInterno,
            'resumen' => [
                'etiqueta' => ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
                'fecha' => $fecha,
                'total' => $total,
                'cuotas' => count($cuotas),
                'nro_interno' => $nroInterno,
                'empresa_id' => $empresaId,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, string>  $signoPorTipo
     * @return array{cc_ids: list<int>, cc_por_clave: array<string, list<array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}>>}
     */
    private function persistirComprobante(
        array $item,
        Proveedor $proveedor,
        int $usuarioId,
        array $signoPorTipo,
        bool $sinCuentaCorriente = false,
    ): array {
        $compra = $item['compra'];
        /** @var Tipotransaccion_Compra $tipo */
        $tipo = $item['tipo'];
        $formapagoId = ComprobanteProveedorAnitaImportFormapagoSupport::resolverId(
            (int) $proveedor->id,
            isset($item['ordencompra_id']) ? (int) $item['ordencompra_id'] : null,
        );

        $datosCp = [
            'empresa_id' => $item['empresa_id'],
            'proveedor_id' => $proveedor->id,
            'tipotransaccion_compra_id' => $tipo->id,
            'condicionpago_id' => $this->resolverCondicionpagoId((int) ($compra['com_condicion_pago'] ?? 0)),
            'letra' => ComprobanteProveedorAnitaImportClaveSupport::letra((string) ($compra['com_letra'] ?? '')),
            'sucursal' => (int) ($compra['com_sucursal'] ?? 0),
            'numerocomprobante' => (int) ($compra['com_nro'] ?? 0),
            'fechacomprobante' => $item['fecha'],
            'fechaiva' => $item['fechaiva'],
            'fechavencimiento' => $item['fechavencimiento'],
            'subtotal' => $item['subtotal'],
            'total' => abs((float) $item['total']),
            'moneda_id' => $item['moneda_id'],
            'cotizacion' => $item['cotizacion'],
            'es_fce' => strtoupper(trim((string) ($compra['com_es_fce'] ?? 'N'))) === 'S',
            'leyenda' => mb_substr(trim((string) ($compra['com_leyenda'] ?? '')), 0, 255) ?: null,
            'modo_carga' => ComprobanteProveedorModoCarga::SIN_RECEPCION,
            'origen_entrada' => ComprobanteProveedorOrigenEntrada::ANITA_IMPORT,
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
            'identificacion_proveedor_cuit' => $item['cuit'] !== '' ? $item['cuit'] : null,
            'anita_nro_interno' => $item['nro_interno'] > 0 ? $item['nro_interno'] : null,
            'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::IMPORTADO,
            'anita_sync_at' => now(),
            'creousuario_id' => $usuarioId,
        ];
        if (Schema::hasColumn('comprobante_proveedor', 'provincia_destino_id')) {
            $datosCp['provincia_destino_id'] = ComprobanteProveedorProvinciaDestinoSupport::defaultProvinciaId();
        }
        $comprobante = Comprobante_Proveedor::query()->create($datosCp);
        app(ComprobanteProveedorCierrePrecargaLegajoService::class)->cerrarSinFallar($comprobante, $usuarioId);

        foreach ($item['conceptos'] as $concepto) {
            Comprobante_Proveedor_Concepto::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'concepto_ivacompra_id' => $concepto['concepto_ivacompra_id'],
                'orden' => $concepto['orden'],
                'monto' => $concepto['monto'],
            ]);
        }

        $signo = ((string) $tipo->signo === 'R') ? -1 : 1;
        $ccPorClave = [];
        $ccIds = [];
        foreach ($item['cuotas'] as $cuotaData) {
            $montoCuota = abs((float) ($cuotaData['monto'] ?? 0));
            $pagadoCuota = ProveedorCuentacorrienteAnitaImportCcGuardSupport::pagadoAplicableACuota(
                $montoCuota,
                (float) ($cuotaData['total_pagado'] ?? 0),
            );
            $pendiente = round($montoCuota - $pagadoCuota, 4);

            $cuota = Comprobante_Proveedor_Cuota::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'numero_cuota' => $cuotaData['numero_cuota'],
                'fechavencimiento' => $cuotaData['fechavencimiento'],
                'monto' => $montoCuota,
                'moneda_id' => $cuotaData['moneda_id'],
                'cotizacion' => $cuotaData['cotizacion'],
                'formapago_id' => $formapagoId,
                'total_pagado' => $pagadoCuota,
            ]);

            if ($sinCuentaCorriente) {
                continue;
            }
            // Sin promov o ya saldada en Anita: no tocar deuda del proveedor.
            if (empty($cuotaData['tiene_promov']) || $pendiente <= 0.009) {
                continue;
            }

            $montoCc = round($pendiente * $signo, 4);
            if (abs($montoCc) < 0.0001) {
                continue;
            }

            $cc = Proveedor_Cuentacorriente::query()->create([
                'fecha' => $cuotaData['fecha'] ?? $item['fechaiva'] ?? $item['fecha'],
                'fechavencimiento' => $cuotaData['fechavencimiento'],
                'proveedor_id' => $proveedor->id,
                'total' => $montoCc,
                'moneda_id' => $cuotaData['moneda_id'],
                'cotizacion' => $cuotaData['cotizacion'],
                'empresa_id' => $item['empresa_id'],
                'comprobante_proveedor_id' => $comprobante->id,
                'comprobante_proveedor_cuota_id' => $cuota->id,
            ]);
            $cuota->proveedor_cuentacorriente_id = $cc->id;
            $cuota->save();

            $ccIds[] = (int) $cc->id;
            // Solo exponer a aplmovp cuotas 100% abiertas; si ya hay t_pagado el
            // pendiente ya descuenta lo cobrado y reaplicar aplmovp duplicaría.
            if ($pagadoCuota <= 0.009) {
                $ccPorClave[$item['clave']][] = [
                    'id' => (int) $cc->id,
                    'saldo' => abs($montoCc),
                    'moneda_id' => (int) $cuotaData['moneda_id'],
                    'empresa_id' => (int) $item['empresa_id'],
                    'comprobante_id' => (int) $comprobante->id,
                ];
            }
        }

        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'fecha' => $item['fecha'],
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
            'usuario_id' => $usuarioId,
            'observacion' => $sinCuentaCorriente
                ? 'Importado desde Anita (documento sin cuenta corriente)'
                : 'Importado desde Anita (compra/promov/aplmovp)',
        ]);

        return [
            'cc_ids' => $ccIds,
            'cc_por_clave' => $ccPorClave,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $promovs
     * @return array{a_crear: list<array<string, mixed>>, omitidos: int, errores: list<string>}
     */
    private function prepararAdelantos(
        array $promovs,
        int $proveedorId,
        string $proveedorCodigo,
        ?int $empresaCodigoFiltro,
    ): array {
        $existentes = $this->indexarPagosExistentes($proveedorId, $proveedorCodigo);
        $aCrear = [];
        $omitidos = 0;
        $errores = [];

        foreach (ComprobanteProveedorAnitaImportOpaSupport::adelantosPendientes($promovs) as $adelanto) {
            if ($empresaCodigoFiltro && $adelanto['empresa_codigo'] > 0
                && $adelanto['empresa_codigo'] !== $empresaCodigoFiltro) {
                continue;
            }
            $empresaId = $this->resolverEmpresaId($adelanto['empresa_codigo']);
            if (! $empresaId) {
                $errores[] = 'Empresa Anita '.$adelanto['empresa_codigo'].' no mapeada. '.$adelanto['etiqueta'];

                continue;
            }
            if (isset($existentes[$adelanto['clave'].'|'.$empresaId])) {
                $omitidos++;

                continue;
            }

            $aCrear[] = [
                'clave' => $adelanto['clave'],
                'tipo' => $adelanto['tipo'],
                'letra' => $adelanto['letra'],
                'sucursal' => $adelanto['sucursal'],
                'numero' => $adelanto['numero'],
                'fecha' => $adelanto['fecha'],
                'fechavencimiento' => $adelanto['fechavencimiento'] ?: $adelanto['fecha'],
                'pendiente' => $adelanto['pendiente'],
                'moneda_id' => RecepcionProveedorAnitaImportSupport::monedaIdDesdeCodigoAnita($adelanto['moneda_anita']),
                'cotizacion' => $adelanto['cotizacion'],
                'empresa_id' => $empresaId,
                'resumen' => [
                    'etiqueta' => $adelanto['etiqueta'],
                    'fecha' => $adelanto['fecha'],
                    'total' => $adelanto['pendiente'],
                    'empresa_id' => $empresaId,
                    'moneda_anita' => $adelanto['moneda_anita'],
                ],
            ];
        }

        return [
            'a_crear' => $aCrear,
            'omitidos' => $omitidos,
            'errores' => $errores,
        ];
    }

    /**
     * @param  array<string, mixed>  $adelanto
     * @return array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}
     */
    private function persistirAdelanto(array $adelanto, Proveedor $proveedor, int $usuarioId): array
    {
        $monto = round((float) $adelanto['pendiente'], 4);
        $pago = Pagoproveedor::query()->create([
            'empresa_id' => $adelanto['empresa_id'],
            'tipotransaccion_caja_id' => $this->resolverTipoCajaId($adelanto['tipo']),
            'tipocomprobante' => $adelanto['tipo'],
            'letra' => $adelanto['letra'],
            'sucursal' => $adelanto['sucursal'],
            'numerotransaccion' => (string) $adelanto['numero'],
            'fecha' => $adelanto['fecha'],
            'proveedor_id' => $proveedor->id,
            'detalle' => 'Importado desde Anita — OPA sin aplicar',
            'estado' => 'CONFIRMADA',
            'monto' => $monto,
            'cotizacion' => $adelanto['cotizacion'],
            'moneda_id' => $adelanto['moneda_id'],
            'modo_cotizacion' => 'dia',
            'usuario_id' => $usuarioId,
        ]);

        Pagoproveedor_Estado::query()->create([
            'pagoproveedor_id' => $pago->id,
            'fecha' => now(),
            'estado' => 'CONFIRMADA',
            'usuario_id' => $usuarioId,
            'observacion' => 'Importado desde Anita (OPA sin aplicar)',
        ]);

        $cc = Proveedor_Cuentacorriente::query()->create([
            'fecha' => $adelanto['fecha'],
            'fechavencimiento' => $adelanto['fechavencimiento'],
            'proveedor_id' => $proveedor->id,
            'total' => -$monto,
            'moneda_id' => $adelanto['moneda_id'],
            'cotizacion' => $adelanto['cotizacion'],
            'empresa_id' => $adelanto['empresa_id'],
            'pagoproveedor_id' => $pago->id,
        ]);

        return [
            'id' => (int) $cc->id,
            'saldo' => $monto,
            'moneda_id' => (int) $adelanto['moneda_id'],
            'empresa_id' => (int) $adelanto['empresa_id'],
            'comprobante_id' => null,
        ];
    }

    /**
     * OPA como documento pagoproveedor sin fila en cuenta corriente.
     *
     * @param  array<string, mixed>  $adelanto
     */
    private function persistirAdelantoDocumento(array $adelanto, Proveedor $proveedor, int $usuarioId): int
    {
        $monto = round((float) $adelanto['pendiente'], 4);
        $pago = Pagoproveedor::query()->create([
            'empresa_id' => $adelanto['empresa_id'],
            'tipotransaccion_caja_id' => $this->resolverTipoCajaId($adelanto['tipo']),
            'tipocomprobante' => $adelanto['tipo'],
            'letra' => $adelanto['letra'],
            'sucursal' => $adelanto['sucursal'],
            'numerotransaccion' => (string) $adelanto['numero'],
            'fecha' => $adelanto['fecha'],
            'proveedor_id' => $proveedor->id,
            'detalle' => 'Importado desde Anita — OPA documento (sin cuenta corriente)',
            'estado' => 'CONFIRMADA',
            'monto' => $monto,
            'cotizacion' => $adelanto['cotizacion'],
            'moneda_id' => $adelanto['moneda_id'],
            'modo_cotizacion' => 'dia',
            'usuario_id' => $usuarioId,
        ]);

        Pagoproveedor_Estado::query()->create([
            'pagoproveedor_id' => $pago->id,
            'fecha' => now(),
            'estado' => 'CONFIRMADA',
            'usuario_id' => $usuarioId,
            'observacion' => 'Importado desde Anita (OPA sin cuenta corriente)',
        ]);

        return (int) $pago->id;
    }

    /**
     * @return array<string, int>
     */
    private function indexarPagosExistentes(int $proveedorId, string $proveedorCodigo): array
    {
        $out = [];
        $pagos = Pagoproveedor::query()
            ->where('proveedor_id', $proveedorId)
            ->get(['id', 'empresa_id', 'tipocomprobante', 'letra', 'sucursal', 'numerotransaccion']);

        foreach ($pagos as $pago) {
            $clave = ComprobanteProveedorAnitaImportClaveSupport::clave(
                $proveedorCodigo,
                (string) $pago->tipocomprobante,
                (string) $pago->letra,
                (int) $pago->sucursal,
                (int) $pago->numerotransaccion,
            );
            $out[$clave.'|'.(int) $pago->empresa_id] = (int) $pago->id;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $pares
     * @param  array<string, list<array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}>>  $ccPorClave
     * @return array{creadas:int, pagos_sinteticos:int, omitidas:int, errores: list<string>}
     */
    private function persistirAplicaciones(array $pares, array &$ccPorClave, int $proveedorId): array
    {
        $creadas = 0;
        $pagos = 0;
        $omitidas = 0;
        $errores = [];

        $montoPorCreditoPago = [];
        foreach ($pares as $par) {
            if (! ($par['credito_es_pago'] ?? false)) {
                continue;
            }
            $claveCredito = (string) ($par['credito']['clave'] ?? '');
            if ($claveCredito === '') {
                continue;
            }
            $montoPorCreditoPago[$claveCredito] = round(
                ($montoPorCreditoPago[$claveCredito] ?? 0) + (float) $par['monto'],
                4
            );
        }

        foreach ($pares as $par) {
            $monto = round((float) $par['monto'], 4);
            $idsDeuda = array_map(
                static fn (array $cc) => (int) $cc['id'],
                $ccPorClave[$par['deuda']['clave']] ?? []
            );
            if ($this->aplicacionYaExistePorEtiquetaEnCcs($idsDeuda, (string) $par['etiqueta_credito'], $monto)) {
                $omitidas++;

                continue;
            }

            $deuda = $this->peekCc($ccPorClave, $par['deuda']['clave'], $monto);
            if ($deuda === null) {
                $omitidas++;

                continue;
            }

            $credito = $this->peekCc($ccPorClave, $par['credito']['clave'], $monto);
            if ($credito === null && $par['credito_es_pago']) {
                $claveCredito = (string) $par['credito']['clave'];
                $montoCc = $montoPorCreditoPago[$claveCredito] ?? $monto;
                $credito = $this->crearCcPagoSintetico($par, $deuda, $proveedorId, $montoCc);
                $ccPorClave[$claveCredito][] = $credito;
                $pagos++;
            }
            if ($credito === null) {
                $omitidas++;

                continue;
            }

            if ($this->aplicacionYaExiste((int) $deuda['id'], (int) $credito['id'], $monto)) {
                $omitidas++;

                continue;
            }

            $this->consumirCc($ccPorClave, $par['deuda']['clave'], (int) ($deuda['_idx'] ?? 0), $monto);
            if (isset($credito['_idx'])) {
                $this->consumirCc($ccPorClave, $par['credito']['clave'], (int) $credito['_idx'], $monto);
            }
            Proveedor_Cuentacorriente_Aplicacion::query()->create([
                'fecha' => $par['fecha'],
                'proveedor_cuentacorriente_id' => $deuda['id'],
                'total' => -$monto,
                'moneda_id' => $deuda['moneda_id'],
                'cotizacion' => 1,
                'comprobanteaplicado' => $par['etiqueta_credito'],
                'comprobante_proveedor_aplicado_id' => $credito['comprobante_id'],
                'empresa_id' => $deuda['empresa_id'],
                'proveedor_cuentacorriente_aplicado_id' => $credito['id'],
            ]);
            Proveedor_Cuentacorriente_Aplicacion::query()->create([
                'fecha' => $par['fecha'],
                'proveedor_cuentacorriente_id' => $credito['id'],
                'total' => $monto,
                'moneda_id' => $credito['moneda_id'],
                'cotizacion' => 1,
                'comprobanteaplicado' => $par['etiqueta_deuda'],
                'comprobante_proveedor_aplicado_id' => $deuda['comprobante_id'],
                'empresa_id' => $credito['empresa_id'],
                'proveedor_cuentacorriente_aplicado_id' => $deuda['id'],
            ]);
            $creadas++;
        }

        return [
            'creadas' => $creadas,
            'pagos_sinteticos' => $pagos,
            'omitidas' => $omitidas,
            'errores' => $errores,
        ];
    }

    /**
     * @param  array<string, list<array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}>>  $ccPorClave
     * @return array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int, _idx:int}|null
     */
    private function peekCc(array $ccPorClave, string $clave, float $monto): ?array
    {
        if (! isset($ccPorClave[$clave]) || $ccPorClave[$clave] === []) {
            return null;
        }

        foreach ($ccPorClave[$clave] as $i => $cc) {
            if ($monto <= $cc['saldo'] + 0.0001) {
                $cc['_idx'] = (int) $i;

                return $cc;
            }
        }

        $cc = $ccPorClave[$clave][0];
        $cc['_idx'] = 0;

        return $cc;
    }

    /**
     * @param  array<string, list<array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}>>  $ccPorClave
     */
    private function consumirCc(array &$ccPorClave, string $clave, int $idx, float $monto): void
    {
        if (! isset($ccPorClave[$clave][$idx])) {
            return;
        }
        $ccPorClave[$clave][$idx]['saldo'] = round($ccPorClave[$clave][$idx]['saldo'] - $monto, 4);
    }

    /**
     * @param  array<string, list<array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}>>  $ccPorClave
     * @return array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}|null
     */
    private function tomarCc(array &$ccPorClave, string $clave, float $monto): ?array
    {
        $cc = $this->peekCc($ccPorClave, $clave, $monto);
        if ($cc === null) {
            return null;
        }
        $this->consumirCc($ccPorClave, $clave, (int) $cc['_idx'], $monto);
        unset($cc['_idx']);

        return $cc;
    }

    /**
     * CC de OPP/OPA cuando el pago existe como documento sin movimiento de cuenta corriente.
     * Nunca linkea comprobante_proveedor_id (evita etiquetar la OP como la factura/NC aplicada).
     *
     * @param  array<string, mixed>  $par
     * @param  array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}  $deuda
     * @return array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}
     */
    private function crearCcPagoSintetico(array $par, array $deuda, int $proveedorId, float $montoTotalCredito): array
    {
        $credito = $par['credito'] ?? [];
        $pago = $this->buscarPagoproveedorParaCredito($proveedorId, $credito);

        if ($pago !== null) {
            $existente = Proveedor_Cuentacorriente::query()
                ->where('pagoproveedor_id', (int) $pago->id)
                ->orderBy('id')
                ->first();
            if ($existente !== null) {
                $saldo = abs((float) $existente->total);
                $aplicado = abs((float) Proveedor_Cuentacorriente_Aplicacion::query()
                    ->where('proveedor_cuentacorriente_id', (int) $existente->id)
                    ->sum('total'));
                $saldoLibre = max(0, round($saldo - $aplicado, 4));

                return [
                    'id' => (int) $existente->id,
                    'saldo' => $saldoLibre > 0.0001 ? $saldoLibre : $saldo,
                    'moneda_id' => (int) $existente->moneda_id,
                    'empresa_id' => (int) $existente->empresa_id,
                    'comprobante_id' => null,
                ];
            }
        }

        $montoPago = $pago !== null ? abs((float) $pago->monto) : 0.0;
        $monto = round(max($montoPago, abs($montoTotalCredito), abs((float) $par['monto'])), 4);
        $cc = Proveedor_Cuentacorriente::query()->create([
            'fecha' => $par['fecha'],
            'fechavencimiento' => $par['fecha'],
            'proveedor_id' => $proveedorId,
            'total' => -$monto,
            'moneda_id' => $deuda['moneda_id'],
            'cotizacion' => $pago !== null ? ((float) $pago->cotizacion ?: 1) : 1,
            'empresa_id' => $pago !== null ? (int) $pago->empresa_id : $deuda['empresa_id'],
            'pagoproveedor_id' => $pago !== null ? (int) $pago->id : null,
            // Sin comprobante_proveedor_id: la OP no es la factura/NC aplicada.
        ]);

        return [
            'id' => (int) $cc->id,
            'saldo' => $monto,
            'moneda_id' => (int) $cc->moneda_id,
            'empresa_id' => (int) $cc->empresa_id,
            'comprobante_id' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $credito
     */
    private function buscarPagoproveedorParaCredito(int $proveedorId, array $credito): ?Pagoproveedor
    {
        $tipo = trim((string) ($credito['tipo'] ?? ''));
        $numero = (int) ($credito['numero'] ?? 0);
        if ($tipo === '' || $numero <= 0) {
            return null;
        }

        $query = Pagoproveedor::query()
            ->where('proveedor_id', $proveedorId)
            ->where('tipocomprobante', $tipo)
            ->where('sucursal', (int) ($credito['sucursal'] ?? 0))
            ->where('numerotransaccion', (string) $numero);
        if (! ComprobanteProveedorAnitaImportClaveSupport::esOrdenPago($tipo)) {
            $query->where('letra', (string) ($credito['letra'] ?? 'A'));
        }

        return $query->orderBy('id')->first();
    }

    private function aplicacionYaExiste(int $deudaId, int $creditoId, float $monto): bool
    {
        return Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('proveedor_cuentacorriente_id', $deudaId)
            ->where('proveedor_cuentacorriente_aplicado_id', $creditoId)
            ->whereRaw('ABS(total) BETWEEN ? AND ?', [round($monto - 0.01, 4), round($monto + 0.01, 4)])
            ->exists();
    }

    /**
     * @param  list<int>  $cuentacorrienteIds
     */
    private function aplicacionYaExistePorEtiquetaEnCcs(array $cuentacorrienteIds, string $etiquetaCredito, float $monto): bool
    {
        $etiqueta = trim($etiquetaCredito);
        $ids = array_values(array_filter($cuentacorrienteIds, static fn (int $id) => $id > 0));
        if ($etiqueta === '' || $ids === []) {
            return false;
        }

        return Proveedor_Cuentacorriente_Aplicacion::query()
            ->whereIn('proveedor_cuentacorriente_id', $ids)
            ->where('comprobanteaplicado', $etiqueta)
            ->whereRaw('ABS(total) BETWEEN ? AND ?', [round($monto - 0.01, 4), round($monto + 0.01, 4)])
            ->exists();
    }

    /**
     * @return array<string, list<array{id:int, saldo:float, moneda_id:int, empresa_id:int, comprobante_id:?int}>>
     */
    private function indexarCcExistente(int $proveedorId, string $proveedorCodigo): array
    {
        $filas = Proveedor_Cuentacorriente::query()
            ->with(['comprobante_proveedores.tipotransaccion_compras', 'pagoproveedores'])
            ->where('proveedor_id', $proveedorId)
            ->where(function ($q): void {
                $q->whereNotNull('comprobante_proveedor_id')
                    ->orWhereNotNull('pagoproveedor_id');
            })
            ->get();

        $out = [];
        foreach ($filas as $cc) {
            $comp = $cc->comprobante_proveedores;
            $pago = $cc->pagoproveedores;
            $tieneCuota = (int) ($cc->comprobante_proveedor_cuota_id ?? 0) > 0;
            // CC sintética de OP (sin cuota, total < 0): no indexar bajo el CP ajeno.
            $esSinteticoPago = ! $tieneCuota && (float) $cc->total < 0 && $pago === null;

            if ($comp !== null && ! $esSinteticoPago && $tieneCuota) {
                $tipo = (string) ($comp->tipotransaccion_compras?->abreviatura ?? '');
                if ($tipo !== '') {
                    $clave = ComprobanteProveedorAnitaImportClaveSupport::clave(
                        $proveedorCodigo,
                        $tipo,
                        (string) $comp->letra,
                        (int) $comp->sucursal,
                        (int) $comp->numerocomprobante,
                    );
                    $out[$clave][] = [
                        'id' => (int) $cc->id,
                        'saldo' => abs((float) $cc->total),
                        'moneda_id' => (int) $cc->moneda_id,
                        'empresa_id' => (int) $cc->empresa_id,
                        'comprobante_id' => (int) $comp->id,
                    ];
                }
            }

            if ($pago !== null) {
                $clavePago = ComprobanteProveedorAnitaImportClaveSupport::clave(
                    $proveedorCodigo,
                    (string) $pago->tipocomprobante,
                    (string) $pago->letra,
                    (int) $pago->sucursal,
                    (int) $pago->numerotransaccion,
                );
                $out[$clavePago][] = [
                    'id' => (int) $cc->id,
                    'saldo' => abs((float) $cc->total),
                    'moneda_id' => (int) $cc->moneda_id,
                    'empresa_id' => (int) $cc->empresa_id,
                    'comprobante_id' => null,
                ];
            }
        }

        return $out;
    }

    private function resolverProveedor(string $codigo): ?Proveedor
    {
        $norm = ltrim(trim($codigo), '0');
        if ($norm === '') {
            return null;
        }

        return Proveedor::query()
            ->where('codigo', $norm)
            ->orWhere('codigo', str_pad($norm, 6, '0', STR_PAD_LEFT))
            ->orWhere('codigo', $codigo)
            ->first();
    }

    private function resolverEmpresaId(int $codigo): ?int
    {
        if ($codigo <= 0) {
            $codigo = 1;
        }
        $key = (string) $codigo;
        if (! array_key_exists($key, $this->cacheEmpresa)) {
            $this->cacheEmpresa[$key] = (int) (Empresa::query()->where('codigo', (string) $codigo)->value('id') ?: 0) ?: null;
        }

        return $this->cacheEmpresa[$key];
    }

    private function resolverTipoCajaId(string $abrev): ?int
    {
        $abrev = ComprobanteProveedorAnitaImportClaveSupport::tipo($abrev);
        if ($abrev === '') {
            return null;
        }
        if (! array_key_exists($abrev, $this->cacheTipoCaja)) {
            $id = (int) (Tipotransaccion_Caja::query()
                ->where('abreviatura', $abrev)
                ->value('id') ?: 0);
            if ($id <= 0 && $abrev !== 'OPP') {
                $id = (int) (Tipotransaccion_Caja::query()
                    ->where('abreviatura', 'OPP')
                    ->value('id') ?: 0);
            }
            $this->cacheTipoCaja[$abrev] = $id > 0 ? $id : null;
        }

        return $this->cacheTipoCaja[$abrev];
    }

    private function persistirConceptosFaltantes(array $item): int
    {
        $cpId = (int) ($item['comprobante_proveedor_id'] ?? 0);
        if ($cpId <= 0) {
            return 0;
        }
        if (Comprobante_Proveedor_Concepto::query()->where('comprobante_proveedor_id', $cpId)->exists()) {
            return 0;
        }
        $creados = 0;
        foreach ($item['conceptos'] as $concepto) {
            Comprobante_Proveedor_Concepto::query()->create([
                'comprobante_proveedor_id' => $cpId,
                'concepto_ivacompra_id' => $concepto['concepto_ivacompra_id'],
                'orden' => $concepto['orden'],
                'monto' => $concepto['monto'],
            ]);
            $creados++;
        }
        $subtotal = round(array_sum(array_column($item['conceptos'], 'monto')), 4);
        Comprobante_Proveedor::query()->where('id', $cpId)->update([
            'subtotal' => $subtotal,
            'anita_sync_at' => now(),
        ]);

        return $creados;
    }

    private function asegurarTiposBasicos(): void
    {
        foreach (self::TIPOS_SEMILLA as $abrev => $data) {
            if (Tipotransaccion_Compra::query()->where('abreviatura', $abrev)->exists()) {
                continue;
            }
            Tipotransaccion_Compra::query()->create([
                'nombre' => $data['nombre'],
                'operacion' => 'L',
                'abreviatura' => $abrev,
                'codigoafip' => $data['codigoafip'],
                'signo' => $data['signo'],
                'subdiario' => 'C',
                'asientocontable' => 'N',
                'retieneiva' => 'N',
                'retieneganancia' => 'N',
                'retieneIIBB' => 'N',
                'estado' => 'A',
            ]);
        }
        $this->cacheTipo = [];
    }

    private function resolverTipo(string $abrev, bool $permitirStub = false): ?Tipotransaccion_Compra
    {
        if ($abrev === '') {
            return null;
        }
        if (array_key_exists($abrev, $this->cacheTipo)) {
            return $this->cacheTipo[$abrev];
        }
        $tipo = Tipotransaccion_Compra::query()->where('abreviatura', $abrev)->first();
        if ($tipo === null && $permitirStub && isset(self::TIPOS_SEMILLA[$abrev])) {
            $tipo = new Tipotransaccion_Compra([
                'abreviatura' => $abrev,
                'signo' => self::TIPOS_SEMILLA[$abrev]['signo'],
                'nombre' => self::TIPOS_SEMILLA[$abrev]['nombre'],
            ]);
        }

        return $this->cacheTipo[$abrev] = $tipo;
    }

    private function resolverCondicionpagoId(int $codigo): ?int
    {
        if ($codigo <= 0) {
            return null;
        }
        if (! array_key_exists($codigo, $this->cacheCondicionpago)) {
            $this->cacheCondicionpago[$codigo] = (int) (Condicionpago::query()
                ->where('codigo', $codigo)
                ->value('id') ?: 0) ?: null;
        }

        return $this->cacheCondicionpago[$codigo];
    }

    private function resolverConceptoId(int $codigo): ?int
    {
        if ($codigo <= 0) {
            return null;
        }
        if (! array_key_exists($codigo, $this->cacheConcepto)) {
            $this->cacheConcepto[$codigo] = (int) (Concepto_Ivacompra::query()
                ->where('codigo', $codigo)
                ->value('id') ?: 0) ?: null;
        }

        return $this->cacheConcepto[$codigo];
    }

    /**
     * @return array<string, string>
     */
    private function mapaSignoTipos(): array
    {
        $mapa = [];
        foreach (Tipotransaccion_Compra::query()->get(['abreviatura', 'signo']) as $tipo) {
            $abrev = ComprobanteProveedorAnitaImportClaveSupport::tipo((string) $tipo->abreviatura);
            if ($abrev !== '') {
                $mapa[$abrev] = (string) $tipo->signo === 'R' ? 'R' : 'S';
            }
        }

        return $mapa;
    }

    /**
     * Compras Anita con proveedor 000000. El nombre y el CUIT de la factura
     * son com_nombre_prov y com_cuit_prov: se graban en el comprobante y no
     * se reemplazan por un proveedor del maestro.
     *
     * @return array<string, mixed>
     */
    private function importarGastosBancariosProveedorGenerico(
        string $codigo,
        bool $dryRun,
        ?int $desdeYmd,
        ?int $hastaYmd,
        ?int $empresaCodigoFiltro,
        int $usuarioId,
        ?int $limite,
        bool $filtrarPorFechaIva,
    ): array {
        $compras = $this->reader->listarCompra($codigo, $desdeYmd, $hastaYmd, $empresaCodigoFiltro, $filtrarPorFechaIva);
        $nrosInternos = [];
        foreach ($compras as $compra) {
            $nro = (int) ($compra['com_nro_interno'] ?? 0);
            if ($nro > 0) {
                $nrosInternos[] = $nro;
            }
        }
        $concmov = $this->reader->listarConcmovPorInternos($nrosInternos);

        $stats = $this->statsVacios(0, 'Proveedor eventual '.$codigo);
        $stats['sin_cuenta_corriente'] = true;
        $stats['filtrar_por_fecha_iva'] = $filtrarPorFechaIva;
        $stats['anita_compra'] = count($compras);
        $stats['anita_concmov'] = array_sum(array_map('count', $concmov));

        $plan = [];
        $clavesLote = [];
        foreach ($compras as $compra) {
            $preparado = $this->prepararGastoBancario($compra, $concmov, $empresaCodigoFiltro);
            if ($preparado['estado'] === 'omitida') {
                $stats['omitidas_ya_en_erp']++;

                continue;
            }
            if ($preparado['estado'] !== 'ok') {
                $stats[$preparado['estado']] = ($stats[$preparado['estado']] ?? 0) + 1;
                if (! empty($preparado['error'])) {
                    $stats['errores'][] = $preparado['error'];
                }

                continue;
            }
            $tipoClave = (int) $preparado['tipo']->id > 0
                ? (string) (int) $preparado['tipo']->id
                : (string) $preparado['tipo']->abreviatura;
            $claveFiscal = $preparado['empresa_id'].'|'
                .$tipoClave.'|'
                .$preparado['letra'].'|'
                .$preparado['sucursal'].'|'
                .$preparado['numero'].'|'
                .$preparado['cuit'];
            if (isset($clavesLote[$claveFiscal])) {
                $stats['duplicadas_lote']++;
                $stats['errores'][] = 'Duplicada en Anita (misma clave fiscal, otro nro interno): '
                    .$preparado['resumen']['etiqueta']
                    .' nro interno '.$preparado['nro_interno']
                    .' (ya planificada nro interno '.$clavesLote[$claveFiscal].')';

                continue;
            }
            $clavesLote[$claveFiscal] = $preparado['nro_interno'];
            $plan[] = $preparado;
            if ($limite !== null && $limite > 0 && count($plan) >= $limite) {
                break;
            }
        }

        $stats['a_crear'] = count($plan);
        $stats['conceptos'] = array_sum(array_map(static fn (array $i) => count($i['conceptos']), $plan));
        $stats['muestra'] = array_map(static fn (array $i) => $i['resumen'], array_slice($plan, 0, 40));

        if ($dryRun) {
            $stats['modo'] = 'dry-run';

            return $stats;
        }

        DB::transaction(function () use ($plan, &$stats, $usuarioId): void {
            foreach ($plan as $item) {
                $this->persistirGastoBancario($item, $usuarioId);
                $stats['creadas']++;
            }
        });
        $stats['modo'] = 'ejecutar';

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $compra
     * @param  array<int, list<array{concepto: int, importe: float}>>  $concmov
     * @return array<string, mixed>
     */
    private function prepararGastoBancario(array $compra, array $concmov, ?int $empresaCodigoFiltro): array
    {
        $tipoAbrev = ComprobanteProveedorAnitaImportClaveSupport::tipo((string) ($compra['com_tipo'] ?? ''));
        $tipo = $this->resolverTipo($tipoAbrev, permitirStub: true);
        if ($tipo === null || ($tipo->exists && (int) $tipo->id <= 0)) {
            return [
                'estado' => 'sin_tipo',
                'error' => 'Sin tipotransaccion_compra para '.$tipoAbrev.' '
                    .ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $empresaCodigo = (int) ($compra['com_empresa'] ?? 0);
        if ($empresaCodigoFiltro && $empresaCodigo > 0 && $empresaCodigo !== $empresaCodigoFiltro) {
            return ['estado' => 'sin_empresa', 'error' => null];
        }
        $empresaId = $this->resolverEmpresaId($empresaCodigo);
        if (! $empresaId) {
            return [
                'estado' => 'sin_empresa',
                'error' => 'Empresa Anita '.$empresaCodigo.' no mapeada. '
                    .ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $cuit = LibroIvaDigitalComprasCuitSupport::soloDigitos((string) ($compra['com_cuit_prov'] ?? ''));
        if (! LibroIvaDigitalComprasCuitSupport::esCuitValido($cuit)) {
            return [
                'estado' => 'sin_cuit_banco',
                'error' => 'Compra de proveedor eventual sin CUIT válido. '
                    .ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $fecha = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($compra['com_fecha'] ?? '');
        $fechaIva = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($compra['com_fecha_iva'] ?? '') ?: $fecha;
        if ($fecha === '') {
            return [
                'estado' => 'sin_fecha',
                'error' => 'Fecha inválida en '.ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
            ];
        }

        $nroInterno = (int) ($compra['com_nro_interno'] ?? 0);
        $letra = ComprobanteProveedorAnitaImportClaveSupport::letra((string) ($compra['com_letra'] ?? ''));
        $sucursal = (int) ($compra['com_sucursal'] ?? 0);
        $numero = (int) ($compra['com_nro'] ?? 0);
        $nombreFactura = LibroIvaDigitalComprasCuitSupport::nombreBancoSinCuenta((string) ($compra['com_nombre_prov'] ?? ''));
        $existente = $this->buscarCompraEventualEnErp($nroInterno, $empresaId, (int) $tipo->id, $letra, $sucursal, $numero, $cuit);
        if ($existente !== null) {
            $nombreExistente = $this->nombreGuardadoComprobante($existente);
            if (($nroInterno > 0 && (int) ($existente->anita_nro_interno ?? 0) === $nroInterno)
                || $this->mismoNombreFactura($nombreFactura, $nombreExistente)) {
                return ['estado' => 'omitida'];
            }

            return [
                'estado' => 'colision_cuit',
                'error' => ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra)
                    .' CUIT '.$cuit.' ya está en el ERP a nombre de '.$nombreExistente
                    .' (el comprobante se identifica por número y CUIT). No se pisa el nombre.',
            ];
        }

        $conceptos = [];
        $orden = 1;
        foreach ($concmov[$nroInterno] ?? [] as $linea) {
            $conceptoId = $this->resolverConceptoId((int) ($linea['concepto'] ?? 0));
            if (! $conceptoId) {
                continue;
            }
            $conceptos[] = [
                'concepto_ivacompra_id' => $conceptoId,
                'orden' => $orden++,
                'monto' => (float) ($linea['importe'] ?? 0),
            ];
        }

        $monedaId = RecepcionProveedorAnitaImportSupport::monedaIdDesdeCodigoAnita($compra['com_cod_mon'] ?? 1);
        $cotizacionAnita = (float) ($compra['com_cotizacion'] ?? 1);
        $cotizacion = ComprobanteProveedorCotizacionSupport::cotizacionParaGrabar(
            $monedaId,
            $cotizacionAnita,
            $fecha,
        );
        $total = round((float) ($compra['com_monto'] ?? 0), 4);
        $vto = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($compra['com_fecha_prox_vto'] ?? '') ?: $fecha;

        return [
            'estado' => 'ok',
            'empresa_id' => $empresaId,
            'proveedor_id' => null,
            'nombre_banco' => $nombreFactura,
            'cuit' => $cuit,
            'tipo' => $tipo,
            'letra' => $letra,
            'sucursal' => $sucursal,
            'numero' => $numero,
            'fecha' => $fecha,
            'fechaiva' => $fechaIva,
            'fechavencimiento' => $vto,
            'total' => $total,
            'subtotal' => $conceptos !== [] ? round(array_sum(array_column($conceptos, 'monto')), 4) : $total,
            'moneda_id' => $monedaId,
            'cotizacion' => $cotizacion,
            'nro_interno' => $nroInterno,
            'conceptos' => $conceptos,
            'condicionpago_id' => $this->resolverCondicionpagoId((int) ($compra['com_condicion_pago'] ?? 0)),
            'es_fce' => strtoupper(trim((string) ($compra['com_es_fce'] ?? 'N'))) === 'S',
            'leyenda' => mb_substr(trim((string) ($compra['com_leyenda'] ?? '')), 0, 255) ?: null,
            'resumen' => [
                'etiqueta' => ComprobanteProveedorAnitaImportExistenciaSupport::etiquetaCompra($compra),
                'fecha' => $fechaIva,
                'total' => $total,
                'empresa_id' => $empresaId,
                'cuit' => $cuit,
                'banco' => $nombreFactura,
                'vinculo' => $nombreFactura,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function persistirGastoBancario(array $item, int $usuarioId): void
    {
        /** @var Tipotransaccion_Compra $tipo */
        $tipo = $item['tipo'];
        $datosCp = [
            'empresa_id' => $item['empresa_id'],
            'proveedor_id' => null,
            'proveedor_nombre_eventual' => $item['nombre_banco'] !== '' ? $item['nombre_banco'] : null,
            'proveedor_documento_eventual' => $item['cuit'],
            'identificacion_proveedor_cuit' => $item['cuit'],
            'proveedor_condicioniva_id_eventual' => 1,
            'tipotransaccion_compra_id' => $tipo->id,
            'condicionpago_id' => $item['condicionpago_id'],
            'letra' => $item['letra'],
            'sucursal' => $item['sucursal'],
            'numerocomprobante' => $item['numero'],
            'fechacomprobante' => $item['fecha'],
            'fechaiva' => $item['fechaiva'],
            'fechavencimiento' => $item['fechavencimiento'],
            'subtotal' => $item['subtotal'],
            'total' => abs((float) $item['total']),
            'moneda_id' => $item['moneda_id'],
            'cotizacion' => $item['cotizacion'],
            'es_fce' => $item['es_fce'],
            'leyenda' => $item['leyenda'],
            'modo_carga' => ComprobanteProveedorModoCarga::SIN_RECEPCION,
            'origen_entrada' => ComprobanteProveedorOrigenEntrada::ANITA_IMPORT,
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
            'anita_nro_interno' => $item['nro_interno'] > 0 ? $item['nro_interno'] : null,
            'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::IMPORTADO,
            'anita_sync_at' => now(),
            'creousuario_id' => $usuarioId,
        ];
        if (Schema::hasColumn('comprobante_proveedor', 'provincia_destino_id')) {
            $datosCp['provincia_destino_id'] = ComprobanteProveedorProvinciaDestinoSupport::defaultProvinciaId();
        }

        $comprobante = Comprobante_Proveedor::query()->create($datosCp);
        app(ComprobanteProveedorCierrePrecargaLegajoService::class)->cerrarSinFallar($comprobante, $usuarioId);

        foreach ($item['conceptos'] as $concepto) {
            Comprobante_Proveedor_Concepto::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'concepto_ivacompra_id' => $concepto['concepto_ivacompra_id'],
                'orden' => $concepto['orden'],
                'monto' => $concepto['monto'],
            ]);
        }

        $formapagoId = ComprobanteProveedorAnitaImportFormapagoSupport::resolverId(
            (int) ($item['proveedor_id'] ?? $comprobante->proveedor_id ?? 0),
            isset($item['ordencompra_id']) ? (int) $item['ordencompra_id'] : ((int) ($comprobante->ordencompra_id ?? 0) ?: null),
        );
        Comprobante_Proveedor_Cuota::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'numero_cuota' => 1,
            'fechavencimiento' => $item['fechavencimiento'],
            'monto' => abs((float) $item['total']),
            'moneda_id' => $item['moneda_id'],
            'cotizacion' => $item['cotizacion'],
            'formapago_id' => $formapagoId,
            'total_pagado' => 0,
        ]);

        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'fecha' => $item['fecha'],
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
            'usuario_id' => $usuarioId,
            'observacion' => 'Importado desde Anita ('.$item['nombre_banco'].', CUIT '.$item['cuit'].')',
        ]);
    }

    private function buscarCompraEventualEnErp(
        int $nroInterno,
        int $empresaId,
        int $tipoId,
        string $letra,
        int $sucursal,
        int $numero,
        string $cuit,
    ): ?Comprobante_Proveedor {
        if ($nroInterno > 0) {
            $porInterno = Comprobante_Proveedor::query()
                ->with('proveedores:id,nombre')
                ->where('anita_nro_interno', $nroInterno)
                ->where(function ($q): void {
                    $q->whereNull('estado')
                        ->orWhere('estado', '!=', ComprobanteProveedorEstados::ANULADO);
                })
                ->first();
            if ($porInterno !== null) {
                return $porInterno;
            }
        }

        if ($tipoId <= 0) {
            return null;
        }

        $cuitFormateado = strlen($cuit) === 11
            ? substr($cuit, 0, 2).'-'.substr($cuit, 2, 8).'-'.substr($cuit, 10, 1)
            : $cuit;

        return Comprobante_Proveedor::query()
            ->with('proveedores:id,nombre')
            ->where('empresa_id', $empresaId)
            ->where('tipotransaccion_compra_id', $tipoId)
            ->where('letra', $letra)
            ->where('sucursal', $sucursal)
            ->where('numerocomprobante', $numero)
            ->where(function ($q): void {
                $q->whereNull('estado')
                    ->orWhere('estado', '!=', ComprobanteProveedorEstados::ANULADO);
            })
            ->where(function ($q) use ($cuit, $cuitFormateado): void {
                $q->where('identificacion_proveedor_cuit', $cuit)
                    ->orWhere('identificacion_proveedor_cuit', $cuitFormateado)
                    ->orWhere('proveedor_documento_eventual', $cuit)
                    ->orWhere('proveedor_documento_eventual', $cuitFormateado)
                    ->orWhereHas('proveedores', function ($p) use ($cuit, $cuitFormateado): void {
                        $p->where('nroinscripcion', $cuit)
                            ->orWhere('nroinscripcion', $cuitFormateado);
                    });
            })
            ->first();
    }

    private function nombreGuardadoComprobante(Comprobante_Proveedor $comprobante): string
    {
        $eventual = trim((string) ($comprobante->proveedor_nombre_eventual ?? ''));
        if ($eventual !== '') {
            return $eventual;
        }

        return trim((string) ($comprobante->proveedores?->nombre ?? ''));
    }

    private function mismoNombreFactura(string $nombreFactura, string $nombreGuardado): bool
    {
        $factura = $this->normalizarNombreFactura($nombreFactura);
        $guardado = $this->normalizarNombreFactura($nombreGuardado);
        if ($factura === '' || $guardado === '') {
            return false;
        }
        if ($factura === $guardado || str_contains($guardado, $factura) || str_contains($factura, $guardado)) {
            return true;
        }

        $token = strtok($factura, ' ') ?: '';

        return strlen($token) >= 5 && str_contains($guardado, $token);
    }

    private function normalizarNombreFactura(string $nombre): string
    {
        $texto = mb_strtoupper(trim($nombre));
        $texto = str_replace(['.', ',', '-', '/', '(', ')'], ' ', $texto);
        $texto = preg_replace('/\bFC\s*\d+\b/', ' ', $texto) ?? $texto;
        $texto = preg_replace('/\s+/', ' ', $texto) ?? $texto;

        return trim($texto);
    }

    private function esCodigoProveedorGenericoBancario(string $codigo): bool
    {
        return ltrim(trim($codigo), '0') === '';
    }

    /**
     * Alta de cuenta corriente solo si el comprobante sigue impago y todavía no tiene movimiento.
     * No pisa una CC existente.
     */
    public function crearCuentaCorrienteImpagaSiFalta(int $comprobanteId): int
    {
        $cp = Comprobante_Proveedor::query()
            ->with(['tipotransaccion_compras', 'comprobante_proveedor_cuotas'])
            ->find($comprobanteId);
        if ($cp === null || (int) $cp->proveedor_id <= 0) {
            return 0;
        }
        if (Proveedor_Cuentacorriente::query()->where('comprobante_proveedor_id', $cp->id)->exists()) {
            return 0;
        }

        $signo = ((string) ($cp->tipotransaccion_compras->signo ?? '')) === 'R' ? -1 : 1;
        $creadas = 0;
        foreach ($cp->comprobante_proveedor_cuotas as $cuota) {
            $pendiente = round(abs((float) $cuota->monto) - abs((float) $cuota->total_pagado), 4);
            if ($pendiente <= 0.009) {
                continue;
            }
            $montoCc = round($pendiente * $signo, 4);
            $cc = Proveedor_Cuentacorriente::query()->create([
                // fecha CC = fecha contable (IVA); la impresa solo define el libro IVA compras.
                'fecha' => $cp->fechaiva?->format('Y-m-d')
                    ?? $cp->fechacomprobante?->format('Y-m-d')
                    ?? now()->format('Y-m-d'),
                'fechavencimiento' => $cuota->fechavencimiento?->format('Y-m-d'),
                'proveedor_id' => (int) $cp->proveedor_id,
                'total' => $montoCc,
                'moneda_id' => (int) $cuota->moneda_id,
                'cotizacion' => (float) ($cuota->cotizacion ?: 1),
                'empresa_id' => (int) $cp->empresa_id,
                'comprobante_proveedor_id' => (int) $cp->id,
                'comprobante_proveedor_cuota_id' => (int) $cuota->id,
            ]);
            $cuota->proveedor_cuentacorriente_id = $cc->id;
            $cuota->save();
            $creadas++;
        }

        return $creadas;
    }

    /**
     * @return array<string, mixed>
     */
    private function statsVacios(int $proveedorId, string $nombre): array
    {
        return [
            'proveedor_id' => $proveedorId,
            'proveedor_nombre' => $nombre,
            'anita_compra' => 0,
            'anita_promov' => 0,
            'anita_aplmovp' => 0,
            'anita_concmov' => 0,
            'a_crear' => 0,
            'creadas' => 0,
            'a_completar_conceptos' => 0,
            'conceptos_completados' => 0,
            'omitidas_ya_en_erp' => 0,
            'duplicadas_lote' => 0,
            'omitidas_detalle' => [],
            'sin_tipo' => 0,
            'sin_empresa' => 0,
            'sin_fecha' => 0,
            'cuotas' => 0,
            'conceptos' => 0,
            'cc' => 0,
            'aplicaciones_anita' => 0,
            'aplicaciones' => 0,
            'aplicaciones_pago_sintetico' => 0,
            'aplicaciones_omitidas' => 0,
            'adelantos_anita' => 0,
            'adelantos_a_crear' => 0,
            'adelantos_creados' => 0,
            'adelantos_omitidos_ya_en_erp' => 0,
            'adelantos_a_crear_documento' => 0,
            'sin_cuenta_corriente' => false,
            'errores' => [],
            'muestra' => [],
            'muestra_adelantos' => [],
            'modo' => 'dry-run',
        ];
    }
}
