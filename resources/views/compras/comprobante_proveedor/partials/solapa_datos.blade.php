@if ($data->ordencompra_id ?? null)
<div class="card card-outline card-info mb-3 border-info" id="cp-bloque-ordencompra-destacada">
    <div class="card-body py-3">
        <style>
            #cp-bloque-ordencompra-destacada .cp-oc-label { font-size: .95rem; }
            #cp-bloque-ordencompra-destacada .cp-oc-meta { font-size: .95rem; line-height: 1.45; }
            #cp-bloque-ordencompra-destacada .cp-oc-badge {
                font-size: .9rem;
                font-weight: 600;
                padding: .4em .65em;
                vertical-align: middle;
            }
            #cp-bloque-ordencompra-destacada .h4 { font-size: 1.45rem; }
        </style>
        <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:10px;">
            <div>
                <div class="text-muted cp-oc-label mb-1"><i class="fa fa-file-text-o"></i> Orden de compra del legajo</div>
                <div class="h4 mb-0 text-primary font-weight-bold">
                    OC #{{ $data->ordencompras->numeroordencompra ?? $data->ordencompra_id }}
                </div>
                @php
                    $ccDestBannerId = \App\Support\Compras\ComprobanteProveedorCentrocostoSupport::resolverDesdeOc($data->ordencompras ?? null);
                    $ccDestBanner = null;
                    foreach (($data->ordencompras->ordencompra_articulos ?? []) as $linCcBan) {
                        if ((int) ($linCcBan->centrocostodestino_id ?? 0) === $ccDestBannerId && $linCcBan->centrocostos_destino) {
                            $ccDestBanner = $linCcBan->centrocostos_destino;
                            break;
                        }
                    }
                    if (! $ccDestBanner && optional($data->ordencompras->centrocostos ?? null) && (int) ($data->ordencompras->centrocosto_id ?? 0) === $ccDestBannerId) {
                        $ccDestBanner = $data->ordencompras->centrocostos;
                    }
                @endphp
                @if ($ccDestBanner || $ccDestBannerId > 0)
                <div class="cp-oc-meta mt-1">
                    CC destino:
                    <span class="badge badge-info cp-oc-badge">
                        @if ($ccDestBanner)
                            {{ $ccDestBanner->codigo }} {{ $ccDestBanner->nombre }}
                        @else
                            #{{ $ccDestBannerId }}
                        @endif
                    </span>
                </div>
                @endif
                @if (optional($data->ordencompras->sector_legajocompras ?? null)->nombre)
                <div class="cp-oc-meta mt-1">
                    Sector legajo:
                    <span class="badge badge-secondary cp-oc-badge">{{ $data->ordencompras->sector_legajocompras->nombre }}</span>
                </div>
                @endif
                @php
                    $cpPol = $com_politica ?? [];
                @endphp
                @if ($cpPol['es_anticipada'] ?? false)
                <div class="cp-oc-meta mt-2">
                    <span class="badge badge-warning cp-oc-badge"><i class="fa fa-clock-o"></i> Legajo anticipado</span>
                    @if (($cpPol['tiene_com'] ?? false) || ($cpPol['anticipada_elige_modo'] ?? false))
                        <span class="badge badge-light border cp-oc-badge">Hay COM — puede seguir anticipada o aplicar a recepción</span>
                    @else
                        <span class="badge badge-light border cp-oc-badge">Sin COM todavía</span>
                    @endif
                </div>
                @endif
                @if ($cpPol['contrato_vigente'] ?? false)
                <div class="cp-oc-meta mt-2">
                    <span class="badge badge-info cp-oc-badge">Contrato vigente</span>
                    @if ($cpPol['contrato_requiere_recepcion'] ?? false)
                        <span class="badge badge-warning cp-oc-badge">Recepción obligatoria</span>
                    @else
                        <span class="badge badge-secondary cp-oc-badge">Sin recepción</span>
                        @if (($cpPol['contrato_imputacion'] ?? '') === \App\Support\Compras\OrdencompraContratoRutaFacturaSupport::IMPUTACION_ARTICULOS)
                            <span class="badge badge-light border cp-oc-badge">Cuenta de artículos OC</span>
                        @elseif (($cpPol['contrato_imputacion'] ?? '') === \App\Support\Compras\OrdencompraContratoRutaFacturaSupport::IMPUTACION_MANUAL)
                            @php
                                $ctaContratoFactura = $data->ordencompras->contrato_cuentacontables ?? null;
                                $ctaContratoTxt = trim(($ctaContratoFactura->codigo ?? '').' '.($ctaContratoFactura->nombre ?? ''));
                            @endphp
                            <span class="badge badge-light border cp-oc-badge">Cuenta del contrato{{ $ctaContratoTxt !== '' ? ': '.$ctaContratoTxt : '' }}</span>
                        @endif
                    @endif
                </div>
                @elseif ($cpPol['contrato_fuera_de_vigencia'] ?? false)
                <div class="alert alert-warning py-1 px-2 mt-2 mb-0 cp-oc-meta">
                    El contrato de esta OC no está vigente. Se aplica el flujo estándar de la empresa.
                </div>
                @endif
            </div>
            <div class="d-flex flex-wrap" style="gap:6px;">
                @if (! empty($url_paquete_legajo))
                <button type="button"
                        class="btn btn-outline-dark btn-sm js-cp-ver-legajo"
                        data-url-paquete="{{ $url_paquete_legajo }}"
                        data-numero="{{ $data->ordencompras->numeroordencompra ?? $data->ordencompra_id }}"
                        data-precarga-id="{{ (int) old('precarga_comprobante_proveedor_id', $data->precarga_comprobante_proveedor_id ?? 0) }}"
                        data-comprobante-id="{{ (int) ($data->id ?? 0) }}"
                        data-letra="{{ old('letra', $data->letra ?? '') }}"
                        data-sucursal="{{ (int) old('sucursal', $data->sucursal ?? 0) }}"
                        data-nro="{{ (int) old('numerocomprobante', $data->numerocomprobante ?? 0) }}">
                    <i class="fa fa-folder-open-o"></i> Ver legajo
                </button>
                @endif
                @if (! empty($cp_puede_devolver_compras) && ! empty($url_devolver_compras))
                <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#modalCpDevolverCompras"
                        title="Vuelve el legajo de Cuentas a pagar a Compras">
                    <i class="fa fa-reply"></i> Volver legajo a Compras
                </button>
                @endif
                @php
                    $idsComVer = array_values(array_filter(array_map('intval', (array) old(
                        'recepcion_proveedor_ids',
                        $recepciones_seleccionadas ?? []
                    ))));
                    if ($idsComVer === [] && ($recepciones_disponibles ?? collect())->isNotEmpty()) {
                        $primeraCom = ($recepciones_disponibles ?? collect())->first();
                        $idPrimeraCom = (int) ($primeraCom->id ?? 0);
                        if ($idPrimeraCom > 0) {
                            $idsComVer = [$idPrimeraCom];
                        }
                    }
                    $urlVerCom = null;
                    if (
                        ($idsComVer[0] ?? 0) > 0
                        && (can('editar-recepcion-proveedor', false) || can('listar-recepcion-proveedor', false))
                    ) {
                        $urlVerCom = route('editar_recepcion_proveedor', [
                            'id' => (int) $idsComVer[0],
                            'origen' => 'modal_consulta',
                            'vista' => 'consulta',
                        ]);
                    }
                @endphp
                @if ($data->ordencompra_id ?? null)
                <a href="{{ route('editar_ordencompra', ['id' => $data->ordencompra_id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener"
                   title="Abre la OC en otra pestaña (consulta)">
                    <i class="fa fa-file-text-o"></i> Ver OC
                </a>
                @endif
                @if ($urlVerCom)
                <a href="{{ $urlVerCom }}"
                   class="btn btn-outline-info btn-sm" target="_blank" rel="noopener"
                   title="Abre la COM en otra pestaña (consulta)">
                    <i class="fa fa-truck"></i> Ver COM
                </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endif
