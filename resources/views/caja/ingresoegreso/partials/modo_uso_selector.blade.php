@include('compras.configuracion_comprobante_proveedor.partials.flujo_proceso_estilos')

@php
    $muestraCobranzaTarjeta = ! empty($muestraCobranzaTarjeta);
    $muestraMultichequeIe = ! empty($muestraMultichequeIe);
    $muestraOperacionVariaIe = ! empty($muestraOperacionVariaIe);
    $modoIeInicial = old('ie_modo_uso', 'general');
    if ($modoIeInicial === 'liquidacion_tarjeta' && ! $muestraCobranzaTarjeta) {
        $modoIeInicial = 'general';
    }
    if ($modoIeInicial === 'multicheque' && ! $muestraMultichequeIe) {
        $modoIeInicial = 'general';
    }
    if ($modoIeInicial === 'operacion_varia' && ! $muestraOperacionVariaIe) {
        $modoIeInicial = 'general';
    }
    $cantidadModosIe = 3
        + ($muestraCobranzaTarjeta ? 1 : 0)
        + ($muestraMultichequeIe ? 1 : 0)
        + ($muestraOperacionVariaIe ? 1 : 0);
    $colModoIe = $cantidadModosIe >= 5 ? 'col-lg-2' : ($cantidadModosIe === 4 ? 'col-lg-3' : 'col-lg-4');
@endphp

<div class="cp-flujo-proceso mb-3" id="ie-modo-uso" data-flujo-inicial="{{ $modoIeInicial }}">
    <div class="d-flex flex-wrap align-items-end justify-content-between mb-2">
        <div>
            <h5 class="mb-1"><i class="fa fa-random"></i> Tipo de movimiento</h5>
            <p class="text-muted small mb-0">
                IE cubre cualquier movimiento de caja. Elija el escenario para filtrar tipos y orientar solapas
                (no limita lo que puede guardar).
            </p>
        </div>
        <span class="badge badge-light border text-dark mt-2" id="ie-modo-etiqueta">Escenario: Operación general</span>
    </div>

    <input type="hidden" name="ie_modo_uso" id="ie_modo_uso" value="{{ $modoIeInicial }}">

    <div class="row">
        <div class="{{ $colModoIe }} mb-2">
            <button type="button" class="cp-flujo-card is-selected ie-modo-card" data-modo="general" tabindex="0">
                <div class="cp-flujo-card__header">
                    <span class="cp-flujo-card__radio" aria-hidden="true"></span>
                    <div>
                        <strong>Operación general</strong>
                        <div class="cp-flujo-card__subtitle">Ingresos, egresos, OPP, cobranza</div>
                    </div>
                </div>
                <ul class="cp-flujo-card__bullets text-left mb-0">
                    <li>Select de tipos I / E / P / C</li>
                    <li>Proveedor/gasto si es egreso</li>
                    <li>Cheques y comprobantes disponibles</li>
                </ul>
            </button>
        </div>
        <div class="{{ $colModoIe }} mb-2">
            <button type="button" class="cp-flujo-card ie-modo-card" data-modo="transferencia" tabindex="0">
                <div class="cp-flujo-card__header">
                    <span class="cp-flujo-card__radio" aria-hidden="true"></span>
                    <div>
                        <strong>Transferencia entre cuentas</strong>
                        <div class="cp-flujo-card__subtitle">TRA — dos piernas +/−</div>
                    </div>
                    <span class="badge badge-info cp-flujo-card__tag">TRA</span>
                </div>
                <ul class="cp-flujo-card__bullets text-left mb-0">
                    <li>Filtra tipo TRA</li>
                    <li>Aviso de montos firmados</li>
                    <li>≥ 2 renglones de cuenta caja</li>
                </ul>
            </button>
        </div>
        <div class="{{ $colModoIe }} mb-2">
            <button type="button" class="cp-flujo-card ie-modo-card" data-modo="canje_cheques" tabindex="0">
                <div class="cp-flujo-card__header">
                    <span class="cp-flujo-card__radio" aria-hidden="true"></span>
                    <div>
                        <strong>Canje / reemplazo de cheques</strong>
                        <div class="cp-flujo-card__subtitle">Orientado a solapa Cheques</div>
                    </div>
                </div>
                <ul class="cp-flujo-card__bullets text-left mb-0">
                    <li>Tipo de transacción: Canje de cheques</li>
                    <li>Requiere empresa en Datos principales</li>
                    <li>Abre Cheques → Anulación / reemplazo</li>
                    <li>Reemplazo por otro cheque o por transferencia</li>
                    <li>Detalle precargado con lo canjeado</li>
                </ul>
            </button>
        </div>
        @if ($muestraCobranzaTarjeta)
        <div class="{{ $colModoIe }} mb-2">
            <button type="button" class="cp-flujo-card ie-modo-card" data-modo="liquidacion_tarjeta" tabindex="0">
                <div class="cp-flujo-card__header">
                    <span class="cp-flujo-card__radio" aria-hidden="true"></span>
                    <div>
                        <strong>Cobranza de tarjeta</strong>
                        <div class="cp-flujo-card__subtitle">DTC con los gastos del cupón</div>
                    </div>
                    <span class="badge badge-info cp-flujo-card__tag">DTC</span>
                </div>
                <ul class="cp-flujo-card__bullets text-left mb-0">
                    <li>Tipo de transacción: Cobranza</li>
                    <li>Planilla de comisiones, IVA y retenciones</li>
                    <li>La caja queda por el neto depositado</li>
                </ul>
            </button>
        </div>
        @endif
        @if ($muestraMultichequeIe)
        <div class="{{ $colModoIe }} mb-2">
            <button type="button" class="cp-flujo-card ie-modo-card" data-modo="multicheque" tabindex="0">
                <div class="cp-flujo-card__header">
                    <span class="cp-flujo-card__radio" aria-hidden="true"></span>
                    <div>
                        <strong>Ingreso Multicheque</strong>
                        <div class="cp-flujo-card__subtitle">Cheques a cartera vs clearing</div>
                    </div>
                    <span class="badge badge-info cp-flujo-card__tag">IMC</span>
                </div>
                <ul class="cp-flujo-card__bullets text-left mb-0">
                    <li>Tipo IMC — cheques recibidos</li>
                    <li>Haber automático cuenta Multicheque</li>
                    <li>Debe Valores a depositar</li>
                </ul>
            </button>
        </div>
        @endif
        @if ($muestraOperacionVariaIe)
        <div class="{{ $colModoIe }} mb-2">
            <button type="button" class="cp-flujo-card ie-modo-card" data-modo="operacion_varia" tabindex="0">
                <div class="cp-flujo-card__header">
                    <span class="cp-flujo-card__radio" aria-hidden="true"></span>
                    <div>
                        <strong>Operación varia</strong>
                        <div class="cp-flujo-card__subtitle">Solo asiento, sin caja</div>
                    </div>
                    <span class="badge badge-info cp-flujo-card__tag">OPV</span>
                </div>
                <ul class="cp-flujo-card__bullets text-left mb-0">
                    <li>Tipo OPV — sin cuentas de caja</li>
                    <li>Armá Debe/Haber en el asiento</li>
                    <li>Sin comprobantes ni tesmov Anita</li>
                </ul>
            </button>
        </div>
        @endif
    </div>
</div>
