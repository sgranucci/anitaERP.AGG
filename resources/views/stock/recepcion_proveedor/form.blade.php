@php
    use App\Models\Configuracion\Moneda;
    use App\Support\Stock\RecepcionProveedorAccionLineaOc;
    use App\Support\Stock\RecepcionProveedorFormItemsSupport;
    use App\Support\Stock\RecepcionProveedorImpuestoInternoSupport;
    use App\Support\Stock\RecepcionProveedorParteUnicaSupport;

    $moneda_query = $moneda_query ?? Moneda::query()->orderBy('nombre')->get();

    $soloLectura = ! ($modoEdicion ?? false)
        || ((($recepcion->estado ?? 'BORRADOR') !== 'BORRADOR') && ! ($modoDevolucion ?? false));
    $empresaIdOc = old('empresa_id', optional(optional($recepcion)->ordencompras)->empresa_id ?? optional($recepcion)->empresa_id ?? '');
    $depositoCabeceraEmpresaId = optional(optional($recepcion)->depositos)->empresa_id ?? null;
    $depositoCabeceraTipo = optional(optional($recepcion)->depositos)->tipodeposito ?? '';
    $depositoCabeceraId = old('deposito_id', optional($recepcion)->deposito_id ?? '');
    $depositoCabeceraIdInt = (int) $depositoCabeceraId ?: null;
    $depositoCabecera = optional(optional($recepcion)->depositos);
    $depositoCabeceraResuelto = RecepcionProveedorFormItemsSupport::depositoCabeceraDesdeId($depositoCabeceraIdInt);
    if ($depositoCabeceraResuelto !== null) {
        $depositoCabeceraCodigo = $depositoCabeceraResuelto['codigo'];
        $depositoCabeceraNombre = $depositoCabeceraResuelto['nombre'];
    } else {
        $depositoCabeceraCodigo = $depositoCabecera->codigo ?? '';
        $depositoCabeceraNombre = $depositoCabecera->nombre ?? '';
    }

    $ordencompraIdForm = (int) old('ordencompra_id', $recepcion->ordencompra_id ?? 0) ?: null;
    $cabeceraOld = RecepcionProveedorFormItemsSupport::datosCabeceraDesdeOrdencompra(
        $ordencompraIdForm,
        old('proveedor_nombre'),
        old('numero_oc_buscar')
    );
    $numeroOcBuscar = $cabeceraOld['numero_oc'] ?? '';
    $proveedorNombreForm = $cabeceraOld['proveedor_nombre'] ?? '';
    $proveedorIdForm = (int) old('proveedor_id', $cabeceraOld['proveedor_id'] ?? optional(optional($recepcion)->proveedores)->id ?? 0) ?: '';
    if ($cabeceraOld['empresa_id'] ?? null) {
        $empresaIdOc = $cabeceraOld['empresa_id'];
    }
    $empresaNombreOc = old(
        'empresa_nombre_oc',
        $cabeceraOld['empresa_nombre']
            ?? optional(optional(optional($recepcion)->ordencompras)->empresas)->nombre
            ?? ''
    );

    $items = old('items');
    if (is_array($items) && $items !== []) {
        foreach ($items as $idxItem => $itemOld) {
            if (! is_array($itemOld)) {
                continue;
            }
            if ($cabeceraOld['proveedor_id'] ?? null) {
                $items[$idxItem]['_proveedor_id'] = $cabeceraOld['proveedor_id'];
            }
            if ($empresaIdOc) {
                $items[$idxItem]['_empresa_id'] = (int) $empresaIdOc;
            }
        }
        $items = RecepcionProveedorFormItemsSupport::enriquecerItemsParaVista(
            $items,
            $depositoCabeceraIdInt,
            $cabeceraOld['proveedor_id'] ?? null,
            $empresaIdOc ? (int) $empresaIdOc : null
        );
    } elseif ($items === null && $recepcion) {
        if (($recepcion->estado ?? '') === 'BORRADOR' && !($modoDevolucion ?? false)) {
            $items = RecepcionProveedorFormItemsSupport::itemsGrillaDesdeRecepcion(
                $recepcion,
                $depositoCabeceraIdInt
            );
        } else {
        $items = $recepcion->recepcion_proveedor_articulos->map(function ($l) {
            return array_merge($l->toArray(), [
                'moneda_id' => (int) ($l->moneda_id ?: 1),
                'cotizacion' => (float) ($l->cotizacion ?: 1),
                'sku' => optional($l->articulos)->sku ?? '',
                'descripcion' => optional($l->articulos)->descripcion
                    ?? $l->detalle
                    ?? optional($l->ordencompra_articulos)->detalle
                    ?? '',
                'deposito_nombre' => optional($l->depositos)->nombre ?? '',
                'depositoentrega_id' => optional($l->articulos)->depositoentrega_id ?? null,
                'coeficiente_articulo' => (float) (optional($l->articulos)->coeficienteconversion ?? 1) ?: 1,
                'coeficiente_proveedor' => (float) ($l->coeficienteconversion ?? 1),
                'es_deposito_formula' => optional($l->depositos)->tipodeposito === 'Formulas',
                'articulo_stock_id' => $l->articulo_stock_id,
                'articulo_stock_sku' => optional($l->articulo_stock)->sku ?? '',
                'skualternativo' => optional($l->articulos)->skualternativo ?? '',
                'maneja_parte_unica' => RecepcionProveedorParteUnicaSupport::articuloManejaParteUnica($l->articulos),
                'color_id' => $l->color_id ? (int) $l->color_id : null,
                'talle_id' => $l->talle_id ? (int) $l->talle_id : null,
                'color_nombre' => optional($l->color)->nombre ?? '',
                'talle_nombre' => optional($l->talle)->nombre ?? '',
                'maneja_stock_color_talle' => (bool) (optional($l->articulos)->maneja_stock_color_talle
                    ?? (($l->color_id || $l->talle_id) ? true : false)),
                'lote_proveedor' => \App\Support\Stock\RecepcionProveedorAnitaLoteSupport::loteTexto($l->lote_proveedor ?? ''),
                'fecha_vto' => RecepcionProveedorFormItemsSupport::fechaVtoIso($l->fecha_vto ?? null),
            ]);
        })->values()->all();
        $items = RecepcionProveedorFormItemsSupport::enriquecerItemsParaVista(
            $items,
            $depositoCabeceraIdInt,
            $recepcion->proveedor_id ?? ($proveedorIdForm ?? null),
            $empresaIdOc ? (int) $empresaIdOc : null
        );
        }
    }
    if ($modoDevolucion ?? false) {
        $disponibleDevolucionPorClave = $disponibleDevolucionPorClave
            ?? (isset($recepcion) && $recepcion
                ? \App\Support\Stock\RecepcionProveedorDevolucionDisponibleSupport::disponiblesDesdeOrigen($recepcion)
                : []);
        $items = \App\Support\Stock\RecepcionProveedorDevolucionDisponibleSupport::aplicarDisponibleAItems(
            $items ?? [],
            $disponibleDevolucionPorClave
        );
    }
    $items = $items ?? [];

    $mostrarTraRecepcion = $recepcion
        && ($recepcion->tipo ?? '') === 'RECEPCION'
        && ($recepcion->estado ?? '') === 'CONFIRMADA'
        && ! ($modoDevolucion ?? false);
    if ($mostrarTraRecepcion) {
        $mapaTraPorLinea = \App\Support\Compras\OrdencompraRecepcionTraAsociadaSupport::mapaPorLinea($recepcion);
        foreach ($items as $idxItemTra => $itemTra) {
            $lineaIdTra = (int) ($itemTra['id'] ?? 0);
            $trasLinea = $mapaTraPorLinea[$lineaIdTra] ?? [];
            $items[$idxItemTra]['tras'] = $trasLinea;
            $items[$idxItemTra]['tra_cantidad'] = count($trasLinea);
        }
    }

    $urlConsultaOc = static function (?int $ordencompraId): ?string {
        if (! $ordencompraId) {
            return null;
        }

        return route('editar_ordencompra', [
            'id' => $ordencompraId,
            'origen' => 'modal_consulta',
            'vista' => 'consulta',
        ]);
    };
    $puedeConsultarOc = can('editar-ordencompra', false) || can('listar-ordencompra', false);
    $puedeModificarPrecio = can('modificar-precio-recepcion-proveedor', false);
    $puedeAgregarArticuloExtra = \App\Support\Stock\RecepcionProveedorArticuloExtraSupport::puedeAgregar();
    $descuentoOcCabecera = (float) ($cabeceraOld['descuento_ordencompra'] ?? optional(optional($recepcion)->ordencompras)->descuento ?? 0);
    $tipoArticuloCigarrilloId = RecepcionProveedorImpuestoInternoSupport::tipoArticuloCigarrilloId();
    $impuestoInternoValor = old('impuesto_interno', optional($recepcion)->impuesto_interno);
