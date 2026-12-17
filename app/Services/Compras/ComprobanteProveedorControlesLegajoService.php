<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Ordencompra;
use App\Models\Stock\Recepcion_Proveedor;
use App\Services\Stock\RecepcionProveedorCambioCotizacionService;
use App\Services\Stock\TransferenciaMercaderiaTitoRecalculoService;
use Illuminate\Support\Facades\Log;
use App\Models\Compras\Precarga_Comprobante_Proveedor_Recepcion;
use App\Support\Compras\ComprobanteProveedorConceptoIvaTipos;
use App\Support\Compras\ComprobanteProveedorControlesConfigSupport;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Compras\ComprobanteProveedorAnticipoPctSupport;
use App\Support\Compras\ComprobanteProveedorDiferenciaCambioSupport;
use App\Support\Compras\ComprobanteProveedorFlujoOcComFacSupport;
use App\Support\Compras\OrdencompraLegajoDocumentoTipoSupport;
use App\Support\Compras\ComprobanteProveedorImporteComparacionComSupport;
use App\Support\Compras\ComprobanteProveedorLineasFacturaSupport;
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ComprobanteProveedorImporteYaFacturadoLegajoSupport;
use App\Support\Compras\ComprobanteProveedorCupoNcLegajoSupport;
use App\Support\Compras\ComprobanteProveedorReservaComLegajoSupport;
use App\Support\Compras\ComprobanteProveedorToleranciaImporteSupport;
use App\Support\Compras\OrdencompraContratoRutaFacturaSupport;
use App\Support\Compras\OrdencompraEnvioCuentasAPagarGateSupport;
use App\Support\Compras\PrecargaComprobanteEstados;
use Illuminate\Support\Facades\Schema;

/**
 * Controles de negocio al cargar factura de proveedor vinculada a legajo (OC + COM).
 *
 * @phpstan-type ResultadoControles array{
 *     ok: bool,
 *     avisos: list<string>,
 *     errores: list<string>,
 *     cotizaciones_actualizadas: list<int>,
 *     devolvio_compras: bool,
 *     recepcion_ids_efectivos: list<int>
 * }
 */
class ComprobanteProveedorControlesLegajoService
{
    private const EPS_COTIZACION = 0.0000005;

    public function __construct(
        private ComprobanteProveedorRecepcionesSupport $recepcionesSupport,
        private RecepcionProveedorCambioCotizacionService $cambioCotizacionService,
        private TransferenciaMercaderiaTitoRecalculoService $titoRecalculoService,
        private OrdencompraDevolverAComprasNotificacionService $devolverCompras,
        private ComprobanteProveedorComLegajoResolucionService $comLegajoResolucion,
        private ComprobanteProveedorMatchLineasService $matchLineas,
    ) {}

