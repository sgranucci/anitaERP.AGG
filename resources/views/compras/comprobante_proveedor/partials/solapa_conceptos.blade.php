@php
    $conceptosListaOld = old('concepto_ivacompra_ids');
    $montosOld = old('montos', []);
    $cuentasDebeOld = old('cuentacontabledebe_ids', []);
    $centrosConceptoOld = old('concepto_centrocosto_ids', []);
    $mostrarPreviewAsiento = (bool) ($mostrarSolapaAsiento ?? false);
    $cpImputacionManual = (($com_politica['contrato_vigente'] ?? false)
        && ! ($com_politica['contrato_requiere_recepcion'] ?? true)
        && ($com_politica['contrato_imputacion'] ?? '') === \App\Support\Compras\OrdencompraContratoRutaFacturaSupport::IMPUTACION_MANUAL);
    $cpCuentaContratoId = (int) ($com_politica['contrato_cuentacontable_id'] ?? 0);
    $puedeAbrirAbmCuenta = can('editar-cuentas-contables', false) || can('listar-cuentas-contables', false);
    $empresaIdForm = (int) ($data->empresa_id ?? 0);
    $cpTieneOc = (int) old('ordencompra_id', $data->ordencompra_id ?? 0) > 0;
    $cpModoAsignaRecepcion = (string) old(
        'modo_carga',
        $data->modo_carga ?? ''
    ) === \App\Support\Compras\ComprobanteProveedorModoCarga::ASIGNA_RECEPCION;
    $ccIdsParaCodigo = collect($centrosConceptoOld)
        ->map(static fn ($id) => (int) $id)
        ->filter(static fn ($id) => $id > 0);
    if (! $conceptosListaOld && ($conceptos ?? collect())->isNotEmpty()) {
        $ccIdsParaCodigo = $ccIdsParaCodigo->merge(
            collect($conceptos)->map(static fn ($r) => (int) ($r->centrocosto_id ?? 0))->filter(static fn ($id) => $id > 0)
        );
    }
    $bloquearMontosConcepto = ! empty($edicion_cuentas_con_pagos);
    $ccCodigosPorId = $ccIdsParaCodigo->isEmpty()
        ? collect()
        : \App\Models\Contable\Centrocosto::query()
            ->whereIn('id', $ccIdsParaCodigo->unique()->values()->all())
            ->pluck('codigo', 'id');
@endphp

