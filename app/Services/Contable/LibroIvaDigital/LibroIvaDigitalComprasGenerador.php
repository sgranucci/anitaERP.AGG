<?php

namespace App\Services\Contable\LibroIvaDigital;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Configuracion\Empresa;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasAlicuotaSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasAnitaArmadoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasAnitaBridgeReader;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasCuitSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasImportesSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalConceptoIvacompraSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalDespachoImportacionSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalFormatoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalIvaSimpleSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use Illuminate\Database\Eloquent\Builder;

class LibroIvaDigitalComprasGenerador
{
    public function __construct(
        private readonly LibroIvaDigitalComprasAnitaBridgeReader $comprasAnitaBridgeReader,
        private readonly LibroIvaDigitalImportacionesGenerador $importacionesGenerador,
    ) {
    }

    /**
     * @param  array{
     *     prorrateo_cf_global?: bool,
     *     completar_compras_anita?: bool,
     *     compras_fecha_iva?: bool
     * }  $opciones
     * @return array{
     *     compras_cbte: string,
     *     compras_alicuotas: string,
     *     resumen: array<string, int|float|bool>
     * }
     */
    public function generar(int $empresaId, int $anio, int $mes, array $opciones = []): array
    {
        $desde = sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = date('Y-m-t', strtotime($desde));
        $prorrateoGlobal = (bool) ($opciones['prorrateo_cf_global'] ?? false);
        $completarAnita = (bool) ($opciones['completar_compras_anita'] ?? true);
        $preferirFechaIva = (bool) ($opciones['compras_fecha_iva'] ?? false);
        $cuitInformante = LibroIvaDigitalComprasCuitSupport::soloDigitos(
            (string) (Empresa::query()->whereKey($empresaId)->value('nroinscripcion') ?? ''),
        );

        $lineasCbte = [];
        $lineasAlicuotas = [];
        $registros = [];
        $conteo = 0;
        $conteoAnita = 0;
        $omitidosSinCuit = 0;
        $omitidosCuitInformante = 0;
        $desviadosImportacionServicios = 0;
        $desviadosImportacionBienes = 0;
        $desviadosFacturaImportacion = 0;
        $omitidosSinDespacho = 0;
        /** @var list<array<string, mixed>> $omitidosDetalle */
        $omitidosDetalle = [];
        /** @var list<string> $lineasImportacionServicios */
        $lineasImportacionServicios = [];
        /** @var list<array<string, mixed>> $registrosImportacionServicios */
        $registrosImportacionServicios = [];
        /** @var list<string> $lineasCbteImportacionBienes */
        $lineasCbteImportacionBienes = [];
        /** @var list<string> $lineasAlicuotasImportacionBienes */
        $lineasAlicuotasImportacionBienes = [];
        /** @var list<array<string, mixed>> $registrosImportacionBienes */
        $registrosImportacionBienes = [];
        /** @var array<string, true> $despachosUsados */
        $despachosUsados = [];
        $totalImporte = 0.0;
        $totalIva = 0.0;
        /** @var array<string, true> $clavesUsadas */
        $clavesUsadas = [];
        /** @var array<int, true> $nrosInternosUsados */
        $nrosInternosUsados = [];
        /** @var array<string, true> $cbtesUsados */
        $cbtesUsados = [];

        // El ERP es el libro de compras. Anita solo completa comprobantes que no están en el ERP.
        // El tilde «Completar compras solo en Anita» conserva ese hueco.

        $this->queryCompras($empresaId, $desde, $hasta)
            ->with([
                'proveedores.tipoempresas',
                'proveedores.condicionivas',
                'tipotransaccion_compras',
                'monedas',
                'comprobante_proveedor_conceptos.concepto_ivacompras.impuestos',
            ])
            ->orderBy('comprobante_proveedor.fechaiva')
            ->orderBy('comprobante_proveedor.sucursal')
            ->orderBy('comprobante_proveedor.numerocomprobante')
            ->lazy(100)
            ->each(function (Comprobante_Proveedor $cp) use (
                &$lineasCbte,
                &$lineasAlicuotas,
                &$conteo,
                &$totalImporte,
                &$totalIva,
                &$clavesUsadas,
                &$nrosInternosUsados,
                &$cbtesUsados,
                $prorrateoGlobal,
                $preferirFechaIva,
                &$registros,
                &$omitidosSinCuit,
                &$omitidosCuitInformante,
                &$omitidosDetalle,
                &$lineasImportacionServicios,
                &$registrosImportacionServicios,
                &$desviadosImportacionServicios,
                &$lineasCbteImportacionBienes,
                &$lineasAlicuotasImportacionBienes,
                &$registrosImportacionBienes,
                &$despachosUsados,
                &$desviadosImportacionBienes,
                &$desviadosFacturaImportacion,
                &$omitidosSinDespacho,
                $cuitInformante,
            ): void {
                $nroInterno = (int) ($cp->anita_nro_interno ?? 0);
                if ($nroInterno > 0 && isset($nrosInternosUsados[$nroInterno])) {
                    return;
                }
                $clave = $this->claveErp($cp);
                if ($clave !== '' && isset($clavesUsadas[$clave])) {
                    return;
                }
                // El comprobante ya está en el ERP: Anita no lo vuelve a informar aunque el armado falle.
                if ($clave !== '') {
                    $clavesUsadas[$clave] = true;
                }
                if ($nroInterno > 0) {
                    $nrosInternosUsados[$nroInterno] = true;
                }

                $registro = $this->armarRegistroCompra($cp, $prorrateoGlobal, $preferirFechaIva);
                if ($registro === null) {
                    return;
                }
                if (isset($cbtesUsados[$this->claveCbte($registro)])) {
                    return;
                }

                if ($clave !== '') {
                    $clavesUsadas[$clave] = true;
                }
                if ($nroInterno > 0) {
                    $nrosInternosUsados[$nroInterno] = true;
                }

                $tipoCbte = (string) ($registro['cabecera']['tipo_comprobante'] ?? '');
                $registro['iva_simple']['restitucion'] = (bool) ($registro['iva_simple']['restitucion'] ?? false)
                    || LibroIvaDigitalMapeosSupport::esTipoNotaCredito($tipoCbte);

                if (! LibroIvaDigitalComprasCuitSupport::tieneCuitVendedor($registro)) {
                    $omitidosSinCuit++;
                    $omitidosDetalle[] = $this->filaOmitido(
                        $registro,
                        'sin_cuit',
                        'Sin CUIT de vendedor (ARCA exige código 80)',
                        'erp',
                        (string) ($cp->proveedores->codigo ?? ''),
                        (string) ($cp->tipotransaccion_compras->abreviatura ?? ''),
                        (string) ($cp->letra ?? ''),
                    );

                    return;
                }
                if (LibroIvaDigitalComprasCuitSupport::esCuitInformante($registro, $cuitInformante)) {
                    $omitidosCuitInformante++;
                    $omitidosDetalle[] = $this->filaOmitido(
                        $registro,
                        'cuit_informante',
                        'CUIT del vendedor igual al CUIT del informante',
                        'erp',
                        (string) ($cp->proveedores->codigo ?? ''),
                        (string) ($cp->tipotransaccion_compras->abreviatura ?? ''),
                        (string) ($cp->letra ?? ''),
                    );

                    return;
                }
                if (LibroIvaDigitalMapeosSupport::esDespachoImportacion($cp->tipotransaccion_compras)) {
                    $despacho = LibroIvaDigitalDespachoImportacionSupport::desdeComprobanteProveedor($cp);
                    $this->desviarAImportacionBienes(
                        $registro,
                        $despacho,
                        $prorrateoGlobal,
                        $lineasCbteImportacionBienes,
                        $lineasAlicuotasImportacionBienes,
                        $registrosImportacionBienes,
                        $despachosUsados,
                        $omitidosDetalle,
                        $desviadosImportacionBienes,
                        $omitidosSinDespacho,
                        'erp',
                        (string) ($cp->proveedores->codigo ?? ''),
                        (string) ($cp->tipotransaccion_compras->abreviatura ?? ''),
                        (string) ($cp->letra ?? ''),
                    );
                    $cbtesUsados[$this->claveCbte($registro)] = true;

                    return;
                }
                if (LibroIvaDigitalMapeosSupport::esFacturaImportacion($cp->tipotransaccion_compras)) {
                    $this->desviarFacturaImportacionExterior(
                        $registro,
                        $omitidosDetalle,
                        $desviadosFacturaImportacion,
                        'erp',
                        (string) ($cp->proveedores->codigo ?? ''),
                        (string) ($cp->tipotransaccion_compras->abreviatura ?? ''),
                        (string) ($cp->letra ?? ''),
                    );
                    $cbtesUsados[$this->claveCbte($registro)] = true;

                    return;
                }
                if (LibroIvaDigitalComprasCuitSupport::esCuitPaisRegistro($registro)) {
                    $this->desviarAImportacionServicios(
                        $registro,
                        $lineasImportacionServicios,
                        $registrosImportacionServicios,
                        $omitidosDetalle,
                        $desviadosImportacionServicios,
                        'erp',
                        (string) ($cp->proveedores->codigo ?? ''),
                        (string) ($cp->tipotransaccion_compras->abreviatura ?? ''),
                        (string) ($cp->letra ?? ''),
                    );
                    $cbtesUsados[$this->claveCbte($registro)] = true;

                    return;
                }

                $this->acumularRegistro(
                    $registro,
                    abs((float) $cp->total),
                    $lineasCbte,
                    $lineasAlicuotas,
                    $registros,
                    $conteo,
                    $totalImporte,
                    $totalIva,
                );
                $cbtesUsados[$this->claveCbte($registro)] = true;
            });

        if ($completarAnita) {
            foreach ($this->comprasAnitaBridgeReader->listarPeriodo($empresaId, $desde, $hasta) as $fila) {
                $compra = $fila['compra'];
                $tipoAbrev = (string) ($compra['com_tipo'] ?? '');
                $letraAnita = (string) ($compra['com_letra'] ?? '');
                $tipo = LibroIvaDigitalComprasAnitaArmadoSupport::tipoPorAbreviatura($tipoAbrev);
                $clave = LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural(
                    (string) ($compra['com_proveedor'] ?? ''),
                    $tipoAbrev,
                    $letraAnita,
                    (int) ($compra['com_sucursal'] ?? 0),
                    (int) ($compra['com_nro'] ?? 0),
                    ComprobanteProveedorUnicidadSupport::esMarcaFce($compra['com_es_fce'] ?? 'N'),
                );
                $nroInterno = (int) ($compra['com_nro_interno'] ?? 0);
                if ($nroInterno > 0 && isset($nrosInternosUsados[$nroInterno])) {
                    continue;
                }
                if ($clave !== '' && isset($clavesUsadas[$clave])) {
                    continue;
                }

                if ($tipo !== null
                    && ! LibroIvaDigitalComprasAnitaArmadoSupport::esTipoInformableIvaCompras($tipo, $letraAnita)) {
                    if ($clave !== '') {
                        $clavesUsadas[$clave] = true;
                    }
                    if ($nroInterno > 0) {
                        $nrosInternosUsados[$nroInterno] = true;
                    }
                    continue;
                }

                $registro = LibroIvaDigitalComprasAnitaArmadoSupport::armarRegistro(
                    $compra,
                    $fila['conceptos'],
                    $prorrateoGlobal,
                    $preferirFechaIva,
                );
                if ($registro === null) {
                    continue;
                }
                if (isset($cbtesUsados[$this->claveCbte($registro)])) {
                    continue;
                }

                if ($clave !== '') {
                    $clavesUsadas[$clave] = true;
                }
                if ($nroInterno > 0) {
                    $nrosInternosUsados[$nroInterno] = true;
                }
                $tipoCbte = (string) ($registro['cabecera']['tipo_comprobante'] ?? '');
                $registro['iva_simple'] = [
                    'restitucion' => LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoTipo($tipo)
                        || LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoAbreviatura($tipoAbrev)
                        || LibroIvaDigitalMapeosSupport::esTipoNotaCredito($tipoCbte),
                    'abreviatura_tipo' => LibroIvaDigitalComprasAnitaArmadoSupport::normalizarAbreviaturaTipo($tipoAbrev),
                ];
                $this->adjuntarConceptoIvaSimple(
                    $registro,
                    $fila['conceptos'],
                    (string) ($compra['com_letra'] ?? 'A'),
                    $tipoAbrev,
                );
                if (! LibroIvaDigitalComprasCuitSupport::tieneCuitVendedor($registro)) {
                    $omitidosSinCuit++;
                    $omitidosDetalle[] = $this->filaOmitido(
                        $registro,
                        'sin_cuit',
                        'Sin CUIT de vendedor (ARCA exige código 80)',
                        'anita',
                        (string) ($compra['com_proveedor'] ?? ''),
                        (string) ($compra['com_tipo'] ?? ''),
                        (string) ($compra['com_letra'] ?? ''),
                    );
                    continue;
                }
                if (LibroIvaDigitalComprasCuitSupport::esCuitInformante($registro, $cuitInformante)) {
                    $omitidosCuitInformante++;
                    $omitidosDetalle[] = $this->filaOmitido(
                        $registro,
                        'cuit_informante',
                        'CUIT del vendedor igual al CUIT del informante',
                        'anita',
                        (string) ($compra['com_proveedor'] ?? ''),
                        (string) ($compra['com_tipo'] ?? ''),
                        (string) ($compra['com_letra'] ?? ''),
                    );
                    continue;
                }
                if (LibroIvaDigitalMapeosSupport::esDespachoImportacion($tipo)) {
                    $despacho = LibroIvaDigitalDespachoImportacionSupport::desdeAnitaNroInterno($nroInterno);
                    if ($despacho === '') {
                        $despacho = LibroIvaDigitalDespachoImportacionSupport::desdeLeyenda(
                            (string) ($compra['com_leyenda'] ?? $compra['com_observacion'] ?? ''),
                        );
                    }
                    if ($this->desviarAImportacionBienes(
                        $registro,
                        $despacho,
                        $prorrateoGlobal,
                        $lineasCbteImportacionBienes,
                        $lineasAlicuotasImportacionBienes,
                        $registrosImportacionBienes,
                        $despachosUsados,
                        $omitidosDetalle,
                        $desviadosImportacionBienes,
                        $omitidosSinDespacho,
                        'anita',
                        (string) ($compra['com_proveedor'] ?? ''),
                        $tipoAbrev,
                        (string) ($compra['com_letra'] ?? ''),
                    )) {
                        $cbtesUsados[$this->claveCbte($registro)] = true;
                        $conteoAnita++;
                        continue;
                    }
                    $cbtesUsados[$this->claveCbte($registro)] = true;
                    continue;
                }
                if (LibroIvaDigitalMapeosSupport::esFacturaImportacion($tipo)) {
                    $this->desviarFacturaImportacionExterior(
                        $registro,
                        $omitidosDetalle,
                        $desviadosFacturaImportacion,
                        'anita',
                        (string) ($compra['com_proveedor'] ?? ''),
                        $tipoAbrev,
                        (string) ($compra['com_letra'] ?? ''),
                    );
                    $cbtesUsados[$this->claveCbte($registro)] = true;
                    continue;
                }
                if (LibroIvaDigitalComprasCuitSupport::esCuitPaisRegistro($registro)) {
                    $this->desviarAImportacionServicios(
                        $registro,
                        $lineasImportacionServicios,
                        $registrosImportacionServicios,
                        $omitidosDetalle,
                        $desviadosImportacionServicios,
                        'anita',
                        (string) ($compra['com_proveedor'] ?? ''),
                        (string) ($compra['com_tipo'] ?? ''),
                        (string) ($compra['com_letra'] ?? ''),
                    );
                    $cbtesUsados[$this->claveCbte($registro)] = true;
                    continue;
                }
                $this->acumularRegistro(
                    $registro,
                    abs((float) ($compra['com_monto'] ?? 0)),
                    $lineasCbte,
                    $lineasAlicuotas,
                    $registros,
                    $conteo,
                    $totalImporte,
                    $totalIva,
                );
                $cbtesUsados[$this->claveCbte($registro)] = true;
                $conteoAnita++;
            }
        }

        $totalesPortal = LibroIvaDigitalIvaSimpleSupport::creditoDesdeRegistrosLibro(
            array_merge($registros, $registrosImportacionBienes),
            $prorrateoGlobal,
        );

        return [
            'compras_cbte' => implode("\r\n", $lineasCbte),
            'compras_alicuotas' => implode("\r\n", $lineasAlicuotas),
            'importacion_servicios' => implode("\r\n", $lineasImportacionServicios),
            'compras_cbte_importacion' => $lineasCbteImportacionBienes,
            'importacion_bienes_alicuotas' => implode("\r\n", $lineasAlicuotasImportacionBienes),
            'registros' => $registros,
            'registros_importacion_servicios' => $registrosImportacionServicios,
            'registros_importacion_bienes' => $registrosImportacionBienes,
            'omitidos' => $omitidosDetalle,
            'resumen' => [
                'comprobantes' => $conteo,
                'comprobantes_anita' => $conteoAnita,
                'omitidos_sin_cuit' => $omitidosSinCuit,
                'omitidos_cuit_informante' => $omitidosCuitInformante,
                'omitidos_sin_despacho' => $omitidosSinDespacho,
                'desviados_importacion_servicios' => $desviadosImportacionServicios,
                'desviados_importacion_bienes' => $desviadosImportacionBienes,
                'desviados_factura_importacion' => $desviadosFacturaImportacion,
                'omitidos_total' => count($omitidosDetalle),
                'alicuotas' => count($lineasAlicuotas),
                'importe_total' => round($totalImporte, 2),
                'total_iva' => round($totalIva, 2),
                'neto_portal' => $totalesPortal['total_neto_portal'],
                'iva_portal' => $totalesPortal['total_iva_portal'],
                'neto_facturas' => $totalesPortal['total_neto_facturas'],
                'neto_nc' => $totalesPortal['total_neto_nc'],
                'prorrateo_cf_global' => $prorrateoGlobal,
                'completar_compras_anita' => $completarAnita,
                'compras_fecha_iva' => $preferirFechaIva,
            ],
        ];
    }

