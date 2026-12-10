@if (! ($facturaPdfSinEnvelope ?? false))
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    @include('exports.ventas.partials.formulariofactura_estilos')
</head>
<body>
@endif
@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Stock\ArticuloSumaKilosSupport;
    use App\Support\Ventas\ArticuloCantidadAKilosSupport;
    use App\Support\Ventas\FacturaPdfHojaRemitoSupport;
    use App\Support\Ventas\FacturaPdfPaginacionSupport;
    use App\Support\Ventas\RemitoPdfAgrupacionFerliSupport;

    $facturaPdfEsElBierzo = config('app.empresa') === 'EL BIERZO';
    $facturaPdfEsFerli = \App\Support\Configuracion\EntornoEmpresaSupport::esFerli();
    $facturaPdfEsInterformingExport = \App\Support\Ventas\InterformingFacturaExportacionPdfSupport::corresponde($venta);
    $esRinFerli = \App\Support\Ventas\FerliRinNumeracionSupport::esVentaRin($venta);
    $facturaPdfCeldaTotales = 'background-color: #e9ecef; border: 1px solid #dee2e6;';
    $facturaPdfPieCentroTieneTexto = ($letra === 'B') || $facturaPdfEsElBierzo || $facturaPdfEsFerli || $esRinFerli;
    if (empty($logoEmpresaDataUri)) {
        $logoEmpresaDat = EmpresaLogoArchivo::dataUriDesdeNombre($venta->puntoventas->empresas->nombre ?? null);
        $logoEmpresaDataUri = $logoEmpresaDat['uri'] ?? null;
    }
    if (empty($qrDataUri) && ! empty($output_file)) {
        $qrPath = public_path('storage/'.$output_file);
        if (is_file($qrPath)) {
            $qrDataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($qrPath));
        }
    }
    $qrDataUri = $qrDataUri ?? '';
    $facturaEsGastronomia = $venta->gastronomiaEmision !== null;
    $facturaEsEstacionamiento = $venta->estacionamientoEmision !== null;
    $facturaPdfRemitoDebajoCliente = ! $facturaEsGastronomia && ! $facturaEsEstacionamiento;
    if ($facturaEsGastronomia) {
        $lineaClienteFactura = \App\Support\Ventas\GastronomiaVentaDisplaySupport::nombreClientePie($venta);
    } else {
        $nombreSnapFactura = trim((string) ($venta->nombre ?? ''));
        $nombreMaestroFactura = trim((string) ($venta->clientes?->nombre ?? ''));
        $usaNombreReceptor = $nombreSnapFactura !== ''
            && strcasecmp($nombreSnapFactura, $nombreMaestroFactura) !== 0;
        $codigoClienteFactura = $usaNombreReceptor
            ? ''
            : trim((string) ($venta->clientes?->codigo ?? ''));
        $nombreClienteFactura = $usaNombreReceptor
            ? $nombreSnapFactura
            : ($nombreMaestroFactura !== '' ? $nombreMaestroFactura : $nombreSnapFactura);
        $lineaClienteFactura = $codigoClienteFactura !== '' && $nombreClienteFactura !== ''
            ? $codigoClienteFactura.' - '.$nombreClienteFactura
            : ($nombreClienteFactura !== '' ? $nombreClienteFactura : $codigoClienteFactura);
    }

    $itemsOrigen = array_values(is_array($tblItem) ? $tblItem : []);
    $facturaPdfEsLocal = \App\Support\Ventas\FacturacionLocal\FacturacionLocalPdfSupport::esVentaLocal($venta ?? null);
    // Factura Ferli mayorista: agrupa por SKU+combinación/color+precio (sin talles).
    // Facturación Local: una línea por ítem con talle visible.
    $itemsFactura = ($facturaPdfEsFerli && ! $facturaPdfEsLocal)
        ? RemitoPdfAgrupacionFerliSupport::agruparItemsFacturaPorSkuPrecio($itemsOrigen)
        : $itemsOrigen;
    // Artículos para convertir UN/CAJ→kg y para excluir flete (suma_kilos=false) de TOTALES.
    $articulosPorIdRemito = [];
    foreach ($venta->venta_emisiones ?? [] as $emisionArt) {
        if ($emisionArt->articulos) {
            $articulosPorIdRemito[(int) $emisionArt->articulo_id] = $emisionArt->articulos;
        }
    }
    foreach ($venta->remitos?->remito_articulos ?? [] as $lineaRemitoArt) {
        $aid = (int) ($lineaRemitoArt->articulo_id ?? 0);
        if ($aid > 0 && $lineaRemitoArt->articulos && ! isset($articulosPorIdRemito[$aid])) {
            $articulosPorIdRemito[$aid] = $lineaRemitoArt->articulos;
        }
    }
    $totalesDocumento = [
        'cantidad' => 0.0,
        'kilodescuento' => 0.0,
    ];
    foreach ($itemsFactura as $it) {
        if (! ArticuloSumaKilosSupport::itemSumaKilos($it, $articulosPorIdRemito)) {
            continue;
        }
        $totalesDocumento['cantidad'] += (float) ($it['cantidad'] ?? 0);
        $totalesDocumento['kilodescuento'] += (float) ($it['kilodescuento'] ?? 0);
    }
    $ivaContenido = 0.0;
    $impuestoInterno = 0.0;
    foreach ($conceptosTotales as $itemTotal) {
        if (strpos((string) ($itemTotal['concepto'] ?? ''), 'Iva') !== false) {
            $ivaContenido += (float) $itemTotal['importe'];
        }
        if (($itemTotal['concepto'] ?? '') === 'Impuesto Interno') {
            $impuestoInterno += (float) $itemTotal['importe'];
        }
    }
    $tipoPaginacion = $facturaPdfRemitoDebajoCliente ? 'admin' : 'pos';
    $paginasFactura = FacturaPdfPaginacionSupport::paginas($itemsFactura, $tipoPaginacion);
    $itemsRemito = $facturaPdfEsFerli
        ? RemitoPdfAgrupacionFerliSupport::agruparItems($itemsOrigen)
        : $itemsOrigen;
    $totalesRemito = [
        'cantidad' => 0.0,
        'kilodescuento' => 0.0,
    ];
    foreach ($itemsRemito as $itRem) {
        if (! ArticuloSumaKilosSupport::itemSumaKilos($itRem, $articulosPorIdRemito)) {
            continue;
        }
        $totalesRemito['cantidad'] += (float) ($itRem['cantidad'] ?? 0);
    }
    $paginasRemito = FacturaPdfPaginacionSupport::paginas(
        $itemsRemito,
        $facturaPdfEsFerli ? 'remito_ferli' : 'remito'
    );
    $mostrarHojaFactura = ! ($facturaPdfSoloHojaRemito ?? false);
    // FAE Interforming: solo hoja factura (sin remito), layout Anita.
    $mostrarHojaRemito = $facturaPdfEsInterformingExport || $esRinFerli
        ? false
        : FacturaPdfHojaRemitoSupport::mostrarParaVenta(
            $venta,
            (bool) ($facturaPdfOmitirHojaRemito ?? false),
            (bool) ($facturaPdfSoloHojaRemito ?? false),
            $facturaPdfEsElBierzo,
            $facturaPdfEsFerli
        );
    $interformingExport = $facturaPdfEsInterformingExport
        ? \App\Support\Ventas\InterformingFacturaExportacionPdfSupport::contextoVista($venta)
        : null;
    $valorAsegurado = \App\Support\Ventas\RemitoValorAseguradoSupport::desdeRemitoOItemsFactura(
        $venta->remitos?->remito_articulos,
        $itemsOrigen
    );
    $leyendasRemito = \App\Support\Ventas\RemitoFormularioLeyendaSupport::desdeVenta($venta);
    // Total kilos: UN/CAJ se convierten con peso (la cantidad impresa sigue en unidad de venta).
    $totalKilosRemito = ArticuloCantidadAKilosSupport::totalKilosDesdeItems(
        $itemsOrigen,
        $articulosPorIdRemito,
        (bool) $facturaPdfEsElBierzo
    );
    $totalBultosRemito = (float) ($venta->cantidadbulto ?? 0);
    $totalPiezasRemito = 0.0;
    foreach ($itemsFactura as $itRemitoTot) {
        $totalPiezasRemito += (float) ($itRemitoTot['pieza'] ?? 0);
        if ((float) ($venta->cantidadbulto ?? 0) <= 0.00001) {
            $totalBultosRemito += (float) ($itRemitoTot['caja'] ?? 0);
        }
    }
    if ($facturaPdfEsFerli) {
        $totalPiezasRemito = (float) ($totalesRemito['cantidad'] ?? 0);
        $totalKilosRemito = $totalPiezasRemito;
    }
    $facturaPdfLocalConDescuento = false;
    if ($facturaPdfEsLocal) {
        foreach ($itemsFactura as $itDtoLocal) {
            if ((float) ($itDtoLocal['descuento'] ?? 0) > 0.00001) {
                $facturaPdfLocalConDescuento = true;
                break;
            }
        }
    }
    $formaPagoLocal = $facturaPdfEsLocal
        ? \App\Support\Ventas\FacturacionLocal\FacturacionLocalPdfImpresionSupport::textoFormaPago((int) ($venta->id ?? 0))
        : '';