<div class="row">
    <div id="cp-conceptos-col-iva" class="{{ $mostrarPreviewAsiento ? 'col-lg-6' : 'col-12' }} mb-3 mb-lg-0">
        <h4 class="mb-2">Conceptos de IVA compra</h4>
        <p class="text-muted small mb-3">
            Agregue uno o más renglones. En el código, <kbd>Enter</kbd> pasa al monto de ese renglón
            (<kbd>F1</kbd> o la lupa consultan).
            En tipos normales se precarga la plantilla con los conceptos del tipo,
            filtrados por la <strong>letra</strong> del comprobante: letra <strong>C</strong>
            solo monotributo / exento; letras <strong>A/B</strong> gravados e IVA (sin
            monotributo). En prorrateadas multi-CC (FPB/CPB/…) la plantilla
            es la unión de los finos de la OC (en $0 si la precarga no trajo montos). Si la
            precarga ya armó esos renglones, se conservan. El modal F1 lista la misma unión.
            En el monto, <kbd>Enter</kbd> pasa al monto del renglón siguiente, valida coherencia y actualiza la vista previa del asiento.
            La cuenta contable no se carga acá: el neto con OC toma las cuentas de los artículos.
            En una nota de crédito o débito esa elección se hace al enviar el legajo (cuenta de la OC u otra cuenta).
            En ND/NC se puede cambiar después en la solapa <strong>Asiento contable</strong>.
            Sin OC ni COM se indica también en esa solapa.
            Si el mismo concepto se abre en varios centros, use <strong>Prorratear cuenta por CC</strong>:
            no puede repetirse la misma cuenta y centro con importes iguales; con importes distintos se avisa.
            Los impuestos usan la cuenta del maestro de conceptos.
            @if ($cpImputacionManual)
                El contrato exige la <strong>cuenta DEBE</strong> del neto: se toma de la cuenta cargada en el contrato.
            @endif
        </p>

        <div id="cp-conceptos-iva-coherencia-banner" class="alert alert-danger py-2 mb-3 d-none" role="alert"></div>
        <div id="cp-conceptos-iva-coherencia-aviso" class="alert alert-info py-2 mb-3 d-none" role="alert"></div>
        <div id="cp-conceptos-tipo-aviso" class="alert alert-warning py-2 mb-3 d-none" role="alert"></div>

        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-2" id="concepto-table">
                <thead style="background-color:#85C1E9;color:#17202A;">
                    <tr>
                        <th>Concepto</th>
                        <th style="width:5.5rem;" title="Centro de costo del renglón (prorrateo)">CC</th>
                        <th style="width:9rem;" class="text-right">Monto</th>
                        <th style="width:2.5rem;"></th>
                    </tr>
                </thead>
                <tbody id="tbody-concepto-table">
                    @if ($conceptosListaOld)
                        @foreach ($conceptosListaOld as $idx => $conceptoId)
                            @php
                                $conceptoId = (int) $conceptoId;
                                $concepto = ($concepto_ivacompra_query ?? collect())->firstWhere('id', $conceptoId);
                                $codigo = $concepto->codigo ?? '';
                                $nombre = $concepto->nombre ?? '';
                                $montoVal = $montosOld[$idx] ?? '';
                                $cuentaDebeOldId = (int) ($cuentasDebeOld[$idx] ?? 0);
                                $tipoConceptoOld = (string) ($concepto->tipoconcepto ?? '');
                                $esNetoOld = \App\Support\Compras\ComprobanteProveedorConceptoIvaTipos::esNeto($tipoConceptoOld);
                                $netoCubiertoPorReglaOld = $esNetoOld && (
                                    $cpModoAsignaRecepcion
                                    || ($cpTieneOc && ! $cpImputacionManual)
                                );
                                if ($cuentaDebeOldId <= 0 && $cpImputacionManual && $esNetoOld) {
                                    $cuentaDebeOldId = $cpCuentaContratoId;
                                }
                                // Neto con OC/COM: no precargar maestro (default = artículos OC; override solo si vino en old).
                                if ($cuentaDebeOldId <= 0 && $concepto && ! $netoCubiertoPorReglaOld) {
                                    $cuentaDebeOldId = method_exists($concepto, 'cuentacontableDebeIdParaEmpresa')
                                        ? $concepto->cuentacontableDebeIdParaEmpresa($empresaIdForm ?: null)
                                        : (int) ($concepto->cuentacontabledebe_id ?? 0);
                                }
                            @endphp
                            @php
                                $ccOldId = (int) ($centrosConceptoOld[$idx] ?? 0);
                                $ccOldCodigo = $ccOldId > 0 ? (string) ($ccCodigosPorId[$ccOldId] ?? $ccOldId) : '';
                            @endphp
                            <tr class="item-concepto">
                                <td>
                                    <input type="hidden" name="concepto_ivacompra_ids[]" class="concepto_ivacompra_id" value="{{ $conceptoId ?: '' }}">
                                    <input type="hidden" name="concepto_centrocosto_ids[]" class="cp-concepto-centrocosto"
                                           value="{{ $ccOldId ?: '' }}"
                                           data-cc-codigo="{{ $ccOldCodigo }}">
                                    <div class="d-flex flex-wrap align-items-center">
                                        <input type="text" class="form-control form-control-sm codigo_concepto_ivacompra mr-1"
                                            value="{{ $codigo }}" style="width:5.5rem;" autocomplete="off"
                                            @if ($conceptoId && $codigo !== '') data-codigo-resuelto="{{ $codigo }}" @endif
                                            @if ($bloquearMontosConcepto) readonly @endif
                                            title="Enter pasa al monto · F1 consulta" placeholder="Cód.">
                                        <input type="text" class="form-control form-control-sm nombre_concepto_ivacompra mr-1"
                                            value="{{ $nombre }}" readonly style="min-width:8rem;flex:1;" placeholder="Descripción">
                                        @if (! $bloquearMontosConcepto)
                                        <button type="button" class="btn btn-outline-primary btn-sm consultaconcepto_ivacompra tooltipsC flex-shrink-0"
                                            title="Consulta conceptos (F1)">
                                            <i class="fa fa-search"></i>
                                        </button>
                                        @endif
                                    </div>
                                    <div class="d-none cp-celda-cuenta-debe">
                                        @include('compras.comprobante_proveedor.partials.celda_cuenta_debe_concepto', [
                                            'cuentaIdCelda' => $cuentaDebeOldId,
                                            'puedeAbrirAbmCuenta' => $puedeAbrirAbmCuenta,
                                        ])
                                    </div>
                                </td>
                                <td class="align-middle">
                                    <span class="cp-concepto-cc-codigo small {{ $ccOldCodigo !== '' ? 'font-weight-bold' : 'text-muted' }}"
                                          title="Centro de costo">{{ $ccOldCodigo !== '' ? $ccOldCodigo : '—' }}</span>
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" name="montos[]"
                                        class="form-control form-control-sm monto js-monto-ar text-right"
                                        value="{{ filled($montoVal) ? number_format((float) $montoVal, 2, ',', '.') : '' }}"
                                        @if ($bloquearMontosConcepto) readonly @endif>
                                </td>
                                <td class="text-center align-middle">
                                    @if (! $bloquearMontosConcepto)
                                    <button type="button" class="btn-accion-tabla eliminar_concepto tooltipsC" title="Eliminar línea">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    @elseif (($conceptos ?? collect())->isNotEmpty())
                        @foreach ($conceptos as $renglon)
                            @php
                                $concepto = $renglon->concepto_ivacompras
                                    ?? ($concepto_ivacompra_query ?? collect())->firstWhere('id', $renglon->concepto_ivacompra_id ?? 0);
                                $cuentaDebeId = (int) ($renglon->cuentacontabledebe_id ?? 0);
                                $tipoConceptoRenglon = (string) ($concepto->tipoconcepto ?? '');
                                $esNetoRenglon = \App\Support\Compras\ComprobanteProveedorConceptoIvaTipos::esNeto($tipoConceptoRenglon);
                                $netoCubiertoPorRegla = $esNetoRenglon && (
                                    $cpModoAsignaRecepcion
                                    || ($cpTieneOc && ! $cpImputacionManual)
                                );
                                if ($cuentaDebeId <= 0 && $cpImputacionManual && $esNetoRenglon) {
                                    $cuentaDebeId = $cpCuentaContratoId;
                                }
                                // Neto con OC/COM: solo conservar override guardado en el renglón (no maestro).
                                if ($cuentaDebeId <= 0 && $concepto && ! $netoCubiertoPorRegla) {
                                    $cuentaDebeId = method_exists($concepto, 'cuentacontableDebeIdParaEmpresa')
                                        ? $concepto->cuentacontableDebeIdParaEmpresa($empresaIdForm ?: null)
                                        : (int) ($concepto->cuentacontabledebe_id ?? 0);
                                }
                                if ($cuentaDebeId <= 0 && isset($data) && $data && $concepto && ! $netoCubiertoPorRegla) {
                                    $cuentaDebeId = \App\Support\Compras\ComprobanteProveedorCuentaDebeNetoSupport::resolverParaLinea(
                                        $data,
                                        $renglon,
                                        $concepto
                                    );
                                }
                            @endphp
                            @php
                                $ccRenglonId = (int) ($renglon->centrocosto_id ?? 0);
                                $ccRenglonCodigo = $ccRenglonId > 0
                                    ? (string) ($ccCodigosPorId[$ccRenglonId] ?? $ccRenglonId)
                                    : '';
                            @endphp
                            <tr class="item-concepto">
                                <td>
                                    <input type="hidden" name="concepto_ivacompra_ids[]" class="concepto_ivacompra_id"
                                        value="{{ $renglon->concepto_ivacompra_id ?? '' }}">
                                    <input type="hidden" name="concepto_centrocosto_ids[]" class="cp-concepto-centrocosto"
                                           value="{{ $ccRenglonId ?: '' }}"
                                           data-cc-codigo="{{ $ccRenglonCodigo }}">
                                    <div class="d-flex flex-wrap align-items-center">
                                        <input type="text" class="form-control form-control-sm codigo_concepto_ivacompra mr-1"
                                            value="{{ $concepto->codigo ?? '' }}" style="width:5.5rem;" autocomplete="off"
                                            @if (($renglon->concepto_ivacompra_id ?? 0) && ($concepto->codigo ?? '') !== '') data-codigo-resuelto="{{ $concepto->codigo }}" @endif
                                            @if ($bloquearMontosConcepto) readonly @endif
                                            title="Enter pasa al monto · F1 consulta" placeholder="Cód.">
                                        <input type="text" class="form-control form-control-sm nombre_concepto_ivacompra mr-1"
                                            value="{{ $concepto->nombre ?? '' }}" readonly style="min-width:8rem;flex:1;" placeholder="Descripción">
                                        @if (! $bloquearMontosConcepto)
                                        <button type="button" class="btn btn-outline-primary btn-sm consultaconcepto_ivacompra tooltipsC flex-shrink-0"
                                            title="Consulta conceptos (F1)">
                                            <i class="fa fa-search"></i>
                                        </button>
                                        @endif
                                    </div>
                                    <div class="d-none cp-celda-cuenta-debe">
                                        @include('compras.comprobante_proveedor.partials.celda_cuenta_debe_concepto', [
                                            'cuentaIdCelda' => $cuentaDebeId,
                                            'puedeAbrirAbmCuenta' => $puedeAbrirAbmCuenta,
                                        ])
                                    </div>
                                </td>
                                <td class="align-middle">
                                    <span class="cp-concepto-cc-codigo small {{ $ccRenglonCodigo !== '' ? 'font-weight-bold' : 'text-muted' }}"
                                          title="Centro de costo">{{ $ccRenglonCodigo !== '' ? $ccRenglonCodigo : '—' }}</span>
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" name="montos[]"
                                        class="form-control form-control-sm monto js-monto-ar text-right"
                                        value="{{ number_format((float) ($renglon->monto ?? 0), 2, ',', '.') }}"
                                        @if ($bloquearMontosConcepto) readonly @endif>
                                </td>
                                <td class="text-center align-middle">
                                    @if (! $bloquearMontosConcepto)
                                    <button type="button" class="btn-accion-tabla eliminar_concepto tooltipsC" title="Eliminar línea">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>
        <div class="row">
            <div class="col-md-12">
                @if (! $bloquearMontosConcepto)
                <button type="button" id="agrega_renglon_concepto" class="btn btn-outline-primary btn-sm pull-right">+ Agrega renglón</button>
                @endif
            </div>
        </div>
    </div>

    <div id="cp-conceptos-col-asiento" class="col-lg-6 cp-asiento-ui{{ $mostrarPreviewAsiento ? '' : ' d-none' }}">
        <div class="card card-outline card-info h-100 mb-0">
            <div class="card-header py-2 d-flex flex-wrap align-items-center justify-content-between" style="gap:6px;">
                <strong class="mb-0"><i class="fa fa-calculator"></i> Preview asiento</strong>
                <div class="d-flex flex-wrap align-items-center" style="gap:4px;">
                    <span id="cp-preview-asiento-status" class="small text-muted mr-1" aria-live="polite"></span>
                    @if (empty($bloqueado_edicion) || ! empty($edicion_cuentas_con_pagos))
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="cp-refrescar-preview-conceptos" title="Recalcular">
                        <i class="fa fa-refresh"></i>
                    </button>
                    @endif
                    <button type="button" class="btn btn-outline-info btn-sm" id="cp-ir-solapa-asiento" title="Abrir solapa completa">
                        <i class="fa fa-expand"></i> Completo
                    </button>
                </div>
            </div>
            <div class="card-body p-2" style="max-height:70vh;overflow:auto;">
                @if (! empty($edicion_cuentas_con_pagos))
                <p class="small text-muted mb-2">
                    Puede cambiar la cuenta y el centro de costo. El monto total de la factura no se modifica.
                </p>
                @elseif (! empty($bloqueado_edicion))
                <p class="small text-muted mb-2">
                    Asiento del comprobante. En esta consulta las cuentas no se modifican.
                </p>
                @else
                <p class="small text-muted mb-2">
                    Vista previa: se actualiza al cambiar conceptos o montos.
                    Con OC el neto usa las cuentas de los artículos; sin OC/COM puede completar la cuenta
                    del neto en las líneas editables (al contabilizar se graba el asiento definitivo).
                </p>
                @endif
                <div id="cp-asiento-preview-conceptos" class="cp-asiento-preview-target">
                    @include('compras.comprobante_proveedor.partials.solapa_asiento_contable_body', [
                        'asientoPreview' => $asientoPreview ?? ['activo' => false, 'es_preview' => true],
                        'data' => $data,
                    ])
                </div>
            </div>
        </div>
    </div>
</div>