    /**
     * @param  list<int|string>  $recepcionIds
     * @param  iterable<object>  $conceptos
     * @param  iterable<int, mixed>|null  $lineasFactura
     * @return ResultadoControles
     */
    public function validarYAplicar(
        ?Ordencompra $ordencompra,
        string $modoCarga,
        array $recepcionIds,
        float $cotizacionFactura,
        int $monedaId,
        string $fechaComprobanteYmd,
        string $letra,
        ?int $condicionivaProveedorId,
        float $total,
        float $subtotal,
        iterable $conceptos,
        ?int $excluirComprobanteId = null,
        bool $estricto = true,
        ?iterable $lineasFactura = null,
        ?string $tipoDocumento = null,
        ?int $precargaIdActual = null,
    ): array {
        $resultado = [
            'ok' => true,
            'avisos' => [],
            'errores' => [],
            'cotizaciones_actualizadas' => [],
            'devolvio_compras' => false,
            'recepcion_ids_efectivos' => [],
            // En modo no estricto la diferencia de importe solo deja un aviso; esta bandera permite
            // que el paso previo a contabilizar la haga cumplir sin parsear el texto del aviso.
            'diferencia_importe' => false,
            'diferencia_importe_detalle' => null,
            'bloquear_pago' => false,
            'bloquear_pago_motivo' => null,
        ];

        if (! $ordencompra) {
            return $resultado;
        }

        if ($precargaIdActual !== null && $precargaIdActual > 0) {
            $estadoPre = \App\Models\Compras\Precarga_Comprobante_Proveedor::query()
                ->whereKey($precargaIdActual)
                ->value('estado');
            if (PrecargaComprobanteEstados::esPendienteEntrega($estadoPre)) {
                $resultado['ok'] = false;
                $resultado['errores'][] = 'La factura está marcada como pendiente de entrega. Compras debe liberarla y asignar COM antes de contabilizarla.';

                return $resultado;
            }
        }

        $cfgControles = ComprobanteProveedorControlesConfigSupport::paraEmpresa((int) $ordencompra->empresa_id);
        if (! $cfgControles['activo']) {
            // Controles de legajo desactivados en configuración de la empresa.
            return $resultado;
        }

        $tieneComDisponibles = $this->tieneComDisponiblesEnLegajo($ordencompra, $excluirComprobanteId);
        $politica = ComprobanteProveedorFlujoOcComFacSupport::resolverPolitica(
            $ordencompra,
            $tieneComDisponibles,
            $fechaComprobanteYmd,
            $tipoDocumento
        );

        if ($politica['sin_com_por_tipo'] ?? false) {
            // NC/ND u otro tipo sin COM: no conservar ids de recepción del form (modo gasto).
            $resultado['recepcion_ids_efectivos'] = [];
            $idsIgnorados = collect($recepcionIds)
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->isNotEmpty();
            if ($idsIgnorados) {
                $resultado['avisos'][] = 'El tipo de comprobante no usa recepción COM: se ignoró la selección de COM del legajo.';
            }
            $this->validarImputacionContratoSinRecepcion($resultado, $politica, $ordencompra, $conceptos);

            return $resultado;
        }

        if ($politica['bloquea_sin_com']) {
            $resultado['ok'] = false;
            $resultado['errores'][] = ComprobanteProveedorFlujoOcComFacSupport::mensajeBloqueaSinCom($politica);

            return $resultado;
        }

        if ($politica['debe_asignar_com'] && $modoCarga !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            $resultado['ok'] = false;
            $resultado['errores'][] = ComprobanteProveedorFlujoOcComFacSupport::mensajeDebeAsignarCom($politica);

            return $resultado;
        }

        if ($politica['contrato_vigente']
            && ! ($politica['contrato_requiere_recepcion'] ?? true)
            && $modoCarga === ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            $resultado['ok'] = false;
            $resultado['errores'][] = 'El contrato vigente de esta OC no requiere recepción: use el modo «Gasto sin recepción».';

            return $resultado;
        }

        if ($politica['permite_factura_anticipada']
            && $modoCarga === ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            $resultado['ok'] = false;
            $resultado['errores'][] = 'OC anticipada sin COM: use el modo «Factura contra orden de compra» (factura anticipada). '
                .'Luego podrá facturar contra la recepción cuando las COM coincidan.';

            return $resultado;
        }

        if (($politica['es_anticipada'] ?? false)
            && $modoCarga === ComprobanteProveedorModoCarga::ASIGNA_RECEPCION
            && ! ComprobanteProveedorFlujoOcComFacSupport::permiteAsignarComEnLegajoAnticipado(
                $ordencompra,
                $excluirComprobanteId
            )) {
            $resultado['ok'] = false;
            $resultado['errores'][] = ComprobanteProveedorFlujoOcComFacSupport::mensajeBloqueaComPrimeraAnticipada();

            return $resultado;
        }

        if ($modoCarga !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            $this->validarImputacionContratoSinRecepcion($resultado, $politica, $ordencompra, $conceptos);

            if (($politica['es_anticipada'] ?? false)
                && ($politica['permite_factura_anticipada'] ?? false)) {
                $hintMoneda = ComprobanteProveedorAnticipoPctSupport::avisoCotizacionAnticipoSinCom(
                    $ordencompra,
                    $monedaId,
                );
                if ($hintMoneda !== null) {
                    $resultado['avisos'][] = $hintMoneda;
                }

                // Tope / % vs total OC (neto+IVA): no sumar percepciones de la factura.
                $importeTopeOc = (float) ComprobanteProveedorImporteComparacionComSupport::importeParaCompararConTotalOc(
                    $total,
                    $conceptos,
                )['importe'];

                $analisisAnticipo = ComprobanteProveedorAnticipoPctSupport::analizar(
                    $ordencompra,
                    $modoCarga,
                    $importeTopeOc,
                    $excluirComprobanteId,
                    $monedaId,
                    $cotizacionFactura,
                    $fechaComprobanteYmd,
                );
                foreach ($analisisAnticipo['errores'] as $errAnticipo) {
                    $resultado['ok'] = false;
                    $resultado['errores'][] = $errAnticipo;
                }
                foreach ($analisisAnticipo['avisos'] as $avisoAnticipo) {
                    $resultado['avisos'][] = $avisoAnticipo;
                }
                if ($analisisAnticipo['requiere_aprobacion']) {
                    $resultado['anticipo_desvio'] = $analisisAnticipo;
                }

                $tope = ComprobanteProveedorAnticipoPctSupport::controlarTopeTotalOc(
                    $ordencompra,
                    $importeTopeOc,
                    $excluirComprobanteId,
                    $monedaId,
                    $cotizacionFactura,
                    $fechaComprobanteYmd,
                );
                if (! $tope['ok'] && $tope['error']) {
                    $resultado['ok'] = false;
                    $resultado['errores'][] = $tope['error'];
                }
            }

            return $resultado;
        }

        $ids = collect($recepcionIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        // Solo auto-asignar si el circuito exige COM. En anticipada_elige_modo
        // (debe_asignar_com=false) el operador elige: no marcar COM por importe.
        if ($ids->isEmpty() && ($politica['debe_asignar_com'] ?? false)) {
            $auto = $this->comLegajoResolucion->autoAsignarPrimeraPorImporteNeto(
                $ordencompra,
                $letra,
                $condicionivaProveedorId,
                $total,
                $subtotal,
                $conceptos,
                $excluirComprobanteId,
                $monedaId,
                $cotizacionFactura,
                $fechaComprobanteYmd,
            );
            if ($auto['ids'] !== []) {
                $ids = collect($auto['ids']);
                if (! empty($auto['aviso'])) {
                    $resultado['avisos'][] = (string) $auto['aviso'];
                }
                if (! empty($auto['ordencompra_id']) && (int) $ordencompra->id !== (int) $auto['ordencompra_id']) {
                    // Mantener OC del form; solo aviso.
                    $resultado['avisos'][] = 'COM auto-asignada pertenece a OC #'.$auto['ordencompra_id'].'.';
                }
            } elseif (! empty($auto['aviso'])) {
                $resultado['ok'] = false;
                $resultado['errores'][] = (string) $auto['aviso'];

                return $resultado;
            }
        }

        if ($ids->isEmpty()) {
            $resultado['ok'] = false;
            $resultado['errores'][] = 'Debe seleccionar al menos una recepción COM para asociar a la factura del legajo.';

            return $resultado;
        }

        $resultado['recepcion_ids_efectivos'] = $ids->all();

        $recepciones = Recepcion_Proveedor::query()
            ->whereIn('id', $ids->all())
            ->get();

        if ($recepciones->count() !== $ids->count()) {
            $resultado['ok'] = false;
            $resultado['errores'][] = 'Una o más recepciones seleccionadas no existen.';

            return $resultado;
        }

        $incluirIi = ComprobanteProveedorImporteComparacionComSupport::provisionIncluyeImpuestoInterno($recepciones);
        $importeMeta = ComprobanteProveedorImporteComparacionComSupport::importeParaCompararConRecepcion(
            $letra,
            $condicionivaProveedorId,
            $total,
            $subtotal,
            $conceptos,
            $incluirIi,
        );
        $importeFactura = (float) $importeMeta['importe'];

        $recepciones = $this->recepcionesSupport->enriquecerConImporteEnMonedaFactura(
            $recepciones,
            $monedaId,
            $cotizacionFactura,
            $fechaComprobanteYmd,
        );

        $toleranciaPct = ComprobanteProveedorToleranciaImporteSupport::porcentajeDesdeOc($ordencompra);
        $ocAnticipada = ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($ordencompra);
        $yaPorComSeleccion = ComprobanteProveedorImporteYaFacturadoLegajoSupport::sumarAnticipadasSinComAPorRecepcion(
            ComprobanteProveedorImporteYaFacturadoLegajoSupport::importePorRecepcion(
                $ids->all(),
                $excluirComprobanteId,
                $monedaId,
                $cotizacionFactura,
                $fechaComprobanteYmd,
            ),
            (int) $ordencompra->id,
            $ocAnticipada,
            $excluirComprobanteId,
            $monedaId,
            $cotizacionFactura,
            $fechaComprobanteYmd,
        );
        $this->validarReservaComOtrasFacturas(
            $resultado,
            $ordencompra,
            $ids->all(),
            $recepciones,
            $importeFactura,
            $toleranciaPct,
            $yaPorComSeleccion,
            $excluirComprobanteId,
            $precargaIdActual,
            $estricto,
        );
        if (! $resultado['ok']) {
            return $resultado;
        }

        if ($ocAnticipada) {
            // Misma base que el total OC (neto+IVA): no el neto COM ni el total con percepciones.
            $importeTopeOc = (float) ComprobanteProveedorImporteComparacionComSupport::importeParaCompararConTotalOc(
                $total,
                $conceptos,
            )['importe'];
            $topeOc = ComprobanteProveedorAnticipoPctSupport::controlarTopeTotalOc(
                $ordencompra,
                $importeTopeOc,
                $excluirComprobanteId,
                $monedaId,
                $cotizacionFactura,
                $fechaComprobanteYmd,
            );
            if (! $topeOc['ok'] && $topeOc['error']) {
                $resultado['ok'] = false;
                $resultado['errores'][] = $topeOc['error'];

                return $resultado;
            }
            $residual = ComprobanteProveedorAnticipoPctSupport::residualTrasAnticipo(
                $ordencompra,
                $excluirComprobanteId,
            );
            $resultado['avisos'][] = sprintf(
                'OC anticipada: residual contractual tras anticipo ≈ $%s (total OC − anticipo aplicado).',
                number_format($residual, 2, ',', '.')
            );
        }

        $detalle = $this->detalleDiferenciaImporteVsProvisionCom(
            $ordencompra,
            $ids->all(),
            $recepciones,
            $importeFactura,
            (string) $importeMeta['etiqueta'],
            $ocAnticipada,
            $monedaId,
            $cotizacionFactura,
            $fechaComprobanteYmd,
            $excluirComprobanteId,
        );

        if ($detalle !== null) {
            $resultado['diferencia_importe'] = true;
            $resultado['diferencia_importe_detalle'] = $detalle;
            if (! $estricto) {
                // Generación de borrador / PDF+IA: no bloquear ni devolver a Compras.
                $resultado['avisos'][] = $detalle.' Revise la COM asignada antes de contabilizar.';

                return $resultado;
            }

            // Política SAP: la factura entra a la contabilidad pero nace retenida para pago.
            if (ComprobanteProveedorToleranciaImporteSupport::bloqueaPagoEnLugarDeDevolver($ordencompra)) {
                $resultado['bloquear_pago'] = true;
                $resultado['bloquear_pago_motivo'] = $detalle;
                $resultado['avisos'][] = $detalle
                    .' La factura se carga pero queda BLOQUEADA PARA PAGO: ninguna propuesta la va a tomar '
                    .'hasta que se libere explícitamente.';

                return $resultado;
            }

            $this->devolverCompras->devolver(
                (int) $ordencompra->id,
                'Diferencia de importe factura vs recepción fuera de tolerancia',
                $detalle,
            );
            $resultado['ok'] = false;
            $resultado['devolvio_compras'] = true;
            $resultado['errores'][] = $detalle.' El legajo fue devuelto a COMPRAS y se notificó por correo.';

            return $resultado;
        }

        $match = $this->matchLineas->validar(
            $ordencompra,
            $ids->all(),
            $this->resolverLineasFacturaParaMatch($lineasFactura, $excluirComprobanteId),
            $estricto,
            (int) ($ordencompra->proveedor_id ?? 0),
        );
        foreach ($match['avisos'] as $aviso) {
            $resultado['avisos'][] = $aviso;
        }
        foreach ($match['errores'] as $error) {
            $resultado['ok'] = false;
            $resultado['errores'][] = $error;
        }
        if (! $resultado['ok']) {
            return $resultado;
        }

        if (! ComprobanteProveedorCotizacionSupport::esMonedaExtranjera($monedaId)) {
            return $resultado;
        }

        $cotFactura = round($cotizacionFactura, 6);
        if ($cotFactura <= 0) {
            $resultado['ok'] = false;
            $resultado['errores'][] = 'La cotización de la factura debe ser mayor a cero.';

            return $resultado;
        }

        $mesFactura = substr($fechaComprobanteYmd, 0, 7);
        $distintas = $recepciones->filter(function (Recepcion_Proveedor $r) use ($cotFactura) {
            return abs((float) ($r->cotizacion ?: 1) - $cotFactura) > self::EPS_COTIZACION;
        });

        if ($distintas->isEmpty()) {
            return $resultado;
        }

        $empresaId = (int) ($ordencompra->empresa_id ?? 0);
        $cerradas = ComprobanteProveedorDiferenciaCambioSupport::recepcionesCerradasConOtroTc(
            $distintas,
            $cotFactura,
            $monedaId,
            $empresaId
        );
        $idsCerradas = array_map(static fn (array $fila) => (int) $fila['id'], $cerradas);

        if ($cerradas !== []) {
            $pct = ComprobanteProveedorDiferenciaCambioSupport::porcentajeMaximo($cerradas);
            $tolerancia = ComprobanteProveedorDiferenciaCambioSupport::toleranciaPct($empresaId);
            if (ComprobanteProveedorDiferenciaCambioSupport::requiereAprobacion($pct, $empresaId)) {
                $resultado['avisos'][] = sprintf(
                    'Recepción en período cerrado con TC distinto (desvío %s%%, tolerancia %s%%). La factura queda en borrador hasta que Contaduría la apruebe en Mis aprobaciones.',
                    number_format($pct, 2, ',', '.'),
                    number_format($tolerancia, 2, ',', '.')
                );
            } else {
                $resultado['avisos'][] = sprintf(
                    'Recepción en período cerrado con TC distinto (desvío %s%%). Al contabilizar se registra la diferencia de cambio en el mes de la factura, sin modificar la recepción.',
                    number_format($pct, 2, ',', '.')
                );
            }
        }

        $otroMes = $distintas->first(function (Recepcion_Proveedor $r) use ($mesFactura, $idsCerradas) {
            if (in_array((int) $r->id, $idsCerradas, true)) {
                return false;
            }
            $mesRec = $r->fecha ? $r->fecha->format('Y-m') : '';

            return $mesRec !== '' && $mesRec !== $mesFactura;
        });

        if ($otroMes) {
            $detalle = sprintf(
                'Cotización factura %s distinta de recepción #%s (cotización %s, fecha %s) en otro mes todavía abierto. Se puede alinear la recepción; si el período ya estuviera cerrado, la diferencia se contabiliza en el mes de la factura.',
                number_format($cotFactura, 4, ',', '.'),
                $otroMes->id,
                number_format((float) ($otroMes->cotizacion ?: 1), 4, ',', '.'),
                $otroMes->fecha ? $otroMes->fecha->format('d/m/Y') : '',
            );
            $resultado['avisos'][] = $detalle;
        }

        foreach ($distintas as $recepcion) {
            if (in_array((int) $recepcion->id, $idsCerradas, true)) {
                continue;
            }
            $this->cambioCotizacionService->cambiar((int) $recepcion->id, $cotFactura);
            $resultado['cotizaciones_actualizadas'][] = (int) $recepcion->id;
            $resultado['avisos'][] = sprintf(
                'Se actualizó la cotización de la recepción #%s a %s (misma del mes de la factura).',
                $recepcion->id,
                number_format($cotFactura, 4, ',', '.'),
            );
            $this->recalcularTraTitoSilencioso($resultado, $recepcion);
        }

        return $resultado;
    }

    /**
     * @param  array{ok: bool, avisos: list<string>, errores: list<string>}  $resultado
     */
    private function recalcularTraTitoSilencioso(array &$resultado, Recepcion_Proveedor $recepcion): void
    {
        try {
            $recalc = $this->titoRecalculoService->aplicarAutomaticoMesEnCurso((int) $recepcion->id);
        } catch (\Throwable $e) {
            Log::warning('TITO TRA: fallo recálculo automático al alinear cotización COM', [
                'recepcion_id' => (int) $recepcion->id,
                'error' => $e->getMessage(),
            ]);
            $resultado['avisos'][] = sprintf(
                'No se pudieron recalcular TRA TITO de la recepción #%s: %s',
                $recepcion->id,
                $e->getMessage()
            );

            return;
        }

        if (! ($recalc['aplicado'] ?? false) || (int) ($recalc['lineas_actualizadas'] ?? 0) <= 0) {
            return;
        }

        $resultado['avisos'][] = sprintf(
            'Se recalcularon %d TRA TITO del mes en curso de la recepción #%s.',
            (int) $recalc['lineas_actualizadas'],
            $recepcion->id
        );
    }

    /**
     * @param  list<int|string>  $recepcionIds
     * @return ResultadoControles
     */
    /**
     * Verdicto de importe factura vs provisión COM disponible. Sin efectos: no toca cotizaciones,
     * no devuelve el legajo y no notifica. Devuelve el detalle si está fuera de tolerancia, o null.
     *
     * Única fuente de verdad de la comparación: la usan tanto validarYAplicar como el control
     * previo a contabilizar, que no puede permitirse los efectos de validarYAplicar.
     *
     * @param  list<int>  $recepcionIds
     * @param  \Illuminate\Support\Collection<int, Recepcion_Proveedor>  $recepciones  ya enriquecidas en moneda de la factura
     */
    public function detalleDiferenciaImporteVsProvisionCom(
        Ordencompra $ordencompra,
        array $recepcionIds,
        $recepciones,
        float $importeFactura,
        string $etiquetaImporte,
        bool $ocAnticipada,
        int $monedaId,
        float $cotizacionFactura,
        string $fechaComprobanteYmd,
        ?int $excluirComprobanteId = null,
    ): ?string {
        $importeComFactura = round((float) $recepciones->sum(
            fn ($r) => (float) ($r->importe_provision_com_factura ?? $r->importe_provision_com ?? 0)
        ), 2);
        $importeComMe = round((float) $recepciones->sum(
            fn ($r) => (float) ($r->importe_provision_com ?? 0)
        ), 2);

        // Provisión COM − FC en esas COM; si OC anticipada, también − anticipadas sin COM.
        // No restar FC del legajo vinculadas a otras COM (Telefónica).
        $yaFacturado = ComprobanteProveedorImporteYaFacturadoLegajoSupport::sumarComparableParaProvisionCom(
            $recepcionIds,
            (int) $ordencompra->id,
            $ocAnticipada,
            $excluirComprobanteId,
            $monedaId,
            $cotizacionFactura,
            $fechaComprobanteYmd,
        );
        $importeComDisponible = ComprobanteProveedorImporteYaFacturadoLegajoSupport::provisionDisponible(
            $importeComFactura,
            (float) $yaFacturado['importe'],
        );

        $politica = ComprobanteProveedorToleranciaImporteSupport::politicaDesdeOc($ordencompra);
        $sentido = ComprobanteProveedorToleranciaImporteSupport::sentidoFueraDePolitica(
            $importeFactura,
            $importeComDisponible,
            $politica
        );
        if ($sentido === ComprobanteProveedorToleranciaImporteSupport::SENTIDO_EXCESO) {
            $resumenNc = ComprobanteProveedorCupoNcLegajoSupport::resumenNcDelLegajo($ordencompra);
            $cupoNc = (float) $resumenNc['cupo'];
            $ncSinImporte = (int) $resumenNc['nc_sin_importe'] > 0;
            if ($cupoNc > 0.00001 || $ncSinImporte) {
                $exceso = ComprobanteProveedorCupoNcLegajoSupport::excesoSobreProvision(
                    $importeFactura,
                    $importeComDisponible
                );
                $cupoEfectivo = ComprobanteProveedorCupoNcLegajoSupport::cupoEfectivoParaExceso(
                    $cupoNc,
                    $ncSinImporte,
                    $exceso
                );
                $aplicado = ComprobanteProveedorCupoNcLegajoSupport::aplicarCupo($exceso, $cupoEfectivo)['aplicado'];
                // Misma base que NC vinculada a COM: provisión disponible = COM + cupo.
                $provisionEfectiva = round($importeComDisponible + $aplicado, 2);
                $sentido = ComprobanteProveedorToleranciaImporteSupport::sentidoFueraDePolitica(
                    $importeFactura,
                    $provisionEfectiva,
                    $politica
                );
            }
        }
        if ($sentido === null) {
            return null;
        }

        $detalleYa = ((int) $yaFacturado['cantidad'] > 0)
            ? sprintf(
                ' (COM %s − ya facturado %s)',
                number_format($importeComFactura, 2, ',', '.'),
                number_format((float) $yaFacturado['importe'], 2, ',', '.')
            )
            : '';

        return sprintf(
            'Importe factura (%s) %s vs provisión COM disponible %s%s%s: %s. Límite configurado para ese caso: %s (centro de costo de la OC).',
            $etiquetaImporte,
            number_format($importeFactura, 2, ',', '.'),
            number_format($importeComDisponible, 2, ',', '.'),
            $detalleYa,
            abs($importeComMe - $importeComFactura) > 0.05
                ? ' (ME origen '.number_format($importeComMe, 2, ',', '.').')'
                : '',
            ComprobanteProveedorToleranciaImporteSupport::etiquetaSentido($sentido),
            ComprobanteProveedorToleranciaImporteSupport::limiteConfigurado($politica, $sentido),
        );
    }

    /**
     * Control de importe para el paso previo a contabilizar: arma el contexto desde el comprobante
     * ya guardado y delega en el verdicto sin efectos. No dispara auto-asignación ni devoluciones.
     *
     * @param  list<int>  $recepcionIds
     */
    public function detalleDiferenciaImporteDeComprobante(
        Comprobante_Proveedor $comprobante,
        array $recepcionIds,
    ): ?string {
        $comprobante->loadMissing(['ordencompras', 'proveedores', 'comprobante_proveedor_conceptos.concepto_ivacompras']);
        $ordencompra = $comprobante->ordencompras;
        $recepcionIds = array_values(array_unique(array_filter(array_map('intval', $recepcionIds), fn (int $id) => $id > 0)));
        if (! $ordencompra || $recepcionIds === []) {
            return null;
        }

        if (! ComprobanteProveedorControlesConfigSupport::paraEmpresa((int) $ordencompra->empresa_id)['activo']) {
            return null;
        }

        $recepciones = Recepcion_Proveedor::query()->whereIn('id', $recepcionIds)->get();
        if ($recepciones->count() !== count($recepcionIds)) {
            return null;
        }

        $monedaId = (int) ($comprobante->moneda_id ?? 1);
        $cotizacion = (float) ($comprobante->cotizacion ?? 1);
        $fechaYmd = $comprobante->fechacomprobante?->format('Y-m-d') ?? now()->format('Y-m-d');

        $importeMeta = ComprobanteProveedorImporteComparacionComSupport::importeParaCompararConRecepcion(
            (string) ($comprobante->letra ?? ''),
            $comprobante->proveedores?->condicioniva_id !== null
                ? (int) $comprobante->proveedores->condicioniva_id
                : null,
            (float) ($comprobante->total ?? 0),
            (float) ($comprobante->subtotal ?? 0),
            $comprobante->comprobante_proveedor_conceptos,
            ComprobanteProveedorImporteComparacionComSupport::provisionIncluyeImpuestoInterno($recepciones),
        );

        return $this->detalleDiferenciaImporteVsProvisionCom(
            $ordencompra,
            $recepcionIds,
            $this->recepcionesSupport->enriquecerConImporteEnMonedaFactura($recepciones, $monedaId, $cotizacion, $fechaYmd),
            (float) $importeMeta['importe'],
            (string) $importeMeta['etiqueta'],
            ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($ordencompra),
            $monedaId,
            $cotizacion,
            $fechaYmd,
            (int) $comprobante->id,
        );
    }

    public function validarComprobante(
        Comprobante_Proveedor $comprobante,
        array $recepcionIds,
        bool $estricto = true,
    ): array {
        $comprobante->loadMissing([
            'ordencompras',
            'proveedores',
            'tipotransaccion_compras',
            'comprobante_proveedor_conceptos.concepto_ivacompras',
        ]);

        return $this->validarYAplicar(
            $comprobante->ordencompras,
            (string) ($comprobante->modo_carga ?? ''),
            $recepcionIds,
            (float) ($comprobante->cotizacion ?? 1),
            (int) ($comprobante->moneda_id ?? 1),
            $comprobante->fechacomprobante?->format('Y-m-d') ?? now()->format('Y-m-d'),
            (string) ($comprobante->letra ?? ''),
            $comprobante->proveedores?->condicioniva_id !== null
                ? (int) $comprobante->proveedores->condicioniva_id
                : null,
            (float) ($comprobante->total ?? 0),
            (float) ($comprobante->subtotal ?? 0),
            $comprobante->comprobante_proveedor_conceptos,
            (int) $comprobante->id,
            $estricto,
            ComprobanteProveedorLineasFacturaSupport::desdeComprobante($comprobante),
            OrdencompraLegajoDocumentoTipoSupport::desdeComprobante($comprobante),
        );
    }

    /**
     * @param  iterable<int, mixed>|null  $lineasFactura
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function resolverLineasFacturaParaMatch(?iterable $lineasFactura, ?int $comprobanteId)
    {
        if ($lineasFactura !== null) {
            return ComprobanteProveedorLineasFacturaSupport::coleccionDesdeIterable($lineasFactura);
        }
        if ($comprobanteId && $comprobanteId > 0) {
            $cp = Comprobante_Proveedor::query()->find($comprobanteId);

            return ComprobanteProveedorLineasFacturaSupport::desdeComprobante($cp);
        }

        return collect();
    }

    /**
     * @param  array{ok: bool, avisos: list<string>, errores: list<string>}  $resultado
     * @param  array<string, mixed>  $politica
     * @param  iterable<object>  $conceptos
     */
    private function validarImputacionContratoSinRecepcion(
        array &$resultado,
        array $politica,
        Ordencompra $ordencompra,
        iterable $conceptos,
    ): void {
        if (! ($politica['contrato_vigente'] ?? false) || ($politica['contrato_requiere_recepcion'] ?? true)) {
            return;
        }

        $imputacion = (string) ($politica['contrato_imputacion'] ?? '');
        if ($imputacion === OrdencompraContratoRutaFacturaSupport::IMPUTACION_ARTICULOS) {
            $ordencompra->loadMissing(['ordencompra_articulos.articulos.articulo_cuentacontables']);
            if ($ordencompra->ordencompra_articulos->isEmpty()) {
                $resultado['ok'] = false;
                $resultado['errores'][] = 'El contrato imputa el neto con las cuentas de los artículos de la OC, '
                    .'pero la orden no tiene renglones. Cargue artículos o indique una cuenta en el contrato.';
            }

            return;
        }

        if ($imputacion !== OrdencompraContratoRutaFacturaSupport::IMPUTACION_MANUAL) {
            return;
        }

        $cuentaContratoId = OrdencompraContratoRutaFacturaSupport::cuentaManualId($ordencompra);
        if ($cuentaContratoId <= 0) {
            $resultado['ok'] = false;
            $resultado['errores'][] = 'El contrato imputa el neto con una cuenta del contrato, '
                .'pero la OC no tiene cuenta contable cargada. Edite el contrato e indique la cuenta a imputar.';

            return;
        }

        foreach ($conceptos as $linea) {
            $concepto = $linea->concepto_ivacompras ?? null;
            $tipo = (string) ($concepto->tipoconcepto ?? '');
            if (! ComprobanteProveedorConceptoIvaTipos::esNeto($tipo)) {
                continue;
            }
            $monto = round(abs((float) ($linea->monto ?? 0)), 2);
            if ($monto <= 0) {
                continue;
            }
            $cuentaId = OrdencompraContratoRutaFacturaSupport::cuentaDebeNetoManual(
                $ordencompra,
                (int) ($linea->cuentacontabledebe_id ?? 0)
            );
            if ($cuentaId <= 0) {
                $resultado['ok'] = false;
                $resultado['errores'][] = 'Falta la cuenta DEBE del neto en el concepto «'.($concepto->nombre ?? 'neto').'».';

                return;
            }
        }
    }

    /**
     * @param  array{ok: bool, avisos: list<string>, errores: list<string>}  $resultado
     * @param  list<int>  $recepcionIds
     * @param  \Illuminate\Support\Collection<int, Recepcion_Proveedor>  $recepciones
     * @param  array<int, float>  $yaPorComSeleccion
     */
    private function validarReservaComOtrasFacturas(
        array &$resultado,
        Ordencompra $ordencompra,
        array $recepcionIds,
        $recepciones,
        float $importeFactura,
        float $toleranciaPct,
        array $yaPorComSeleccion,
        ?int $excluirComprobanteId,
        ?int $precargaIdActual,
        bool $estricto,
    ): void {
        $comsParaMensaje = [];
        foreach ($recepciones as $rec) {
            $bruta = (float) (
                $rec->importe_provision_com_factura
                ?? $rec->importe_provision_com
                ?? 0
            );
            $comsParaMensaje[] = [
                'id' => (int) $rec->id,
                'numerorecepcion' => $rec->numerorecepcion ?? $rec->id,
                'provision' => ComprobanteProveedorImporteYaFacturadoLegajoSupport::provisionDisponible(
                    $bruta,
                    (float) ($yaPorComSeleccion[(int) $rec->id] ?? 0),
                ),
            ];
        }

        $mensajes = array_values(array_filter([
            ComprobanteProveedorReservaComLegajoSupport::mensajeExcesoComQueCubrenSolas(
                $importeFactura,
                $comsParaMensaje,
                $toleranciaPct,
            ),
        ]));

        // Otras FC del legajo pueden quedar pendientes sin COM (factura antes que mercadería).
        $pendientes = array_values(array_filter(
            OrdencompraEnvioCuentasAPagarGateSupport::documentosPendientesCarga($ordencompra),
            static fn (array $doc) => OrdencompraLegajoDocumentoTipoSupport::exigeCom((string) ($doc['tipo'] ?? 'FC'))
        ));

        if (Schema::hasTable('precarga_comprobante_proveedor_recepcion')) {
            $reservas = [];
            foreach ($pendientes as $doc) {
                $preId = (int) ($doc['precarga_id'] ?? 0);
                if ($preId <= 0) {
                    continue;
                }
                $reservas[$preId] = Precarga_Comprobante_Proveedor_Recepcion::query()
                    ->where('precarga_comprobante_proveedor_id', $preId)
                    ->pluck('recepcion_proveedor_id')
                    ->map(static fn ($id) => (int) $id)
                    ->filter(static fn (int $id) => $id > 0)
                    ->values()
                    ->all();
            }
            $mensajes[] = ComprobanteProveedorReservaComLegajoSupport::mensajeConflictoReservaBandeja(
                $recepcionIds,
                $reservas,
                $precargaIdActual,
            );
        }

        foreach (array_filter($mensajes) as $mensaje) {
            if ($estricto) {
                $resultado['ok'] = false;
                $resultado['errores'][] = $mensaje;
            } else {
                $resultado['avisos'][] = $mensaje;
            }
        }
    }

    private function tieneComDisponiblesEnLegajo(Ordencompra $ordencompra, ?int $excluirComprobanteId): bool
    {
        return $this->recepcionesSupport->listarDisponibles((int) $ordencompra->id, $excluirComprobanteId)->isNotEmpty();
    }
}