    /**
     * Tipo con es_despacho_importacion → 066 + IMPORTACION_BIENES_ALICUOTA (no Factura A).
     *
     * @param  list<string>  $lineasCbteImportacionBienes
     * @param  list<string>  $lineasAlicuotasImportacionBienes
     * @param  list<array<string, mixed>>  $registrosImportacionBienes
     * @param  array<string, true>  $despachosUsados
     * @param  list<array<string, mixed>>  $omitidosDetalle
     */
    private function desviarAImportacionBienes(
        array $registro,
        string $despacho,
        bool $prorrateoGlobal,
        array &$lineasCbteImportacionBienes,
        array &$lineasAlicuotasImportacionBienes,
        array &$registrosImportacionBienes,
        array &$despachosUsados,
        array &$omitidosDetalle,
        int &$desviadosImportacionBienes,
        int &$omitidosSinDespacho,
        string $origen,
        string $proveedorCodigo = '',
        string $tipoAbrev = '',
        string $letra = '',
    ): bool {
        $despacho = LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion($despacho);
        if ($despacho === '') {
            $omitidosSinDespacho++;
            $omitidosDetalle[] = $this->filaOmitido(
                $registro,
                'sin_despacho_importacion',
                'Despacho de importación sin número de despacho (leyenda / lote). No se exporta como 066.',
                $origen,
                $proveedorCodigo,
                $tipoAbrev,
                $letra,
            );

            return false;
        }
        if (isset($despachosUsados[$despacho])) {
            $omitidosDetalle[] = $this->filaOmitido(
                $registro,
                'despacho_duplicado',
                "Despacho {$despacho} ya informado en el período; se omite duplicado.",
                $origen,
                $proveedorCodigo,
                $tipoAbrev,
                $letra,
            );

            return false;
        }

        $armado = $this->importacionesGenerador->registroDesdeCompra($registro, $despacho, $prorrateoGlobal);
        if ($armado === null) {
            $omitidosSinDespacho++;
            $omitidosDetalle[] = $this->filaOmitido(
                $registro,
                'sin_despacho_importacion',
                'No se pudo armar el registro 066 de importación.',
                $origen,
                $proveedorCodigo,
                $tipoAbrev,
                $letra,
            );

            return false;
        }

        $lineasCbteImportacionBienes[] = $armado['compras_cbte'];
        $lineasAlicuotasImportacionBienes[] = $armado['alicuota'];
        $registrosImportacionBienes[] = $armado['registro'];
        $despachosUsados[$despacho] = true;
        $desviadosImportacionBienes++;
        $omitidosDetalle[] = $this->filaOmitido(
            $registro,
            'despacho_importacion_bienes',
            "Despacho {$despacho}: desviado a tipo 066 / IMPORTACION_BIENES_ALICUOTA",
            $origen,
            $proveedorCodigo,
            $tipoAbrev,
            $letra,
        );

        return true;
    }