@endphp

<input type="hidden" id="empresa_id" name="empresa_id" value="{{ $empresaIdOc }}">
<input type="hidden" id="proveedor_id" name="proveedor_id" value="{{ $proveedorIdForm }}">

@include('includes.tabs-activas-estilos')
<style>
    .rp-solapas-bar .rp-tab-solapa {
        border-radius: 0.25rem 0.25rem 0 0;
        border: 1px solid #dee2e6;
        border-bottom: none;
        background: #f8f9fa;
        color: #495057;
        font-weight: 500;
    }
    .rp-solapas-bar .rp-tab-solapa.font-weight-bold,
    .rp-solapas-bar .rp-tab-solapa.active,
    .rp-solapas-bar .rp-tab-solapa.btn-primary {
        background: #D6EAF8;
        color: #1B4F72;
        border-color: #85C1E9;
        border-top: 3px solid #2471A3;
        font-weight: 600;
        box-shadow: none;
    }
</style>
<div class="tabs-activas rp-solapas-bar text-center py-2 border-bottom mb-3">
    <button type="button" id="rp-boton-principal" class="btn btn-sm mx-1 rp-tab-solapa font-weight-bold active">Recepción</button>
    @if($recepcion)
    <button type="button" id="rp-boton-historia-estados" class="btn btn-sm mx-1 rp-tab-solapa">Historia estados</button>
    @if(! empty($asientoPreview['activo']))
    <button type="button" id="rp-boton-asiento-contable" class="btn btn-sm mx-1 rp-tab-solapa">
        <span class="fa fa-calculator"></span> Asiento contable
        @if(! empty($asientoPreview['error']))
        <span class="badge badge-warning ml-1" title="Revise el cuadre antes de confirmar">!</span>
        @elseif(! empty($recepcion->asiento_id))
        <span class="badge badge-light ml-1">OK</span>
        @endif
    </button>
    @endif
    <button type="button" id="rp-boton-archivos" class="btn btn-sm mx-1 rp-tab-solapa">
        <span class="fa fa-paperclip"></span> Archivos asociados
        @if($recepcion->recepcion_proveedor_archivos->count())
        <span class="badge badge-light ml-1">{{ $recepcion->recepcion_proveedor_archivos->count() }}</span>
        @endif
    </button>
    @if (!empty($mostrar_solapa_ingresos))
    <button type="button" id="rp-boton-ingresos" class="btn btn-sm mx-1 rp-tab-solapa">
        <span class="fa fa-id-badge"></span> Ingresos
        <span class="badge badge-light ml-1 ingreso-solapa-badge-count">{{ ($tickets_ingreso ?? collect())->count() }}</span>
    </button>
    @endif
    @if (!empty($mostrar_solapa_validacion))
    <button type="button" id="rp-boton-validacion" class="btn btn-sm mx-1 rp-tab-solapa">
        <span class="fa fa-check-square-o"></span> Validación
        @if (!empty($validacionAbonoCompleta) && ($validacionAbono ?? null))
        <span class="badge badge-light ml-1">OK</span>
        @elseif ($validacionAbono ?? null)
        <span class="badge badge-warning ml-1">Pendiente</span>
        @endif
    </button>
    @endif
    @endif
</div>

<div id="rp-solapa-principal" class="rp-solapa">
@php
    $comOrigenDevolucion = null;
    if (($recepcion->tipo ?? '') === 'DEVOLUCION' && ! empty($recepcion->recepcion_referencia_id)) {
        $comOrigenDevolucion = $recepcion->recepcion_referencia;
    }
    $urlComOrigenDevolucion = $comOrigenDevolucion
        ? route('editar_recepcion_proveedor', [
            'id' => $comOrigenDevolucion->id,
            'origen' => 'modal_consulta',
            'vista' => 'consulta',
        ])
        : null;
@endphp
@if ($comOrigenDevolucion)
<div class="alert alert-info py-2">
    Esta devolución proviene del COM
    <a href="{{ $urlComOrigenDevolucion }}" class="font-weight-bold text-primary" target="_blank" rel="noopener">
        {{ $comOrigenDevolucion->numerorecepcion }}
    </a>
    @if (optional($comOrigenDevolucion->fecha)->format('d/m/Y'))
        ({{ $comOrigenDevolucion->fecha->format('d/m/Y') }}).
    @else
        .
    @endif
