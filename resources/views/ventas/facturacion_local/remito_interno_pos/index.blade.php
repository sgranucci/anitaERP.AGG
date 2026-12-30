@extends("theme.$theme.layout")
@section('titulo')
    Remitos internos (nuevo)
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/pages/scripts/ventas/facturacion_local/pos.css') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/facturacion_local/pos.css')) ?: time() }}">
<style>
.ri-pos-tipo { display:inline-flex; gap:6px; align-items:center; }
.ri-pos-tipo .btn { min-width:7rem; }
.ri-pos-tipo .btn.active { font-weight:600; }
.ri-pos-meta .form-control { max-width:100%; }
.ri-art-hidden { position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden; }
#ri-modal-var .ri-comb-grilla {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 0.55rem;
    max-height: 52vh;
    overflow-y: auto;
    padding: 0.15rem;
}
#ri-modal-var .ri-comb-tarjeta {
    position: relative;
    border: 2px solid #dee2e6;
    border-radius: 0.5rem;
    background: #fff;
    padding: 0.45rem;
    cursor: pointer;
    display: flex;
    flex-direction: column;
    align-items: stretch;
    min-height: 150px;
    user-select: none;
    transition: border-color .12s ease, box-shadow .12s ease, background .12s ease;
}
#ri-modal-var .ri-comb-tarjeta:hover { border-color:#80bdff; background:#f6fbff; }
#ri-modal-var .ri-comb-tarjeta.seleccionada {
    border-color:#007bff; background:#e7f1ff;
    box-shadow: 0 0 0 2px rgba(0,123,255,.25);
}
#ri-modal-var .ri-comb-foto {
    width: 100%;
    height: 96px;
    object-fit: contain;
    background: #f4f6f8;
    border-radius: 0.35rem;
    margin-bottom: 0.35rem;
}
#ri-modal-var .ri-comb-sinfoto {
    display:flex; align-items:center; justify-content:center;
    width:100%; height:96px; background:#eef1f5; color:#95a5a6;
    border-radius:0.35rem; margin-bottom:0.35rem; font-size:1.6rem;
}
#ri-modal-var .ri-comb-codigo { font-size:0.72rem; font-weight:700; color:#6c757d; }
#ri-modal-var .ri-comb-nombre { font-size:0.86rem; color:#212529; line-height:1.2; word-break:break-word; }
#ri-modal-var .ri-comb-stock {
    position:absolute; top:0.35rem; right:0.35rem;
    background:#1e8449; color:#fff; font-size:0.7rem; font-weight:700;
    border-radius:999px; padding:0.1rem 0.45rem; line-height:1.2;
    box-shadow:0 1px 2px rgba(0,0,0,.15);
}
#ri-modal-var .ri-comb-stock.sin-stock { background:#95a5a6; }
#ri-modal-var .ri-comb-tarjeta.sin-stock { opacity:.55; }
#ri-modal-var .ri-comb-toolbar {
    display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center;
    margin-bottom:0.45rem; font-size:0.82rem; color:#5d6d7e;
}
#ri-modal-var .ri-curva-titulo {
    font-size:0.8rem; font-weight:600; color:#34495e; margin:0.35rem 0 0.25rem;
}
#ri-modal-var .ri-talle-chips { display:flex; flex-wrap:wrap; gap:0.35rem; }
#ri-modal-var .ri-talle-chip {
    border:1px solid #ced4da; background:#fff; border-radius:999px;
    padding:0.25rem 0.7rem; font-size:0.85rem; font-weight:600; cursor:pointer;
    display:inline-flex; align-items:center; gap:0.35rem;
}
#ri-modal-var .ri-talle-chip:hover { border-color:#80bdff; background:#f6fbff; }
#ri-modal-var .ri-talle-chip .ri-talle-stock {
    font-size:0.72rem; font-weight:700; color:#1e8449;
    background:#e8f8f0; border-radius:999px; padding:0.05rem 0.4rem;
}
/* Sin stock pero elegible (checkbox “Solo con stock” desmarcado): se ve y se puede tocar */
#ri-modal-var .ri-talle-chip.sin-stock {
    opacity:1; border-style:dashed; border-color:#b0bec5; color:#455a64;
}
#ri-modal-var .ri-talle-chip.sin-stock .ri-talle-stock {
    color:#6d4c41; background:#fbe9e7;
}
#ri-modal-var .ri-talle-chip.sin-stock:hover { border-color:#ef6c00; background:#fff8e1; }
#ri-modal-var .ri-talle-chip.seleccionada { background:#007bff; border-color:#0069d9; border-style:solid; color:#fff; }
#ri-modal-var .ri-talle-chip.seleccionada .ri-talle-stock { background:rgba(255,255,255,.25); color:#fff; }
</style>
@endsection