    /**
     * Factura / NC del exterior: ARCA no la informa en COMPRAS_CBTE.
     * La importación de bienes se presenta con el despacho 066.
     *
     * @param  list<array<string, mixed>>  $omitidosDetalle
     */
    private function desviarFacturaImportacionExterior(
        array $registro,
        array &$omitidosDetalle,
        int &$desviadosFacturaImportacion,
        string $origen,
        string $proveedorCodigo = '',
        string $tipoAbrev = '',
        string $letra = '',
    ): void {
        $desviadosFacturaImportacion++;
        $omitidosDetalle[] = $this->filaOmitido(
            $registro,
            'factura_importacion_exterior',
            'Factura del exterior: ARCA no la informa en COMPRAS_CBTE. La importación de bienes va en el despacho 066.',
            $origen,
            $proveedorCodigo,
            $tipoAbrev,
            $letra,
        );
    }

    /**
     * CUIT país: sale de COMPRAS_CBTE (Portal lo rechaza) y entra en IMPORTACION_SERVICIOS.
     *
     * @param  list<string>  $lineasImportacionServicios
     * @param  list<array<string, mixed>>  $registrosImportacionServicios
     * @param  list<array<string, mixed>>  $omitidosDetalle
     */
    private function desviarAImportacionServicios(
        array $registro,
        array &$lineasImportacionServicios,
        array &$registrosImportacionServicios,
        array &$omitidosDetalle,
        int &$desviadosImportacionServicios,
        string $origen,
        string $proveedorCodigo = '',
        string $tipoAbrev = '',
        string $letra = '',
    ): void {
        $lineasImportacionServicios[] = $this->lineaImportacionServicioDesdeCompra($registro);
        $registroIvaSimple = $this->registroIvaSimpleImportacionServicio($registro);
        if ($registroIvaSimple !== null) {
            $registrosImportacionServicios[] = $registroIvaSimple;
        }
        $desviadosImportacionServicios++;
        $omitidosDetalle[] = $this->filaOmitido(
            $registro,
            'cuit_pais_importacion_servicios',
            'CUIT país (extranjero): desviado a IMPORTACION_SERVICIOS (Portal rechaza CUIT país en COMPRAS_CBTE)',
            $origen,
            $proveedorCodigo,
            $tipoAbrev,
            $letra,
        );
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}  $registro
     */
    private function lineaImportacionServicioDesdeCompra(array $registro): string
    {
        $cab = $registro['cabecera'] ?? [];
        $cuit = LibroIvaDigitalComprasCuitSupport::soloDigitos((string) ($cab['numero_identificacion'] ?? ''));
        $pv = (int) ($cab['punto_venta'] ?? 0);
        $nro = (int) ($cab['numero_comprobante'] ?? 0);
        $identificacion = str_pad((string) $pv, 5, '0', STR_PAD_LEFT)
            .'-'
            .str_pad((string) $nro, 8, '0', STR_PAD_LEFT);

        $iva = 0.0;
        $alicuotaLid = '0003';
        foreach ($registro['alicuotas'] ?? [] as $alicuota) {
            $iva += (float) ($alicuota['impuesto_liquidado'] ?? 0);
            $codigo = (string) ($alicuota['alicuota_iva'] ?? '');
            if ($codigo !== '' && $codigo !== '0003') {
                $alicuotaLid = $codigo;
            }
        }
        $credito = (float) ($cab['credito_fiscal_computable'] ?? $iva);
        $fecha = (string) ($cab['fecha'] ?? '');
        $monto = (float) ($cab['importe_total'] ?? 0);
        if ($monto <= 0) {
            $monto = (float) ($cab['no_integra_neto'] ?? 0) + (float) ($cab['operaciones_exentas'] ?? 0);
        }

        return LibroIvaDigitalFormatoSupport::registroImportacionServicio([
            'tipo_comprobante' => 1,
            'descripcion' => '',
            'identificacion_comprobante' => $identificacion,
            'fecha_operacion' => $fecha,
            'monto_moneda_original' => $monto,
            'codigo_moneda' => (string) ($cab['codigo_moneda'] ?? 'PES'),
            'tipo_cambio' => (float) ($cab['tipo_cambio'] ?? 1),
            'cuit_prestador' => $cuit,
            'nif_prestador' => '',
            'nombre_prestador' => (string) ($cab['nombre_vendedor'] ?? ''),
            'alicuota_iva' => $alicuotaLid,
            'fecha_ingreso_impuesto' => $fecha,
            'monto_impuesto_ingresado' => $iva,
            'impuesto_computable' => $credito,
            'identificacion_pago' => '',
            'cuit_entidad_pago' => '0',
        ]);
    }