</div>
@endif
<div class="form-group row">
    <label class="col-lg-2 col-form-label text-right">
        Nº OC
        @if(!$soloLectura)
        <i class="fa fa-question-circle text-muted tooltipsC ml-1"
           title="Enter o Tab para cargar. Si el remito no trae OC legible, ingrese el número o búsquela con la lupa, cargue la OC y luego suba el OCR para aplicar cantidades."></i>
        @endif
    </label>
    <div class="col-lg-3">
        @if($soloLectura)
            <div class="d-flex flex-wrap align-items-center" style="gap: 4px;">
                <input type="text" class="form-control flex-grow-1" readonly value="{{ optional($recepcion->ordencompras)->numeroordencompra ?? '' }}">
                <input type="hidden" name="ordencompra_id" id="ordencompra_id" value="{{ $recepcion->ordencompra_id ?? '' }}">
                @if($puedeConsultarOc)
                <a href="{{ $urlConsultaOc((int) ($recepcion->ordencompra_id ?? 0)) ?: '#' }}"
                   id="btn-consultar-oc-recepcion"
                   class="btn btn-sm btn-info flex-shrink-0 {{ ($recepcion->ordencompra_id ?? 0) ? '' : 'd-none' }}"
                   target="_blank" rel="noopener"
                   title="Consultar orden de compra en nueva pesta&ntilde;a (modo consulta, sin men&uacute;)">
                    <i class="fa fa-file-text-o"></i> Consultar OC
                </a>
                @endif
            </div>
        @else
            <div class="d-flex flex-wrap align-items-center" style="gap: 4px;">
                <button type="button" id="btn-consulta-oc-recepcion-modal" class="btn btn-sm btn-outline-primary flex-shrink-0" title="Buscar OC pendientes en AnitaERP">
                    <i class="fa fa-search"></i>
                </button>
                <input type="number"
                       id="numero_oc_buscar"
                       name="numero_oc_buscar"
                       class="form-control flex-grow-1"
                       placeholder="Número OC"
                       min="1"
                       value="{{ old('numero_oc_buscar', $numeroOcBuscar) }}"
                       autofocus
                       title="Enter o Tab para cargar la orden de compra"
                       style="min-width: 6rem; max-width: 10rem;">
                @if($puedeConsultarOc)
                <a href="{{ $urlConsultaOc($ordencompraIdForm) ?: '#' }}"
                   id="btn-consultar-oc-recepcion"
                   class="btn btn-sm btn-info flex-shrink-0 {{ $ordencompraIdForm ? '' : 'd-none' }}"
                   target="_blank" rel="noopener"
                   title="Consultar orden de compra en nueva pesta&ntilde;a (modo consulta, sin men&uacute;)">
                    <i class="fa fa-file-text-o"></i> Consultar OC
                </a>
                @endif
                @if($recepcion)
                <button type="button" id="btn-cambiar-oc-recepcion" class="btn btn-sm btn-warning flex-shrink-0" title="Buscar y cambiar la OC vinculada">
                    <i class="fa fa-exchange"></i> Cambiar OC
                </button>
                @endif
            </div>
            <input type="hidden" name="ordencompra_id" id="ordencompra_id" value="{{ old('ordencompra_id', $recepcion->ordencompra_id ?? '') }}">
        @endif
    </div>
    <label class="col-lg-2 col-form-label text-right">Proveedor</label>
    <div class="col-lg-4">
        <div class="input-group">
            <input type="text" id="proveedor_nombre" name="proveedor_nombre" class="form-control" readonly
                value="{{ old('proveedor_nombre', $proveedorNombreForm ?: optional(optional($recepcion)->proveedores)->nombre ?? '') }}">
            @if(!$soloLectura)
            <div class="input-group-append">
                <button type="button"
                    class="btn btn-outline-secondary {{ $proveedorIdForm ? '' : 'd-none' }}"
                    id="btn-limpiar-proveedor-recepcion"
                    title="Quita el proveedor para buscar órdenes de compra de cualquier proveedor. La OC cargada se reemplaza al elegir otra.">
                    <i class="fa fa-eraser"></i> Limpiar
                </button>
            </div>
            @endif
        </div>
    </div>
</div>

@include('stock.recepcion_proveedor.partials.aviso_descuento_oc', ['descuentoOc' => $descuentoOcCabecera])