@endphp
<div id="area-pdf">
    @if ($esRinFerli)
        @include('exports.ventas.partials.formulariofactura_rin')
    @elseif ($mostrarHojaFactura)
        @php
            $hojasFacturaTotales = count($paginasFactura);
            $transporteAcumuladoFactura = 0.0;
        @endphp
        @foreach ($paginasFactura as $pagIdx => $itemsPagina)
            @php
                $esPrimera = $pagIdx === 0;
                $esUltima = $pagIdx === array_key_last($paginasFactura);
                $salto = ($facturaPdfSaltoAntes ?? false) || $pagIdx > 0;
                $transporteEntranteImporte = $transporteAcumuladoFactura;
                $importePaginaFactura = FacturaPdfPaginacionSupport::importeItems(
                    $itemsPagina,
                    (bool) $facturaPdfEsElBierzo
                );
                $transporteAcumuladoFactura = round($transporteAcumuladoFactura + $importePaginaFactura, 2);
            @endphp
            <div class="page factura-pagina {{ $salto ? 'salto-pagina' : '' }}">
                @if ($facturaPdfEsInterformingExport)
                    @include('exports.ventas.partials.formulariofactura_interforming_export', [
                        'itemsPagina' => $itemsPagina,
                        'esUltima' => $esUltima,
                        'interformingExport' => $interformingExport,
                    ])
                @else
                    @include('exports.ventas.partials.formulariofactura_encabezado', ['esRemitoHoja' => false])
                    @if (! $esPrimera && $hojasFacturaTotales > 1)
                        @include('exports.ventas.partials.formulariofactura_transporte', [
                            'transporteImporte' => $transporteEntranteImporte,
                            'transporteEntrante' => true,
                            'hojaActual' => $pagIdx + 1,
                            'hojasTotales' => $hojasFacturaTotales,
                        ])
                    @endif
                    @include('exports.ventas.partials.formulariofactura_items', [
                        'itemsPagina' => $itemsPagina,
                        'mostrarPrecios' => true,
                        'mostrarBonificacion' => $facturaPdfEsElBierzo,
                        'mostrarTotalesFila' => $esUltima,
                        'totalesDocumento' => $totalesDocumento,
                        'facturaPdfEsLocal' => $facturaPdfEsLocal,
                        'facturaPdfLocalConDescuento' => $facturaPdfLocalConDescuento,
                    ])
                    @if (! $esUltima)
                        @include('exports.ventas.partials.formulariofactura_transporte', [
                            'transporteImporte' => $transporteAcumuladoFactura,
                            'transporteEntrante' => false,
                            'hojaActual' => $pagIdx + 1,
                            'hojasTotales' => $hojasFacturaTotales,
                        ])
                    @else
                        @include('exports.ventas.partials.formulariofactura_pie')
                    @endif
                @endif
            </div>
        @endforeach
    @endif

    @if ($mostrarHojaRemito)
        @php
            $hojasRemitoTotales = count($paginasRemito);
        @endphp
        @foreach ($paginasRemito as $pagIdx => $itemsPagina)
            @php
                $esUltima = $pagIdx === array_key_last($paginasRemito);
                $saltoRemito = $mostrarHojaFactura
                    || ($facturaPdfSaltoAntes ?? false)
                    || $pagIdx > 0;
            @endphp
            <div class="page factura-pagina {{ $saltoRemito ? 'salto-pagina' : '' }}">
                @include('exports.ventas.partials.formulariofactura_encabezado', ['esRemitoHoja' => true])
                @include('exports.ventas.partials.formulariofactura_items', [
                    'itemsPagina' => $itemsPagina,
                    'mostrarPrecios' => false,
                    'mostrarBonificacion' => $facturaPdfEsElBierzo,
                    'mostrarTotalesFila' => $esUltima,
                    'totalesDocumento' => $facturaPdfEsFerli ? $totalesRemito : $totalesDocumento,
                    'esRemitoHoja' => true,
                    'totalPiezasRemito' => $totalPiezasRemito,
                    'remitoAgrupadoFerli' => $facturaPdfEsFerli,
                ])
                @if ($esUltima)
                    @include('exports.ventas.partials.formulariofactura_pie_remito')
                @elseif ($hojasRemitoTotales > 1)
                    <p class="factura-continua">
                        Continúa en la hoja siguiente… — Hoja {{ $pagIdx + 1 }} de {{ $hojasRemitoTotales }}
                    </p>
                @endif
            </div>
        @endforeach
    @endif
</div>
@if (! ($facturaPdfSinEnvelope ?? false))
</body>
</html>
@endif
