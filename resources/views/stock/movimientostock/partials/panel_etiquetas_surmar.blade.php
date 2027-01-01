{{-- Piqueo etiquetas Surmar por renglón (AP/DES/TRA). Layout split con la grilla de ítems. --}}
@php
    $surmarEmpresaId = \App\Support\Stock\SurmarSupport::EMPRESA_ID;
    $surmarEntornoOk = \App\Support\Stock\SurmarSupport::esEmpresaSurmar($surmarEmpresaId);
    $etiquetasSurmarInicial = $etiquetasSurmarPorLinea ?? [];
    $movimientoSurmarId = (int) ($movimientostock->id ?? 0);
@endphp
<div id="ms-panel-etiquetas-surmar" class="card card-outline card-info mb-0 h-100"
     style="display:none;"
     data-empresa-surmar="{{ $surmarEmpresaId }}"
     data-surmar-activo="{{ $surmarEntornoOk ? '1' : '0' }}"
     data-movimiento-id="{{ $movimientoSurmarId }}"
     data-tipos="AP,DES,TRA">
    <div class="card-header py-2">
        <h3 class="card-title mb-0">
            <i class="fa fa-barcode"></i>
            Etiquetas del ítem
        </h3>
    </div>
    <div class="card-body py-2 d-flex flex-column" style="min-height: 280px;">
        <p class="text-muted small mb-2" id="ms_etiqueta_linea_ctx">
            Seleccioná un renglón a la izquierda para piquear sus etiquetas.
        </p>
        <p class="text-muted small mb-2">
            Escaneá el <strong>barcode</strong> (ID, ej. 16688) o el <strong>QR</strong> de la etiqueta.
            También vale el código Anita <code>sku-nint-nap</code>.
            Primero hacé clic en el renglón del producto. Obligatorio por ítem en AP, DES y TRA.
            La misma etiqueta puede usarse varias veces, en AP, DES y TRA, también en varios renglones.
            En <strong>AP</strong>, además emití etiquetas nuevas (en que separa / cantidad).
        </p>
        <div class="form-row align-items-end">
            <div class="form-group col-12 mb-2">
                <label for="ms_etiqueta_scan">Leer etiqueta</label>
                <div class="input-group input-group-sm">
                    <input type="text" id="ms_etiqueta_scan" class="form-control" autocomplete="off"
                           placeholder="ID o sku-nint-nap" disabled>
                    <div class="input-group-append">
                        <button type="button" class="btn btn-outline-primary" id="ms_etiqueta_agregar" disabled>
                            <i class="fa fa-plus"></i>
                        </button>
                    </div>
                </div>
                <span id="ms_etiqueta_msg" class="small"></span>
            </div>
        </div>
        <div class="table-responsive flex-grow-1" style="max-height: 320px; overflow:auto;">
            <table class="table table-sm table-bordered mb-0" id="ms-tabla-etiquetas-surmar">
                <thead style="background:#85C1E9;color:#17202A;">
                <tr>
                    <th>ID</th>
                    <th>SKU</th>
                    <th class="text-right">Neto</th>
                    <th>Lote</th>
                    <th class="text-center" style="width:4.5rem;"></th>
                </tr>
                </thead>
                <tbody id="ms-tbody-etiquetas-surmar">
                <tr class="ms-etiq-empty">
                    <td colspan="5" class="text-center text-muted">Sin etiquetas.</td>
                </tr>
                </tbody>
                <tfoot>
                <tr>
                    <th colspan="2" class="text-right">Total neto</th>
                    <th class="text-right" id="ms_etiqueta_total_neto">0.00</th>
                    <th colspan="2"></th>
                </tr>
                </tfoot>
            </table>
        </div>
        <div id="ms-etiquetas-consumo-hiddens" class="d-none"></div>
        <div id="ms-etiquetas-emision-hiddens" class="d-none"></div>
        <div id="ms-ap-emision-wrap" class="mt-2" style="display:none;">
            <p class="small mb-1 text-muted">
                AP: tras piquear, cargá <strong>en que separa</strong> y una etiqueta por unidad (Anita <code>imprime_etiquetas</code>).
                <kbd>F3</kbd> agrega artículo. <kbd>F7</kbd> abre la emisión. Enter en el último campo o <kbd>F8</kbd> da Listo: graba el movimiento e imprime. Si se corta internet, el movimiento ya quedó grabado.
            </p>
            <button type="button" class="btn btn-outline-info btn-sm mb-1" id="ms_ap_abrir_emision" disabled
                    title="Emitir etiquetas del renglón (F7)">
                <i class="fa fa-tags"></i> Emitir etiquetas del renglón (F7)
            </button>
            <div class="small" id="ms_ap_emision_resumen"></div>
        </div>
        <div class="form-inline mt-2">
            <label class="small mr-2" for="ms_etiqueta_copias">Copias de cada etiqueta</label>
            <input type="number" id="ms_etiqueta_copias" name="copias_etiquetas_surmar" class="form-control form-control-sm"
                   style="width:4.5rem;" min="1" max="10" step="1" inputmode="numeric"
                   value="{{ old('copias_etiquetas_surmar', 1) }}"
                   title="Copias al reimprimir y al imprimir cuando se guarda (1 a 10)">
            <span class="small text-muted ml-2">Al reimprimir y al guardar.</span>
        </div>
        <div id="ms-etiquetas-emitidas-wrap" class="mt-2" style="display:none;">
            <p class="small mb-1"><strong>Etiquetas emitidas</strong> por este movimiento. Reimprimir no genera etiquetas nuevas.
                Marcá las que querés y usá <strong>Reimprimir marcadas</strong>, o el tilde del encabezado para todas.
                Si se emitió alguna de más, anulala con la cruz: tiene que quedar al menos una por renglón.</p>
            <div class="table-responsive" style="max-height: 180px; overflow:auto;">
                <table class="table table-sm table-bordered mb-1" id="ms-tabla-etiquetas-emitidas">
                    <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th class="text-center" style="width:2.2rem;" title="Marcar todas">
                            <input type="checkbox" id="ms_etiq_emitidas_sel_todas" aria-label="Marcar todas las etiquetas emitidas">
                        </th>
                        <th>ID</th>
                        <th>SKU</th>
                        <th class="text-right">Neto</th>
                        <th>Lote</th>
                        <th class="text-center" style="width:4.5rem;"></th>
                    </tr>
                    </thead>
                    <tbody id="ms-tbody-etiquetas-emitidas"></tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap align-items-center" style="gap: .35rem;">
                <button type="button" class="btn btn-outline-primary btn-sm" id="ms_etiqueta_reimprimir_emitidas"
                        title="Reimprimir las etiquetas marcadas">
                    <i class="fa fa-print"></i> Reimprimir marcadas
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="ms_etiqueta_reimprimir_todas"
                        title="Reimprimir todas las etiquetas emitidas (F8)">
                    <i class="fa fa-print"></i> Reimprimir todas (F8)
                </button>
                <span class="small text-muted" id="ms_etiq_emitidas_sel_count"></span>
            </div>
            <div class="small mt-1" id="ms_etiqueta_reimprimir_msg"></div>
        </div>
        @php
            $imprimirEtiquetasSurmar = session()->hasOldInput()
                ? (bool) old('imprimir_etiquetas_surmar')
                : \App\Support\Stock\MovimientoStockPreferenciasUsuario::resolverImprimirEtiquetasSurmar();
        @endphp
        <div class="form-check mt-2 mb-0">
            <input type="hidden" name="imprimir_etiquetas_surmar_presente" value="1">
            <input type="checkbox" class="form-check-input" name="imprimir_etiquetas_surmar" id="imprimir_etiquetas_surmar" value="1" @checked($imprimirEtiquetasSurmar)>
            <label class="form-check-label small" for="imprimir_etiquetas_surmar">Imprimir etiquetas nuevas al guardar (Listo ya graba e imprime)</label>
            <div class="small" id="ms_imprimir_etiquetas_pref_msg"></div>
        </div>
    </div>