@php
    $impCtx = [
        'tiene_importacion' => (bool) ($cabeceraOld['tiene_importacion'] ?? false),
        'importacion_id' => $cabeceraOld['importacion_id'] ?? null,
        'importacion_codigo' => $cabeceraOld['importacion_codigo'] ?? '',
        'importacion_estado' => $cabeceraOld['importacion_estado'] ?? '',
        'incoterm_abreviatura' => $cabeceraOld['incoterm_abreviatura'] ?? '',
        'incoterm_nombre' => $cabeceraOld['incoterm_nombre'] ?? '',
        'numerodespacho' => $cabeceraOld['numerodespacho'] ?? '',
    ];
    $urlImportacionConsulta = ((int) ($impCtx['importacion_id'] ?? 0) > 0 && (can('listar-importacion', false) || can('editar-importacion', false)))
        ? route('editar_importacion', ['id' => (int) $impCtx['importacion_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta'])
        : null;
@endphp
<div id="rp-panel-importacion" class="card card-outline card-info mb-3 {{ ! empty($impCtx['tiene_importacion']) ? '' : 'd-none' }}">
    <div class="card-header py-2">
        <h3 class="card-title mb-0"><i class="fa fa-ship"></i> Importaci&oacute;n (desde la OC)</h3>
        <span class="text-muted small ml-2">Solo lectura — definido en la carpeta / OC</span>
    </div>
    <div class="card-body py-2">
        <input type="hidden" id="rp_importacion_id" name="importacion_id_vista" value="{{ $impCtx['importacion_id'] ?? '' }}" disabled>
        <div class="form-group row mb-2">
            <label class="col-lg-2 col-form-label text-right">Carpeta</label>
            <div class="col-lg-4">
                <div class="d-flex align-items-center" style="gap:4px;">
                    <input type="text" id="rp_importacion_codigo" class="form-control" readonly
                           value="{{ $impCtx['importacion_codigo'] }}">
                    <a id="rp_importacion_link" href="{{ $urlImportacionConsulta ?: '#' }}"
                       class="btn btn-sm btn-info flex-shrink-0 {{ $urlImportacionConsulta ? '' : 'd-none' }}"
                       target="_blank" rel="noopener" title="Abrir carpeta">
                        <i class="fa fa-external-link"></i>
                    </a>
                </div>
            </div>
            <label class="col-lg-2 col-form-label text-right">Estado carpeta</label>
            <div class="col-lg-3">
                <input type="text" id="rp_importacion_estado" class="form-control" readonly
                       value="{{ $impCtx['importacion_estado'] }}">
            </div>
        </div>
        <div class="form-group row mb-0">
            <label class="col-lg-2 col-form-label text-right">Incoterm</label>
            <div class="col-lg-4">
                <input type="text" id="rp_incoterm" class="form-control" readonly
                       value="{{ trim(($impCtx['incoterm_abreviatura'] ?? '').' '.($impCtx['incoterm_nombre'] ?? '')) }}">
            </div>
            <label class="col-lg-2 col-form-label text-right">Despacho</label>
            <div class="col-lg-3">
                <input type="text" id="rp_numerodespacho" class="form-control" readonly
                       value="{{ $impCtx['numerodespacho'] }}"
                       placeholder="Cuando la carpeta est&eacute; nacionalizada">
            </div>
        </div>
    </div>
</div>

@php
    // Devolución: siempre fecha del día (no heredar la de la recepción origen / período cerrado).
    $fechaFormDefault = ($modoDevolucion ?? false)
        ? date('Y-m-d')
        : (optional($recepcion->fecha ?? null)->format('Y-m-d') ?? date('Y-m-d'));
@endphp
<div class="form-group row">
    <label class="col-lg-2 col-form-label text-right">Fecha</label>
    <div class="col-lg-3">
        <input type="date" id="fecha" name="fecha" class="form-control" required
            max="{{ date('Y-m-d') }}"
            value="{{ old('fecha', $fechaFormDefault) }}"
            @if($soloLectura || ($modoDevolucion ?? false)) readonly @endif>
        @if($modoDevolucion ?? false)
            <small class="form-text text-muted">La devolución se registra con la fecha de hoy.</small>
        @endif
    </div>
    @php
        $facturaRemito = (string) old('numerofactura', $recepcion->numerofactura ?? '');
        $mostrarCamposSurmar = \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo()
            && ! ($soloLectura ?? false)
            && ! ($modoDevolucion ?? false);
        $nombreProveedorReferencia = (string) old(
            'proveedor_nombre',
            $proveedorNombreForm ?: optional(optional($recepcion)->proveedores)->nombre ?? ''
        );
        $modoSurmarReferencia = $mostrarCamposSurmar && stripos($nombreProveedorReferencia, 'SURMAR') !== false;
        $puntoSurmar = old('surmar_punto_remito');
        $numeroSurmar = old('surmar_numero_remito');
        if ($mostrarCamposSurmar && ($puntoSurmar === null || $numeroSurmar === null) && trim($facturaRemito) !== '') {
            try {
                $partesRemito = \App\Support\Stock\RecepcionProveedorRemitoCarneSupport::parsearNumero(
                    $facturaRemito,
                    \App\Support\Stock\RecepcionProveedorRemitoCarneSupport::puntoRecordado()
                );
                if ($puntoSurmar === null) {
                    $puntoSurmar = $partesRemito['punto'];
                }
                if ($numeroSurmar === null) {
                    $numeroSurmar = $partesRemito['numero'];
                }
            } catch (\Throwable $e) {
                $puntoSurmar = $puntoSurmar ?? '';
                $numeroSurmar = $numeroSurmar ?? '';
            }
        }
        if ($mostrarCamposSurmar && ($puntoSurmar === null || $puntoSurmar === '')) {
            $puntoSurmar = \App\Support\Stock\RecepcionProveedorRemitoCarneSupport::puntoRecordado();
        }
    @endphp
    <label class="col-lg-2 col-form-label text-right">
        <span id="rp-label-factura-remito">{{ $modoSurmarReferencia ? 'Nº remito' : 'Nº factura remito' }}</span>
        <i class="fa fa-question-circle text-muted tooltipsC ml-1"
           title="Referencia del comprobante del proveedor. En Surmar: punto y número del remito, sin ceros. El punto queda recordado. En el resto: solo número (265) es FAC; con guión, sucursal-número; o FAC, REM, ND, NC."></i>
    </label>
    <div class="col-lg-4">
        @if($mostrarCamposSurmar)
        <div id="rp-surmar-referencia" class="{{ $modoSurmarReferencia ? '' : 'd-none' }}">
            <div class="form-row">
                <div class="col-4 pr-1">
                    <label class="small mb-0 text-muted" for="surmar_punto_remito">Punto</label>
                    <input type="text" name="surmar_punto_remito" id="surmar_punto_remito" class="form-control"
                        inputmode="numeric" maxlength="5" placeholder="Punto"
                        title="Punto de emisión. Queda recordado para la próxima recepción."
                        value="{{ $puntoSurmar }}"
                        @if(! $modoSurmarReferencia) disabled @endif>
                </div>
                <div class="col-8 pl-1">
                    <label class="small mb-0 text-muted" for="surmar_numero_remito">Número</label>
                    <input type="text" name="surmar_numero_remito" id="surmar_numero_remito" class="form-control"
                        inputmode="numeric" maxlength="8" placeholder="Número"
                        title="Número del remito, sin ceros."
                        value="{{ $numeroSurmar }}"
                        @if(! $modoSurmarReferencia) disabled @endif>
                </div>
            </div>
            <small class="form-text text-muted">Punto y número, sin ceros. Se guarda como REM. El punto queda para la próxima carga.</small>
        </div>
        @endif
        <input type="text" name="numerofactura" id="numerofactura" class="form-control {{ $modoSurmarReferencia ? 'd-none' : '' }}" maxlength="50"
            value="{{ $facturaRemito }}"
            placeholder="265 · 1-265 · FAC 1-265"
            @if($soloLectura) readonly @endif
            @if($modoSurmarReferencia) disabled @endif>
        @if(!$soloLectura)
        <small id="rp-ayuda-factura" class="form-text text-muted {{ $modoSurmarReferencia ? 'd-none' : '' }}">
            Formas válidas: <strong>solo número</strong> (<code>265</code> → FAC con letra del proveedor);
            <strong>sucursal-número</strong> (<code>1-265</code>);
            <strong>tipo y número</strong> (<code>FAC 1-265</code>, <code>REM 999</code>, <code>ND</code>, <code>NC</code>).
        </small>
        @endif
        @php
            $remitoCarneHabilitado = \App\Support\Stock\RecepcionProveedorRemitoCarneSupport::habilitado()
                && ! ($soloLectura ?? false)
                && ! ($modoDevolucion ?? false);
        @endphp
        @if ($remitoCarneHabilitado)
            <div id="rp-remito-carne" class="border rounded p-2 mt-2 bg-light">
                <div class="d-flex flex-wrap align-items-center">
                    <button type="button" class="btn btn-outline-primary btn-sm mr-2 mb-1" id="rp-remito-carne-traer">
                        Traer remito Surmar
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm mb-1" id="rp-remito-carne-entregado" disabled>
                        Marcar entregado en ARCA
                    </button>
                </div>
                <small class="text-muted d-block mt-1">
                    Trae artículo y kilos desde Surmar (Anita) y los carga en la grilla;
                    la grilla pasa a mostrar solo el remito (podés ver el resto de la OC con el botón de Ítems).
                    Marcar entregado informa a ARCA la aceptación total.
                </small>
                <div id="rp-remito-carne-aceptado" class="alert alert-info small py-2 mt-2 mb-0 d-none" role="status"></div>
                <div id="rp-remito-carne-aviso" class="small mt-2"></div>
                <div id="rp-remito-carne-detalle" class="mt-2"></div>
                <input type="hidden" id="rp-remito-carne-cod" value="">
                <input type="hidden" id="rp-remito-carne-categoria" value="">
            </div>
        @endif
    </div>
</div>

<div class="form-group row">
    <label class="col-lg-2 col-form-label text-right">Observación</label>
    <div class="col-lg-9">
        <input type="text" name="observacion" class="form-control" maxlength="255"
            value="{{ old('observacion', $recepcion->observacion ?? '') }}"
            @if($soloLectura) readonly @endif>
    </div>
</div>

<div class="form-group row mb-2 align-items-center">
    @include('stock.partials.campo_consulta_deposito', [
        'prefix' => 'entrada',
        'layout' => 'form_row',
        'wrap_row' => false,
        'label' => 'Depósito general entrada',
        'ayuda_tooltip' => 'Opcional si cada artículo tiene depósito de entrega en el maestro. Obligatorio cuando hay líneas a recibir, rechazar o cerrar sin depósito propio. En depósitos tipo Fórmulas la cantidad se convierte con el coeficiente del artículo.',
        'inputId' => 'recepcion_deposito_id',
        'inputName' => 'deposito_id',
        'depositoId' => $depositoCabeceraId,
        'codigo' => $depositoCabeceraCodigo,
        'descripcion' => $depositoCabeceraNombre,
        'required' => false,
        'solo_lectura' => $soloLectura,
        'col_label' => 'col-lg-2 col-form-label text-right',
        'col_input' => 'col-lg-5',
    ])
    <label class="col-lg-2 col-form-label text-right pl-0 pr-1" for="empresa_nombre_oc">Empresa</label>
    <div class="col-lg-3">
        <input type="text" id="empresa_nombre_oc" name="empresa_nombre_oc"
            class="form-control form-control-sm text-truncate recepcion-empresa-oc"
            readonly
            title="{{ $empresaNombreOc }}"
            value="{{ $empresaNombreOc }}"
            placeholder="De la OC">
    </div>
</div>

@php
    $puedeIntercompanyRecepcion = \App\Support\Stock\RecepcionProveedorIntercompanySupport::puedeUsar();
    $empresaDepositoCabeceraInt = $depositoCabeceraEmpresaId ? (int) $depositoCabeceraEmpresaId : 0;
    $empresaOcInt = ($empresaIdOc !== '' && $empresaIdOc !== null) ? (int) $empresaIdOc : 0;
    $ingresoIntercompany = \App\Support\Stock\RecepcionProveedorIntercompanySupport::esIngresoIntercompany($empresaDepositoCabeceraInt, $empresaOcInt);
    $empresaDepositoNombre = optional(optional(optional($recepcion)->depositos)->empresas)->nombre ?? '';
@endphp

@if($puedeIntercompanyRecepcion && !$soloLectura)
<div class="form-group row mb-2" id="rp_panel_intercompany">
    <div class="col-lg-2"></div>
    <div class="col-lg-9">
        <button type="button" id="rp_btn_intercompany" class="btn btn-outline-secondary btn-sm">
            <i class="fa fa-building"></i> Ver dep&oacute;sitos de otras empresas
        </button>
        <input type="hidden" id="rp_modo_intercompany" value="0">
        <small class="text-muted d-block mt-1">
            Permite ingresar la mercader&iacute;a en un dep&oacute;sito de otra empresa. La recepci&oacute;n mantiene la empresa de la orden de compra.
        </small>
    </div>
</div>
@endif

<div class="form-group row mb-2 {{ $ingresoIntercompany ? '' : 'd-none' }}" id="rp_aviso_intercompany">
    <div class="col-lg-2"></div>
    <div class="col-lg-9">
        <div class="alert alert-warning py-2 mb-0">
            <i class="fa fa-building"></i>
            <strong>Ingreso intercompany:</strong>
            <span id="rp_aviso_intercompany_texto">
                el dep&oacute;sito de entrada pertenece a
                <strong id="rp_aviso_intercompany_empresa">{{ $empresaDepositoNombre ?: 'otra empresa' }}</strong>,
                distinta a la empresa de la recepci&oacute;n{{ $empresaNombreOc ? ' ('.$empresaNombreOc.')' : '' }}.
            </span>
        </div>
    </div>
</div>

@if(!$soloLectura)
<div class="form-group row">
    <label class="col-lg-2 col-form-label text-right">
        OCR (foto/PDF)
        <i class="fa fa-question-circle text-muted tooltipsC ml-1"
           title="Suba remito o factura (PDF/JPG/PNG). Detecta la OC si es legible; si no, cargue primero la OC y el OCR aplicará cantidades sobre los ítems ya cargados."></i>
    </label>
    <div class="col-lg-9">
        <input type="file" id="archivo_ocr" accept=".pdf,.jpg,.jpeg,.png" class="form-control-file"
               data-descartar-url="{{ route('descartar_ai_decision') }}">
        <input type="hidden" name="ai_decision_id" id="ai_decision_id" value="">
        <input type="hidden" name="ai_sugerencia_hash" id="ai_sugerencia_hash" value="">
        <input type="hidden" name="origen_carga" id="origen_carga" value="{{ old('origen_carga', optional($recepcion)->origen_carga ?? 'MANUAL') }}">
        <div id="ocr-ai-score" class="small text-muted mt-1 d-none"></div>
        <div id="ocr-debug-wrap" class="mt-2 d-none">
            <div class="card border-secondary">
                <div class="card-header py-1 px-2 bg-light">
                    <button type="button" class="btn btn-link btn-sm text-secondary p-0 text-left collapsed d-flex align-items-center"
                            id="ocr-debug-toggle"
                            data-toggle="collapse"
                            data-target="#ocr-debug-panel"
                            aria-expanded="false"
                            aria-controls="ocr-debug-panel">
                        <i class="fa fa-chevron-right mr-1 ocr-debug-chevron" aria-hidden="true"></i>
                        <span>Detalle OCR (JSON)</span>
                    </button>
                </div>
                <div class="collapse" id="ocr-debug-panel">
                    <div class="card-body p-2">
                        <pre id="ocr_debug_json" class="small bg-white border rounded p-2 mb-0" style="max-height: 22rem; overflow: auto; white-space: pre-wrap; font-size: 0.75rem;"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

<hr class="my-3">
<style>
    /* Remito Surmar: ocultar renglones OC no traídos por el remito (siguen en el form). */
    #tbody-items-recepcion.rp-vista-solo-remito tr[data-rp-ocultable-oc="1"] {
        display: none !important;
    }
    #tabla-items-recepcion .col-tra { width: 4.2rem; }
    #tbody-items-recepcion tr.item-recepcion-tra-detalle > td {
        background: #f8fbfd;
        padding: .45rem .6rem;
    }
    #tbody-items-recepcion .rp-tra-tabla thead th {
        background: #d6eaf8;
        color: #17202A;
        font-size: .75rem;
        white-space: nowrap;
    }