    /**
     * Solo aporta a IVA Simple crédito cuando hay impuesto (concepto 3 = importación servicios).
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}  $registro
     * @return array<string, mixed>|null
     */
    private function registroIvaSimpleImportacionServicio(array $registro): ?array
    {
        $cab = $registro['cabecera'] ?? [];
        $iva = 0.0;
        $neto = 0.0;
        $alicuotaLid = '0003';
        foreach ($registro['alicuotas'] ?? [] as $alicuota) {
            $iva += (float) ($alicuota['impuesto_liquidado'] ?? 0);
            $neto += (float) ($alicuota['neto_gravado'] ?? 0);
            $codigo = (string) ($alicuota['alicuota_iva'] ?? '');
            if ($codigo !== '' && $codigo !== '0003') {
                $alicuotaLid = $codigo;
            }
        }
        if ($iva <= 0.0001) {
            return null;
        }
        if ($neto <= 0) {
            $neto = (float) ($cab['importe_total'] ?? 0);
        }

        return [
            'cabecera' => [
                'tipo_comprobante' => '067',
                'operaciones_exentas' => 0.0,
                'no_integra_neto' => 0.0,
                'importe_total' => $neto + $iva,
            ],
            'alicuotas' => [[
                'neto_gravado' => $neto,
                'impuesto_liquidado' => $iva,
                'alicuota_iva' => $alicuotaLid,
                'concepto_iva_simple' => 3,
            ]],
            'iva_simple' => ['restitucion' => false],
        ];
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}  $registro
     * @return array{
     *     motivo: string,
     *     motivo_texto: string,
     *     origen: string,
     *     fecha: string,
     *     tipo_comprobante: string,
     *     punto_venta: int,
     *     numero_comprobante: int,
     *     codigo_documento: string,
     *     numero_identificacion: string,
     *     nombre_vendedor: string,
     *     importe_total: float,
     *     proveedor_codigo: string,
     *     tipo_abrev: string,
     *     letra: string
     * }
     */
    private function filaOmitido(
        array $registro,
        string $motivo,
        string $motivoTexto,
        string $origen,
        string $proveedorCodigo = '',
        string $tipoAbrev = '',
        string $letra = '',
    ): array {
        $cab = $registro['cabecera'] ?? [];

        return [
            'motivo' => $motivo,
            'motivo_texto' => $motivoTexto,
            'origen' => $origen,
            'fecha' => (string) ($cab['fecha'] ?? ''),
            'tipo_comprobante' => str_pad((string) ($cab['tipo_comprobante'] ?? ''), 3, '0', STR_PAD_LEFT),
            'punto_venta' => (int) ($cab['punto_venta'] ?? 0),
            'numero_comprobante' => (int) ($cab['numero_comprobante'] ?? 0),
            'codigo_documento' => (string) ($cab['codigo_documento'] ?? ''),
            'numero_identificacion' => (string) ($cab['numero_identificacion'] ?? ''),
            'nombre_vendedor' => (string) ($cab['nombre_vendedor'] ?? ''),
            'importe_total' => round((float) ($cab['importe_total'] ?? 0), 2),
            'proveedor_codigo' => $proveedorCodigo,
            'tipo_abrev' => $tipoAbrev,
            'letra' => strtoupper(substr(trim($letra), 0, 1)),
            'comprobante_id' => (int) ($registro['comprobante_id'] ?? 0),
        ];
    }