</div>
@include('stock.movimientostock.partials.modal_emision_etiqueta_ap_surmar')
<input type="hidden" id="ms-resolver-etiqueta-surmar-url" value="{{ route('movimientostock_resolver_etiqueta_surmar') }}">
<input type="hidden" id="ms-anular-etiqueta-ap-surmar-url" value="{{ route('movimientostock_anular_etiqueta_ap_surmar') }}">
<input type="hidden" id="ms-preferencia-imprimir-etiquetas-surmar-url" value="{{ route('movimientostock_preferencia_imprimir_etiquetas_surmar') }}">
<input type="hidden" id="ms-ap-separa-default" value="{{ \App\Support\Stock\Surmar\SurmarUnidadmedidaSeparaSupport::idDefault() }}">
<script type="application/json" id="ms-etiquetas-surmar-inicial">@json($etiquetasSurmarInicial)</script>
<script type="application/json" id="ms-etiquetas-surmar-hijas">@json($etiquetasSurmarHijas ?? [])</script>
<script type="application/json" id="ms-etiquetas-surmar-emision-old">@json(old('etiquetas_emision_linea', $etiquetasSurmarEmision ?? []))</script>

<style>
    #ms-surmar-workbench.ms-surmar-activo #tabla-items-movimientostock tbody tr.item-pedido {
        cursor: pointer;
    }
    #ms-surmar-workbench.ms-surmar-activo #tabla-items-movimientostock tbody tr.item-pedido.ms-linea-activa {
        background-color: #D6EAF8 !important;
        outline: 2px solid #2471A3;
        outline-offset: -2px;
    }
    #ms-surmar-workbench.ms-surmar-activo #tabla-items-movimientostock tbody tr.item-pedido .ms-etiq-badge {
        display: inline-block;
        min-width: 1.4rem;
        font-size: 0.7rem;
        font-weight: 600;
    }
    #ms-surmar-workbench:not(.ms-surmar-activo) .ms-etiq-badge-wrap {
        display: none !important;
    }
    @media (min-width: 992px) {
        #ms-surmar-workbench.ms-surmar-activo .ms-surmar-col-items {
            max-height: 70vh;
            overflow: auto;
        }
        #ms-surmar-workbench.ms-surmar-activo .ms-surmar-col-etiq {
            position: sticky;
            top: 0.5rem;
        }
    }
</style>
