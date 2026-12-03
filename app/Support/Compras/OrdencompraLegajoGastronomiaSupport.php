<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Models\Configuracion\Arbolaprobacion_Movimiento;
use App\Models\Configuracion\Arbolaprobacion_OcTrigger;
use App\Models\Stock\Recepcion_Proveedor;
use App\Services\Compras\ComprobanteProveedorRecepcionesSupport;
use App\Services\Configuracion\ArbolaprobacionService;
use App\Support\Configuracion\ArbolAprobacionEnlaceSupport;
use App\Support\Configuracion\OcArbolTriggerCatalog;

/**
 * Circuito extra del legajo de Gastronomía (CC del árbol OC, sector GASTRONOMIA).
 */
final class OrdencompraLegajoGastronomiaSupport
{
    public const SECTOR_GASTRONOMIA = 'GASTRONOMIA';

    public const SECTOR_FINALIZADO = 'FINALIZADO';

    public const CIRCUITO_SECTOR = 'sector';

    /**
     * @return array{
     *     aplica: bool,
     *     arbol_id: int,
     *     centrocosto_id: int,
     *     sector_disparo_id: int,
     *     sector_destino_id: int
     * }
     */
    public static function circuitoDeEmpresa(int $empresaId): array
    {
        static $cache = [];
        $vacio = [
            'aplica' => false,
            'arbol_id' => 0,
            'centrocosto_id' => 0,
            'sector_disparo_id' => 0,
            'sector_destino_id' => 0,
        ];
        if ($empresaId <= 0) {
            return $vacio;
        }
        if (array_key_exists($empresaId, $cache)) {
            return $cache[$empresaId];
        }

        $arbol = app(ArbolaprobacionService::class)->arbolOrdencompraActivoParaEmpresa($empresaId);
        if (! $arbol) {
            return $cache[$empresaId] = $vacio;
        }

        $ccId = (int) ($arbol->oc_sector_cambio_centrocosto_id ?? 0);
        if ($ccId <= 0) {
            return $cache[$empresaId] = $vacio;
        }

        $disparoId = (int) ($arbol->oc_sector_disparo_aprobacion_id ?? 0);
        if ($disparoId <= 0) {
            $disparoId = OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(self::SECTOR_GASTRONOMIA);
        }

        $destinoId = (int) ($arbol->oc_sector_destino_aprobacion_id ?? 0);
        if ($destinoId <= 0) {
            $destinoId = OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(
                OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_CUENTAS_A_PAGAR
            );
        }

        return $cache[$empresaId] = [
            'aplica' => $disparoId > 0,
            'arbol_id' => (int) $arbol->id,
            'centrocosto_id' => $ccId,
            'sector_disparo_id' => $disparoId,
            'sector_destino_id' => $destinoId,
        ];
    }

    public static function requiereCircuito(?Ordencompra $oc): bool
    {
        if (! $oc || ! $oc->id) {
            return false;
        }
        $circuito = self::circuitoDeEmpresa((int) ($oc->empresa_id ?? 0));
        if (! $circuito['aplica']) {
            return false;
        }

        return (int) ($oc->centrocosto_id ?? 0) === $circuito['centrocosto_id'];
    }

    public static function esSectorGastronomia(int $sectorId): bool
    {
        return $sectorId > 0 && $sectorId === self::sectorGastronomiaId();
    }

    public static function sectorGastronomiaId(): int
    {
        return OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(self::SECTOR_GASTRONOMIA);
    }

    public static function sectorFinalizadoId(): int
    {
        return OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(self::SECTOR_FINALIZADO);
    }

    public static function esSectorFinalizado(int $sectorId): bool
    {
        return $sectorId > 0 && $sectorId === self::sectorFinalizadoId();
    }

    /** @return list<int> */
    public static function centrocostoIdsCircuito(): array
    {
        $ids = \App\Models\Configuracion\Arbolaprobacion::query()
            ->where('oc_sector_cambio_centrocosto_id', '>', 0)
            ->pluck('oc_sector_cambio_centrocosto_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        if ($ids !== []) {
            return $ids;
        }
        $cc85 = (int) (\App\Models\Contable\Centrocosto::query()->where('codigo', '85')->value('id') ?? 0);

        return $cc85 > 0 ? [$cc85] : [];
    }

    public static function diasEnUbicacion(?\DateTimeInterface $desde, ?\DateTimeInterface $ahora = null): int
    {
        if ($desde === null) {
            return 0;
        }
        $fin = $ahora ?? now();

        return max(0, (int) $desde->diff($fin)->days);
    }

    public static function enlaceVencido(?\DateTimeInterface $fechaEnvio, ?int $dias = null, ?\DateTimeInterface $ahora = null): bool
    {
        if ($fechaEnvio === null) {
            return false;
        }
        $plazo = $dias ?? (int) config('compras.legajo.link_dias_vencimiento', 3);
        if ($plazo <= 0) {
            return false;
        }
        $limite = \Carbon\Carbon::instance($fechaEnvio)->addDays($plazo);
        $ref = $ahora ? \Carbon\Carbon::instance($ahora) : now();

        return $ref->greaterThan($limite);
    }

