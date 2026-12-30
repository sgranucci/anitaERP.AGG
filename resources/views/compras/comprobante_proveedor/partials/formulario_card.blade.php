@php
    $mostrarContabilizar = can('contabilizar-comprobante-proveedor', false)
        && (
            ! ($esEdicion ?? false)
            || (
                ($data->estado ?? '') !== \App\Support\Compras\ComprobanteProveedorEstados::CONTABILIZADO
                && ($data->estado ?? '') !== \App\Support\Compras\ComprobanteProveedorEstados::ANULADO
                && empty($tiene_pagos)
            )
        );
    $retornoListadoQuery = $retornoListadoQuery ?? \App\Support\Listado\QueryRetornoListado::desdeRequestSiIndex(
        request(),
        \App\Support\Compras\ComprobanteProveedorListadoFiltros::class
    );
    $rutaContabilizar = ($esEdicion ?? false)
        ? route('contabilizar_comprobante_proveedor', ['id' => $data->id] + $retornoListadoQuery)
        : null;
    $origenPrecarga = (string) (optional($data->precarga_comprobante_proveedores)->origen_entrada ?? '');
    $desdeIaErp = ! ($esEdicion ?? false)
        && \App\Support\Compras\PrecargaComprobanteOrigenEntrada::esLecturaIa($origenPrecarga);
    $pideCuentaGastoIa = $desdeIaErp && (int) ($data->ordencompra_id ?? 0) <= 0;
    $anitaEnLinea = \App\Support\Compras\ComprobanteProveedorAnitaBridgeGate::grabacionEnLineaHabilitada();
    $horasBridge = config('comprobante_proveedor_anita.sync_bridge.horas', ['13:10', '16:10']);
    if (! is_array($horasBridge) || $horasBridge === []) {
        $horasBridge = ['13:10', '16:10'];
    }
    $textoHorasBridge = implode(' y ', $horasBridge);
    $generaAsientoTipoConfirm = (bool) ($generaAsientoTipo ?? true);
    $textoConfirmContabilizarConAsiento = $anitaEnLinea
        ? '¿Confirmar / contabilizar el comprobante? Genera asiento, cuenta corriente y sync Anita.'
        : '¿Confirmar / contabilizar el comprobante? Genera asiento y cuenta corriente. Anita se graba en segundo plano.';
    $textoConfirmContabilizarSinAsiento = '¿Confirmar / contabilizar el comprobante? Genera cuenta corriente (este tipo no lleva asiento contable).';
    $textoConfirmGuardarYContabilizarConAsiento = $anitaEnLinea
        ? '¿Guardar y contabilizar el comprobante? Genera asiento, cuenta corriente y sync Anita.'
        : '¿Guardar y contabilizar el comprobante? Genera asiento y cuenta corriente. Anita se graba en segundo plano.';
    $textoConfirmGuardarYContabilizarSinAsiento = '¿Guardar y contabilizar el comprobante? Genera cuenta corriente (este tipo no lleva asiento contable).';
    $textoConfirmContabilizar = $generaAsientoTipoConfirm
        ? $textoConfirmContabilizarConAsiento
        : $textoConfirmContabilizarSinAsiento;
    $textoConfirmGuardarYContabilizar = $generaAsientoTipoConfirm
        ? $textoConfirmGuardarYContabilizarConAsiento
        : $textoConfirmGuardarYContabilizarSinAsiento;
    $textoConfirmActualizarContabilizado = $anitaEnLinea
        ? 'El comprobante está contabilizado. Al guardar se regenerará el asiento, la cuenta corriente y Anita. ¿Continuar?'
        : 'El comprobante está contabilizado. Al guardar se regenera el asiento y la cuenta corriente. Si ya estaba en Anita se borra ahora y se vuelve a grabar en segundo plano. ¿Continuar?';
    $textoConfirmActualizarConPagos = 'El comprobante tiene pagos. Se actualizan los conceptos, las cuentas y los centros de costo, y se reemplaza el asiento. El monto total no puede cambiar y los pagos siguen aplicados. ¿Continuar?';
    if (! $generaAsientoTipoConfirm) {
        $textoConfirmActualizarContabilizado = 'El comprobante está contabilizado. Al guardar se regenerará la cuenta corriente (este tipo no lleva asiento). ¿Continuar?';
    }
    $syncAnita = (string) (isset($data) ? ($data->anita_sync_estado ?? '') : '');
    $ocParaHint = $data->ordencompras ?? null;
    $ocMonedaIdHint = $ocParaHint
        ? \App\Support\Compras\ComprobanteProveedorAnticipoPctSupport::monedaReferenciaOc($ocParaHint)
        : 0;
    $ocMonedaAbrHint = $ocMonedaIdHint > 0
        ? \App\Support\Compras\ComprobanteProveedorAnticipoPctSupport::etiquetaMoneda($ocMonedaIdHint)
        : '';
    $ocAnticipadaHint = ! empty($com_oc_anticipada)
        || ($ocParaHint && \App\Support\Compras\ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($ocParaHint));