</style>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap">
    <div class="d-flex align-items-center flex-wrap">
        <h5 class="mb-0 mr-3">Ítems</h5>
        @if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo() && ! $soloLectura && ! ($modoDevolucion ?? false))
        <div class="custom-control custom-checkbox mb-0 mr-3">
            <input type="checkbox" class="custom-control-input" id="rp_precargar_cantidades_oc">
            <label class="custom-control-label" for="rp_precargar_cantidades_oc"
                   title="Tildado: completa Cant. recibida con el pendiente de la orden (como en el resto de empresas). Destildado: deja en blanco para cargar a mano (comportamiento El Bierzo).">
                Precargar cantidades pendientes de la OC
            </label>
        </div>
        <button type="button"
                class="btn btn-sm btn-outline-primary d-none mb-0"
                id="rp-toggle-vista-remito-surmar"
                disabled
                title="Alterna entre los ítems del remito Surmar y toda la orden de compra.">
            <i class="fa fa-list mr-1"></i>Ver toda la OC
        </button>
        <small id="rp-vista-remito-surmar-hint" class="text-muted d-none ml-2"></small>
        @endif
    </div>
    @if(!$soloLectura && !($modoDevolucion ?? false) && $puedeAgregarArticuloExtra)
    <button type="button" class="btn btn-sm btn-outline-primary" id="btn-agregar-extra"
            title="Agrega un renglón que no está en la OC. Puede ir sin cargo (precio 0) y se puede sumar otro sin guardar.">
        <i class="fa fa-plus"></i> Agregar artículo extra (no pedido en OC)
    </button>
    @endif
