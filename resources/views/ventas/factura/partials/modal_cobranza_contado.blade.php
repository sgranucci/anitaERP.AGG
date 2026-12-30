{{-- Modal cobranza al contado (facturación mostrador) --}}
<div class="modal fade" id="fm-modal-cobrar" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content fm-cobro-modal">
            <div class="modal-header fm-cobro-header py-3">
                <div>
                    <h5 class="modal-title mb-0">Cobranza al contado</h5>
                    <div class="fm-cobro-sub" id="fm-cobro-cliente">Cliente</div>
                    <div class="fm-cobro-sub text-muted" id="fm-cobro-condicion"></div>
                </div>
                <div class="fm-cobro-total-wrap text-right">
                    <div class="fm-cobro-total-label">Total a cobrar</div>
                    <div class="fm-cobro-total" id="fm-cobro-total">$ 0,00</div>
                </div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <div class="fm-medios-rapidos" id="fm-medios-rapidos" aria-label="Medios rápidos"></div>

                <div class="table-responsive mt-3">
                    <table class="table table-sm table-bordered mb-0 bg-white" id="fm-cuenta-table">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th style="width:46%;">Cuenta de caja</th>
                                <th style="width:10%;">Mon.</th>
                                <th style="width:22%;">Monto</th>
                                <th style="width:8%;"></th>
                            </tr>
                        </thead>
                        <tbody id="fm-tbody-cuenta-table"></tbody>
                    </table>
                </div>
                <div class="d-flex flex-wrap align-items-center mt-2" style="gap:0.45rem;">
                    <button type="button" class="btn btn-sm btn-outline-danger" id="fm-agrega-renglon-cuenta">
                        <i class="fa fa-plus"></i> Agregar renglón
                    </button>
                    <div class="ml-auto fm-cobro-resumen" id="fm-totales-cobranza"></div>
                </div>

                <div class="card card-outline card-info mt-3 mb-0">
                    <div class="card-header py-2">
                        <strong>Cheques recibidos</strong>
                        <button type="button" class="btn btn-sm btn-outline-primary float-right" id="fm-agrega-renglon-cheque">
                            <i class="fa fa-plus"></i> Agregar cheque
                        </button>
                    </div>
                    <div class="card-body p-2">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0" id="fm-cheque-table">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Fecha pago</th>
                                        <th>Banco</th>
                                        <th>Número</th>
                                        <th>Suc.</th>
                                        <th>Cta. libradora</th>
                                        <th>Monto</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="fm-tbody-cheque-table"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="small text-muted mt-2">
                    Atajo: click en <strong>Efectivo</strong> carga el total restante.
                    <span id="fm-ayuda-redondeo">Confirmar solo si cobrado = total.</span>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="fm-volver-factura" title="Cierra el cobro y vuelve a la factura sin grabar">
                    <i class="fa fa-reply"></i> Volver a la factura
                </button>
                <button type="button" class="btn btn-sm btn-success" id="fm-cobrar-medios">
                    <i class="fa fa-check"></i> Facturar y cobrar
                </button>
            </div>
        </div>
    </div>
</div>

<template id="fm-template-renglon-cuenta">
    <tr class="item-cuenta-fm">
        <td>
            <div class="fm-cc-cuenta-wrap tm-cuentacaja-campo">
                <input type="hidden" class="cuentacaja_id" value="">
                <button type="button" title="Consulta cuentas" class="btn-accion-tabla consultacuentacaja">
                    <i class="fa fa-search text-primary"></i>
                </button>
                <input type="text" class="form-control form-control-sm codigo" value="" placeholder="Cód." autocomplete="off">
                <input type="text" class="form-control form-control-sm nombre" value="" placeholder="Descripción" readonly>
            </div>
        </td>
        <td class="moneda-label align-middle">$</td>
        <td>
            <input type="hidden" class="moneda_id" value="1">
            <input type="number" step="0.01" class="form-control form-control-sm monto" value="">
        </td>
        <td class="text-center align-middle">
            <button type="button" title="Eliminar" class="btn-accion-tabla fm-eliminar-cuenta">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </td>
    </tr>
</template>