@endphp
{{-- Preview asiento: cuenta en 2 renglones (código + nombre) para evitar scroll horizontal. --}}
<style>
    .cp-asiento-preview-target #tabla-asiento-comprobante-proveedor {
        table-layout: fixed;
        width: 100%;
    }
    .cp-asiento-preview-target #tabla-asiento-comprobante-proveedor th.cp-asiento-col-cuenta,
    .cp-asiento-preview-target #tabla-asiento-comprobante-proveedor td.cp-asiento-col-cuenta {
        width: 28%;
        min-width: 0;
        vertical-align: top;
    }
    .cp-asiento-preview-target #tabla-asiento-comprobante-proveedor th.cp-asiento-col-obs,
    .cp-asiento-preview-target #tabla-asiento-comprobante-proveedor td.cp-asiento-col-obs {
        width: 18%;
        min-width: 0;
        word-break: break-word;
        white-space: normal;
        font-size: 0.85rem;
    }
    .cp-asiento-preview-target .cp-asiento-cuenta-editable {
        min-width: 0;
        max-width: 100%;
    }
    .cp-asiento-preview-target .cp-asiento-cuenta-editable .nombrecuentacontable {
        width: 100%;
        min-width: 0;
    }
</style>
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('compras.comprobante_proveedor.partials.aviso_error_contabilizar')
        @include('includes.mensaje')
        @include('compras.precarga_comprobante_proveedor.partials.aviso_ya_en_anita')
        @if ($desdeIaErp)
        <div class="alert {{ $pideCuentaGastoIa ? 'alert-warning' : 'alert-info' }} py-2">
            @if ($pideCuentaGastoIa)
            La factura quedó precargada desde PDF+IA, igual que si viniera del agente.
            No hay orden de compra: indique la <strong>cuenta de gasto</strong> en Asiento contable y pulse <strong>Contabilizar</strong>.
            @else
            La factura quedó precargada desde PDF+IA con su orden de compra. Revise los datos y pulse <strong>Contabilizar</strong>.
            @endif
        </div>
        @endif
        <div id="cp-aviso-duplicado-cabecera-slot"></div>
        <div id="cp-aviso-intercompany-cabecera-slot"></div>
        <div id="cp-aviso-anita-async-slot"></div>
        <div id="cp-apoc-async-slot" class="d-none" role="status" aria-live="polite"></div>
        <div id="cp-wscdc-async-slot" class="d-none" role="status" aria-live="polite"></div>
        <div id="cp-sync-oc-com-banner" class="alert alert-info py-2 d-none" role="status">
            <i class="fa fa-spinner fa-spin"></i>
            <span id="cp-sync-oc-com-texto">Consultando orden de compra y recepciones en Anita…</span>
        </div>

        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">
                    @if ($esEdicion)
                        Comprobante proveedor #{{ $data->id }}
                        @php
                            $badgeEstadoForm = \App\Support\Compras\ComprobanteProveedorEstados::badge($data->estado ?? '');
                        @endphp
                        <span class="{{ $badgeEstadoForm['class'] }} ml-2">{{ $badgeEstadoForm['label'] }}</span>
                        @if (! empty($origen_ingreso_egreso))
                        <span class="badge badge-info ml-1" title="Nacida en Ingresos y egresos · solo consulta">I/E</span>
                        @endif
                        @if (\App\Support\Compras\ComprobanteProveedorAnitaSyncEstado::esErrorPersistente($syncAnita))
                        <span class="badge badge-danger ml-1" title="{{ $data->anita_sync_error }}">
                            {{ \App\Support\Compras\ComprobanteProveedorAnitaSyncEstado::etiquetaBadge($syncAnita, $data->estado ?? '') }}
                        </span>
                        @elseif ($syncAnita === \App\Support\Compras\ComprobanteProveedorAnitaSyncEstado::PENDIENTE)
                        <span class="badge badge-warning ml-1" title="Se graba en Anita en segundo plano (cola; respaldo {{ $textoHorasBridge }})">Anita pendiente</span>
                        @endif
                    @else
                        Nuevo comprobante de proveedor
                    @endif
                </h3>
                <div class="card-tools">
                    @if ($mostrarContabilizar && ($mostrarContabilizarAbono ?? true))
                        @if ($esEdicion)
                        <button type="submit" form="form-comprobante-proveedor" name="accion" value="contabilizar"
                            class="btn btn-warning btn-sm js-cp-contabilizar"
                            onclick="return confirm(window.cpConfirmContabilizar());">
                            <i class="fa fa-check"></i> Contabilizar
                        </button>
                        @else
                        <button type="submit" form="form-comprobante-proveedor" name="accion" value="contabilizar"
                            class="btn btn-warning btn-sm js-cp-contabilizar"
                            onclick="return confirm(window.cpConfirmGuardarYContabilizar());">
                            <i class="fa fa-check"></i> Contabilizar
                        </button>
                        @endif
                    @elseif ($mostrarContabilizar)
                        <button type="button" class="btn btn-warning btn-sm" disabled title="Completá la validación de abono">
                            <i class="fa fa-lock"></i> Contabilizar (bloqueado)
                        </button>
                    @endif
                    @if (!empty($retornoLegajo['url']))
                    <a href="{{ $retornoLegajo['url'] }}" class="btn btn-outline-success btn-sm">
                        <i class="fa {{ ($retornoLegajo['origen'] ?? '') === 'precarga' ? 'fa-list' : 'fa-folder-open' }}"></i>
                        {{ $retornoLegajo['etiqueta'] ?? 'Volver al legajo' }}
                    </a>
                    @endif
                    <a href="{{ route('comprobante_proveedor', $retornoListadoQuery) }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                    @if ($esEdicion && ! empty($puede_cargar_bienes_uso))
                    <button type="button" class="btn btn-outline-warning btn-sm" id="btn-abrir-modal-bienes-uso">
                        <i class="fa fa-cubes"></i> Cargar bienes de uso
                    </button>
                    @elseif ($esEdicion && (int) (($bien_uso_modal['bienes_existentes'] ?? 0)) > 0)
                    <a href="{{ route('bien_uso', ['comprobante_proveedor_id' => $data->id, 'filtro_estado' => 'P']) }}"
                       class="btn btn-outline-warning btn-sm" target="_blank" rel="noopener"
                       title="Bienes vinculados (estado Provisorio)">
                        <i class="fa fa-cubes"></i>
                        Ver bienes de uso ({{ (int) $bien_uso_modal['bienes_existentes'] }})
                    </a>
                    @endif
                    @if ($esEdicion && empty($origen_ingreso_egreso) && can('editar-plan-cuotas-comprobante-proveedor', false))
                    <a href="{{ route('editar_plan_cuotas_comprobante_proveedor', $data->id) }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-calendar"></i> Plan de cuotas
                    </a>
                    @endif
                    @if ($esEdicion && (filled($ruta_factura_pdf ?? null) || ($data->comprobante_proveedor_archivos ?? collect())->contains(fn ($a) => in_array($a->tipo, [\App\Support\Compras\ComprobanteProveedorArchivoTipos::ORIGEN_IA, \App\Support\Compras\ComprobanteProveedorArchivoTipos::FACTURA], true))))
                    <a href="{{ route('comprobante_proveedor_factura_pdf', ['id' => $data->id, 'inline' => 1]) }}"
                       class="btn btn-outline-light btn-sm" target="_blank" rel="noopener noreferrer">
                        <i class="fa fa-file-pdf-o"></i> Ver PDF
                    </a>
                    @endif
                    @if ($esEdicion && (can('listar-comprobante-proveedor', false) || can('editar-comprobante-proveedor', false)))
                    <button type="button"
                            class="btn btn-outline-light btn-sm js-circuito-documentos-relacionados"
                            title="Documentos relacionados (RQ, OC, COM, OP)"
                            data-url="{{ route('comprobante_proveedor_documentos_relacionados', ['id' => $data->id]) }}"
                            data-numero="{{ trim(($data->tipotransaccion_compras->abreviatura ?? 'FAC').' '.($data->letra ?? '').'-'.str_pad((string) ($data->sucursal ?? 0), 4, '0', STR_PAD_LEFT).'-'.($data->numerocomprobante ?? '')) }}">
                        <i class="fa fa-sitemap"></i> Documentos
                    </button>
                    @endif
                    @foreach (($pagos_comprobante ?? []) as $pagoCp)
                    <a href="{{ $pagoCp['url_ver'] }}"
                       class="btn btn-outline-light btn-sm"
                       target="_blank"
                       rel="noopener"
                       title="Ver la orden de pago aplicada a esta factura">
                        <i class="fa fa-money"></i> Ver pago {{ $pagoCp['etiqueta'] }}
                    </a>
                    @endforeach
                    @if ($esEdicion && empty($origen_ingreso_egreso) && ! ($tiene_pagos ?? false) && can('borrar-comprobante-proveedor', false))
                    @php
                        $huellaAnitaBorrar = \App\Support\Compras\ComprobanteProveedorEstados::tieneHuellaAnita($data);
                    @endphp
                    <form action="{{ route('eliminar_comprobante_proveedor', ['id' => $data->id] + $retornoListadoQuery) }}" method="POST" class="d-inline"
                        onsubmit="return confirm(@json(\App\Support\Compras\ComprobanteProveedorEstados::textoBorrarConfirm((int) $data->id, $huellaAnitaBorrar)));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="{{ \App\Support\Compras\ComprobanteProveedorEstados::textoBorrarTooltip($huellaAnitaBorrar) }}">
                            <i class="fa fa-times-circle"></i> {{ $huellaAnitaBorrar ? 'Borrar factura' : 'Borrar borrador' }}
                        </button>
                    </form>
                    @if (($data->precarga_comprobante_proveedor_id ?? null) && can('borrar-precarga-proveedores', false))
                    <form action="{{ route('eliminar_comprobante_proveedor_con_precarga', ['id' => $data->id] + $retornoListadoQuery) }}" method="POST" class="d-inline"
                        onsubmit="return confirm(@json(\App\Support\Compras\ComprobanteProveedorEstados::textoBorrarConfirm((int) $data->id, $huellaAnitaBorrar, (int) $data->precarga_comprobante_proveedor_id)));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm" title="{{ $huellaAnitaBorrar ? 'Borrar factura y precarga (ERP + Anita)' : 'Borrar borrador y precarga (solo ERP)' }}">
                            <i class="fa fa-trash"></i> {{ $huellaAnitaBorrar ? 'Borrar factura y precarga' : 'Borrar borrador y precarga' }}
                        </button>
                    </form>
                    @endif
                    @endif
                </div>
            </div>

            <form
                action="{{ $esEdicion ? route('actualizar_comprobante_proveedor', ['id' => $data->id] + $retornoListadoQuery) : route('guardar_comprobante_proveedor', $retornoListadoQuery) }}"
                method="POST"
                id="form-comprobante-proveedor"
                class="form-horizontal form--label-right"
                enctype="multipart/form-data"
                autocomplete="off"
                @if ($esEdicion && ($data->id ?? null))
                data-comprobante-id="{{ (int) $data->id }}"
                @endif
                {{-- Asiento grabado (asiento_id): no pisar la solapa con preview AJAX. Import Anita sin asiento sigue editable. --}}
                data-contabilizado="{{ ! empty($congelar_preview_asiento) ? '1' : '0' }}"
                data-edicion-cuentas-con-pagos="{{ ! empty($edicion_cuentas_con_pagos) ? '1' : '0' }}"
                data-preview-url="{{ ($esEdicion && ($data->id ?? null)) ? route('preview_asiento_comprobante_proveedor', ['id' => $data->id]) : route('preview_asiento_comprobante_proveedor_nuevo') }}"
                data-puede-editar-concepto-iva="{{ can('editar-concepto-iva-compra', false) ? '1' : '0' }}"
                data-url-editar-concepto-iva="{{ url('compras/concepto_ivacompra/__ID__/editar') }}"
                data-contrato-vigente="{{ ($com_politica['contrato_vigente'] ?? false) ? '1' : '0' }}"
                data-contrato-requiere-recepcion="{{ ($com_politica['contrato_requiere_recepcion'] ?? false) ? '1' : '0' }}"
                data-sin-com-por-tipo="{{ ($com_politica['sin_com_por_tipo'] ?? false) ? '1' : '0' }}"
                data-contrato-imputacion="{{ $com_politica['contrato_imputacion'] ?? '' }}"
                data-contrato-cuentacontable-id="{{ (int) ($com_politica['contrato_cuentacontable_id'] ?? 0) }}"
                data-contrato-cuentacontable-codigo="{{ optional($data->ordencompras->contrato_cuentacontables ?? null)->codigo ?? '' }}"
                data-contrato-cuentacontable-nombre="{{ optional($data->ordencompras->contrato_cuentacontables ?? null)->nombre ?? '' }}"
                data-pide-cuenta-gasto="{{ $pideCuentaGastoIa ? '1' : '0' }}"
                data-precarga-id="{{ (int) ($data->precarga_comprobante_proveedor_id ?? 0) }}"
                data-precarga-total="{{ number_format((float) (optional($data->precarga_comprobante_proveedores)->total ?? 0), 2, '.', '') }}"
                data-ordencompra-id="{{ (int) ($data->ordencompra_id ?? 0) }}"
                data-oc-anticipada="{{ ! empty($ocAnticipadaHint) ? '1' : '0' }}"
                data-oc-moneda-id="{{ (int) $ocMonedaIdHint }}"
                data-oc-moneda-abr="{{ $ocMonedaAbrHint }}"
                data-nc-cuenta-forzada-id="{{ (int) ((($nc_imputacion['modo'] ?? '') === 'cuenta') ? ($nc_imputacion['cuentacontable_id'] ?? 0) : 0) }}"
                data-nc-cuenta-forzada-codigo="{{ $nc_imputacion['cuenta_codigo'] ?? '' }}"
                data-nc-cuenta-forzada-nombre="{{ $nc_imputacion['cuenta_nombre'] ?? '' }}"
                data-tiene-scan="{{ ($esEdicion && (filled($ruta_factura_pdf ?? null) || ($data->comprobante_proveedor_archivos ?? collect())->contains(fn ($a) => in_array($a->tipo, [\App\Support\Compras\ComprobanteProveedorArchivoTipos::ORIGEN_IA, \App\Support\Compras\ComprobanteProveedorArchivoTipos::FACTURA], true)))) ? '1' : '0' }}"
                data-numero-oc="{{ $data->ordencompras->numeroordencompra ?? (optional($data->precarga_comprobante_proveedores)->numeroordencompra ?? '') }}"
                data-anita-nro="{{ (int) ($data->anita_nro_interno ?? 0) }}"
                data-aviso-anita-url="{{ route('comprobante_proveedor_aviso_factura_anita') }}"
                data-verificar-duplicado-url="{{ route('comprobante_proveedor_verificar_duplicado_cabecera') }}"
                data-constatar-wscdc-url="{{ route('comprobante_proveedor_constatar_wscdc') }}"
                data-sync-oc-com-url="{{ route('comprobante_proveedor_sincronizar_oc_com') }}"
                data-sugerir-leyenda-oc-url="{{ route('comprobante_proveedor_sugerir_leyenda_oc') }}"
                data-precarga-cargada-url="{{ route('precarga_comprobante_proveedor', ['estado' => \App\Support\Compras\PrecargaComprobanteEstados::CARGADA_ANITA]) }}">
                @csrf
                @if ($esEdicion)
                    @method('PUT')
                @endif
                <input type="hidden" name="wscdc_async_token" id="wscdc_async_token" value="">
                <input type="hidden" name="wscdc_async_fingerprint" id="wscdc_async_fingerprint" value="">

                @php
                    $fechaIvaAvisoPeriodo = old(
                        'fechaiva',
                        ($data->fechaiva ?? null) instanceof \DateTimeInterface
                            ? $data->fechaiva->format('Y-m-d')
                            : ($data->fechaiva ?? null)
                    );
                    $avisoPeriodoCerrado = \App\Support\Compras\ComprobanteProveedorFechaContableSupport::avisoPeriodoCerrado(
                        (int) ($data->empresa_id ?? 0),
                        $fechaIvaAvisoPeriodo
                    );
                @endphp
                <div id="cp-aviso-periodo-cerrado" class="alert alert-danger mx-3 mt-3{{ $avisoPeriodoCerrado ? '' : ' d-none' }}" role="alert">
                    <i class="fa fa-lock"></i>
                    <strong>Período cerrado.</strong>
                    <span id="cp-aviso-periodo-cerrado-texto" data-texto-inicial="{{ $avisoPeriodoCerrado }}">{{ $avisoPeriodoCerrado }}</span>
                </div>

                @include('includes.tabs-activas-estilos')
                <div class="tabs-activas px-3 pt-2 bg-white border-bottom">
                    <ul class="nav nav-tabs" id="cp-tabs-comprobante" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active cp-tab-solapa" id="cp-boton-principal" data-toggle="tab"
                               href="#cp-solapa-principal" role="tab" aria-controls="cp-solapa-principal" aria-selected="true">
                                <i class="fa fa-file-text-o"></i> Datos principales
                            </a>
                        </li>
                        @if ($mostrarSolapaOc ?? false)
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-ordencompra" data-toggle="tab"
                               href="#cp-solapa-ordencompra" role="tab" aria-controls="cp-solapa-ordencompra" aria-selected="false">
                                <i class="fa fa-file-text-o"></i> Orden de compra
                            </a>
                        </li>
                        @endif
                        @if ($mostrarSolapaCom ?? false)
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-recepciones-com" data-toggle="tab"
                               href="#cp-solapa-recepciones-com" role="tab" aria-controls="cp-solapa-recepciones-com" aria-selected="false">
                                @if ($com_politica['permite_factura_anticipada'] ?? false)
                                    <i class="fa fa-clock-o"></i> Factura anticipada
                                @elseif ($com_politica['anticipada_elige_modo'] ?? false)
                                    <i class="fa fa-truck"></i> COM / anticipada
                                @else
                                    <i class="fa fa-truck"></i> Recepciones COM
                                    @if ($com_obligatoria ?? false)
                                    <span class="badge badge-danger">Oblig.</span>
                                    @elseif ($com_politica['bloquea_sin_com'] ?? false)
                                    <span class="badge badge-danger">Falta COM</span>
                                    @endif
                                @endif
                            </a>
                        </li>
                        @endif
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-conceptos" data-toggle="tab"
                               href="#cp-solapa-conceptos" role="tab" aria-controls="cp-solapa-conceptos" aria-selected="false">
                                <i class="fa fa-list"></i> Conceptos IVA
                            </a>
                        </li>
                        @if ($mostrarSolapaArticulos ?? false)
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-articulos" data-toggle="tab"
                               href="#cp-solapa-articulos" role="tab" aria-controls="cp-solapa-articulos" aria-selected="false">
                                <i class="fa fa-cubes"></i> Artículos
                                @php
                                    $cantArt = old('articulo_skus')
                                        ? count((array) old('articulo_skus'))
                                        : (int) (($articulos ?? collect())->count());
                                @endphp
                                @if ($cantArt > 0)
                                <span class="badge badge-info">{{ $cantArt }}</span>
                                @endif
                            </a>
                        </li>
                        @endif
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-cuotas" data-toggle="tab"
                               href="#cp-solapa-cuotas" role="tab" aria-controls="cp-solapa-cuotas" aria-selected="false">
                                <i class="fa fa-calendar"></i> Cuotas / condición
                            </a>
                        </li>
                        <li class="nav-item cp-asiento-ui{{ ($mostrarSolapaAsiento ?? false) ? '' : ' d-none' }}">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-asiento-contable" data-toggle="tab"
                               href="#cp-solapa-asiento-contable" role="tab" aria-controls="cp-solapa-asiento-contable" aria-selected="false">
                                <i class="fa fa-calculator"></i> Asiento contable
                                @if(empty($origen_ingreso_egreso) && (! empty($asientoPreview['error']) || ! empty($asientoPreview['avisos'] ?? [])))
                                <span class="badge badge-warning cp-badge-asiento-error" title="Revise el cuadre antes de contabilizar">!</span>
                                @elseif(! empty($data->asiento_id) || ! empty($asientoPreview['asiento_id'] ?? null))
                                <span class="badge badge-success">OK</span>
                                @endif
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-archivos" data-toggle="tab"
                               href="#cp-solapa-archivos" role="tab" aria-controls="cp-solapa-archivos" aria-selected="false">
                                <i class="fa fa-paperclip"></i> Archivos
                            </a>
                        </li>
                        @if ($esEdicion)
                        <li class="nav-item">
                            <a class="nav-link cp-tab-solapa" id="cp-boton-estados" data-toggle="tab"
                               href="#cp-solapa-estados" role="tab" aria-controls="cp-solapa-estados" aria-selected="false">
                                <i class="fa fa-history"></i> Estados e historia
                            </a>
                        </li>
                        @endif
                    </ul>
                </div>

                <div class="card-body">
                    @include('compras.comprobante_proveedor.partials.panel_importacion')
                    @include('compras.contrato_validacion_abono.partials.banner')
                    @if ($esEdicion && ! empty($origen_ingreso_egreso))
                    <div class="alert alert-info py-2 mb-3" role="status">
                        <i class="fa fa-info-circle"></i>
                        Origen: Ingresos y egresos
                        @if (! empty($numero_ingreso_egreso))
                            · movimiento {{ $numero_ingreso_egreso }}
                        @endif
                        · solo consulta.
                        @if (! empty($url_ingreso_egreso))
                            <a href="{{ $url_ingreso_egreso }}" class="alert-link">Abrir el movimiento</a>
                        @elseif (! empty($aviso_alcance_ingreso_egreso))
                            {{ $aviso_alcance_ingreso_egreso }}
                        @endif
                    </div>
                    @endif
                    @php
                        // Origen I/E: no mostrar avisos de regeneración COM (proveedor eventual, etc.).
                        $silenciarAvisosAsientoIe = $esEdicion && ! empty($origen_ingreso_egreso);
                        $avisosIniciales = $silenciarAvisosAsientoIe ? [] : ($asientoPreview['avisos'] ?? []);
                        $errorInicial = $silenciarAvisosAsientoIe ? null : ($asientoPreview['error'] ?? null);
                        $hayAvisosIniciales = ! empty($avisosIniciales) || ! empty($errorInicial);
                    @endphp
                    <div id="cp-asiento-avisos-banner" class="alert alert-warning py-2 mb-3 cp-asiento-ui{{ ($mostrarSolapaAsiento ?? false) && $hayAvisosIniciales ? '' : ' d-none' }}" role="status" aria-live="polite">
                        @if ($hayAvisosIniciales)
                        <strong><i class="fa fa-exclamation-triangle"></i> Asiento contable:</strong>
                        <ul class="mb-0 mt-1 pl-3">
                            @php
                                $mensajesBanner = [];
                                if (! empty($errorInicial)) {
                                    $mensajesBanner[] = (string) $errorInicial;
                                }
                                foreach ($avisosIniciales as $aviso) {
                                    $txtAviso = trim((string) ($aviso['mensaje'] ?? ''));
                                    if ($txtAviso === '') {
                                        continue;
                                    }
                                    $yaEsta = false;
                                    foreach ($mensajesBanner as $ya) {
                                        if (strcasecmp($ya, $txtAviso) === 0) {
                                            $yaEsta = true;
                                            break;
                                        }
                                    }
                                    if (! $yaEsta) {
                                        $mensajesBanner[] = $txtAviso;
                                    }
                                }
                            @endphp
                            @foreach ($mensajesBanner as $msgBanner)
                            <li>{{ $msgBanner }}</li>
                            @endforeach
                        </ul>
                        @endif
                    </div>

                    @if (! $esEdicion)
                    <div class="alert alert-info">
                        Origen de alta:
                        <strong>{{ \App\Support\Compras\ComprobanteProveedorOrigenEntrada::etiqueta($origen_entrada) }}</strong>
                    </div>
                    @endif

                    <input type="hidden" name="origen_entrada" value="{{ old('origen_entrada', $origen_entrada) }}">
                    @if (!empty($retornoLegajo['origen']))
                    <input type="hidden" name="origen" value="{{ $retornoLegajo['origen'] }}">
                    <input type="hidden" name="legajo_oc_id" value="{{ (int) ($data->ordencompra_id ?? 0) }}">
                    @endif
                    <input type="hidden" name="precarga_comprobante_proveedor_id" value="{{ old('precarga_comprobante_proveedor_id', $data->precarga_comprobante_proveedor_id ?? '') }}">
                    <input type="hidden" name="ordencompra_id" value="{{ old('ordencompra_id', $data->ordencompra_id ?? '') }}">
                    <input type="hidden" name="ordencompra_comprobante_id" value="{{ old('ordencompra_comprobante_id', $data->ordencompra_comprobante_id ?? '') }}">
                    <input type="hidden" name="condicionpago_id" value="{{ old('condicionpago_id', $data->condicionpago_id ?? '') }}">

                    <div class="tab-content">
                        <div class="tab-pane fade show active cp-solapa" id="cp-solapa-principal" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_datos')
                            @if (empty($origen_ingreso_egreso) && ! ($mostrarSolapaCom ?? false) && ! ($com_politica['sin_com_por_tipo'] ?? false))
                                {{-- Sin solapa dedicada: bloque embebido por si el modo cambia a ASIGNA_RECEPCION --}}
                                <div id="cp-solapa-recepciones-com-inline" class="cp-solapa-inline mt-3">
                                    @include('compras.comprobante_proveedor.partials.solapa_recepciones_com')
                                </div>
                            @endif
                        </div>
                        @if ($mostrarSolapaOc ?? false)
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-ordencompra" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_ordencompra')
                        </div>
                        @endif
                        @if ($mostrarSolapaCom ?? false)
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-recepciones-com" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_recepciones_com')
                        </div>
                        @endif
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-conceptos" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_conceptos')
                        </div>
                        @if ($mostrarSolapaArticulos ?? false)
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-articulos" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_articulos')
                        </div>
                        @endif
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-cuotas" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_cuotas')
                        </div>
                        <div class="tab-pane fade cp-solapa cp-asiento-ui{{ ($mostrarSolapaAsiento ?? false) ? '' : ' d-none' }}" id="cp-solapa-asiento-contable" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_asiento_contable', [
                                'asientoPreview' => $asientoPreview ?? ['activo' => false],
                                'data' => $data,
                            ])
                        </div>
                        @if ($esEdicion)
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-estados" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_estados')
                        </div>
                        @endif
                        <div class="tab-pane fade cp-solapa" id="cp-solapa-archivos" role="tabpanel">
                            @include('compras.comprobante_proveedor.partials.solapa_archivos')
                        </div>
                    </div>
                </div>

                @if ($esEdicion && empty($origen_ingreso_egreso) && ! empty($edicion_cuentas_con_pagos))
                    <div class="alert alert-warning mx-3 mt-3">
                        <i class="fa fa-unlock-alt"></i>
                        Comprobante con pagos aplicados. Puede cambiar los <strong>conceptos</strong>, las <strong>cuentas</strong> y los <strong>centros de costo</strong> si el período está abierto.
                        El monto total queda en {{ number_format((float) ($data->total ?? 0), 2, ',', '.') }}
                        y los pagos siguen aplicados.
                        @if (($data->estado ?? '') === \App\Support\Compras\ComprobanteProveedorEstados::CONTABILIZADO)
                            Asiento #{{ $data->asiento_id ?? '—' }}
                            @if ($data->anita_nro_interno)
                                · Anita nro interno {{ $data->anita_nro_interno }}
                            @endif
                        @endif
                    </div>
                @elseif ($esEdicion && empty($origen_ingreso_egreso) && ($tiene_pagos ?? false))
                    <div class="alert alert-warning mx-3 mt-3">
                        <i class="fa fa-lock"></i>
                        Comprobante con pagos aplicados: no se puede modificar ni borrar.
                        @if (($data->estado ?? '') === \App\Support\Compras\ComprobanteProveedorEstados::CONTABILIZADO)
                            Asiento #{{ $data->asiento_id ?? '—' }}
                            @if ($data->anita_nro_interno)
                                · Anita nro interno {{ $data->anita_nro_interno }}
                            @endif
                        @endif
                    </div>
                @elseif ($esEdicion && empty($origen_ingreso_egreso) && ($data->estado ?? '') === \App\Support\Compras\ComprobanteProveedorEstados::CONTABILIZADO)
                    <div class="alert alert-info mx-3 mt-3">
                        Contabilizado sin pagos. Asiento #{{ $data->asiento_id ?? '—' }}
                        @if ($data->anita_nro_interno)
                            · Anita nro interno {{ $data->anita_nro_interno }}
                        @endif
                        @if ($syncAnita === \App\Support\Compras\ComprobanteProveedorAnitaSyncEstado::PENDIENTE)
                            · Anita pendiente: se graba en segundo plano.
                        @endif
                        · Puede corregir conceptos o centros de costo (Prorratear CC en la solapa Asiento).
                        @if ($anitaEnLinea)
                            Al actualizar se regenerará asiento, cuenta corriente y sync Anita.
                        @else
                            Al actualizar se regenera el asiento y la cuenta corriente. Anita se vuelve a grabar en segundo plano.
                        @endif
                    </div>
                @endif

            </form>

            @if (($esEdicion ?? false) && ! empty($puede_excluir_circuito_pago) && ($data->id ?? null))
            <form id="form-cp-excluir-pago" method="POST" class="d-none"
                  action="{{ route('excluir_circuito_pago_comprobante_proveedor', ['id' => $data->id] + ($retornoListadoQuery ?? [])) }}">
                @csrf
            </form>
            @endif

            <div class="card-footer">
                @if ($esEdicion && ($puede_actualizar ?? false))
                <div class="row">
                    <div class="col-lg-3"></div>
                    <div class="col-lg-6 d-flex flex-wrap align-items-center">
                        <button type="submit" form="form-comprobante-proveedor" class="btn botonsubmit btn-success mr-2 mb-1"
                            @if (! empty($edicion_cuentas_con_pagos))
                            onclick="return confirm(@json($textoConfirmActualizarConPagos));"
                            @elseif (($data->estado ?? '') === \App\Support\Compras\ComprobanteProveedorEstados::CONTABILIZADO)
                            onclick="return confirm(@json($textoConfirmActualizarContabilizado));"
                            @endif
                        >Actualizar</button>
                        @if ($mostrarContabilizar)
                        <button type="submit" form="form-comprobante-proveedor" name="accion" value="contabilizar"
                            class="btn btn-primary mb-1"
                            onclick="return confirm(window.cpConfirmContabilizar());">
                            <i class="fa fa-check"></i> Contabilizar
                        </button>
                        @endif
                    </div>
                </div>
                @elseif (! $esEdicion)
                <div class="row">
                    <div class="col-lg-3"></div>
                    <div class="col-lg-6 d-flex flex-wrap align-items-center">
                        <button type="submit" form="form-comprobante-proveedor" class="btn botonsubmit btn-success mr-2 mb-1">Guardar</button>
                        @if ($mostrarContabilizar)
                        <button type="submit" form="form-comprobante-proveedor" name="accion" value="contabilizar"
                            class="btn btn-primary mb-1"
                            onclick="return confirm(window.cpConfirmGuardarYContabilizar());">
                            <i class="fa fa-check"></i> Contabilizar
                        </button>
                        @endif
                    </div>
                </div>
                @elseif ($mostrarContabilizar)
                <div class="row">
                    <div class="col-lg-3"></div>
                    <div class="col-lg-6">
                        <form action="{{ $rutaContabilizar }}" method="POST" class="d-inline"
                            onsubmit="return confirm(window.cpConfirmContabilizar());">
                            @csrf
                            <button type="submit" class="btn btn-primary">
                                <i class="fa fa-check"></i> Contabilizar
                            </button>
                        </form>
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