</div>
<div class="tabla-ancha-grilla" data-tabla-ancha>
    <div class="tabla-ancha-scroll-top" hidden>
        <div class="tabla-ancha-scroll-top-inner"></div>
    </div>
    <div class="tabla-ancha-wrap">
    <table class="table table-sm table-bordered table-recepcion-items-compact tabla-ancha mb-0" id="tabla-items-recepcion">
        <thead style="background:#85C1E9;color:#17202A;">
            <tr>
                <th class="col-num">#</th>
                @if (!empty($mostrarTraRecepcion))
                <th class="col-tra" title="TRA confirmadas de este art&iacute;culo desde esta COM hasta la siguiente COM del mismo art&iacute;culo y dep&oacute;sito">TRA</th>
                @endif
                <th class="col-art">Art.</th>
                <th class="col-desc">Descripci&oacute;n</th>
                @if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo())
                <th class="col-lote" title="Lote del proveedor. Anita lo muestra al emitir la etiqueta.">Lote</th>
                <th class="col-vto" title="Vencimiento del lote">Vto.</th>
                @endif
                <th class="col-color ms-col-color-talle" style="display:none;">Color</th>
                <th class="col-talle ms-col-color-talle" style="display:none;">Talle</th>
                <th class="col-qty text-right" title="{{ ($modoDevolucion ?? false) ? 'Cantidad aún disponible para devolver (COM origen menos DEPs confirmadas)' : 'Cantidad pedida en la OC; si ya hubo recepciones confirmadas muestra ingresada y pendiente' }}">
                    {{ ($modoDevolucion ?? false) ? 'Disponible' : 'Cant. OC' }}
                </th>
                <th class="col-qty" title="{{ ($modoDevolucion ?? false) ? 'Cantidad a devolver (no puede superar lo disponible tras DEPs previas)' : 'Cantidad del remito en unidad de compra (ver columna Conversi&oacute;n)' }}">
                    {{ ($modoDevolucion ?? false) ? 'Cant. a devolver' : 'Cant. recibida' }}
                </th>
                @if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo())
                <th class="col-peso" title="Peso de cada bulto. El total de la l&iacute;nea es bultos &times; este peso &times; precio.">Peso/bulto</th>
                @endif
                @if(!($modoDevolucion ?? false))
                <th class="col-qty" title="Cantidad rechazada en la misma unidad de compra">Rechaz.</th>
                @endif
                <th class="col-conv text-right" title="Si el artículo tiene articulo_proveedor: UM compra del catálogo × coeficiente → cantidad en UM stock. Sin catálogo, coef = 1.">Conversi&oacute;n</th>
                <th class="col-precio text-right" title="Precio unitario seg&uacute;n remito/factura">Precio rec.</th>
                <th class="col-importe text-right" title="{{ \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo() ? 'Bultos × peso por bulto × precio. Sin peso: cantidad × precio.' : 'Cantidad recibida × precio recepción' }}">Total l&iacute;nea</th>
                <th class="col-mon" title="Moneda / cotizaci&oacute;n">Mon./Cot.</th>
                <th class="col-dep" title="Dep&oacute;sito">Dep.</th>
                @if(!($modoDevolucion ?? false))
                <th class="col-acc" title="Estado de la l&iacute;nea en la orden de compra: Recibida, Pendiente o Cierra saldo">L&iacute;nea OC</th>
                @endif
            </tr>
        </thead>
        <tbody id="tbody-items-recepcion">
        </tbody>
    </table>
    </div>
</div>
<div class="d-flex justify-content-end align-items-center mt-2 mb-3 flex-wrap" id="recepcion-total-recepcion-wrap">
    <div id="recepcion-impuesto-interno-wrap" class="mr-4 text-right" style="display:none;">
        <label for="recepcion-impuesto-interno" class="text-muted mb-0 d-block">
            Impuesto interno
            <span class="text-danger">*</span>
        </label>
        <span class="text-muted small d-block">(total factura cigarrillos; prorrateo en &uacute;ltima compra)</span>
        @if($soloLectura)
            <strong class="h5 mb-0 text-primary d-block mt-1">
                {{ $impuestoInternoValor !== null && $impuestoInternoValor !== '' ? number_format((float) $impuestoInternoValor, 2, ',', '.') : '—' }}
            </strong>
        @else
            <input type="number" step="0.01" min="0" class="form-control form-control-sm text-right d-inline-block mt-1"
                   style="max-width: 9rem;"
                   name="impuesto_interno" id="recepcion-impuesto-interno"
                   value="{{ $impuestoInternoValor !== null && $impuestoInternoValor !== '' ? number_format((float) $impuestoInternoValor, 2, '.', '') : '' }}"
                   placeholder="0,00">
        @endif
    </div>
    <div class="text-right">
        <span class="text-muted mr-2">Total recepci&oacute;n</span>
        @if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo())
        <span class="text-muted small d-block">(bultos &times; peso por bulto &times; precio)</span>
        @else
        <span class="text-muted small d-block">(cantidad recibida &times; precio remito)</span>
        @endif
        <strong id="recepcion-total-recepcion" class="h5 mb-0 text-primary d-block mt-1">—</strong>
    </div>