@section('scripts')
<script>
window.RI_POS = {
    localId: {{ (int) ($local->id ?? 0) }},
    tipo: @json($tipo ?? 'RIN'),
    cuentas: @json($cuentasPos ?? []),
    efectivoId: {{ (int) (($efectivoRex['id'] ?? null) ?: ($local->cuentacaja_efectivo_id ?? 0)) }},
    efectivoRex: @json($efectivoRex ?? null),
    empresaId: {{ (int) ($empresaIdPos ?? 0) }},
    usocuentacajaRexId: {{ (int) ($usocuentacajaRexId ?? 0) }},
    contexto: @json($contextoPos ?? []),
    urls: {
        pos: @json(route('facturacion_local_remito_interno_pos')),
        buscar: @json(route('api_buscar_articulo_remito_interno_pos')),
        variantes: @json(url('ventas/facturacion-local/remitos-internos-nuevo/api/variantes')),
        precio: @json(route('api_precio_remito_interno_pos')),
        emitir: @json(route('api_emitir_remito_interno_pos')),
        contextoPos: @json(route('api_contexto_remito_interno_pos')),
        listado: @json(route('facturacion_local_remitos_internos')),
        csrf: @json(route('csrf_token_refresh')),
    },
    csrf: @json(csrf_token()),
};
window.FACTURACION_LOCAL = {
    usocuentacajaLocalId: {{ (int) (($usocuentacajaRexId ?? 0) ?: ($usocuentacajaLocalId ?? 0)) }},
    empresaId: {{ (int) ($empresaIdPos ?? 0) }},
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/stock/talle/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/talle/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/stock/color/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/color/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/ventas/facturacion_local/remito_interno_pos/pos.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/facturacion_local/remito_interno_pos/pos.js')) ?: time() }}"></script>
@endsection

@section('contenido')
@include('includes.mensaje')
<input type="hidden" id="empresa_id" value="{{ (int) ($empresaIdPos ?? 0) }}">
<div class="fl-pos" id="ri-pos-root">
    <div class="fl-top">
        <strong>Remitos internos</strong>
        <form method="get" action="{{ route('facturacion_local_remito_interno_pos') }}" class="d-inline ri-pos-tipo" id="ri-form-cabecera">
            <input type="hidden" name="tipo" id="ri-tipo-hidden" value="{{ $tipo }}">
            <div class="btn-group btn-group-sm" role="group" aria-label="Tipo de remito">
                <button type="button" class="btn btn-outline-info @if (($tipo ?? '') === 'RIN') active @endif" data-tipo="RIN" id="ri-btn-rin" title="Remito interno (solo stock)">
                    RIN
                </button>
                <button type="button" class="btn btn-outline-success @if (($tipo ?? '') === 'REX') active @endif" data-tipo="REX" id="ri-btn-rex" title="Remito externo">
                    REX
                </button>
            </div>
            @if ($locales->count() === 1 && $local)
                <input type="hidden" name="local_id" value="{{ $local->id }}">
                <span class="fl-local-fijo" title="Local asignado a este usuario">
                    <i class="fa fa-map-marker"></i> {{ $local->codigo }} — {{ $local->nombre }}
                </span>
            @else
                <select name="local_id" id="ri-local-select" title="Local" onchange="this.form.submit()">
                    <option value="">Elegir local…</option>
                    @foreach ($locales as $loc)
                        <option value="{{ $loc->id }}" @if ((int) ($local->id ?? 0) === (int) $loc->id) selected @endif>
                            {{ $loc->codigo }} — {{ $loc->nombre }}
                        </option>
                    @endforeach
                </select>
            @endif
        </form>
        <span class="fl-status ok" id="ri-tipo-status">
            {{ \App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport::etiqueta($tipo) }}
        </span>
        <div class="ml-auto d-flex align-items-center" style="gap:8px;">
            <a href="{{ route('facturacion_local_remitos_internos') }}" class="fl-btn fl-btn-ghost" title="Volver al listado">
                <i class="fa fa-reply-all"></i> Volver al listado
            </a>
            <a href="{{ route('facturacion_local_locales') }}" class="fl-btn fl-btn-ghost">Locales</a>
        </div>
    </div>

    @if ($local)
        @php $ctx = $contextoPos ?? []; @endphp
        <div class="fl-ctx-bar" id="ri-ctx-bar" title="Contexto del local">
            <div class="fl-ctx-item">
                <span class="fl-ctx-lbl">Punto de venta</span>
                <span class="fl-ctx-val" id="ri-ctx-pv">
                    @if (!empty($ctx['puntoventa_codigo']))
                        {{ $ctx['puntoventa_codigo'] }} — {{ $ctx['puntoventa_nombre'] }}
                    @else
                        —
                    @endif
                </span>
            </div>
            <div class="fl-ctx-item">
                <span class="fl-ctx-lbl">Depósito</span>
                <span class="fl-ctx-val" id="ri-ctx-dep">
                    @if (!empty($ctx['deposito_codigo']))
                        {{ $ctx['deposito_codigo'] }} — {{ $ctx['deposito_nombre'] }}
                    @else
                        —
                    @endif
                </span>
            </div>
            <div class="fl-ctx-item fl-ctx-prox">
                <span class="fl-ctx-lbl">Próximo remito</span>
                <span class="fl-ctx-val" id="ri-ctx-prox-val">{{ $ctx['proxima_etiqueta'] ?? '—' }}</span>
            </div>
            @if (!empty($ctx['listaprecio_codigo']))
                <div class="fl-ctx-item">
                    <span class="fl-ctx-lbl">Lista</span>
                    <span class="fl-ctx-val" id="ri-ctx-lista">{{ $ctx['listaprecio_codigo'] }} — {{ $ctx['listaprecio_nombre'] }}</span>
                </div>
            @endif
        </div>
    @endif

    @if (! $local)
        <div class="fl-panel"><p>Elegí un local arriba para operar.</p></div>
    @else
    <div class="fl-grid">
        <div class="fl-panel">
            <h4>Artículos</h4>
            <div class="ri-art-hidden" aria-hidden="true">
                <input type="hidden" id="ri-articulo_id" class="articulo_id" value="">
                <input type="text" id="ri-codigoarticulo" class="codigoarticulo" value="" autocomplete="off">
                <input type="text" id="ri-descripcionarticulo" value="" readonly>
                <button type="button" class="consultaarticulo" id="ri-q-lupa-modal"
                    data-articulo-canal="LOCAL"
                    data-articulo-ocultar-precio="1"
                    title="Consulta artículos"></button>
            </div>
            <div class="fl-search">
                <button type="button" class="fl-btn fl-btn-ghost" id="ri-q-lupa" title="Consulta artículos (F1)">
                    <i class="fa fa-search"></i>
                </button>
                <input type="text" id="ri-q" class="fl-sku-input" placeholder="SKU o descripción — F1 abre consulta · Enter busca" autocomplete="off" autofocus>
                <button type="button" class="fl-btn fl-btn-primary" id="ri-buscar">Buscar</button>
            </div>
            <div class="fl-results" id="ri-results"></div>
            <div class="fl-cart">
                <table>
                    <thead>
                        <tr>
                            <th>Artículo</th>
                            <th>Var.</th>
                            <th>Cant.</th>
                            <th class="ri-col-precio">Precio</th>
                            <th class="ri-col-dto">Dto%</th>
                            <th class="ri-col-dto">Dto $</th>
                            <th class="ri-col-importe">Importe</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="ri-cart-body"></tbody>
                </table>
            </div>
            <div class="fl-totales ri-bloque-total" id="ri-totales">
                $ 0,00
                <small id="ri-totales-detalle">Sin líneas</small>
            </div>
            <p class="fl-keys">
                <kbd>F1</kbd> consulta art. · <kbd>F2</kbd> emitir · <kbd>Esc</kbd> limpia carrito
            </p>
            <p class="small text-muted mb-0 ri-bloque-total" id="ri-ayuda-rex">
                Cantidad negativa = cambio/devolución en el mismo remito. Dto $ resta pesos exactos (redondeo).
            </p>
        </div>
        <div class="fl-panel">
            <h4>Datos</h4>
            <div class="ri-pos-meta mb-3">
                <label class="small mb-1 d-block" for="ri-destinatario">Destinatario</label>
                <input type="text" class="form-control form-control-sm mb-2" id="ri-destinatario" maxlength="160" placeholder="Opcional" autocomplete="off">
                <label class="small mb-1 d-block" for="ri-leyenda">Leyenda</label>
                <input type="text" class="form-control form-control-sm mb-2" id="ri-leyenda" maxlength="255" placeholder="Opcional" autocomplete="off">
                <label class="small mb-1 d-block" for="ri-observacion">Observación</label>
                <textarea class="form-control form-control-sm" id="ri-observacion" rows="2" maxlength="2000" placeholder="Opcional"></textarea>
            </div>

            <div class="ri-bloque-cobro" id="ri-bloque-cobro" style="{{ ($tipo ?? '') === 'REX' ? '' : 'display:none;' }}">
                <h4>Cobranza</h4>
                <div class="table-responsive fl-cobranza-scroll">
                    <table class="table table-sm table-bordered mb-0 bg-white" id="ri-cuenta-table">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th style="width:42%;">Cuenta de caja</th>
                                <th style="width:22%;">Monto</th>
                                <th style="width:21%;">Cupón</th>
                                <th style="width:15%;"></th>
                            </tr>
                        </thead>
                        <tbody id="tbody-ri-cuenta-table"></tbody>
                    </table>
                </div>
                <div class="mt-1 fl-cobranza-acciones">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="ri-add-medio">+ Renglón</button>
                    <div id="ri-medios-rapidos" role="group" aria-label="Medios de pago rápidos"></div>
                </div>
                <small class="text-muted d-block mt-1">
                    Efectivo = fondo fijo del local (se completa solo). Elegí otro medio para reemplazarlo. Para mitad y mitad: bajá el monto a mano y tocá el segundo medio, o usá + Renglón.
                </small>
            </div>

            <div class="mt-3 d-flex flex-column" style="gap:8px;">
                <button type="button" class="fl-btn fl-btn-ok" id="ri-emitir">Emitir (F2)</button>
            </div>
            <div id="ri-msg" class="fl-msg mt-2" style="min-height:24px;font-size:14px;"></div>
        </div>
    </div>
    @endif
</div>
<iframe id="ri-iframe-impresion" title="Impresión remito" aria-hidden="true" style="position:fixed;left:0;top:0;width:0;height:0;border:0;opacity:0;"></iframe>
<div id="fl-overlay"><div class="box"><i class="fa fa-spinner fa-spin"></i> <span id="fl-overlay-txt">Procesando…</span></div></div>

<template id="ri-template-renglon-cuenta">
    <tr class="item-cuenta-ri">
        <td>
            <div class="fl-cc-cuenta-wrap">
                <input type="hidden" class="cuentacaja_id" value="">
                <button type="button" title="Consulta cuentas (uso REX)" class="btn-accion-tabla consultacuentacaja tooltipsC">
                    <i class="fa fa-search text-primary"></i>
                </button>
                <input type="text" class="form-control form-control-sm fl-cc-codigo codigo codigocuentacaja" value="" placeholder="Cód." autocomplete="off">
                <input type="text" class="form-control form-control-sm fl-cc-nombre nombre" value="" placeholder="Descripción cuenta" readonly>
            </div>
        </td>
        <td>
            <input type="number" step="0.01" class="form-control form-control-sm fl-cc-monto monto" value="">
        </td>
        <td>
            <input type="text" class="form-control form-control-sm fl-cc-cupon numerocupon d-none" value="" placeholder="Nº cupón" autocomplete="off" inputmode="numeric">
        </td>
        <td class="text-center">
            <button type="button" title="Eliminar línea" class="btn-accion-tabla fl-eliminar-cuenta">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </td>
    </tr>
</template>

<div class="modal fade" id="ri-modal-var" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ri-modal-var-title">Variante</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="fl-var-ayuda" id="ri-var-ayuda">Elegí combinación · luego talle · cantidad</p>
                <div id="ri-var-aviso" class="fl-var-aviso d-none" role="status"></div>

                <div class="form-group" id="ri-var-comb-wrap">
                    <label class="d-block mb-1">Combinación</label>
                    <div class="ri-comb-toolbar" id="ri-comb-toolbar">
                        <span id="ri-stock-deposito-lbl"></span>
                        <label class="mb-0 ml-auto" style="font-weight:500;cursor:pointer;"
                               title="Marcado: solo combinaciones y talles con saldo. Desmarcado: también se pueden elegir sin stock.">
                            <input type="checkbox" id="ri-comb-solo-stock" checked> Solo con stock
                        </label>
                    </div>
                    <input type="hidden" class="combinacion_id" id="ri-var-comb-id" value="">
                    <input type="hidden" id="ri-var-comb-codigo" value="">
                    <input type="hidden" id="ri-var-comb-nombre" value="">
                    <div class="ri-comb-grilla" id="ri-comb-grilla"></div>
                </div>

                <div class="form-group tm-talle-campo" id="ri-var-talle-wrap">
                    <label class="d-block mb-0">Talle</label>
                    <div class="ri-curva-titulo d-none" id="ri-curva-titulo">Curva de talles (stock del depósito)</div>
                    <input type="hidden" class="talle_id" id="ri-var-talle-id" value="">
                    <input type="hidden" id="ri-var-talle-codigo" class="codigotalle" value="">
                    <input type="hidden" id="ri-var-talle-nombre" class="descripciontalle" value="">
                    <div class="ri-talle-chips" id="ri-talle-chips"></div>
                </div>

                <div class="form-group tm-color-campo" id="ri-var-color-wrap">
                    <label class="d-block">Color</label>
                    <div class="d-flex flex-nowrap align-items-center" style="gap:4px;">
                        <input type="hidden" class="color_id" id="ri-var-color-id" value="">
                        <button type="button" title="Consulta colores (F1)" class="btn-accion-tabla consultacolor">
                            <i class="fa fa-search text-primary"></i>
                        </button>
                        <input type="text" class="form-control form-control-sm codigocolor" id="ri-var-color-codigo" placeholder="Cód." autocomplete="off" style="width:5.5rem;">
                        <input type="text" class="form-control form-control-sm descripcioncolor" id="ri-var-color-nombre" placeholder="Descripción" readonly>
                    </div>
                </div>

                <div class="form-group mb-0">
                    <label>Cantidad</label>
                    <input type="number" step="1" id="ri-var-cant" class="form-control" value="1"
                        title="En REX podés usar negativo para cambio/devolución">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="ri-var-ok">Agregar al carrito</button>
            </div>
        </div>
    </div>
</div>

@include('includes.stock.modalconsultaarticulo')
@include('includes.stock.modalconsultatalle')
@include('includes.stock.modalconsultacolor')
@include('includes.caja.modalconsultacuentacaja')
@endsection