    public static function sectorPagosId(): int
    {
        return OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(
            OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_PAGOS
        );
    }

    public static function esSectorPagos(int $sectorId): bool
    {
        return $sectorId > 0 && $sectorId === self::sectorPagosId();
    }

    public static function tieneFacturaCargada(?Ordencompra $oc): bool
    {
        if (! $oc || ! $oc->id) {
            return false;
        }

        return Comprobante_Proveedor::query()
            ->where('ordencompra_id', (int) $oc->id)
            ->where(function ($q) {
                $q->whereNull('estado')
                    ->orWhere('estado', '!=', ComprobanteProveedorEstados::ANULADO);
            })
            ->exists();
    }

    /**
     * @param  bool|null  $tieneFacturaCargada
     * @param  bool|null  $tienePendientesCarga  Si hay FC/NC nuevas sin cargar, no mandar a Pagos.
     */
    public static function puedeMostrarEnviarPagos(
        ?Ordencompra $oc,
        ?bool $tieneFacturaCargada = null,
        ?bool $tienePendientesCarga = null
    ): bool {
        if (! $oc || ! $oc->id) {
            return false;
        }
        $sectorId = (int) ($oc->sector_legajocompra_id ?? 0);
        if (! OrdencompraEnvioCuentasAPagarGateSupport::esSectorCuentasAPagar($sectorId)) {
            return false;
        }
        if (self::sectorPagosId() <= 0) {
            return false;
        }
        $cargada = $tieneFacturaCargada ?? self::tieneFacturaCargada($oc);
        if (! $cargada) {
            return false;
        }
        $pendientes = $tienePendientesCarga;
        if ($pendientes === null) {
            $pendientes = OrdencompraEnvioCuentasAPagarGateSupport::documentosPendientesCarga($oc) !== [];
        }

        return ! $pendientes;
    }

    public static function puedeDevolverACuentasAPagar(?Ordencompra $oc): bool
    {
        if (! $oc || ! $oc->id) {
            return false;
        }
        $sectorId = (int) ($oc->sector_legajocompra_id ?? 0);

        return self::esSectorPagos($sectorId)
            && OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(
                OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_CUENTAS_A_PAGAR
            ) > 0;
    }

    public static function puedeDevolverACompras(?Ordencompra $oc): bool
    {
        if (! $oc || ! $oc->id) {
            return false;
        }
        $sectorId = (int) ($oc->sector_legajocompra_id ?? 0);
        $sectorComprasOk = OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(
            OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_COMPRAS
        ) > 0;
        if (! $sectorComprasOk) {
            return false;
        }
        if (OrdencompraEnvioCuentasAPagarGateSupport::esSectorCuentasAPagar($sectorId)) {
            return true;
        }
        // Desde Pagos: se puede volver directo a Compras (p. ej. COM faltantes).
        if (self::esSectorPagos($sectorId)) {
            return true;
        }

        return false;
    }

    public static function puedeFinalizar(?Ordencompra $oc): bool
    {
        if (! $oc || ! $oc->id) {
            return false;
        }
        $sectorId = (int) ($oc->sector_legajocompra_id ?? 0);

        return self::esSectorPagos($sectorId) && self::sectorFinalizadoId() > 0;
    }

    /** Sectores disponibles para el combo de cambio (FINALIZADO se usa solo desde el botón). */
    public static function sectoresParaCambio(): \Illuminate\Support\Collection
    {
        return \App\Models\Compras\Sector_Legajocompra::query()
            ->orderBy('nombre')
            ->get()
            ->filter(fn ($s) => ! self::esSectorFinalizado((int) $s->id))
            ->values();
    }

    /**
     * @param  list<string>  $estadosCronologicosDesc  Más reciente primero.
     */
    public static function autorizacionCompletaDesdeEstados(array $estadosCronologicosDesc): bool
    {
        $pendiente = self::nombreEstado('P');
        $aprobado = self::nombreEstado('A');
        $rechazado = self::nombreEstado('R');

        foreach ($estadosCronologicosDesc as $estado) {
            $e = (string) $estado;
            if ($e === $pendiente) {
                return false;
            }
            if ($e === $aprobado) {
                return true;
            }
            if ($e === $rechazado) {
                return false;
            }
        }

        return false;
    }

    public static function autorizacionCompleta(int $ordencompraId): bool
    {
        return self::autorizacionCompletaDesdeEstados(self::estadosCircuitoSector($ordencompraId));
    }

