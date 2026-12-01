@php
    $esEdicion = isset($data) && isset($data->id);
    $retenciones = ($data->pagoproveedor_retenciones ?? collect());
    // OPA que nace de una solicitud de pago: sus retenciones son el snapshot de la SP.
    $opaRetDisponible = ! (isset($data) && ! empty($data->caja_movimiento_id));
    $opaRetActiva = $opaRetDisponible && (bool) old('retencion_activa', isset($data) ? ($data->retencion_activa ?? false) : false);
    $opaRetModo = old('retencion_modo', isset($data) ? ($data->retencion_modo ?? 'monto') : 'monto');
    if (! in_array($opaRetModo, ['monto', 'tasa_iva'], true)) {
        $opaRetModo = 'monto';
    }
    $opaRetNeto = old('retencion_neto_gravado', isset($data) ? ($data->retencion_neto_gravado ?? '') : '');
    $opaRetTasa = old('retencion_tasa_iva', isset($data) ? ($data->retencion_tasa_iva ?? '') : '');
    $opaRetTasaNum = ($opaRetTasa !== null && $opaRetTasa !== '') ? (float) $opaRetTasa : null;
    $opaRetTotal = isset($data) ? (float) ($data->monto ?? 0) : 0.0;
    $tasasIvaOpa = \App\Models\Configuracion\Impuesto::soloNacionales()->orderBy('valor')->orderBy('nombre')->get();