    private function claveCbte(array $registro): string
    {
        $cab = $registro['cabecera'] ?? [];

        return str_pad((string) ($cab['tipo_comprobante'] ?? ''), 3, '0', STR_PAD_LEFT)
            .'|'.(int) ($cab['punto_venta'] ?? 0)
            .'|'.(int) ($cab['numero_comprobante'] ?? 0)
            .'|'.preg_replace('/\D+/', '', (string) ($cab['numero_identificacion'] ?? ''));
    }

    private function queryCompras(int $empresaId, string $desde, string $hasta): Builder
    {
        return LibroIvaDigitalComprasAnitaArmadoSupport::restringirQueryTiposInformables(
            Comprobante_Proveedor::query()
                ->where('comprobante_proveedor.empresa_id', $empresaId)
                ->whereBetween('comprobante_proveedor.fechaiva', [$desde, $hasta])
                ->where('comprobante_proveedor.estado', '<>', ComprobanteProveedorEstados::ANULADO)
        );
    }

    private function claveErp(Comprobante_Proveedor $cp): string
    {
        $proveedor = str_pad(trim((string) ($cp->proveedores->codigo ?? '')), 6, '0', STR_PAD_LEFT);
        $tipo = strtoupper(substr(trim((string) ($cp->tipotransaccion_compras->abreviatura ?? '')), 0, 3));
        $letra = strtoupper(substr(trim((string) ($cp->letra ?: 'A')), 0, 1));

        if ($proveedor === '000000' || $tipo === '') {
            return '';
        }

        return LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural(
            $proveedor,
            $tipo,
            $letra,
            (int) $cp->sucursal,
            (int) $cp->numerocomprobante,
            (bool) ($cp->es_fce ?? false),
        );
    }