</div>

<style>
    /* Formulario (no reporte): sin caja con scroll vertical interno. */
    #rp-solapa-principal .tabla-ancha-wrap {
        max-height: none;
        overflow-y: visible;
    }
    #tabla-items-recepcion.table-recepcion-items-compact {
        font-size: 0.8125rem;
    }
    #tabla-items-recepcion thead th {
        font-weight: 600;
        white-space: nowrap;
    }
    #empresa_nombre_oc.recepcion-empresa-oc {
        max-width: 100%;
        font-size: 0.8125rem;
    }
    #tabla-items-recepcion .col-num { width: 2.25rem; }
    #tabla-items-recepcion .col-art { width: 11rem; min-width: 9rem; }
    #tabla-items-recepcion .col-desc { min-width: 6rem; max-width: 14rem; }
    #tabla-items-recepcion .col-lote { width: 8.5rem; min-width: 7.5rem; }
    #tabla-items-recepcion .col-vto { width: 8.25rem; }
    #tabla-items-recepcion .col-color,
    #tabla-items-recepcion .col-talle { width: 5.5rem; min-width: 4.5rem; }
    #tabla-items-recepcion .col-qty { width: 6.5rem; }
    #tabla-items-recepcion .col-peso { width: 5.5rem; min-width: 4.75rem; }
    #tabla-items-recepcion .col-conv { width: 5.75rem; min-width: 5.25rem; }
    #tabla-items-recepcion .col-precio { width: 6.25rem; min-width: 5.5rem; }
    #tabla-items-recepcion .col-importe { width: 7.75rem; min-width: 7.25rem; }
    #tabla-items-recepcion .col-mon { width: 5rem; }
    #tabla-items-recepcion .col-dep { width: 6.5rem; max-width: 8rem; }
    #tabla-items-recepcion .col-acc { width: 7.25rem; min-width: 6.75rem; }
    #tabla-items-recepcion .item-accion-oc-select { font-size: 0.7rem; padding: 0.1rem 0.15rem; height: calc(1.5em + 0.35rem); }
    #tabla-items-recepcion .input-qty-recepcion,
    #tabla-items-recepcion .input-precio-recepcion,
    #tabla-items-recepcion .input-importe-linea-recepcion {
        padding-left: 0.25rem;
        padding-right: 0.25rem;
    }
    #tabla-items-recepcion .input-qty-um-recepcion .form-control {
        min-width: 2.75rem;
        padding: 0.15rem 0.25rem;
    }
    #tabla-items-recepcion .input-qty-um-recepcion .input-group-text {
        font-size: 0.65rem;
        padding: 0 0.2rem;
        line-height: 1.1;
        max-width: 2.5rem;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    #tabla-items-recepcion .input-precio-recepcion {
        width: 100%;
        min-width: 4.5rem;
        max-width: 6rem;
    }
    #tabla-items-recepcion .input-importe-linea-recepcion {
        min-width: 3.75rem;
    }
    #tabla-items-recepcion .input-importe-grupo-recepcion {
        flex-wrap: nowrap;
    }
    #tabla-items-recepcion .input-importe-grupo-recepcion .btn-linea-precio-modal {
        padding: 0.15rem 0.4rem;
        line-height: 1.1;
    }
    #tabla-items-recepcion td .celda-importe-linea {
        overflow: visible;
    }
    #tabla-items-recepcion tr.item-recepcion-comentario-precio td > div {
        background: #fff3cd;
        border-left: 3px solid #ffc107;
        padding: 0.25rem 0.5rem;
        border-radius: 0.15rem;
    }
    #tabla-items-recepcion .celda-conversion-recepcion {
        font-size: 0.72rem;
        line-height: 1.25;
    }
    #tabla-items-recepcion .celda-conversion-recepcion .conv-stock {
        white-space: nowrap;
    }
    #tabla-items-recepcion .celda-articulo-recepcion .codigoarticulo {
        width: 6.5rem;
        max-width: 12vw;
    }
    #tabla-items-recepcion .descripcionarticulo {
        font-size: 0.78rem;
    }
    #tabla-items-recepcion .item-fecha-entrega {
        font-size: 0.68rem;
        line-height: 1.15;
        color: #85929e;
        margin-top: 0.12rem;
        font-weight: 400;
    }
    #tabla-items-recepcion .celda-moneda-cot-recepcion select,
    #tabla-items-recepcion .celda-moneda-cot-recepcion .item-cotizacion {
        width: 100%;
        min-width: 0;
        padding: 0.1rem 0.2rem;
        font-size: 0.78rem;
    }
    #tabla-items-recepcion .celda-moneda-cot-recepcion .item-cotizacion {
        margin-top: 0.15rem;
    }
    #tabla-items-recepcion .item-deposito-texto {
        display: block;
        font-size: 0.72rem;
        line-height: 1.2;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 7.5rem;
    }
    #tabla-items-recepcion tr.item-recepcion-comentario-precio td {
        border-top: none;
        padding-top: 0;
        padding-bottom: 0.35rem;
    }
    #tabla-items-recepcion tr.item-recepcion-comentario-precio .item-comentario-precio {
        max-width: 28rem;
        font-size: 0.8rem;
    }
    #tabla-items-recepcion tr.item-recepcion-motivo-rechazo td {
        border-top: none;
        padding-top: 0;
        padding-bottom: 0.35rem;
    }
    #tabla-items-recepcion tr.item-recepcion-motivo-rechazo .item-motivo-rechazo {
        max-width: 28rem;
        font-size: 0.8rem;
    }
    #tabla-items-recepcion tr.item-recepcion-comentario-diferencia td {
        border-top: none;
        padding-top: 0;
        padding-bottom: 0.35rem;
    }
    #tabla-items-recepcion tr.item-recepcion-comentario-diferencia .item-comentario-diferencia {
        max-width: 28rem;
        font-size: 0.8rem;
    }
</style>
@include('stock.recepcion_proveedor.partials.banner_confirmando_styles')

@if($recepcion && $recepcion->fl_precio_pendiente_aprobacion)
<div class="alert alert-info">
    <strong>Precios de remito/factura distintos a la OC:</strong>
    Compras fue notificado para actualizar la orden de compra. Puede confirmar esta recepción con los precios de la OC.
    @if($recepcion->comentario_precio)
        <br><span class="small">{!! nl2br(e($recepcion->comentario_precio)) !!}</span>
    @endif
</div>
@endif

@if($recepcion && $recepcion->resumen_rechazos)
<div class="alert alert-danger">
    <strong>Líneas rechazadas:</strong><br>{!! nl2br(e($recepcion->resumen_rechazos)) !!}
</div>
@endif

@if($recepcion && $recepcion->resumen_diferencias)
<div class="alert alert-warning">
    <strong>Resumen de diferencias:</strong><br>{!! nl2br(e($recepcion->resumen_diferencias)) !!}