<template id="fm-template-renglon-cheque">
    <tr class="item-cheque-fm">
        <td>
            <input type="date" class="form-control form-control-sm fechapago" value="">
        </td>
        <td>
            <div class="d-flex flex-nowrap align-items-center tm-banco-campo" style="gap:4px;">
                <input type="hidden" class="banco_id" value="">
                <button type="button" title="Consulta bancos (F1)" class="btn-accion-tabla consultabanco flex-shrink-0">
                    <i class="fa fa-search text-primary"></i>
                </button>
                <input type="text" class="form-control form-control-sm codigobanco" value="" placeholder="Cód." style="width:4.5rem;" autocomplete="off">
                <input type="text" class="form-control form-control-sm nombrebanco text-truncate" value="" placeholder="Banco" readonly style="min-width:0;flex:1;">
            </div>
        </td>
        <td>
            <div class="d-flex" style="gap:2px;">
                <input type="text" class="form-control form-control-sm numerocheque" value="" autocomplete="off">
                <select class="form-control form-control-sm negociable" style="width:3.2rem;" title="Físico / e-cheq">
                    <option value="N" selected>Fís</option>
                    <option value="E">eCh</option>
                </select>
            </div>
        </td>
        <td><input type="text" class="form-control form-control-sm sucursalpago" value=""></td>
        <td><input type="text" class="form-control form-control-sm cuentalibradora" value=""></td>
        <td>
            <input type="hidden" class="monedacheque_id" value="1">
            <input type="hidden" class="cotizacioncheque" value="1">
            <input type="number" step="0.01" class="form-control form-control-sm montocheque text-right" value="">
        </td>
        <td class="text-center align-middle">
            <button type="button" title="Eliminar" class="btn-accion-tabla fm-eliminar-cheque">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </td>
    </tr>
</template>

<style>
.fm-cobro-modal .fm-cobro-header {
    background: linear-gradient(120deg, #1B4F72 0%, #2471A3 55%, #5DADE2 100%);
    color: #fff;
    align-items: flex-start;
}
.fm-cobro-modal .fm-cobro-sub { font-size: 0.85rem; opacity: 0.92; }
.fm-cobro-modal .fm-cobro-total-label { font-size: 0.75rem; text-transform: uppercase; letter-spacing: .04em; opacity: .85; }
.fm-cobro-modal .fm-cobro-total { font-size: 1.55rem; font-weight: 700; line-height: 1.1; }
.fm-medios-rapidos { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.fm-medios-rapidos .fm-medio-btn {
    min-width: 9.5rem;
    max-width: 14rem;
    border: 1px solid #AED6F1;
    background: #F8FBFD;
    border-radius: 0.45rem;
    padding: 0.55rem 0.7rem;
    text-align: left;
    line-height: 1.2;
}
.fm-medios-rapidos .fm-medio-btn:hover { background: #D6EAF8; }
.fm-medios-rapidos .fm-medio-btn .fm-medio-icon { display: block; margin-bottom: 0.15rem; }
.fm-medios-rapidos .fm-medio-btn .fm-medio-etiq {
    display: block;
    font-weight: 600;
    font-size: 0.8rem;
    color: #1B4F72;
    white-space: normal;
}
.fm-medios-rapidos .fm-medio-btn .fm-medio-cod { display: block; font-size: 0.72rem; color: #5D6D7E; }
/* Consultas (banco / cuenta) encima del modal de cobranza */
#fm-modal-cobrar { z-index: 1060; }
#consultabancoModal.modal,
#consultacuentacajaModal.modal { /* z-index dinámico en JS al apilar */ }
.fm-cc-cuenta-wrap { display: flex; flex-wrap: nowrap; align-items: center; gap: 4px; }
.fm-cc-cuenta-wrap .codigo { width: 5rem; flex-shrink: 0; }
.fm-cc-cuenta-wrap .nombre { min-width: 0; flex: 1 1 auto; }
.fm-cobro-resumen { font-weight: 600; }
.fm-cobro-resumen .fm-ok { color: #196F3D; }
.fm-cobro-resumen .fm-faltante { color: #922B21; }
</style>