@php
    $cpColLabel = 'col-lg-4 col-form-label control-label text-right pr-2';
    $cpColInput = 'col-lg-8';
    $tipoSelId = (int) old('tipotransaccion_compra_id', $data->tipotransaccion_compra_id ?? 0);
    $tipoAbrevActual = (string) ($data->tipotransaccion_compras->abreviatura ?? '');
    $tipoNombreActual = (string) ($data->tipotransaccion_compras->nombre ?? '');
    if ($tipoAbrevActual === '' && $tipoSelId > 0) {
        foreach ($tipotransaccion_compra_query ?? [] as $tipoOptAbrev) {
            if ((int) $tipoOptAbrev->id === $tipoSelId) {
                $tipoAbrevActual = (string) ($tipoOptAbrev->abreviatura ?? '');
                $tipoNombreActual = (string) ($tipoOptAbrev->nombre ?? '');
                break;
            }
        }
    }
    $centrocostoOcId = \App\Support\Compras\ComprobanteProveedorCentrocostoSupport::resolverDesdeOc($data->ordencompras ?? null);
    $desdePrecarga = (int) ($data->precarga_comprobante_proveedor_id ?? 0) > 0;
@endphp
<div class="row">
    <div class="col-sm-6">
        @include('includes.form-empresa-asignada', [
            'empresa_query' => $empresa_query,
            'empresa_id' => old('empresa_id', $data->empresa_id ?? session('empresa_id')),
            'mostrar_id' => true,
            'col_label' => $cpColLabel,
            'col_input' => $cpColInput,
        ])
        @php
            $nombreProveedorForm = ($data ?? null)?->proveedores?->nombre;
            $codigoProveedorForm = ($data ?? null)?->proveedores?->codigo;
            if (($nombreProveedorForm === null || $nombreProveedorForm === '')
                && filled(($data ?? null)?->proveedor_nombre_eventual ?? null)
            ) {
                $nombreProveedorForm = (string) $data->proveedor_nombre_eventual;
                $codigoProveedorForm = $codigoProveedorForm ?: 'EVT';
            }
        @endphp
        @include('includes.compras.campo_proveedor_consulta', [
            'proveedor_id' => ($data ?? null)?->proveedor_id,
            'codigo_proveedor' => $codigoProveedorForm,
            'nombre_proveedor' => $nombreProveedorForm,
            'estado_proveedor' => ($data ?? null)?->proveedores?->estado,
            'requerido' => empty($origen_ingreso_egreso),
            'mostrar_aviso_cuenta' => empty($origen_ingreso_egreso),
            'mostrar_aviso_suspendido' => empty($origen_ingreso_egreso),
            'solo_lectura_codigo' => ! empty($bloqueado_edicion) || ! empty($origen_ingreso_egreso),
            'autofocus' => ! ($esEdicion ?? false),
            'col_label' => $cpColLabel,
            'col_input' => $cpColInput,
        ])
        @include('compras.partials.campo_proveedor_servicio', [
            'data' => $data ?? null,
            'proveedor_id' => ($data ?? null)?->proveedor_id,
            'proveedor_servicio_id' => ($data ?? null)?->proveedor_servicio_id,
            'servicio_cliente' => ($data ?? null)?->servicio_cliente,
            'solo_lectura' => ! empty($bloqueado_edicion) || ! empty($origen_ingreso_egreso),
            'col_label' => $cpColLabel,
            'col_input' => $cpColInput,
        ])
        @if (! empty($origen_ingreso_egreso) && filled(($data ?? null)?->proveedor_documento_eventual ?? null))
        <div class="form-group row">
            <label class="{{ $cpColLabel }}">CUIT eventual</label>
            <div class="{{ $cpColInput }}">
                <input type="text" class="form-control" readonly value="{{ $data->proveedor_documento_eventual }}">
            </div>
        </div>
        @endif
        @include('compras.partials.campo_consulta_tipotransaccion_compra', [
            'prefix' => 'comprobante_proveedor',
            'tipoId' => $tipoSelId,
            'abreviatura' => $tipoAbrevActual,
            'nombre' => $tipoNombreActual,
            'inputName' => 'tipotransaccion_compra_id',
            'inputId' => 'tipotransaccion_compra_id',
            'required' => true,
            'solo_lectura' => ! empty($bloqueado_edicion),
            'col_label' => $cpColLabel,
            'col_input' => $cpColInput,
            'centrocosto_id' => $centrocostoOcId,
        ])
        @php
            $letraCp = old('letra', $data->letra ?? '');
            if ($letraCp === null || $letraCp === '') {
                // Proveedor del exterior (país ≠ Argentina) => letra E; si no, según su condición de IVA.
                $letraCp = \App\Support\Compras\ProveedorExteriorSupport::esDelExterior(
                    (int) optional($data->proveedores ?? null)->pais_id
                ) === true
                    ? \App\Support\Compras\ProveedorExteriorSupport::LETRA_EXTERIOR
                    : \App\Support\Configuracion\CondicionivaLetraComprasSupport::letra(
                        optional($data->proveedores ?? null)->condicionivas
                    );
            } else {
                $letraCp = strtoupper(substr(trim((string) $letraCp), 0, 1));
            }
        @endphp
        <div class="form-group row">
            <label class="{{ $cpColLabel }} requerido">Número</label>
            <div class="{{ $cpColInput }}">
                <div class="d-flex align-items-center flex-wrap" style="gap:6px;">
                    @php
                        // E = factura/comprobante del exterior. Si el comprobante trae otra letra (histórico/importado), se conserva.
                        $letrasCpOpciones = array_fill_keys(\App\Support\Compras\ProveedorExteriorSupport::LETRAS_COMPROBANTE, null);
                        foreach ($letrasCpOpciones as $k => $_) { $letrasCpOpciones[$k] = $k === 'E' ? 'E (exterior)' : $k; }
                        if ($letraCp !== '' && ! array_key_exists($letraCp, $letrasCpOpciones)) {
                            $letrasCpOpciones[$letraCp] = $letraCp;
                        }
                    @endphp
                    <select name="letra" id="letra" class="form-control text-center" required
                        title="Letra del comprobante. E = factura del exterior"
                        style="width:6.5rem; flex:0 0 6.5rem; padding-left:.4rem; padding-right:.2rem;">
                        <option value="">--</option>
                        @foreach ($letrasCpOpciones as $valorLetra => $etiquetaLetra)
                            <option value="{{ $valorLetra }}" @if ($letraCp === $valorLetra) selected @endif>{{ $etiquetaLetra }}</option>
                        @endforeach
                    </select>
                    <span class="text-muted">#</span>
                    <input type="text" name="sucursal" id="sucursal" class="form-control text-right"
                        inputmode="numeric" pattern="[0-9]*" maxlength="10" autocomplete="off"
                        value="{{ old('sucursal', $data->sucursal ?? '') }}" required style="width:5.5rem; flex:0 0 5.5rem;">
                    <span class="text-muted">#</span>
                    <input type="text" name="numerocomprobante" id="numerocomprobante" class="form-control text-right"
                        inputmode="numeric" pattern="[0-9]*" maxlength="10" autocomplete="off"
                        value="{{ old('numerocomprobante', $data->numerocomprobante ?? '') }}" required style="flex:1; min-width:7rem;">
                </div>
                <small id="cp-numeracion-auto-hint" class="form-text text-info d-none">
                    Numeración automática correlativa al guardar (si se deja vacío, el sistema asigna el siguiente número).
                </small>
            </div>
        </div>
        <div class="form-group row">
            <label for="modo_carga" class="{{ $cpColLabel }}">Modo de carga</label>
            <div class="{{ $cpColInput }}">
                @php
                    $comObligatoria = (bool) ($com_obligatoria ?? false);
                    $comPolitica = $com_politica ?? [];
                    $sinComPorTipo = (bool) ($comPolitica['sin_com_por_tipo'] ?? false);
                    $permiteAnticipada = (bool) ($comPolitica['permite_factura_anticipada'] ?? false);
                    $anticipadaEligeModo = (bool) ($comPolitica['anticipada_elige_modo'] ?? false);
                    $bloqueaSinCom = (bool) ($comPolitica['bloquea_sin_com'] ?? false);
                    $contratoVigente = (bool) ($comPolitica['contrato_vigente'] ?? false);
                    $contratoRequiereRecepcion = (bool) ($comPolitica['contrato_requiere_recepcion'] ?? false);
                    $contratoImputacion = (string) ($comPolitica['contrato_imputacion'] ?? '');
                    $contratoFueraVigencia = (bool) ($comPolitica['contrato_fuera_de_vigencia'] ?? false);
                    $modoActual = old('modo_carga', $data->modo_carga ?? '');
                    if ($sinComPorTipo) {
                        $modoActual = \App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION;
                    } elseif ($contratoVigente && $contratoRequiereRecepcion) {
                        $modoActual = \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION;
                    } elseif ($contratoVigente && ! $contratoRequiereRecepcion) {
                        $modoActual = \App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION;
                    } elseif ($comObligatoria) {
                        $modoActual = \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION;
                    } elseif ($permiteAnticipada) {
                        $modoActual = \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC;
                    } elseif ($anticipadaEligeModo
                        && ! in_array($modoActual, [
                            \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION,
                            \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC,
                        ], true)) {
                        $modoActual = \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC;
                    }
                @endphp
                @if (! empty($origen_ingreso_egreso))
                    <input type="hidden" name="modo_carga" id="modo_carga" value="{{ $modoActual ?: \App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION }}">
                    <input type="text" class="form-control" readonly
                        value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta($modoActual ?: \App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION) }}">
                    <small class="form-text text-muted">Factura fiscal nacida en Ingresos y egresos (sin circuito OC/COM).</small>
                @elseif ($sinComPorTipo)
                    <input type="hidden" name="modo_carga" id="modo_carga" value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION }}">
                    <input type="text" class="form-control" readonly
                        value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION) }}">
                    <small class="form-text text-muted" id="cp-ayuda-modo-carga">
                        {{ \App\Support\Compras\OrdencompraLegajoDocumentoTipoSupport::mensajeSinRecepcionPorTipo($comPolitica['tipo_documento'] ?? null) }}
                    </small>
                @elseif ($contratoVigente && $contratoRequiereRecepcion)
                    <input type="hidden" name="modo_carga" id="modo_carga" value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION }}">
                    <input type="text" class="form-control" readonly
                        value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) }}">
                    <small class="form-text text-muted">Fijado por el contrato vigente: recepción COM obligatoria.</small>
                @elseif ($contratoVigente && ! $contratoRequiereRecepcion)
                    <input type="hidden" name="modo_carga" id="modo_carga" value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION }}">
                    <input type="text" class="form-control" readonly
                        value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::SIN_RECEPCION) }}">
                    <small class="form-text text-muted">
                        Fijado por el contrato vigente: factura sin recepción.
                        @if ($contratoImputacion === \App\Support\Compras\OrdencompraContratoRutaFacturaSupport::IMPUTACION_ARTICULOS)
                            El neto se imputa con las cuentas de los artículos de la OC.
                        @elseif ($contratoImputacion === \App\Support\Compras\OrdencompraContratoRutaFacturaSupport::IMPUTACION_MANUAL)
                            Indique la cuenta DEBE del neto en cada renglón.
                        @endif
                    </small>
                @elseif ($comObligatoria)
                    <input type="hidden" name="modo_carga" id="modo_carga" value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION }}">
                    <input type="text" class="form-control" readonly
                        value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) }}">
                    <small class="form-text text-muted">Fijado: hay recepciones COM disponibles (flujo OC/COM/factura).</small>
                @elseif ($permiteAnticipada)
                    <input type="hidden" name="modo_carga" id="modo_carga" value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC }}">
                    <input type="text" class="form-control" readonly
                        value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC) }}">
                    <small class="form-text text-muted">
                        @if (!empty($comPolitica['tiene_com']))
                            Legajo anticipado: puede cargar factura(s) anticipada(s) sin COM según el plan de comprobantes a venir. Luego podrá aplicar a recepción.
                        @else
                            OC anticipada sin COM todavía → factura anticipada. Puede haber varias en el mismo legajo.
                        @endif
                    </small>
                @elseif ($anticipadaEligeModo)
                    <select name="modo_carga" id="modo_carga" class="form-control">
                        <option value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC }}"
                            @if ($modoActual === \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC) selected @endif>
                            {{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_OC) }}
                            (seguir anticipada)
                        </option>
                        <option value="{{ \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION }}"
                            @if ($modoActual === \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) selected @endif>
                            {{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta(\App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) }}
                        </option>
                    </select>
                    <small class="form-text text-muted">
                        OC anticipada con recepción (Anita): puede aplicar a la COM o cargar otra factura anticipada.
                        Contra COM se descuenta lo ya facturado en el legajo.
                    </small>
                @else
                    <select name="modo_carga" id="modo_carga" class="form-control">
                        @foreach ($modos_carga as $modo)
                            <option value="{{ $modo }}" @if ($modoActual === $modo) selected @endif>
                                {{ \App\Support\Compras\ComprobanteProveedorModoCarga::etiqueta($modo) }}
                            </option>
                        @endforeach
                    </select>
                    @if ($bloqueaSinCom)
                    <div class="alert alert-danger py-2 mt-2 mb-0 small">
                        Esta empresa exige COM y la OC no es anticipada: confirme una recepción con provisión antes de cargar la factura.
                    </div>
                    @endif
                @endif
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group row">
            <label for="fechacomprobante" class="{{ $cpColLabel }} requerido">Fecha comprobante</label>
            <div class="col-lg-5">
                @php
                    $fechaCompValor = old(
                        'fechacomprobante',
                        $data->fechacomprobante instanceof \DateTimeInterface
                            ? $data->fechacomprobante->format('Y-m-d')
                            : ($data->fechacomprobante ?? date('Y-m-d'))
                    );
                    $fechaIvaGuardada = ($esEdicion ?? false)
                        ? \App\Support\Compras\ComprobanteProveedorFechaContableSupport::formatear($data->fechaiva ?? null)
                        : '';
                    $fechaIvaMinOperable = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::fechaMinimaOperable(
                        (int) ($data->empresa_id ?? 0)
                    );
                    $rangosAperturaCuentasPagar = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::rangosAperturaActivaCuentasPagar(
                        (int) ($data->empresa_id ?? 0)
                    );
                    $fechaIvaTope = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::fechaTopeEnCarga(
                        ($esEdicion ?? false) ? $data : null,
                        $fechaCompValor
                    );
                    $fechaIvaMin = $fechaIvaMinOperable;
                    if ($fechaIvaMin !== null && $fechaIvaMin > $fechaIvaTope) {
                        $fechaIvaMin = null;
                    }
                    $fechaIvaModelo = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::formatear($data->fechaiva ?? null);
                    $fechaIvaValor = old('fechaiva', $fechaIvaModelo ?: $fechaIvaTope);
                    $fechaHoyCarga = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::fechaCargaHoy();
                    $fechaCompToleranciaDias = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::diasToleranciaComprobantePosteriorAContabilizacion();
                    $fechaCompMaxFuturo = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::fechaComprobanteMaximaYmd();
                @endphp
                <input type="date" name="fechacomprobante" id="fechacomprobante" class="form-control"
                    min="{{ \App\Support\Compras\ComprobanteProveedorFechaContableSupport::anioMinimoComprobante() }}-01-01"
                    data-tolerancia-dias="{{ $fechaCompToleranciaDias }}"
                    data-max-futuro="{{ $fechaCompMaxFuturo }}"
                    value="{{ $fechaCompValor }}" required>
            </div>
        </div>
        <div class="form-group row">
            <label for="fechaiva" class="{{ $cpColLabel }} requerido">Fecha IVA / contabilizaci&oacute;n</label>
            <div class="col-lg-5">
                <input type="date" name="fechaiva" id="fechaiva" class="form-control" required
                    max="{{ $fechaIvaTope }}"
                    @if ($fechaIvaMin) min="{{ $fechaIvaMin }}" @endif
                    data-hoy="{{ $fechaHoyCarga }}"
                    data-fecha-guardada="{{ $fechaIvaGuardada }}"
                    data-min-operable="{{ $fechaIvaMinOperable }}"
                    data-cierre-hasta="{{ $fechaIvaMinOperable ? \App\Support\Compras\ComprobanteProveedorFechaContableSupport::fechaCierreCuentasPagar((int) ($data->empresa_id ?? 0)) : '' }}"
                    data-aperturas="{{ json_encode($rangosAperturaCuentasPagar) }}"
                    value="{{ $fechaIvaValor }}">
            </div>
        </div>
        <div class="form-group row">
            <label for="fechavencimiento" class="{{ $cpColLabel }}">Vencimiento</label>
            <div class="col-lg-5">
                <input type="date" name="fechavencimiento" id="fechavencimiento" class="form-control"
                    value="{{ old('fechavencimiento', $data->fechavencimiento instanceof \DateTimeInterface ? $data->fechavencimiento->format('Y-m-d') : ($data->fechavencimiento ?? '')) }}">
            </div>
        </div>
        @if ($data->precarga_comprobante_proveedor_id ?? null)
        <div class="form-group row">
            <label class="{{ $cpColLabel }}">Precarga</label>
            <div class="{{ $cpColInput }}">
                <p class="form-control-plaintext mb-0">
                    #{{ $data->precarga_comprobante_proveedor_id }}
                    @if (can('editar-precarga-proveedores', false))
                    <a href="{{ route('editar_precarga_comprobante_proveedor', ['id' => $data->precarga_comprobante_proveedor_id]) }}" target="_blank" rel="noopener" class="text-primary">Abrir precarga</a>
                    @endif
                </p>
            </div>
        </div>
        @endif
        @include('compras.partials.campo_provincia_destino', [
            'data' => $data ?? null,
            'col_label' => $cpColLabel,
            'col_input' => $cpColInput,
            'requerido' => true,
            'help' => '',
        ])
    </div>
    <div class="col-sm-6">
        @if ($desdePrecarga)
        <div class="form-group row">
            <label for="tipo_autorizacion" class="{{ $cpColLabel }}">Tipo autorización</label>
            <div class="col-lg-3">
                @php
                    $tipoAut = old('tipo_autorizacion', $data->tipo_autorizacion ?? (filled(old('numerocae', $data->numerocae ?? '')) ? 'CAE' : ''));
                @endphp
                <select name="tipo_autorizacion" id="tipo_autorizacion" class="form-control" readonly disabled>
                    <option value="">—</option>
                    @foreach (\App\Support\Compras\ComprobanteProveedorTipoAutorizacion::todos() as $tipoOpt)
                        <option value="{{ $tipoOpt }}" @selected($tipoAut === $tipoOpt)>{{ $tipoOpt }}</option>
                    @endforeach
                </select>
                <input type="hidden" name="tipo_autorizacion" value="{{ $tipoAut }}">
            </div>
            <label for="numerocae" class="col-lg-2 col-form-label control-label text-right pr-2">Nº CAE/CAEA</label>
            <div class="col-lg-3">
                <input type="text" name="numerocae" id="numerocae" class="form-control" readonly
                    value="{{ old('numerocae', $data->numerocae ?? '') }}">
            </div>
        </div>
        <div class="form-group row">
            <div class="{{ $cpColLabel }}"></div>
            <div class="{{ $cpColInput }}">
                <small class="form-text text-muted mt-0">Datos de la precarga (solo lectura). CAEA puede repetirse; CAE/CAI se controlan como únicos.</small>
            </div>
        </div>
        <div class="form-group row">
            <label for="fechavencimientocae" class="{{ $cpColLabel }}">Vto. CAE</label>
            <div class="col-lg-5">
                <input type="date" name="fechavencimientocae" id="fechavencimientocae" class="form-control" readonly
                    value="{{ old('fechavencimientocae', $data->fechavencimientocae instanceof \DateTimeInterface ? $data->fechavencimientocae->format('Y-m-d') : ($data->fechavencimientocae ?? '')) }}">
            </div>
        </div>
        @endif
        <div class="form-group row">
            <label for="moneda_id" class="{{ $cpColLabel }} requerido">Moneda</label>
            <div class="col-lg-3">
                @php
                    $monedaSelId = (int) old('moneda_id', $data->moneda_id ?? 1);
                @endphp
                <select name="moneda_id" id="moneda_id" class="form-control" required
                    @if (! empty($bloqueado_edicion)) disabled @endif>
                    @foreach ($moneda_query ?? [] as $monedaOpt)
                        <option value="{{ $monedaOpt->id }}"
                            @selected($monedaSelId === (int) $monedaOpt->id)>
                            {{ $monedaOpt->nombre }}@if (filled($monedaOpt->abreviatura ?? null)) ({{ $monedaOpt->abreviatura }})@endif
                        </option>
                    @endforeach
                </select>
                @if (! empty($bloqueado_edicion))
                    <input type="hidden" name="moneda_id" value="{{ $monedaSelId }}">
                @endif
            </div>
            <label for="cotizacion" class="col-lg-2 col-form-label control-label text-right pr-2">Cotización</label>
            <div class="col-lg-3">
                @php
                    $cotDiaRef = (float) ($cotizacion_dia ?? 1);
                    $cotOrigenRef = (string) ($cotizacion_origen ?? 'dia');
                    $cotFacturaRef = $cotizacion_factura !== null ? (float) $cotizacion_factura : null;
                @endphp
                <input type="number" step="0.0001" name="cotizacion" id="cotizacion" class="form-control text-right"
                    value="{{ old('cotizacion', $data->cotizacion ?? 1) }}"
                    @if (! empty($bloqueado_edicion)) readonly @endif
                    data-cotizacion-origen="{{ $cotOrigenRef }}"
                    data-cotizacion-dia="{{ $cotDiaRef }}"
                    data-cotizacion-factura="{{ $cotFacturaRef !== null ? $cotFacturaRef : '' }}">
            </div>
        </div>
        <div class="form-group row">
            <div class="{{ $cpColLabel }}"></div>
            <div class="{{ $cpColInput }}">
                <small id="cp-cotizacion-dia-hint" class="form-text text-muted mt-0">
                    @if ((int) old('moneda_id', $data->moneda_id ?? 1) > 1)
                        Cotización del día (venta): <strong id="cp-cotizacion-dia-valor">{{ number_format($cotDiaRef, 4, ',', '.') }}</strong>
                        @if ($cotFacturaRef !== null && abs($cotFacturaRef - $cotDiaRef) > 0.0000005)
                            · En factura/precarga: <strong id="cp-cotizacion-factura-valor">{{ number_format($cotFacturaRef, 4, ',', '.') }}</strong>
                            (campo usa la de factura/precarga)
                        @endif
                    @else
                        Pesos: se graba la cotización del día (dólar): <strong id="cp-cotizacion-dia-valor">{{ number_format($cotDiaRef, 4, ',', '.') }}</strong>
                    @endif
                </small>
                <small id="cp-aviso-cotizacion-com" class="form-text text-muted">
                    En ME: si difiere de una recepción del período abierto, se actualiza esa recepción. Si el período de la recepción ya está cerrado, la diferencia de cambio se contabiliza en el mes de la factura. Por encima de la tolerancia de tipo de cambio de la configuración del comprobante de proveedor, queda en borrador para Mis aprobaciones.
                </small>
                <small id="cp-aviso-cotizacion-anticipo-me" class="form-text text-info d-none" role="status">
                    Anticipo sin recepción: la cotización es ARS por 1 unidad de la moneda de la factura (del comprobante; si falta, la del día). Si el anticipo es una cuota de la OC, preferí la misma moneda que la OC (<strong id="cp-aviso-cotizacion-anticipo-me-oc">—</strong>).
                </small>
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group row mb-2 align-items-center">
            <label for="subtotal" class="{{ $cpColLabel }} mb-0">Importes</label>
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center" style="gap:.5rem 1rem;">
                    <div class="d-flex align-items-center" style="gap:.35rem;">
                        <span class="text-muted small text-nowrap">Subtotal</span>
                        <input type="text" inputmode="decimal" name="subtotal" id="subtotal"
                            class="form-control form-control-sm js-monto-ar text-right bg-light"
                            style="width:7.5rem;"
                            value="{{ number_format((float) old('subtotal', $data->subtotal ?? 0), 2, ',', '.') }}"
                            readonly tabindex="-1"
                            title="Se calcula con la suma de conceptos netos">
                    </div>
                    <div class="d-flex align-items-center" style="gap:.35rem;">
                        <span class="text-muted small text-nowrap">Total</span>
                        <input type="text" inputmode="decimal" name="total" id="total"
                            class="form-control form-control-sm js-monto-ar text-right bg-light"
                            style="width:7.5rem;"
                            value="{{ number_format((float) old('total', $data->total ?? 0), 2, ',', '.') }}"
                            readonly tabindex="-1"
                            title="Se calcula con la suma de todos los conceptos">
                    </div>
                    @php
                        $cpIdExcluirPago = (int) ($data->id ?? 0);
                        $excluirPagoOn = $cpIdExcluirPago > 0
                            ? (int) ($data->getAttributes()['bloqueado_pago'] ?? 0) === 1
                            : (bool) old('excluir_circuito_pago');
                    @endphp
                    @if (! empty($puede_excluir_circuito_pago) && empty($origen_ingreso_egreso))
                        <label class="mb-0 small text-muted text-nowrap" style="font-weight:400;cursor:pointer;"
                               title="No entra a propuestas, órdenes de pago ni a la proyección. Sigue en la deuda del proveedor.">
                            <input type="checkbox" name="excluir_circuito_pago" id="excluir_circuito_pago" value="1"
                                   class="align-middle"
                                   @checked($excluirPagoOn)
                                   @if ($cpIdExcluirPago > 0)
                                       form="form-cp-excluir-pago"
                                       onchange="if(!confirm(this.checked?'La factura queda fuera de propuestas, órdenes de pago y de la proyección. Sigue en la deuda. ¿Confirmar?':'La factura vuelve al circuito de pago y a la proyección. ¿Confirmar?')){this.checked=!this.checked;return;} this.form.submit();"
                                   @endif
                            >
                            Fuera de pago
                        </label>
                    @elseif ($excluirPagoOn)
                        <span class="small text-muted text-nowrap" title="No entra a propuestas, órdenes de pago ni a la proyección. Sigue en la deuda del proveedor.">Fuera de pago</span>
                    @endif
                </div>
                <small class="form-text text-muted mt-1 mb-0">Calculados desde conceptos.</small>
            </div>
        </div>
        <div class="form-group row mb-2">
            <label for="leyenda" class="{{ $cpColLabel }}">Leyenda</label>
            <div class="{{ $cpColInput }}">
                <textarea name="leyenda" id="leyenda" class="form-control form-control-sm" rows="2"
                    title="Enter abre Conceptos IVA. Mayús+Enter agrega una línea."
                    @if (! empty($bloqueado_edicion)) readonly @endif>{{ old('leyenda', $data->leyenda ?? '') }}</textarea>
                @php
                    $mostrarSugerenciaLeyendaOc = empty($bloqueado_edicion)
                        && (int) ($data->ordencompra_id ?? 0) > 0
                        && trim((string) old('leyenda', $data->leyenda ?? '')) === '';
                @endphp
                @if ($mostrarSugerenciaLeyendaOc)
                <div id="cp-leyenda-sugerencia" class="mt-1 d-none">
                    <small id="cp-leyenda-sugerencia-texto" class="form-text text-muted mt-0 d-block"></small>
                    <div id="cp-leyenda-sugerencia-acciones" class="mt-1 d-none">
                        <button type="button" class="btn btn-outline-primary btn-sm" id="cp-leyenda-sugerencia-incluir">Incluir</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="cp-leyenda-sugerencia-dejar">Dejar vacía</button>
                    </div>
                </div>
                @endif
            </div>
        </div>
        @php
            $paraRevisarOn = (bool) old('pararevisar', $data->pararevisar ?? false);
            $esFceOn = (bool) old('es_fce', $data->es_fce ?? false);
        @endphp
        <div class="form-group row mb-1 align-items-center">
            <div class="{{ $cpColLabel }}"></div>
            <div class="col-lg-8 d-flex flex-wrap align-items-center" style="gap:1rem 1.5rem;">
                <input type="hidden" name="pararevisar" value="0">
                <div class="custom-control custom-switch custom-control-inline mb-0">
                    <input type="checkbox" class="custom-control-input" name="pararevisar" id="pararevisar"
                           value="1" @checked($paraRevisarOn)>
                    <label class="custom-control-label" for="pararevisar" title="Marcar si requiere revisi&oacute;n antes de contabilizar">Para revisar</label>
                </div>
                <input type="hidden" name="es_fce" value="0">
                <div class="custom-control custom-switch custom-control-inline mb-0">
                    <input type="checkbox" class="custom-control-input" name="es_fce" id="es_fce"
                           value="1" @checked($esFceOn)>
                    <label class="custom-control-label" for="es_fce" title="Factura de cr&eacute;dito electr&oacute;nica">FCE</label>
                </div>
            </div>
        </div>
    </div>
</div>