    public static function tienePendiente(int $ordencompraId): bool
    {
        $pendiente = self::nombreEstado('P');
        foreach (self::estadosCircuitoSector($ordencompraId) as $estado) {
            if ($estado === $pendiente) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function erroresEnvioCuentasAPagar(Ordencompra $oc): array
    {
        if (! self::requiereCircuito($oc)) {
            return [];
        }

        $sectorActual = (int) ($oc->sector_legajocompra_id ?? 0);
        $enGastronomia = self::esSectorGastronomia($sectorActual)
            || (self::circuitoDeEmpresa((int) ($oc->empresa_id ?? 0))['sector_disparo_id'] === $sectorActual);

        if ($enGastronomia && self::autorizacionCompleta((int) $oc->id)) {
            return [];
        }

        return [
            'Este legajo es de Gastronomía: debe enviarse al referente y quedar autorizado antes de Cuentas a pagar.',
        ];
    }

    /**
     * True si el sector destino es el de disparo del circuito Gastronomía de la OC.
     */
    public static function esSectorDisparoGastronomia(?Ordencompra $oc, int $sectorDestinoId): bool
    {
        if (! $oc || $sectorDestinoId <= 0 || ! self::requiereCircuito($oc)) {
            return false;
        }
        $circuito = self::circuitoDeEmpresa((int) ($oc->empresa_id ?? 0));
        $disparoId = (int) ($circuito['sector_disparo_id'] ?? 0);
        if ($disparoId <= 0) {
            $disparoId = self::sectorGastronomiaId();
        }

        return $disparoId > 0 && $disparoId === $sectorDestinoId;
    }

    /**
     * Mismos controles de paquete FC/COM/contrato que el envío directo Compras → CxP
     * ({@see OrdencompraEnvioCuentasAPagarGateSupport::evaluar}), más el circuito de sector.
     *
     * @param  bool  $desdeCambiarSector  Permite reenviar el circuito aunque el legajo ya esté
     *                                    en Gastronomía / CxP / Pagos (acción manual «Cambiar sector»).
     * @return list<string>
     */
    public static function erroresEnvioGastronomia(Ordencompra $oc, bool $desdeCambiarSector = false): array
    {
        if (! self::requiereCircuito($oc)) {
            return ['Esta orden de compra no corresponde al circuito de Gastronomía.'];
        }
        $circuito = self::circuitoDeEmpresa((int) ($oc->empresa_id ?? 0));
        $sectorActual = (int) ($oc->sector_legajocompra_id ?? 0);
        if (! $desdeCambiarSector) {
            if ($circuito['sector_disparo_id'] > 0 && $sectorActual === $circuito['sector_disparo_id']) {
                return ['El legajo ya está en Gastronomía.'];
            }
            if (OrdencompraEnvioCuentasAPagarGateSupport::esSectorCuentasAPagar($sectorActual)) {
                return ['El legajo ya está en Cuentas a pagar.'];
            }
            if (self::esSectorPagos($sectorActual)) {
                return ['El legajo ya está en Pagos.'];
            }
        }
        if (self::esSectorFinalizado($sectorActual)) {
            return ['El legajo ya está finalizado.'];
        }

        // Mismo paquete que Compras → CxP (factura, COM, contrato, retención).
        $gate = OrdencompraEnvioCuentasAPagarGateSupport::evaluar($oc);
        if ($gate['ok']) {
            return [];
        }

        return array_values(array_map(
            static fn (string $error): string => self::adaptarMensajePaqueteParaGastronomia($error),
            $gate['errores']
        ));
    }

    /**
     * Los textos del gate hablan de CxP; al reutilizarlos en Gastronomía se adapta el destino.
     */
    public static function adaptarMensajePaqueteParaGastronomia(string $error): string
    {
        $out = str_replace(
            [
                'antes de enviarlo a Cuentas a pagar',
                'antes de enviarlo a Cuentas a Pagar',
            ],
            'antes de enviarlo a Gastronomía',
            $error
        );

        return str_replace(
            [
                'para enviar algo a Cuentas a pagar',
                'para enviar algo a Cuentas a Pagar',
            ],
            'para enviar algo a Gastronomía',
            $out
        );
    }

    public static function puedeMostrarEnviar(?Ordencompra $oc): bool
    {
        if (! self::requiereCircuito($oc)) {
            return false;
        }
        $errores = self::erroresEnvioGastronomia($oc);

        return $errores === [];
    }

    /**
     * @param  bool|null  $tienePendientesCarga  Si viene informado, no consulta pendientes (bandeja hidratada).
     * @param  bool|null  $todasFacturasCargadasEnErp  Si viene informado, no reconsulta el ERP (bandeja hidratada).
     */
    public static function puedeMostrarEnviarCuentasAPagar(
        ?Ordencompra $oc,
        ?bool $tienePendientesCarga = null,
        ?bool $todasFacturasCargadasEnErp = null,
    ): bool {
        if (! $oc || ! $oc->id) {
            return false;
        }
        $sectorId = (int) ($oc->sector_legajocompra_id ?? 0);
        if (OrdencompraEnvioCuentasAPagarGateSupport::esSectorCuentasAPagar($sectorId)) {
            return false;
        }
        if (self::esSectorFinalizado($sectorId)) {
            return false;
        }
        // OC anual: desde Pagos se reenvía a CxP cuando hay FC/NC nuevas aún no cargadas.
        if (self::esSectorPagos($sectorId)) {
            $tienePendientes = $tienePendientesCarga;
            if ($tienePendientes === null) {
                $tienePendientes = OrdencompraEnvioCuentasAPagarGateSupport::documentosPendientesCarga($oc) !== [];
            }
            if (! $tienePendientes) {
                return false;
            }
        }

        if ($tienePendientesCarga !== true) {
            $todasEnErp = $todasFacturasCargadasEnErp;
            if ($todasEnErp === null) {
                $todasEnErp = OrdencompraEnvioCuentasAPagarGateSupport::todasLasFacturasYaCargadasEnErp($oc);
            }
            if ($todasEnErp) {
                return false;
            }
        }

        return OrdencompraEnvioCuentasAPagarGateSupport::sectorIdPorNombre(
            OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_CUENTAS_A_PAGAR
        ) > 0;
    }

    /**
     * @return array{
     *     cabecera: array<string, mixed>,
     *     factura: array<string, mixed>|null,
     *     ordencompra: array<string, mixed>,
     *     recepciones: list<array<string, mixed>>,
     *     url_pdf_oc: string|null,
     *     importe_total_con_iva: float|null
     * }
     */
    public static function paqueteParaPortal(Ordencompra $oc, ?string $hash = null): array
    {
        $oc->loadMissing([
            'empresas:id,nombre',
            'proveedores:id,codigo,nombre',
            'centrocostos:id,codigo,nombre',
            'usuarios:id,nombre',
            'requisiciones:id,numerorequisicion,creousuario_id',
            'requisiciones.usuarios:id,nombre',
            'ordencompra_articulos.articulos:id,sku,descripcion',
        ]);

        $hash = trim((string) $hash);
        $ocId = (int) $oc->id;
        $urlPdfOc = null;
        if ($hash !== '') {
            $urlPdfOc = route('visualizar_oc_pdf_legajo_ordencompra', [
                'id' => $ocId,
                'hash' => $hash,
            ]).'?inline=1';
        }

        $precargas = OrdencompraEnvioCuentasAPagarGateSupport::precargasConPdfDelLegajo($oc);
        $comprobantes = [];
        foreach ($precargas as $pre) {
            $urlPdf = null;
            if ($hash !== '') {
                $urlPdf = route('visualizar_factura_legajo_ordencompra', [
                    'id' => $ocId,
                    'hash' => $hash,
                ]).'?inline=1&precarga='.(int) $pre->id;
            }
            $comprobantes[] = self::resumenComprobante($pre, $urlPdf);
        }
        $comprobantes = self::ordenarComprobantesPortal($comprobantes);

        $recepciones = self::resumenRecepciones($ocId, $hash !== '' ? $hash : null);
        $importeCom = self::sumaImporteRecepciones($recepciones);
        $provisionPorPrecarga = self::provisionRecepcionPorPrecarga(
            array_map(static fn (array $c): int => (int) ($c['id'] ?? 0), $comprobantes),
            $recepciones
        );

        // Cada FC sin total usable toma solo la provisión de SU(S) COM asignada(s),
        // no la suma de todas las recepciones del legajo.
        $algunoDesdeRecepcion = false;
        foreach ($comprobantes as $i => $comp) {
            $precargaId = (int) ($comp['id'] ?? 0);
            $exigeCom = ! empty($comp['exige_com'])
                || OrdencompraLegajoDocumentoTipoSupport::exigeCom((string) ($comp['tipo'] ?? 'FC'));
            $sinTotal = $comp['total'] === null || empty($comp['total']);
            // total 0.0 también es "sin total usable" en precargas pendientes.
            if (! $sinTotal && (float) $comp['total'] <= 0.00001 && empty($comp['importes_desde_recepcion'])) {
                $sinTotal = true;
            }
            if (! $exigeCom || ! $sinTotal) {
                continue;
            }
            $importePropio = (float) ($provisionPorPrecarga[$precargaId] ?? 0);
            if ($importePropio <= 0) {
                continue;
            }
            $comprobantes[$i] = self::aplicarImportesDesdeRecepcion($comp, $importePropio);
            $algunoDesdeRecepcion = true;
        }

        // Compat: "factura" = FC principal (o el primero si no hay FC) para totales / vistas viejas.
        $factura = self::elegirComprobantePrincipal($comprobantes);
        $facturaConTotalUsable = is_array($factura)
            && empty($factura['importes_desde_recepcion'])
            && $factura['total'] !== null
            && (float) $factura['total'] > 0.00001;

        $subtotalOc = self::subtotalItemsOc($oc);
        $importesDesdeRecepcion = $algunoDesdeRecepcion
            || (is_array($factura) && ! empty($factura['importes_desde_recepcion']));

        // Total cabecera: suma de lo que se muestra por comprobante (cada uno con su COM si aplica).
        $sumaComprobantes = 0.0;
        $tieneComprobanteConImporte = false;
        foreach ($comprobantes as $comp) {
            if ($comp['total'] === null) {
                continue;
            }
            $sumaComprobantes += (float) $comp['total'];
            $tieneComprobanteConImporte = true;
        }
        $sumaComprobantes = round($sumaComprobantes, 2);

        if ($tieneComprobanteConImporte && $sumaComprobantes > 0) {
            $importeTotal = $sumaComprobantes;
        } elseif ($importeCom > 0) {
            $importeTotal = $importeCom;
        } else {
            $importeTotal = $subtotalOc;
        }

        $notaLegajo = trim((string) ($oc->nota_legajo ?? ''));

        return [
            'cabecera' => [
                'numero_oc' => (string) ($oc->numeroordencompra ?? ''),
                'proveedor' => (string) (optional($oc->proveedores)->nombre ?? '—'),
                'empresa' => (string) (optional($oc->empresas)->nombre ?? '—'),
                'centrocosto' => trim(
                    (string) (optional($oc->centrocostos)->codigo ?? '').' - '.
                    (string) (optional($oc->centrocostos)->nombre ?? '')
                ) ?: '—',
                'estado_badge' => 'GASTRONOMÍA — PENDIENTE DE AUTORIZAR',
                'importe_total_con_iva' => $importeTotal,
                'importe_total_label' => self::etiquetaImporteTotalCabecera($comprobantes, $importesDesdeRecepcion),
                'importes_desde_recepcion' => $importesDesdeRecepcion,
            ],
            'factura' => $factura,
            'comprobantes' => $comprobantes,
            'nota_legajo' => $notaLegajo !== '' ? $notaLegajo : null,
            'ordencompra' => self::resumenOrdencompra($oc, $subtotalOc, $urlPdfOc),
            'recepciones' => $recepciones,
            'url_pdf_oc' => $urlPdfOc,
            'importe_total_con_iva' => $importeTotal,
        ];
    }

    /**
     * Datos extra para el mail del árbol cuando es circuito legajo Gastronomía.
     *
     * @return array<string, mixed>
     */
    public static function extrasMailLegajo(Ordencompra $oc, float $montoItems = 0.0, string $monedaAbrev = ''): array
    {
        if (! self::requiereCircuito($oc)) {
            return ['es_legajo_gastronomia' => false];
        }

        $oc->loadMissing(['proveedores:id,nombre', 'centrocostos:id,codigo,nombre']);
        $paquete = self::paqueteParaPortal($oc);
        $totalFactura = null;
        $facturaPkg = is_array($paquete['factura'] ?? null) ? $paquete['factura'] : null;
        if ($facturaPkg && $facturaPkg['total'] !== null) {
            $totalFactura = (float) $facturaPkg['total'];
        }
        $importeCom = self::sumaImporteRecepciones($paquete['recepciones'] ?? []);
        $alertaDesdeRecepcion = ! empty($paquete['cabecera']['importes_desde_recepcion']);
        $alertaImporte = isset($paquete['cabecera']['importe_total_con_iva'])
            ? (float) $paquete['cabecera']['importe_total_con_iva']
            : ($totalFactura !== null
                ? $totalFactura
                : ($importeCom > 0 ? $importeCom : $montoItems));

        return [
            'es_legajo_gastronomia' => true,
            'proveedor_nombre' => (string) (optional($oc->proveedores)->nombre ?? '—'),
            'centrocosto_corto' => trim((string) (optional($oc->centrocostos)->nombre ?? 'Gastronomía')) ?: 'Gastronomía',
            'monto_items' => $montoItems,
            'moneda_abrev_items' => $monedaAbrev,
            'total_factura' => $totalFactura,
            'total_factura_fmt' => $totalFactura !== null
                ? number_format($totalFactura, 2, ',', '.')
                : null,
            'total_recepcion' => $alertaDesdeRecepcion ? $importeCom : null,
            'total_recepcion_fmt' => $alertaDesdeRecepcion
                ? number_format($importeCom, 2, ',', '.')
                : null,
            'alerta_importe' => $alertaImporte,
            'alerta_importe_fmt' => number_format($alertaImporte, 2, ',', '.'),
            'alerta_con_iva' => $totalFactura !== null,
            'alerta_desde_recepcion' => $alertaDesdeRecepcion,
        ];
    }

    public static function hashVisualizarValido(int $ordencompraId, string $hash): bool
    {
        $hash = ArbolAprobacionEnlaceSupport::normalizarHashRecibido($hash);
        if ($ordencompraId <= 0 || $hash === '') {
            return false;
        }

        $movimientos = Arbolaprobacion_Movimiento::query()
            ->where('ordencompra_id', $ordencompraId)
            ->whereNotNull('hashvisualizar')
            ->get(['hashvisualizar']);

        foreach ($movimientos as $mov) {
            if (ArbolAprobacionEnlaceSupport::hashesCoinciden($hash, (string) $mov->hashvisualizar)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function estadosCircuitoSector(int $ordencompraId): array
    {
        if ($ordencompraId <= 0) {
            return [];
        }

        $triggerIds = Arbolaprobacion_OcTrigger::query()
            ->where('evento', OcArbolTriggerCatalog::EVENTO_CAMBIO_SECTOR)
            ->pluck('id')
            ->all();

        $query = Arbolaprobacion_Movimiento::query()
            ->where('ordencompra_id', $ordencompraId)
            ->where(function ($q) use ($triggerIds) {
                $q->where('circuito_oc', self::CIRCUITO_SECTOR);
                if ($triggerIds !== []) {
                    $q->orWhereIn('arbolaprobacion_oc_trigger_id', $triggerIds);
                }
            })
            ->orderByDesc('id');

        return $query->pluck('estado')->map(fn ($e) => (string) $e)->all();
    }

    private static function nombreEstado(string $valor): string
    {
        $idx = array_search($valor, array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'), true);

        return $idx === false
            ? $valor
            : (string) Arbolaprobacion_Movimiento::$enumEstado[$idx]['nombre'];
    }

    /**
     * @return array<string, mixed>
     */
    private static function resumenComprobante(Precarga_Comprobante_Proveedor $factura, ?string $urlPdf): array
    {
        $tipo = OrdencompraLegajoDocumentoTipoSupport::desdePrecarga($factura);
        $abrev = strtoupper(trim((string) ($factura->tipotransaccion_compras->abreviatura ?? '')));
        $suc = ltrim((string) ($factura->sucursal ?? ''), '0');
        $nro = ltrim((string) ($factura->numerocomprobante ?? ''), '0');
        $numeroCorto = trim($suc.'-'.$nro, '-');
        $prefijo = OrdencompraLegajoDocumentoTipoSupport::prefijoNumero($tipo);
        $numero = $numeroCorto !== ''
            ? $prefijo.' '.$numeroCorto
            : ('Precarga #'.$factura->id);

        $tieneTotalUsable = ComprobanteProveedorPrecargaTotalSupport::precargaTieneTotalUsable($factura);
        $neto = $tieneTotalUsable && $factura->subtotal !== null ? (float) $factura->subtotal : null;
        $total = $tieneTotalUsable && $factura->total !== null ? (float) $factura->total : null;
        $iva = null;
        $ivaLabel = 'IVA';
        if ($neto !== null && $total !== null && abs($total) >= abs($neto)) {
            $iva = round($total - $neto, 2);
            if (abs($neto) > 0.0001) {
                $alicuota = round((abs($iva) / abs($neto)) * 100);
                if ($alicuota > 0) {
                    $ivaLabel = 'IVA '.$alicuota.'%';
                }
            }
        }

        $cuit = trim((string) ($factura->identificacion_proveedor_cuit ?? ''));
        $totalLabel = match (OrdencompraLegajoDocumentoTipoSupport::etiquetaCorta($tipo)) {
            'NC' => 'Total nota de crédito',
            'ND' => 'Total nota de débito',
            'REC' => 'Total recibo',
            default => 'Total factura',
        };

        return [
            'id' => (int) $factura->id,
            'tipo' => $tipo,
            'tipo_abrev' => $abrev !== '' ? $abrev : OrdencompraLegajoDocumentoTipoSupport::etiquetaCorta($tipo),
            'tipo_titulo' => OrdencompraLegajoDocumentoTipoSupport::etiquetaTitulo($tipo),
            'exige_com' => OrdencompraLegajoDocumentoTipoSupport::exigeCom($tipo),
            'numero' => $numero,
            'fecha' => $factura->fechafactura?->format('d/m/Y'),
            'cuit' => $cuit !== '' ? $cuit : null,
            'neto' => $neto,
            'iva' => $iva,
            'iva_label' => $ivaLabel,
            'total' => $total,
            'total_label' => $totalLabel,
            'url_pdf' => $urlPdf,
            'importes_desde_recepcion' => false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $comprobantes
     * @return list<array<string, mixed>>
     */
    private static function ordenarComprobantesPortal(array $comprobantes): array
    {
        usort($comprobantes, static function (array $a, array $b): int {
            $pa = OrdencompraLegajoDocumentoTipoSupport::prioridadCarga((string) ($a['tipo'] ?? 'FC'));
            $pb = OrdencompraLegajoDocumentoTipoSupport::prioridadCarga((string) ($b['tipo'] ?? 'FC'));
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        return array_values($comprobantes);
    }

    /**
     * @param  list<array<string, mixed>>  $comprobantes
     * @return array<string, mixed>|null
     */
    private static function elegirComprobantePrincipal(array $comprobantes): ?array
    {
        if ($comprobantes === []) {
            return null;
        }
        foreach ($comprobantes as $comp) {
            if (OrdencompraLegajoDocumentoTipoSupport::exigeCom((string) ($comp['tipo'] ?? 'FC'))) {
                return $comp;
            }
        }

        return $comprobantes[0];
    }

    /**
     * Precarga de legajo suele venir en $0 hasta CxP: mostrar provisión COM (neto sin IVA).
     *
     * @param  array<string, mixed>  $resumen
     * @return array<string, mixed>
     */
    private static function aplicarImportesDesdeRecepcion(array $resumen, float $importeCom): array
    {
        $importeCom = round($importeCom, 2);
        $resumen['neto'] = $importeCom;
        $resumen['iva'] = null;
        $resumen['iva_label'] = 'IVA (pendiente de carga)';
        $resumen['total'] = $importeCom;
        $resumen['total_label'] = 'Total (provisión COM)';
        $resumen['importes_desde_recepcion'] = true;

        return $resumen;
    }

    /**
     * @param  list<array<string, mixed>>  $comprobantes
     */
    private static function etiquetaImporteTotalCabecera(array $comprobantes, bool $hayDesdeRecepcion): string
    {
        if (! $hayDesdeRecepcion) {
            return 'IMPORTE TOTAL (CON IVA)';
        }
        $conTotalPropio = 0;
        $desdeRecepcion = 0;
        foreach ($comprobantes as $comp) {
            if ($comp['total'] === null) {
                continue;
            }
            if (! empty($comp['importes_desde_recepcion'])) {
                $desdeRecepcion++;
            } else {
                $conTotalPropio++;
            }
        }
        if ($conTotalPropio > 0 && $desdeRecepcion > 0) {
            return 'IMPORTE TOTAL (FACTURAS DEL LEGAJO)';
        }

        return 'IMPORTE TOTAL (DESDE RECEPCIÓN, SIN IVA)';
    }

    /**
     * Provisión COM por precarga (solo recepciones asignadas a esa factura del legajo).
     *
     * @param  list<int>  $precargaIds
     * @param  list<array<string, mixed>>  $recepciones
     * @return array<int, float> precarga_id => importe
     */
    private static function provisionRecepcionPorPrecarga(array $precargaIds, array $recepciones): array
    {
        $precargaIds = array_values(array_unique(array_filter(array_map('intval', $precargaIds))));
        if ($precargaIds === []) {
            return [];
        }

        $provisionPorRecepcion = [];
        foreach ($recepciones as $rec) {
            $rid = (int) ($rec['id'] ?? 0);
            if ($rid > 0) {
                $provisionPorRecepcion[$rid] = (float) ($rec['importe_provision'] ?? 0);
            }
        }
        if ($provisionPorRecepcion === []) {
            return [];
        }

        if (! \Illuminate\Support\Facades\Schema::hasTable('precarga_comprobante_proveedor_recepcion')) {
            return [];
        }

        $links = \Illuminate\Support\Facades\DB::table('precarga_comprobante_proveedor_recepcion')
            ->whereIn('precarga_comprobante_proveedor_id', $precargaIds)
            ->get(['precarga_comprobante_proveedor_id', 'recepcion_proveedor_id']);

        $out = [];
        foreach ($links as $link) {
            $pid = (int) $link->precarga_comprobante_proveedor_id;
            $rid = (int) $link->recepcion_proveedor_id;
            $out[$pid] = round(($out[$pid] ?? 0) + (float) ($provisionPorRecepcion[$rid] ?? 0), 2);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function resumenOrdencompra(Ordencompra $oc, float $subtotal, ?string $urlPdfOc): array
    {
        $req = $oc->requisiciones;
        $reqLabel = null;
        if ($req) {
            $reqNro = (string) ($req->numerorequisicion ?? $req->id);
            $reqUser = trim((string) (optional($req->usuarios)->nombre ?? ''));
            $reqLabel = $reqUser !== '' ? $reqNro.' — '.$reqUser : $reqNro;
        }

        $itemResumen = null;
        $articulos = $oc->ordencompra_articulos ?? collect();
        if ($articulos->isNotEmpty()) {
            $primero = $articulos->first();
            $desc = trim((string) (optional($primero->articulos)->descripcion ?? $primero->detalle ?? ''));
            $cant = (float) ($primero->cantidad ?? 0);
            $itemResumen = $desc !== ''
                ? ($desc.' — '.number_format($cant, 2, ',', '.').' u.')
                : null;
            if ($articulos->count() > 1) {
                $itemResumen = ($itemResumen ?? 'Ítems').' (+'.($articulos->count() - 1).' más)';
            }
        }

        return [
            'numero' => 'OC '.((string) ($oc->numeroordencompra ?? $oc->id)),
            'fecha' => $oc->fecha ? date('d/m/Y', strtotime((string) $oc->fecha)) : null,
            'solicitante' => self::nombreSolicitanteOc($oc),
            'requisicion' => $reqLabel,
            'detalle' => trim((string) ($oc->detalle ?? '')) !== '' ? (string) $oc->detalle : null,
            'item_resumen' => $itemResumen,
            'subtotal' => $subtotal,
            'url_pdf' => $urlPdfOc,
        ];
    }

    private static function nombreSolicitanteOc(Ordencompra $oc): string
    {
        $nombre = trim((string) (optional($oc->usuarios)->nombre ?? ''));
        if (OrdencompraUiConfigSupport::solicitanteEditable()) {
            $elegido = trim((string) (optional($oc->solicitantes)->nombre ?? ''));
            if ($elegido !== '') {
                $nombre = $elegido;
            }
        }

        return $nombre !== '' ? $nombre : '—';
    }

    private static function subtotalItemsOc(Ordencompra $oc): float
    {
        $suma = 0.0;
        foreach ($oc->ordencompra_articulos ?? [] as $linea) {
            $suma += (float) ($linea->cantidad ?? 0) * (float) ($linea->precio ?? 0);
        }

        return round($suma, 2);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function resumenRecepciones(int $ordencompraId, ?string $hash = null): array
    {
        if ($ordencompraId <= 0) {
            return [];
        }

        $recepciones = Recepcion_Proveedor::query()
            ->with([
                'creousuarios:id,nombre',
                'monedas:id,abreviatura',
                'recepcion_proveedor_articulos:id,recepcion_proveedor_id,cantidad,cantidad_oc,precio,descuento,moneda_id,cotizacion',
            ])
            ->where('ordencompra_id', $ordencompraId)
            ->where('tipo', Recepcion_Proveedor::TIPO_RECEPCION)
            ->where('estado', '!=', Recepcion_Proveedor::ESTADO_ANULADA)
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        if ($recepciones->isNotEmpty()) {
            $recepciones = app(ComprobanteProveedorRecepcionesSupport::class)
                ->enriquecerConImporteProvision($recepciones);
        }

        $hash = trim((string) $hash);
        $filas = [];
        foreach ($recepciones as $rec) {
            $diferencias = [];
            if ($rec->fl_diferencia_cantidad) {
                $diferencias[] = 'Cantidad';
            }
            if ($rec->fl_precio_diferencia) {
                $diferencias[] = 'Precio';
            }
            if ($rec->fl_articulo_extra) {
                $diferencias[] = 'Artículo extra';
            }
            if ($rec->fl_faltante_oc) {
                $diferencias[] = 'Faltante OC';
            }
            $resumen = trim((string) ($rec->resumen_diferencias ?? ''));
            $numero = self::etiquetaCom($rec);
            $urlPdf = null;
            if ($hash !== '') {
                $urlPdf = route('visualizar_com_legajo_ordencompra', [
                    'id' => $ordencompraId,
                    'hash' => $hash,
                    'recepcion' => (int) $rec->id,
                ]).'?inline=1';
            }

            $cantOc = 0.0;
            $cantRec = 0.0;
            foreach ($rec->recepcion_proveedor_articulos as $linea) {
                $cantOc += (float) ($linea->cantidad_oc ?? 0);
                $cantRec += (float) ($linea->cantidad ?? 0);
            }

            $filas[] = [
                'id' => (int) $rec->id,
                'numero' => $numero,
                'fecha' => $rec->fecha?->format('d/m/Y'),
                'estado' => (string) $rec->estado,
                'usuario' => (string) (optional($rec->creousuarios)->nombre ?? '—'),
                'cantidad_oc' => $cantOc,
                'cantidad_recibida' => $cantRec,
                'importe_provision' => round((float) ($rec->importe_provision_com ?? 0), 2),
                'diferencias' => $diferencias,
                'resumen_diferencias' => $resumen !== '' ? $resumen : null,
                'sin_diferencias' => $diferencias === [] && $resumen === '',
                'url_pdf' => $urlPdf,
            ];
        }

        return $filas;
    }

    /**
     * @param  list<array<string, mixed>>  $recepciones
     */
    private static function sumaImporteRecepciones(array $recepciones): float
    {
        $suma = 0.0;
        foreach ($recepciones as $rec) {
            $suma += (float) ($rec['importe_provision'] ?? 0);
        }

        return round($suma, 2);
    }

    private static function etiquetaCom(Recepcion_Proveedor $rec): string
    {
        $anitaTipo = trim((string) ($rec->anita_tipo ?? ''));
        $anitaLetra = trim((string) ($rec->anita_letra ?? ''));
        $anitaSuc = ltrim((string) ($rec->anita_sucursal ?? ''), '0');
        $anitaNro = ltrim((string) ($rec->anita_nro ?? ''), '0');
        if ($anitaNro !== '') {
            $pref = $anitaTipo !== '' ? $anitaTipo : 'COM';
            $medio = trim($anitaLetra.' '.$anitaSuc, ' ');
            if ($medio !== '') {
                return $pref.' '.$medio.'-'.$anitaNro;
            }

            return $pref.' '.$anitaNro;
        }

        $nro = $rec->numerorecepcion ?: $rec->id;

        return 'COM #'.$nro;
    }
}