</div>
@elseif($recepcion && $recepcion->comentario_precio)
<div class="alert alert-warning">
    <strong>Diferencia de precio:</strong> {{ $recepcion->comentario_precio }}
</div>
@endif

</div>{{-- /rp-solapa-principal --}}

@if($recepcion)
<div id="rp-solapa-historia-estados" class="rp-solapa" style="display:none;">
    @include('stock.recepcion_proveedor.partials.solapa_historia_estados', ['recepcion' => $recepcion])
</div>
@if(! empty($asientoPreview['activo']))
<div id="rp-solapa-asiento-contable" class="rp-solapa" style="display:none;">
    @include('stock.recepcion_proveedor.partials.solapa_asiento_contable', [
        'recepcion' => $recepcion,
        'asientoPreview' => $asientoPreview ?? ['activo' => false],
    ])
</div>
@endif
<div id="rp-solapa-archivos" class="rp-solapa" style="display:none;">
    @include('stock.recepcion_proveedor.partials.solapa_archivos', [
        'recepcion' => $recepcion,
        'soloLectura' => $soloLectura,
    ])
</div>
@if (!empty($mostrar_solapa_ingresos))
<div id="rp-solapa-ingresos" class="rp-solapa" style="display:none;">
    @if (!empty($mostrar_solapa_validacion))
        <div class="alert alert-info py-2">
            La última carga de respuestas de la consulta de ingresos está en la solapa
            <button type="button" class="btn btn-link btn-sm p-0 align-baseline js-rp-abrir-validacion">Validación</button>.
            @if (! empty($urlValidacionAbono))
                También puede
                <a href="{{ $urlValidacionAbono }}">abrir el formulario completo</a>.
            @endif
        </div>
    @endif
    @include('seguridad.ingreso_proveedor.partials.solapa_vinculada', [
        'tickets' => $tickets_ingreso ?? collect(),
        'url_nuevo_ticket_ingreso' => $url_nuevo_ticket_ingreso ?? null,
        'ingresoContexto' => [
            'empresa_id' => optional($recepcion->ordencompras)->empresa_id ?? $recepcion->empresa_id ?? null,
            'proveedor_id' => optional($recepcion->ordencompras)->proveedor_id ?? optional($recepcion->proveedores)->id ?? null,
            'ordencompra_id' => $recepcion->ordencompra_id ?? null,
        ],
    ])
</div>
@endif
@if (!empty($mostrar_solapa_validacion))
<div id="rp-solapa-validacion" class="rp-solapa" style="display:none;">
    @include('stock.recepcion_proveedor.partials.solapa_validacion_abono')
</div>
@endif
@endif

<script>
    window.recepcionProveedorItemsInicial = @json($items);
    window.recepcionProveedorMostrarTra = @json(! empty($mostrarTraRecepcion));
    window.recepcionProveedorGrabaLoteAnita = @json(\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo());
    window.recepcionProveedorPesoBulto = @json(\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo());
    window.recepcionProveedorModoDevolucion = @json($modoDevolucion ?? false);
    window.recepcionProveedorSoloLectura = @json($soloLectura);
    window.recepcionProveedorId = @json($recepcion->id ?? null);
    window.recepcionProveedorDepositoCabeceraId = @json((int) $depositoCabeceraId ?: 0);
    window.recepcionProveedorDepositoCabeceraEmpresaId = @json($depositoCabeceraEmpresaId ? (int) $depositoCabeceraEmpresaId : null);
    window.recepcionProveedorDepositoCabeceraTipo = @json($depositoCabeceraTipo !== '' ? (string) $depositoCabeceraTipo : '');
    window.recepcionProveedorEmpresaIdInicial = @json($empresaIdOc !== '' && $empresaIdOc !== null ? (int) $empresaIdOc : null);
    window.recepcionProveedorOrdencompraIdInicial = @json($ordencompraIdForm);
    window.recepcionProveedorNumeroOcInicial = @json($numeroOcBuscar !== '' && $numeroOcBuscar !== null ? (int) $numeroOcBuscar : null);
    window.recepcionProveedorDescuentoOcInicial = @json($descuentoOcCabecera);
    window.recepcionProveedorTipoarticuloCigarrilloId = @json($tipoArticuloCigarrilloId);
    window.recepcionProveedorMonedas = @json($moneda_query->map(static fn ($m) => ['id' => (int) $m->id, 'abreviatura' => (string) $m->abreviatura])->values());
    @php
        $rpColores = \App\Models\Stock\Color::query()->orderBy('nombre')->get(['id', 'nombre']);
        $rpTalles = \App\Models\Stock\Talle::query()->orderBy('nombre')->get(['id', 'nombre']);
    @endphp
    window.msColoresOpciones = @json($rpColores->map(fn ($c) => ['id' => (int) $c->id, 'nombre' => $c->nombre])->values());
    window.msTallesOpciones = @json($rpTalles->map(fn ($t) => ['id' => (int) $t->id, 'nombre' => $t->nombre])->values());
    window.recepcionProveedorPuedeConsultarOc = @json($puedeConsultarOc);
    window.recepcionProveedorPuedeModificarPrecio = @json($puedeModificarPrecio);
    window.recepcionProveedorPuedeAgregarArticuloExtra = @json($puedeAgregarArticuloExtra);
    window.recepcionProveedorNoPrecargarCantidad = @json(\App\Support\Configuracion\ParametroSistemaSupport::noPrecargarCantidadRecibida());
    window.recepcionProveedorPuedeIntercompany = @json($puedeIntercompanyRecepcion);
    window.recepcionProveedorEmpresaNombreOc = @json($empresaNombreOc);
    window.recepcionProveedorDepositoCabeceraEmpresaNombre = @json($empresaDepositoNombre);
    window.recepcionProveedorModalCatalogoHabilitado = @json(
        config('recepcion_proveedor.modal_articulo_proveedor_habilitado') && ! $soloLectura
    );
    window.recepcionProveedorPreviewCatalogoUrl = @json(
        config('recepcion_proveedor.modal_articulo_proveedor_habilitado') && ! $soloLectura
            ? route('recepcion_proveedor_preview_articulo_proveedor')
            : null
    );
</script>
@if (config('recepcion_proveedor.modal_articulo_proveedor_habilitado') && ! $soloLectura)
@include('stock.recepcion_proveedor.partials.modal_articulo_proveedor')
@endif
@include('stock.recepcion_proveedor.partials.modal_linea_precio')
@if(!($soloLectura ?? false) && !($modoDevolucion ?? false) && (! $recepcion || ($recepcion->estado ?? '') === 'BORRADOR'))
@include('stock.recepcion_proveedor.partials.modal_confirmar_diferencias')
@endif
@include('includes.stock.modalconsultaarticulo')
@include('includes.compras.modal_elegir_articulo_proveedor')