@endphp
<div class="card form4" style="display: none">
    <h3>Retenciones
        <button type="button" class="btn btn-sm btn-outline-primary ml-2" id="btn-calcular-retenciones">Calcular</button>
    </h3>
    <div class="card-body">
        @if ($opaRetDisponible)
        <div id="pp-ret-opa-bloque" class="border rounded p-2 mb-3 d-none" style="background:#f8f9fa;">
            <div class="custom-control custom-checkbox mb-2">
                <input type="checkbox" class="custom-control-input" id="pp-ret-opa-activa" name="retencion_activa" value="1" @checked($opaRetActiva)>
                <label class="custom-control-label" for="pp-ret-opa-activa">Retener sobre base sin IVA (OPA sin facturas)</label>
            </div>
            <div id="pp-ret-opa-cuerpo" class="{{ $opaRetActiva ? '' : 'd-none' }}">
                <div class="form-row align-items-center mb-2">
                    <label for="pp-ret-opa-total" class="col-md-3 text-right small mb-0">Total de la OPA</label>
                    <div class="col-md-4">
                        <input type="text" inputmode="decimal" class="form-control form-control-sm text-right" id="pp-ret-opa-total"
                               value="{{ $opaRetTotal > 0 ? number_format($opaRetTotal, 2, ',', '') : '' }}" placeholder="0,00">
                    </div>
                    <div class="col-md-5 small text-muted">
                        La OPA sale por este total. Los medios de pago van por total menos retenciones.
                    </div>
                </div>

                <div class="form-row mb-2">
                    <div class="col-md-3 text-right small">Base de retención</div>
                    <div class="col-md-9">
                        <div class="custom-control custom-radio custom-control-inline">
                            <input type="radio" class="custom-control-input" id="pp-ret-opa-modo-monto" name="retencion_modo" value="monto" @checked($opaRetModo === 'monto')>
                            <label class="custom-control-label" for="pp-ret-opa-modo-monto">Por monto (neto gravado)</label>
                        </div>
                        <div class="custom-control custom-radio custom-control-inline">
                            <input type="radio" class="custom-control-input" id="pp-ret-opa-modo-tasa" name="retencion_modo" value="tasa_iva" @checked($opaRetModo === 'tasa_iva')>
                            <label class="custom-control-label" for="pp-ret-opa-modo-tasa">Por tasa de IVA, despejada del total</label>
                        </div>
                    </div>
                </div>

                <div class="form-row align-items-center mb-2 {{ $opaRetModo === 'monto' ? '' : 'd-none' }}" id="pp-ret-opa-neto-wrap">
                    <label for="pp-ret-opa-neto" class="col-md-3 text-right small mb-0">Neto gravado</label>
                    <div class="col-md-4">
                        <input type="text" inputmode="decimal" class="form-control form-control-sm text-right" name="retencion_neto_gravado" id="pp-ret-opa-neto"
                               value="{{ $opaRetNeto !== '' && $opaRetNeto !== null ? number_format((float) $opaRetNeto, 2, ',', '') : '' }}">
                    </div>
                </div>

                <div class="form-row align-items-center mb-2 {{ $opaRetModo === 'tasa_iva' ? '' : 'd-none' }}" id="pp-ret-opa-tasa-wrap">
                    <label for="pp-ret-opa-tasa" class="col-md-3 text-right small mb-0">Tasa de IVA</label>
                    <div class="col-md-5">
                        <select name="retencion_tasa_iva" id="pp-ret-opa-tasa" class="form-control form-control-sm">
                            <option value="">Elegir del archivo de tasas</option>
                            @foreach ($tasasIvaOpa as $tasaIva)
                                @php
                                    $valorTasaOpa = number_format((float) $tasaIva->valor, 4, '.', '');
                                    $tasaOpaElegida = $opaRetTasaNum !== null && abs((float) $tasaIva->valor - $opaRetTasaNum) < 0.0001;
                                @endphp
                                <option value="{{ $valorTasaOpa }}" @selected($tasaOpaElegida)>{{ $tasaIva->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-row mb-0 {{ $opaRetModo === 'tasa_iva' ? '' : 'd-none' }}" id="pp-ret-opa-calc-wrap">
                    <div class="col-md-3 text-right small">Neto calculado</div>
                    <div class="col-md-9 small pt-1">
                        Neto gravado: <strong id="pp-ret-opa-neto-calc">—</strong>
                        · IVA: <strong id="pp-ret-opa-iva-calc">—</strong>
                    </div>
                </div>
            </div>
            <p class="text-muted small mt-2 mb-0">
                Solo aplica a la OPA sin facturas aplicadas. Con facturas, la base sale de los conceptos del comprobante.
            </p>
        </div>
        @endif

        <div id="pp-retenciones-resumen" class="mb-2 text-muted">Sin calcular</div>

        <div class="table-responsive mb-2">
            <table class="table table-sm table-bordered table-hover mb-0" id="pp-retenciones-grilla">
                <thead style="background:#eaf2f8;">
                    <tr>
                        <th>Tipo</th>
                        <th>Estado</th>
                        <th class="text-right">Base</th>
                        <th class="text-right">Alícuota</th>
                        <th class="text-right">Importe</th>
                        <th class="text-center" style="width:9rem;">Cálculo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="6" class="text-muted text-center">Sin calcular — aplique comprobantes o pulse Calcular</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-right">Total</th>
                        <th class="text-right" id="pp-retenciones-total">0,00</th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div id="pp-retenciones-pie" class="small text-muted mb-3"></div>

        @if($esEdicion && $retenciones->isNotEmpty())
            <h5 class="mt-3 mb-2" style="font-size:1rem;">Certificados grabados</h5>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead style="background:#f4f6f7;">
                        <tr>
                            <th>Tipo</th>
                            <th class="text-right">Importe</th>
                            <th>Certificado</th>
                            <th class="text-center" style="width:6rem;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($retenciones as $ret)
                            <tr>
                                <td>{{ $ret->etiquetaTipo() }}</td>
                                <td class="text-right text-nowrap">{{ number_format((float) $ret->importe, 2, ',', '.') }}</td>
                                <td>{{ $ret->nro_certificado ?: '—' }}</td>
                                <td class="text-center">
                                    <a class="btn btn-sm btn-outline-secondary"
                                       target="_blank" rel="noopener"
                                       href="{{ route('imprimir_retencion_pagoproveedor', [$data->id, $ret->id]) }}">
                                        Imprimir
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="text-muted small mt-3 mb-0">
            Las retenciones se calculan al aplicar la deuda y al abrir esta solapa, y se vuelven a grabar al guardar la OP (certificados Anita G/V/T/S).
            Use <strong>Ver cálculo</strong> en cada fila para auditar mínimos, acumulado de Ganancias e IIBB.
        </p>
    </div>
</div>

<div class="modal fade" id="pp-modal-calculo-retencion" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="pp-modal-retencion-titulo">Cálculo de retención</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="pp-modal-retencion-body"></div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