    /**
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}|null
     */
    private function armarRegistroCompra(
        Comprobante_Proveedor $cp,
        bool $prorrateoGlobal,
        bool $preferirFechaIva = false,
    ): ?array {
        $letra = strtoupper((string) ($cp->letra ?: 'A'));
        if (! LibroIvaDigitalComprasAnitaArmadoSupport::esTipoInformableIvaCompras(
            $cp->tipotransaccion_compras,
            $letra,
        )) {
            return null;
        }

        $codigoAfip = (string) ($cp->tipotransaccion_compras->codigoafip ?? '001');
        $tipoComprobante = LibroIvaDigitalMapeosSupport::tipoComprobanteCompras(
            $codigoAfip,
            $letra,
            (bool) ($cp->es_fce ?? false),
        );
        $puntoVenta = (int) $cp->sucursal;
        $numero = (int) $cp->numerocomprobante;

        $abreviaturaTipo = (string) ($cp->tipotransaccion_compras->abreviatura ?? '');
        $totales = LibroIvaDigitalConceptoIvacompraSupport::desglosarComprobante(
            $cp->comprobante_proveedor_conceptos,
            $letra,
            $abreviaturaTipo,
        );
        $vendedor = LibroIvaDigitalComprasCuitSupport::cuitYNombreVendedorErp(
            $cp->proveedores?->nroinscripcion,
            $cp->identificacion_proveedor_cuit,
            $cp->proveedor_documento_eventual,
            $cp->proveedores?->nombre,
            $cp->proveedor_nombre_eventual,
            $abreviaturaTipo,
        );
        $cuit = $vendedor['cuit'];
        $codigoMoneda = LibroIvaDigitalMapeosSupport::codigoMonedaAfip(
            $cp->monedas->codigo ?? null,
            $cp->monedas->nombre ?? null,
        );
        $fechaArchivo = LibroIvaDigitalComprasAnitaArmadoSupport::fechaArchivoCompras(
            $cp->fechacomprobante,
            $cp->fechaiva,
            $preferirFechaIva,
        );
        if ($fechaArchivo === null) {
            return null;
        }
        $coeficiente = LibroIvaDigitalComprasAnitaArmadoSupport::coeficienteDesdeErp(
            (int) ($cp->moneda_id ?? 1),
            $cp->cotizacion,
            (string) ($cp->fechaiva ?: $cp->fechacomprobante),
            $codigoMoneda,
        );
        $alicuotasOrigen = $totales['alicuotas'] ?? [];
        $totales = LibroIvaDigitalComprasImportesSupport::aplicarCoeficiente($totales, $coeficiente);

        $credito = $prorrateoGlobal ? 0.0 : (float) $totales['credito_computable'];

        $cabecera = [
            'fecha' => $fechaArchivo,
            'tipo_comprobante' => $tipoComprobante,
            'punto_venta' => $puntoVenta,
            'numero_comprobante' => $numero,
            'despacho_importacion' => '',
            'codigo_documento' => '80',
            'numero_identificacion' => $cuit !== '' ? $cuit : '0',
            'nombre_vendedor' => $vendedor['nombre'],
            'importe_total' => abs((float) $cp->total) * $coeficiente,
            'no_integra_neto' => $totales['no_integra'],
            'operaciones_exentas' => $totales['exento'],
            'percepciones_iva' => $totales['perc_iva'],
            'percepciones_nacionales' => $totales['perc_nacional'],
            'percepciones_iibb' => $totales['perc_iibb'],
            'percepciones_municipales' => $totales['perc_municipal'],
            'impuestos_internos' => $totales['imp_interno'],
            'codigo_moneda' => $codigoMoneda,
            'tipo_cambio' => LibroIvaDigitalMapeosSupport::tipoCambioArca(
                $codigoMoneda,
                (float) ($cp->cotizacion ?: 1),
            ),
            'cantidad_alicuotas' => $totales['cantidad_alicuotas'],
            'codigo_operacion' => ' ',
            'credito_fiscal_computable' => $credito,
            'otros_tributos' => $totales['otros'] ?? 0,
            'cuit_emisor_corredor' => '0',
            'denominacion_emisor_corredor' => '',
            'iva_comision' => 0,
        ];
        $cabecera = LibroIvaDigitalMapeosSupport::cabeceraImportesEnPesos($cabecera);

        $alicuotas = [];
        foreach ($totales['alicuotas'] as $row) {
            $alicuotas[] = [
                'tipo_comprobante' => $tipoComprobante,
                'punto_venta' => $puntoVenta,
                'numero_comprobante' => $numero,
                'codigo_documento' => '80',
                'numero_identificacion' => $cuit !== '' ? $cuit : '0',
                'neto_gravado' => $row['neto'],
                'alicuota_iva' => $row['codigo_lid'],
                'impuesto_liquidado' => $row['iva'],
                'concepto_iva_simple' => (int) ($row['concepto_iva_simple'] ?? 1),
                'tasa' => (float) ($row['tasa'] ?? 0),
            ];
        }

        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $cabecera,
            'alicuotas' => $alicuotas,
            'iva_importacion' => (float) ($totales['iva_importacion'] ?? 0),
            'tasa_iva_importacion' => (float) ($totales['tasa_iva_importacion'] ?? 21),
        ]);
        $registro['iva_importacion'] = (float) ($totales['iva_importacion'] ?? 0);
        $registro['tasa_iva_importacion'] = (float) ($totales['tasa_iva_importacion'] ?? 21);
        $registro = LibroIvaDigitalComprasImportesSupport::ajustarIvaConversionPesos(
            $registro,
            $alicuotasOrigen,
            $coeficiente,
        );
        $registro['comprobante_id'] = (int) $cp->id;
        $registro['iva_simple'] = [
            'restitucion' => LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoTipo($cp->tipotransaccion_compras),
            'abreviatura_tipo' => LibroIvaDigitalComprasAnitaArmadoSupport::normalizarAbreviaturaTipo(
                $abreviaturaTipo,
            ),
        ];

        return $registro;
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @param  list<array{concepto: int, importe: float}>  $conceptos
     */
    private function adjuntarConceptoIvaSimple(
        array &$registro,
        array $conceptos,
        string $letra,
        string $abreviaturaTipo = '',
    ): void {
        $codigoMoneda = LibroIvaDigitalMapeosSupport::codigoMonedaAfip(
            (string) ($registro['cabecera']['codigo_moneda'] ?? 'PES'),
            null,
        );
        $coeficiente = LibroIvaDigitalComprasAnitaArmadoSupport::coeficienteMoneda(
            $codigoMoneda,
            (float) ($registro['cabecera']['tipo_cambio'] ?? 1),
        );
        $alicuotas = LibroIvaDigitalComprasAnitaArmadoSupport::alicuotasIvaSimple(
            $conceptos,
            $letra,
            $coeficiente,
            $abreviaturaTipo,
        );
        $porLid = [];
        foreach ($alicuotas as $row) {
            $codigo = LibroIvaDigitalMapeosSupport::codigoAlicuotaLid((float) ($row['tasa'] ?? 0));
            $porLid[$codigo] = (int) ($row['concepto_iva_simple'] ?? 1);
        }
        foreach ($registro['alicuotas'] as $i => $alicuota) {
            $codigo = (string) ($alicuota['alicuota_iva'] ?? '');
            if (isset($porLid[$codigo])) {
                $registro['alicuotas'][$i]['concepto_iva_simple'] = $porLid[$codigo];
            }
        }
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @param  list<string>  $lineasCbte
     * @param  list<string>  $lineasAlicuotas
     * @param  list<array<string, mixed>>  $registros
     */
    private function acumularRegistro(
        array $registro,
        float $importeAbs,
        array &$lineasCbte,
        array &$lineasAlicuotas,
        array &$registros,
        int &$conteo,
        float &$totalImporte,
        float &$totalIva,
    ): void {
        $registros[] = $registro;
        $lineasCbte[] = LibroIvaDigitalFormatoSupport::registroComprasCbte($registro['cabecera']);
        foreach ($registro['alicuotas'] as $alicuota) {
            $lineasAlicuotas[] = LibroIvaDigitalFormatoSupport::registroComprasAlicuota($alicuota);
            $totalIva += (float) ($alicuota['impuesto_liquidado'] ?? 0);
        }
        $conteo++;
        $totalImporte += $importeAbs;
    }
}