@include('includes.compras.modalconsultaproveedor')
@include('includes.configuracion.modalconsultaprovincia')
@include('includes.compras.modalconsultaconcepto_ivacompra')
@include('includes.compras.modalconsultatipotransaccioncompra')
@include('includes.contable.modalconsultacuentacontable')
@include('includes.compras.modalconsulta_importacion_carpeta')
@include('includes.compras.modalconsulta_importacion_gasto_tipo')
@if ($mostrarSolapaArticulos ?? false)
@include('includes.stock.modalconsultaarticulo')
@endif
@include('includes.compras.arca_impuestos_validacion_modal')
@include('includes.compras.arca_apoc_validacion_modal')
@include('compras.comprobante_proveedor.partials.proveedor_arca_support')
@include('compras.comprobante_proveedor.partials.proveedor_arca_apoc_support')
@php
    $cpSuspendidoSeveridad = \App\Support\Compras\ProveedorSuspendidoOperacionSupport::severidad();
    $cpIncluirSuspendidos = $cpSuspendidoSeveridad === \App\Support\Compras\ProveedorSuspendidoOperacionSupport::SEVERIDAD_AVISAR;
@endphp
<script>
window.consultaProveedorIncluirSuspendidos = @json($cpIncluirSuspendidos);
window.cpProveedorSuspendidoSeveridad = @json($cpSuspendidoSeveridad);
</script>
@include('compras.comprobante_proveedor.partials.modal_ver_legajo')
@include('compras.comprobante_proveedor.partials.modal_devolver_compras')
@include('compras.comprobante_proveedor.partials.modal_prorratear_cuenta')
@include('compras.comprobante_proveedor.template_concepto')
@if ($mostrarSolapaArticulos ?? false)
@include('compras.comprobante_proveedor.template_articulo')
@endif
@include('compras.comprobante_proveedor.partials.template_cp_archivos')
<script type="application/json" id="cp-conceptos-cuenta-meta">@json($conceptos_cuenta_meta ?? [])</script>
<script type="application/json" id="cp-tipos-asiento-contable">@json($tipos_asiento_contable ?? [])</script>
<script type="application/json" id="cp-tipos-genera-bien-de-uso">@json($tipos_genera_bien_de_uso ?? [])</script>
<script type="application/json" id="cp-tipos-numeracion-automatica">@json($tipos_numeracion_automatica ?? [])</script>
<script>
window.cpEsEdicion = {{ ! empty($esEdicion) ? 'true' : 'false' }};
window.cpAbrirSolapaComAlInicio = false;
window.cpCentrocostoOcId = {{ (int) \App\Support\Compras\ComprobanteProveedorCentrocostoSupport::resolverDesdeOc($data->ordencompras ?? null) }};
window.cpTiposAsientoContable = (function () {
    try {
        var el = document.getElementById('cp-tipos-asiento-contable');
        return el ? JSON.parse(el.textContent || '{}') : {};
    } catch (e) {
        return {};
    }
})();
window.cpTiposGeneraBienDeUso = (function () {
    try {
        var el = document.getElementById('cp-tipos-genera-bien-de-uso');
        return el ? JSON.parse(el.textContent || '{}') : {};
    } catch (e) {
        return {};
    }
})();
window.cpTiposNumeracionAutomatica = (function () {
    try {
        var el = document.getElementById('cp-tipos-numeracion-automatica');
        return el ? JSON.parse(el.textContent || '{}') : {};
    } catch (e) {
        return {};
    }
})();
window.cpTipoNumeracionAutomatica = function (tipoId) {
    var id = parseInt(String(tipoId || '0'), 10) || 0;
    if (id <= 0) {
        return false;
    }
    var mapa = window.cpTiposNumeracionAutomatica || {};
    var flag = String(mapa[id] || mapa[String(id)] || 'N').toUpperCase();
    return flag === 'S';
};
window.cpConfirmContabilizarConAsiento = @json($textoConfirmContabilizarConAsiento);
window.cpConfirmContabilizarSinAsiento = @json($textoConfirmContabilizarSinAsiento);
window.cpConfirmGuardarYContabilizarConAsiento = @json($textoConfirmGuardarYContabilizarConAsiento);
window.cpConfirmGuardarYContabilizarSinAsiento = @json($textoConfirmGuardarYContabilizarSinAsiento);
window.cpTipoGeneraAsiento = function (tipoId) {
    var id = parseInt(String(tipoId || '0'), 10) || 0;
    if (id <= 0) {
        return true;
    }
    var mapa = window.cpTiposAsientoContable || {};
    var flag = String(mapa[id] || mapa[String(id)] || 'S').toUpperCase();
    return flag === 'S';
};
window.cpTipoGeneraBienDeUso = function (tipoId) {
    var id = parseInt(String(tipoId || '0'), 10) || 0;
    if (id <= 0) {
        return false;
    }
    var mapa = window.cpTiposGeneraBienDeUso || {};
    var flag = String(mapa[id] || mapa[String(id)] || 'N').toUpperCase();
    return flag === 'S';
};
window.cpConfirmContabilizar = function () {
    var tipoId = parseInt(String($('#tipotransaccion_compra_id').val() || '0'), 10) || 0;
    return window.cpTipoGeneraAsiento(tipoId)
        ? window.cpConfirmContabilizarConAsiento
        : window.cpConfirmContabilizarSinAsiento;
};
window.cpConfirmGuardarYContabilizar = function () {
    var tipoId = parseInt(String($('#tipotransaccion_compra_id').val() || '0'), 10) || 0;
    return window.cpTipoGeneraAsiento(tipoId)
        ? window.cpConfirmGuardarYContabilizarConAsiento
        : window.cpConfirmGuardarYContabilizarSinAsiento;
};
</script>
