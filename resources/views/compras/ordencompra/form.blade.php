@php
    use App\Models\Compras\Ordencompra_Articulo;
    use App\Models\Stock\Articulo as OcArticuloForm;
    $soloLectura = isset($visualizar) && $visualizar;
    if (isset($data) && $data) {
        $solicitanteTexto = trim((string) (optional($data->usuarios)->nombre ?? ''));
    } else {
        $solicitanteTexto = trim((string) (auth()->user()->nombre ?? ''));
    }
    $ocSolicitanteModal = \App\Support\Compras\OrdencompraUiConfigSupport::solicitanteEditable();
    $ocSolicitante = $ocSolicitanteModal
        ? \App\Support\Compras\OrdencompraSolicitanteSupport::valoresFormulario((isset($data) && $data) ? $data : null)
        : null;
    $centrocostoDefaultDestino = (int) (
        (isset($data) && $data && $data->centrocosto_id)
            ? $data->centrocosto_id
            : (auth()->user()->centrocosto_id ?? 1)
    );
    $reqProveedor = (isset($data) && $data) ? $data->proveedores : null;
    $ocComprobanteFechaJson = static function ($v): string {
        if ($v === null) {
            return '';
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        $s = (string) $v;

        return strlen($s) >= 10 ? substr($s, 0, 10) : $s;
    };
    $comprobantesPayload = [];
    if (isset($data) && $data && $data->ordencompra_comprobantes && $data->ordencompra_comprobantes->count()) {
        $compsOrdenados = $data->ordencompra_comprobantes
            ->sortBy(function ($c) use ($ocComprobanteFechaJson) {
                return [
                    $ocComprobanteFechaJson($c->fechavencimiento) ?: '9999-99-99',
                    (int) $c->id,
                ];
            })
            ->values();
        foreach ($compsOrdenados as $c) {
            $cuotas = [];
            $cuotasOrdenadas = ($c->ordencompra_comprobante_cuotas ?? collect())
                ->sortBy(function ($q) use ($ocComprobanteFechaJson) {
                    return [
                        $ocComprobanteFechaJson($q->fechavencimiento) ?: '9999-99-99',
                        (int) $q->id,
                    ];
                })
                ->values();
            foreach ($cuotasOrdenadas as $q) {
                $cuotas[] = [
                    'id' => (int) $q->id,
                    'fechavencimiento' => $ocComprobanteFechaJson($q->fechavencimiento),
                    'monto' => (float) $q->monto,
                    'moneda_id' => (int) $q->moneda_id,
                    'cotizacion' => $q->cotizacion !== null ? (float) $q->cotizacion : 1.0,
                    'formapago_id' => (int) ($q->formapago_id ?? 1),
                    'detalle' => $q->detalle,
                ];
            }
            $comprobantesPayload[] = [
                'id' => (int) $c->id,
                'tipocomprobante' => $c->tipocomprobante,
                'fechavencimiento' => $ocComprobanteFechaJson($c->fechavencimiento),
                'monto' => (float) $c->monto,
                'moneda_id' => (int) $c->moneda_id,
                'cotizacion' => $c->cotizacion !== null ? (float) $c->cotizacion : null,
                'detalle' => $c->detalle,
                'cantidadcuota' => $c->cantidadcuota,
                'condicionpago_id' => $c->condicionpago_id,
                'estado' => \App\Support\Compras\OrdencompraComprobanteEstados::normalizar($c->estado ?? null),
                'cuotas' => $cuotas,
            ];
        }
    }
    $comprobantesInicial = $comprobantesPayload;
    $oldCj = old('comprobantes_json');
    if (is_string($oldCj) && $oldCj !== '') {
        $dec = json_decode(trim($oldCj), true);
        if (is_array($dec)) {
            $comprobantesInicial = $dec;
        }
    }
@endphp

<input type="hidden" id="ordencompra_id_actual" value="{{ (isset($data) && $data) ? $data->id : '' }}">
{{-- Cerca del inicio del POST por max_input_vars. Textarea: JSON largo en value="" del hidden suele truncarse o romperse al parsear. --}}
<textarea name="comprobantes_json" id="comprobantes_json" class="d-none" autocomplete="off" aria-hidden="true" tabindex="-1" rows="1" cols="20">@json($comprobantesInicial)</textarea>

<div id="oc-solapa-principal" class="oc-solapa">
    <div class="row">
        <div class="col-md-6">
            <div class="oc-bloque">
                <h6 class="oc-bloque-titulo">Identificación</h6>
            <input type="hidden" name="requisicion_id" id="requisicion_id" value="{{ old('requisicion_id', (isset($data) && $data) ? ($data->requisicion_id ?? '') : '') }}">

            <div class="form-group row">
                <label class="col-lg-4 control-label text-right pr-2">Requisición origen</label>
                <div class="col-lg-8">
                    <div class="input-group">
                        <input type="text" class="form-control" id="requisicion_display" readonly
                            value="{{ old('requisicion_display', (isset($data) && $data && $data->requisicion_id && $data->requisiciones) ? ('#'.$data->requisiciones->numerorequisicion.' — id '.$data->requisicion_id) : '') }}"
                            placeholder="Opcional — use la lupa para buscar aprobadas">
                        @php
                            $ocRequiOrigenFija = !$soloLectura
                                && isset($data)
                                && $data
                                && ! empty($data->requisicion_id);
                        @endphp
                        @if (!$soloLectura && ! $ocRequiOrigenFija)
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-primary" id="btn-consulta-requisicion-modal" title="Buscar requisición aprobada">
                                    <i class="fa fa-search"></i>
                                </button>
                            </div>
                        @endif
                        @if ($ocRequiOrigenFija)
                            <small class="form-text text-muted">La requisición de origen no se puede cambiar en una OC ya vinculada.</small>
                        @endif
                    </div>
                </div>
            </div>

            @php
                $esCrownOcForm = \App\Support\Configuracion\EntornoEmpresaSupport::esCrown();
                $salaIdOcForm = old('sala_id', (isset($data) && $data) ? ($data->sala_id ?? null) : null);
                $salaQueryOcForm = $sala_query ?? collect();
                $empresaIdOcDesdeSala = null;
                if ($esCrownOcForm && (int) $salaIdOcForm > 0) {
                    $empresaIdOcDesdeSala = optional($salaQueryOcForm->firstWhere('id', (int) $salaIdOcForm))->empresa_id;
                }
                if ($esCrownOcForm && $empresaIdOcDesdeSala === null && $salaQueryOcForm->count() === 1) {
                    $empresaIdOcDesdeSala = optional($salaQueryOcForm->first())->empresa_id;
                }
            @endphp
            @if ($esCrownOcForm)
                <input type="hidden" name="empresa_id" id="empresa_id"
                    value="{{ old('empresa_id', (isset($data) && $data) ? $data->empresa_id : ($empresaIdOcDesdeSala ?? optional($empresa_query->first())->id)) }}">
                @include('includes.form-sala-asignada', [
                    'sala_query' => $salaQueryOcForm,
                    'sala_id' => $salaIdOcForm,
                    'solo_lectura' => $soloLectura,
                    'col_label' => 'col-lg-4 text-right pr-2',
                    'col_input' => 'col-lg-8',
                ])
            @else
                @include('includes.form-empresa-asignada', [
                    'empresa_query' => $empresa_query,
                    'empresa_id' => (isset($data) && $data) ? $data->empresa_id : null,
                    'solo_lectura' => $soloLectura,
                    'col_label' => 'col-lg-4 text-right pr-2',
                    'col_input' => 'col-lg-8',
                ])
            @endif

            @if ($ocSolicitanteModal)
                <div class="form-group row align-items-center">
                    <label for="solicitante_usuario_codigo" class="col-lg-4 control-label text-right pr-2 requerido">Solicitante</label>
                    <div class="col-lg-8">
                        <div class="tm-usuario-campo d-flex flex-wrap align-items-center">
                            @if (! $soloLectura)
                                <input type="hidden" name="solicitante_usuario_id" id="solicitante_usuario_id" class="usuario_id"
                                    value="{{ $ocSolicitante['id'] }}">
                                <input type="text" class="usuario_codigo_arbol form-control mr-2" id="solicitante_usuario_codigo"
                                    value="{{ $ocSolicitante['codigo'] }}" style="width: 8rem;" autocomplete="off"
                                    title="Código de usuario. Enter resuelve. F1 abre la consulta."
                                    placeholder="Código">
                            @endif
                            <input type="text" class="nombreusuario form-control mr-2" id="solicitante_nombre"
                                value="{{ $ocSolicitante['nombre'] }}" readonly tabindex="-1"
                                style="min-width: 8rem; flex: 1;">
                            @if (! $soloLectura)
                                <button type="button" title="Consulta usuarios (F1)"
                                    class="btn-accion-tabla consultausuario tooltipsC flex-shrink-0"
                                    data-ptrusuario_id="#solicitante_usuario_id"
                                    data-ptrusuario_codigo="#solicitante_usuario_codigo"
                                    data-ptrnombre="#solicitante_nombre">
                                    <i class="fa fa-search text-primary"></i>
                                </button>
                            @endif
                        </div>
                        @if (! $soloLectura)
                            <small class="form-text text-muted">Quien pide la compra. La próxima orden de este usuario arranca con el mismo solicitante.</small>
                        @endif
                    </div>
                </div>
            @else
                <div class="form-group row">
                    <label for="solicitante_show" class="col-lg-4 control-label text-right pr-2">Solicitante</label>
                    <div class="col-lg-8">
                        <input type="text" id="solicitante_show" class="form-control" value="{{ $solicitanteTexto }}" readonly tabindex="-1">
                    </div>
                </div>
            @endif

            <div class="form-group row">
                <label class="col-lg-4 control-label text-right pr-2">Estado</label>
                <div class="col-lg-8">
                    <input type="text" class="form-control" readonly tabindex="-1"
                        value="{{ (isset($data) && $data) ? ($data->estadoordencompra ?? '—') : \App\Support\Compras\OrdencompraEstados::PENDIENTE }}">
                </div>
            </div>

            <div class="form-group row align-items-end">
                <label for="fecha" class="col-lg-4 control-label text-right pr-2 requerido">Fecha / entrega</label>
                <div class="col-lg-4">
                    <small class="text-muted d-block">Fecha documento</small>
                    <input type="date" name="fecha" id="fecha" class="form-control" required
                        value="{{ old('fecha', (isset($data) && $data && $data->fecha) ? substr($data->fecha, 0, 10) : date('Y-m-d')) }}"
                        {{ $soloLectura ? 'readonly' : '' }}>
                </div>
                <div class="col-lg-4">
                    <small class="text-muted d-block">Fecha entrega</small>
                    <input type="date" name="fechaentrega" id="fechaentrega" class="form-control" required
                        value="{{ old('fechaentrega', (isset($data) && $data && $data->fechaentrega) ? substr($data->fechaentrega, 0, 10) : date('Y-m-d')) }}"
                        {{ $soloLectura ? 'readonly' : '' }}>
                </div>
            </div>

            @php
                $ocCcDestinoEnCabeceraLabel = (\App\Support\Compras\OrdencompraUiConfigSupport::mostrarPesoArticulo()
                        || \App\Support\Compras\OrdencompraUiConfigSupport::entregaSemanal())
                    && ! \App\Support\Compras\OrdencompraUiConfigSupport::pedirPartidaCapex();
            @endphp
            <div class="form-group row" id="oc-centrocosto-select-row">
                <label for="centrocosto_id" class="col-lg-4 control-label text-right pr-2 requerido">
                    @if ($ocCcDestinoEnCabeceraLabel)
                        CC destino
                    @else
                        Centro costo
                    @endif
                </label>
                <div class="col-lg-8">
                    <select name="centrocosto_id" id="centrocosto_id" class="form-control" required
                        data-oc-editable="{{ $soloLectura ? '0' : '1' }}"
                        {{ $soloLectura ? 'disabled' : '' }}>
                        @php
                            $centrocostoUsuario_id = (isset($data) && $data)
                                ? ($data->centrocosto_id ?? (auth()->user()->centrocosto_id ?? 1))
                                : (auth()->user()->centrocosto_id ?? 1);
                            $centrocostoSeleccionado = (int) old('centrocosto_id', $centrocostoUsuario_id);
                        @endphp
                        @foreach ($centrocosto_query as $cc)
                            <option value="{{ $cc->id }}" {{ (int) $centrocostoSeleccionado === (int) $cc->id ? 'selected' : '' }}>
                                {{ $cc->codigo }} — {{ $cc->nombre }}
                            </option>
                        @endforeach
                    </select>
                    @if ($ocCcDestinoEnCabeceraLabel)
                        <small class="form-text text-muted">Aplica a todos los renglones de la orden.</small>
                    @endif
                    <small class="text-muted d-none" id="oc-centrocosto-via-suscripcion-ayuda">
                        En suscripciones el área se carga como centro de costo (modal F1) en el bloque de contrato.
                    </small>
                </div>
            </div>

            <div class="form-group row align-items-center" id="div-proveedor-oc">
                <label for="codigoproveedor" class="col-lg-4 control-label text-right pr-2">Proveedor</label>
                <div class="col-lg-8">
                    <input type="hidden" id="proveedor_id" name="proveedor_id" value="{{ old('proveedor_id', (isset($data) && $data) ? ($data->proveedor_id ?? '') : '') }}">
                    <div class="d-flex flex-wrap align-items-center">
                        <input type="text" class="form-control codigoproveedor mr-2" id="codigoproveedor" name="codigoproveedor"
                            value="{{ old('codigoproveedor', optional($reqProveedor)->codigo ?? '') }}" style="width: 6rem;" {{ $soloLectura ? 'readonly' : '' }}>
                        <input type="text" class="form-control mr-2" id="nombreproveedor" name="nombreproveedor"
                            value="{{ old('nombreproveedor', optional($reqProveedor)->nombre ?? '') }}" readonly style="min-width: 8rem; flex: 1;">
                        @if (!$soloLectura)
                            <button type="button" title="Consulta proveedores (F1)" class="btn-accion-tabla consultaproveedor tooltipsC flex-shrink-0">
                                <i class="fa fa-search text-primary"></i>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="oc-bloque">
                <h6 class="oc-bloque-titulo">Condiciones y circuito</h6>
            @if (isset($data) && $data)
                <div class="form-group row">
                    <label class="col-lg-4 control-label text-right pr-2">Sector legajo</label>
                    <div class="col-lg-8">
                        <input type="text" class="form-control" readonly value="{{ optional($data->sector_legajocompras)->nombre ?? '—' }}">
                    </div>
                </div>
            @endif

            @php
                $tratamientoValorActual = old('tratamiento', (isset($data) && $data) ? $data->tratamiento : 'NO ANTICIPADA');
                $tratamientoBloqueado = !empty($tratamiento_bloqueado_por_movimientos) && !$soloLectura;
                $tratamientoDisabled = $soloLectura || $tratamientoBloqueado;
                $estadoOcActual = (isset($data) && $data) ? (string) ($data->estadoordencompra ?? '') : \App\Support\Compras\OrdencompraEstados::PENDIENTE;
                $pctAnticipoValor = old('pct_anticipo', (isset($data) && $data) ? $data->pct_anticipo : null);
                $pctYaCargado = $pctAnticipoValor !== null && $pctAnticipoValor !== '' && (float) $pctAnticipoValor > 0;
                $estadoEditablePct = in_array($estadoOcActual, [
                    \App\Support\Compras\OrdencompraEstados::PENDIENTE,
                    \App\Support\Compras\OrdencompraEstados::SUSPENDIDA,
                ], true);
                $puedeCompletarPctAprobada = \App\Support\Compras\ComprobanteProveedorAnticipoPctSupport::puedeCompletarPctOcAprobada();
                $ocAprobadaSinPct = $estadoOcActual === \App\Support\Compras\OrdencompraEstados::APROBADA && ! $pctYaCargado;
                $pctAnticipoBloqueado = $soloLectura
                    || ($pctYaCargado && ! $estadoEditablePct)
                    || ($ocAprobadaSinPct && ! $puedeCompletarPctAprobada)
                    || (! $estadoEditablePct && ! $ocAprobadaSinPct);
                $esTratamientoAnticipada = \App\Support\Compras\OrdencompraTratamientoMovimientosSupport::esTratamientoAnticipado($tratamientoValorActual);
            @endphp
            <div class="form-group row">
                <label for="tratamiento" class="col-lg-4 control-label text-right pr-2 requerido">Tratamiento</label>
                <div class="col-lg-4">
                    @if ($tratamientoBloqueado)
                        <input type="hidden" name="tratamiento" value="{{ $tratamientoValorActual }}">
                    @endif
                    <select id="tratamiento" class="form-control" required {{ $tratamientoDisabled ? 'disabled' : '' }}
                        @if (!$tratamientoBloqueado)
                            name="tratamiento"
                        @endif
                        @if ($tratamientoBloqueado)
                            title="No se puede cambiar: la OC ya tiene recepción o factura asociada"
                        @endif
                    >
                        @foreach ($tratamiento_enum as $t)
                            <option value="{{ $t['nombre'] }}" {{ $tratamientoValorActual == $t['nombre'] ? 'selected' : '' }}>
                                {{ $t['nombre'] }}
                            </option>
                        @endforeach
                    </select>
                    @if ($tratamientoBloqueado)
                        <small class="form-text text-muted">No se puede cambiar: la OC ya tiene recepción o factura asociada.</small>
                    @endif
                </div>
                <label for="numeroordencompra_show" class="col-lg-2 control-label text-right pr-2">Nº OC</label>
                <div class="col-lg-2">
                    <input type="text" id="numeroordencompra_show" class="form-control" readonly tabindex="-1" aria-readonly="true"
                        value="{{ (isset($data) && $data) ? $data->numeroordencompra : (isset($proximoNumeroordencompra) ? $proximoNumeroordencompra : '') }}">
                </div>
            </div>

            <div class="form-group row js-oc-pct-anticipo-row" @if (!$esTratamientoAnticipada) style="display:none;" @endif>
                <label for="pct_anticipo" class="col-lg-4 control-label text-right pr-2 requerido">% de anticipo</label>
                <div class="col-lg-2">
                    @if ($pctAnticipoBloqueado)
                        <input type="hidden" name="pct_anticipo" value="{{ $pctAnticipoValor }}">
                    @endif
                    <input type="number" step="0.01" min="0.01" max="100"
                        id="pct_anticipo"
                        class="form-control"
                        value="{{ $pctAnticipoValor !== null && $pctAnticipoValor !== '' ? $pctAnticipoValor : '' }}"
                        placeholder="Ej. 50"
                        @if (!$pctAnticipoBloqueado)
                            name="pct_anticipo"
                        @else
                            readonly
                        @endif
                    >
                    <small class="form-text text-muted">
                        Solo aplica si el tratamiento es ANTICIPADA. Queda fijo al aprobar la OC.
                        @if ($ocAprobadaSinPct && $puedeCompletarPctAprobada)
                            OC aprobada sin %: Compras puede completarlo una sola vez.
                        @elseif ($ocAprobadaSinPct)
                            OC aprobada sin %: solo Compras puede completarlo.
                        @endif
                    </small>
                </div>
            </div>

            <div class="form-group row">
                <label for="comentario" class="col-lg-4 control-label text-right pr-2">Comentario</label>
                <div class="col-lg-8">
                    <input type="text" name="comentario" id="comentario" class="form-control" maxlength="255"
                        value="{{ old('comentario', (isset($data) && $data) ? $data->comentario : '') }}" {{ $soloLectura ? 'readonly' : '' }}>
                </div>
            </div>

            @if (empty($soloLectura) && empty($visualizar))
            <div class="form-group row">
                <label for="comentario_envio_arbol" class="col-lg-4 control-label text-right pr-2">Comentario al &aacute;rbol</label>
                <div class="col-lg-8">
                    <textarea name="comentario_envio_arbol" id="comentario_envio_arbol" class="form-control" rows="2" maxlength="255"
                        placeholder="Opcional: se env&iacute;a al firmante si esta grabaci&oacute;n dispara el &aacute;rbol de aprobaci&oacute;n">{{ old('comentario_envio_arbol') }}</textarea>
                    <small class="form-text text-muted">No se guarda en la cabecera de la OC; solo acompa&ntilde;a el env&iacute;o al circuito.</small>
                </div>
            </div>
            @endif

            <div class="form-group row">
                <label for="condicioncompra_id" class="col-lg-4 control-label text-right pr-2">Condición compra</label>
                <div class="col-lg-8">
                    <select name="condicioncompra_id" id="condicioncompra_id" class="form-control" {{ $soloLectura ? 'disabled' : '' }}>
                        <option value="">—</option>
                        @foreach ($condicioncompra_query as $row)
                            <option value="{{ $row->id }}" {{ (int) old('condicioncompra_id', (isset($data) && $data) ? ($data->condicioncompra_id ?? 0) : 0) === (int) $row->id ? 'selected' : '' }}>
                                {{ $row->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group row">
                <label for="condicionentrega_id" class="col-lg-4 control-label text-right pr-2">Condición entrega</label>
                <div class="col-lg-8">
                    <select name="condicionentrega_id" id="condicionentrega_id" class="form-control" {{ $soloLectura ? 'disabled' : '' }}>
                        <option value="">—</option>
                        @foreach ($condicionentrega_query as $row)
                            <option value="{{ $row->id }}" {{ (int) old('condicionentrega_id', (isset($data) && $data) ? ($data->condicionentrega_id ?? 0) : 0) === (int) $row->id ? 'selected' : '' }}>
                                {{ $row->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group row">
                <label for="condicionpago_id" class="col-lg-4 control-label text-right pr-2">Condición pago</label>
                <div class="col-lg-8">
                    <select name="condicionpago_id" id="condicionpago_id" class="form-control" {{ $soloLectura ? 'disabled' : '' }}>
                        <option value="">—</option>
                        @foreach ($condicionpago_query as $row)
                            <option value="{{ $row->id }}" {{ (int) old('condicionpago_id', (isset($data) && $data) ? ($data->condicionpago_id ?? 0) : 0) === (int) $row->id ? 'selected' : '' }}>
                                {{ $row->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group row">
                <label for="transporte_id" class="col-lg-4 control-label text-right pr-2">Transporte</label>
                <div class="col-lg-8">
                    <select name="transporte_id" id="transporte_id" class="form-control" {{ $soloLectura ? 'disabled' : '' }}>
                        <option value="">—</option>
                        @foreach ($transporte_query as $row)
                            <option value="{{ $row->id }}" {{ (int) old('transporte_id', (isset($data) && $data) ? ($data->transporte_id ?? 0) : 0) === (int) $row->id ? 'selected' : '' }}>
                                {{ $row->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group row">
                <label for="lugarentrega" class="col-lg-4 control-label text-right pr-2">Lugar entrega</label>
                <div class="col-lg-8">
                    <input type="text" name="lugarentrega" id="lugarentrega" class="form-control" maxlength="255"
                        value="{{ old('lugarentrega', (isset($data) && $data) ? ($data->lugarentrega ?? '') : '') }}" {{ $soloLectura ? 'readonly' : '' }}>
                </div>
            </div>

            @php
                $ocIncoterm = (isset($data) && $data) ? ($data->incoterm ?? null) : null;
                $ocImportacion = (isset($data) && $data) ? ($data->importaciones->first() ?? null) : null;
                $ocImportacionIdOld = old('importacion_id', $ocImportacion->id ?? '');
                $ocImportacionCodigoOld = old('importacion_codigo', $ocImportacion->codigo ?? '');
                $ocImportacionEstadoOld = old(
                    'importacion_estado',
                    $ocImportacion
                        ? \App\Support\Compras\ImportacionEstados::etiqueta((string) $ocImportacion->estado)
                        : ''
                );
            @endphp

            <div class="{{ ! empty($soloLectura) ? 'pe-none' : '' }}">
                @include('ventas.partials.campo_consulta_incoterm', [
                    'prefix' => 'oc',
                    'incotermId' => old('incoterm_id', $ocIncoterm->id ?? ''),
                    'codigo' => old('incoterm_codigo', $ocIncoterm->abreviatura ?? ''),
                    'nombre' => old('incoterm_nombre', $ocIncoterm->nombre ?? ''),
                    'inputName' => 'incoterm_id',
                    'inputId' => 'incoterm_oc_id',
                    'col_label' => 'col-lg-4 control-label text-right pr-2',
                    'col_input' => 'col-lg-8',
                ])
            </div>

            @include('compras.partials.campo_consulta_importacion', [
                'prefix' => 'oc',
                'importacionId' => $ocImportacionIdOld,
                'codigo' => $ocImportacionCodigoOld,
                'estado' => $ocImportacionEstadoOld,
                'inputName' => 'importacion_id',
                'inputId' => 'importacion_oc_id',
                'col_label' => 'col-lg-4 control-label text-right pr-2',
                'col_input' => 'col-lg-8',
                'readonly' => ! empty($soloLectura),
            ])

            @php
                $ocCotizacionEnCabeceraUi = (\App\Support\Compras\OrdencompraUiConfigSupport::mostrarPesoArticulo()
                        || \App\Support\Compras\OrdencompraUiConfigSupport::entregaSemanal())
                    && ! \App\Support\Compras\OrdencompraUiConfigSupport::pedirPartidaCapex();
                $ocCotizacionGlobalValor = old('oc_cotizacion_global');
                if ($ocCotizacionGlobalValor === null || $ocCotizacionGlobalValor === '') {
                    $ocCotizacionGlobalValor = 1;
                    if (isset($data) && $data && $data->ordencompra_articulos) {
                        foreach ($data->ordencompra_articulos as $linCot) {
                            if ($linCot->cotizacion !== null && (float) $linCot->cotizacion > 0) {
                                $ocCotizacionGlobalValor = (float) $linCot->cotizacion;
                                break;
                            }
                        }
                    }
                }
            @endphp
            <div class="form-group row">
                <label class="col-lg-4 control-label text-right pr-2">Moneda</label>
                <div class="col-lg-8">
                    @if ($ocCotizacionEnCabeceraUi)
                        <p class="form-control-plaintext mb-1 text-muted">
                            Por rengl&oacute;n en la solapa <strong>Art&iacute;culos</strong>.
                        </p>
                    @else
                        <p class="form-control-plaintext mb-0 text-muted">
                            Por rengl&oacute;n en la solapa <strong>Art&iacute;culos</strong> (columna Moneda / cotizaci&oacute;n).
                        </p>
                    @endif
                </div>
            </div>
            @if ($ocCotizacionEnCabeceraUi)
                <div class="form-group row">
                    <label for="oc_cotizacion_global" class="col-lg-4 control-label text-right pr-2">Cotizaci&oacute;n</label>
                    <div class="col-lg-8">
                        <input type="number" step="0.0001" min="0" name="oc_cotizacion_global" id="oc_cotizacion_global"
                            class="form-control" style="max-width: 12rem;"
                            value="{{ $ocCotizacionGlobalValor }}"
                            {{ $soloLectura ? 'readonly' : '' }}
                            title="Cotizaci&oacute;n de la orden; se aplica a todos los renglones">
                        <small class="form-text text-muted">Global a la OC. Se recalcula con la fecha del documento y la moneda del rengl&oacute;n (si es extranjera).</small>
                    </div>
                </div>
            @endif
            </div>
        </div>
    </div>

    <div class="form-group row">
        @php
            $detalleObligatorio = \App\Support\Compras\OrdencompraUiConfigSupport::detalleObligatorio();
        @endphp
        <label for="detalle" class="col-lg-2 col-form-label text-right pr-2{{ $detalleObligatorio ? ' requerido' : '' }}">Detalle</label>
        <div class="col-lg-9">
            <textarea name="detalle" id="detalle" rows="3" class="form-control"{{ $detalleObligatorio ? ' required' : '' }} {{ $soloLectura ? 'readonly' : '' }}>{{ old('detalle', (isset($data) && $data) ? $data->detalle : '') }}</textarea>
        </div>
    </div>

    @include('compras.ordencompra.partials.bloque_contrato')

    <div class="card card-outline card-info mb-3">
        <div class="card-header">
            <strong>Condiciones de contratación</strong>
            <small class="text-muted">(resumen automático de comprobantes y cuotas; se actualiza al guardar)</small>
        </div>
        <div class="card-body">
            <textarea class="form-control" rows="5" readonly style="background:#f8f9fa;">{{ (isset($data) && $data) ? ($data->condiciones_contratacion ?? '') : '' }}</textarea>
        </div>
    </div>
</div>

    <div id="oc-solapa-articulos" class="oc-solapa" style="display:none;">
    <div class="oc-solapa-head">
        <h5>Artículos</h5>
        @if (\App\Support\Compras\OrdencompraUiConfigSupport::entregaSemanal())
            <button type="button" class="btn btn-outline-info btn-sm oc-abrir-entrega-semanal-resumen"
                title="Ver todas las entregas semanales de la orden (matriz por artículo y fecha)">
                <i class="fa fa-calendar"></i> Entregas semanales (orden)
            </button>
        @endif
    </div>
    <p class="text-muted small mb-2">
        Requiere proveedor en cabecera. Si el art&iacute;culo tiene cat&aacute;logo <code>articulo_proveedor</code> para ese proveedor,
        se completan nombre, precio de lista, UM de compra y coeficiente (conversi&oacute;n a stock al recibir).
        Sin cat&aacute;logo, se usan datos del maestro.
        Si un precio cambi&oacute; respecto del original, el rengl&oacute;n muestra el original debajo del precio actual.
    </p>
    <style>
        #tabla-articulos-ordencompra tr.item-ordencompra-articulo-sub td {
            border-top: none !important;
            padding-top: 0.15rem !important;
            padding-bottom: 0.15rem !important;
            vertical-align: middle;
        }
        #tabla-articulos-ordencompra .oc-meta-fila-una-linea {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 0.35rem 0.75rem;
            line-height: 1.25;
        }
        #tabla-articulos-ordencompra .oc-meta-fila-una-linea > .oc-meta-bloque {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            min-width: 0;
        }
        #tabla-articulos-ordencompra .oc-meta-fila-una-linea > .oc-meta-bloque-detalle {
            flex: 1 1 58%;
        }
        #tabla-articulos-ordencompra .oc-meta-fila-una-linea > .oc-meta-bloque-origen {
            flex: 1 1 38%;
            max-width: 42%;
        }
        #tabla-articulos-ordencompra .oc-linea-item-leyenda {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 0.8125rem;
            min-width: 0;
            flex: 1 1 0;
        }
        #tabla-articulos-ordencompra td.oc-cant-alt-celda {
            max-width: 5.5rem;
            vertical-align: middle;
        }
        #tabla-articulos-ordencompra .oc-cant-alt-texto {
            display: block;
            font-size: 0.75rem;
            line-height: 1.2;
            color: #495057;
            white-space: nowrap;
        }
        #tabla-articulos-ordencompra .oc-cant-alt-texto .oc-cant-alt-valor {
            font-weight: 600;
        }
        #tabla-articulos-ordencompra .oc-cant-alt-texto .oc-cant-alt-um {
            color: #6c757d;
            margin-left: 0.15rem;
        }
        /* Con peso + entregas (El Bierzo) la col. Cant. queda angosta y Chrome clippea el number. */
        #tabla-articulos-ordencompra .cantidad-linea,
        #tabla-articulos-ordencompra .precio-linea,
        #tabla-articulos-ordencompra .oc-peso-unitario,
        #tabla-articulos-ordencompra .oc-peso-total {
            min-width: 4.5rem;
            text-align: right;
            color: #212529;
            -webkit-text-fill-color: #212529;
        }
        #tabla-articulos-ordencompra .cantidad-linea::-webkit-inner-spin-button,
        #tabla-articulos-ordencompra .cantidad-linea::-webkit-outer-spin-button,
        #tabla-articulos-ordencompra .precio-linea::-webkit-inner-spin-button,
        #tabla-articulos-ordencompra .precio-linea::-webkit-outer-spin-button,
        #tabla-articulos-ordencompra .oc-peso-unitario::-webkit-inner-spin-button,
        #tabla-articulos-ordencompra .oc-peso-unitario::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        #tabla-articulos-ordencompra .cantidad-linea,
        #tabla-articulos-ordencompra .precio-linea,
        #tabla-articulos-ordencompra .oc-peso-unitario {
            -moz-appearance: textfield;
            appearance: textfield;
        }
        /* El Bierzo: forzar ancho completo del contenedor (sin encoger a contenido). */
        #oc-solapa-articulos .table-responsive {
            display: block;
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
        }
        #oc-solapa-articulos #tabla-articulos-ordencompra.oc-layout-compacto {
            table-layout: fixed !important;
            width: 100% !important;
            max-width: none !important;
        }
        #tabla-articulos-ordencompra .descripcionarticulo {
            width: 100%;
            min-width: 10rem;
        }
        #tabla-articulos-ordencompra td.oc-col-descripcion {
            min-width: 12rem;
        }
        #tabla-articulos-ordencompra td.oc-precio-modificado {
            background: #fff3cd;
        }
        #tabla-articulos-ordencompra .oc-precio-original-leyenda {
            display: block;
            margin-top: 2px;
            font-size: 0.7rem;
            line-height: 1.15;
            color: #8a6417;
            white-space: nowrap;
        }
        #tabla-articulos-ordencompra .linea-conversion-hint small {
            display: block;
            margin-top: 2px;
        }
        #tabla-articulos-ordencompra.oc-layout-compacto .codigoarticulo {
            width: 5.5rem !important;
            max-width: 7rem !important;
        }
        #tabla-articulos-ordencompra.oc-layout-compacto th.oc-col-f-entrega,
        #tabla-articulos-ordencompra.oc-layout-compacto td.oc-col-f-entrega {
            min-width: 10rem;
        }
        #tabla-articulos-ordencompra.oc-layout-compacto input[name="fechaentrega_articulos[]"] {
            min-width: 9.75rem;
            width: 100%;
            box-sizing: border-box;
        }
        /* Sin entregas cargadas, no mostrar la franja meta vacía (Detalle / Origen / Entregas). */
        #tabla-articulos-ordencompra.oc-layout-compacto tr.item-ordencompra-articulo-sub.oc-meta-vacia {
            display: none;
        }
    </style>
    @php
        $modoStockColorTalleInicial = old('modo_stock_color_talle', '');
        if ($modoStockColorTalleInicial === '' && isset($data) && $data && $data->ordencompra_articulos) {
            foreach ($data->ordencompra_articulos as $linModo) {
                if ((bool) (optional($linModo->articulos)->maneja_stock_color_talle ?? false)
                    || (int) ($linModo->color_id ?? 0) > 0
                    || (int) ($linModo->talle_id ?? 0) > 0) {
                    $modoStockColorTalleInicial = '1';
                    break;
                }
            }
            if ($modoStockColorTalleInicial === '' && $data->ordencompra_articulos->count() > 0) {
                $modoStockColorTalleInicial = '0';
            }
        }
        $ocPedirPartidaCapex = \App\Support\Compras\OrdencompraUiConfigSupport::pedirPartidaCapex();
        // KPI de ahorro: solo si la migración del KPI ya corrió en esta base.
        $ocAhorroActivo = \App\Support\Compras\AhorroLineaSupport::tablaTieneColumnasAhorro('ordencompra_articulo');
        $ocMostrarPesoArticulo = \App\Support\Compras\OrdencompraUiConfigSupport::mostrarPesoArticulo();
        $ocEntregaSemanal = \App\Support\Compras\OrdencompraUiConfigSupport::entregaSemanal();
        // Con peso/entregas y sin partida/CAPEX (El Bierzo): CC y cotización en cabecera.
        $ocLayoutCompacto = ($ocMostrarPesoArticulo || $ocEntregaSemanal) && ! $ocPedirPartidaCapex;
        $ocCcDestinoEnCabecera = $ocLayoutCompacto;
        $ocCotizacionEnCabecera = $ocLayoutCompacto;
        $ocCambioPrecioPorLinea = [];
        $ocLineasPrecioModificado = 0;
        $ocLineasConRecepcionFlip = [];
        if (isset($data) && $data && (int) ($data->id ?? 0) > 0) {
            $ocCambioPrecioPorLinea = \App\Support\Compras\OrdencompraPrecioCambioSupport::resumenPorOrdencompra($data);
            foreach ($ocCambioPrecioPorLinea as $filaCambioPrecio) {
                if (! empty($filaCambioPrecio['modificado']) || ! empty($filaCambioPrecio['tuvo_cambio'])) {
                    $ocLineasPrecioModificado++;
                }
            }
            $ocLineasConRecepcionFlip = array_flip(
                \App\Support\Compras\OrdencompraLineaRecepcionSupport::idsLineasConRecepcion((int) $data->id)
            );
        }
        $ocColspanMetaArticulos = $soloLectura ? 15 : 16;
        if (! $ocPedirPartidaCapex) {
            $ocColspanMetaArticulos -= 2;
        }
        if ($ocMostrarPesoArticulo) {
            $ocColspanMetaArticulos += 2;
        }
        if ($ocEntregaSemanal) {
            $ocColspanMetaArticulos += 1;
        }
        if ($ocCcDestinoEnCabecera) {
            $ocColspanMetaArticulos -= 1;
        }
        if ($ocCotizacionEnCabecera) {
            $ocColspanMetaArticulos -= 1;
        }
        if ($ocLayoutCompacto) {
            $ocW = [
                'articulo' => '8%',
                'descripcion' => '34%',
                'color' => '5%',
                'talle' => '4%',
                'cant' => '5%',
                'entregas' => '4%',
                'peso_unit' => '5%',
                'peso_tot' => '5%',
                'cant_alt' => '4%',
                'precio' => '7%',
                'moneda' => '5%',
                'f_entrega' => '10%',
                'det' => '4%',
                'origen' => '4%',
                'acciones' => '5%',
            ];
        } elseif ($ocPedirPartidaCapex) {
            $ocW = [
                'articulo' => '9%',
                'descripcion' => '20%',
                'color' => '5%',
                'talle' => '4%',
                'cant' => '5%',
                'entregas' => '4%',
                'peso_unit' => '4%',
                'peso_tot' => '4%',
                'cant_alt' => '4%',
                'precio' => '6%',
                'moneda' => '4%',
                'cotiz' => '4%',
                'f_entrega' => '6%',
                'cc' => '6%',
                'partida' => '12%',
                'capex' => '11%',
                'det' => '4%',
                'origen' => '4%',
                'acciones' => '3%',
            ];
        } else {
            $ocW = [
                'articulo' => '10%',
                'descripcion' => '26%',
                'color' => '6%',
                'talle' => '5%',
                'cant' => '5%',
                'entregas' => '5%',
                'peso_unit' => '5%',
                'peso_tot' => '5%',
                'cant_alt' => '5%',
                'precio' => '7%',
                'moneda' => '5%',
                'cotiz' => '5%',
                'f_entrega' => '7%',
                'cc' => '8%',
                'det' => '5%',
                'origen' => '5%',
                'acciones' => '4%',
            ];
        }
        $fechaDocOc = old('fecha', (isset($data) && $data && $data->fecha) ? substr($data->fecha, 0, 10) : date('Y-m-d'));
        $ocMonedaPesoId = (int) (
            optional($moneda_query->firstWhere('abreviatura', '$'))->id
            ?? optional($moneda_query->firstWhere('abreviatura', 'ARS'))->id
            ?? 1
        );
        $prevFeEntrega = $fechaDocOc;
    @endphp
    <div id="ms-ayuda-color-talle" class="alert alert-info py-2 small mb-2" style="display:none;">
        Este comprobante usa stock por color y talle: todas las líneas deben tener color y talle.
    </div>
    <input type="hidden" name="modo_stock_color_talle" id="modo_stock_color_talle" value="{{ $modoStockColorTalleInicial }}">
    @if ($ocLineasPrecioModificado > 0)
        <div class="alert alert-warning py-2 small mb-2">
            Hay {{ $ocLineasPrecioModificado }} &iacute;tem(s) con precio modificado.
            En cada rengl&oacute;n marcado se muestra el precio original. El detalle de cada cambio est&aacute; en Historia precios.
        </div>
    @endif
    <div class="table-responsive">
    <table class="table table-sm table-bordered{{ $ocLayoutCompacto ? ' oc-layout-compacto' : '' }}" id="tabla-articulos-ordencompra"
        data-oc-cc-destino-default="{{ $centrocostoDefaultDestino }}"
        data-oc-cc-en-cabecera="{{ $ocCcDestinoEnCabecera ? '1' : '0' }}"
        data-oc-cotizacion-en-cabecera="{{ $ocCotizacionEnCabecera ? '1' : '0' }}"
        data-oc-moneda-peso-id="{{ $ocMonedaPesoId }}"
        data-oc-pedir-partida-capex="{{ $ocPedirPartidaCapex ? '1' : '0' }}"
        data-oc-mostrar-peso="{{ $ocMostrarPesoArticulo ? '1' : '0' }}"
        data-oc-entrega-semanal="{{ $ocEntregaSemanal ? '1' : '0' }}">
        <thead style="background:#85C1E9;color:#17202A;">
            <tr>
                <th style="width: {{ $ocW['articulo'] }};">Artículo</th>
                <th class="oc-col-descripcion" style="width: {{ $ocW['descripcion'] }};">Descripción</th>
                <th class="ms-col-color-talle" style="width: {{ $ocW['color'] }}; display:none;">Color</th>
                <th class="ms-col-color-talle" style="width: {{ $ocW['talle'] }}; display:none;">Talle</th>
                <th style="width: {{ $ocW['cant'] }};">Cant.</th>
                @if ($ocEntregaSemanal)
                    <th style="width: {{ $ocW['entregas'] }};" class="text-nowrap oc-col-entrega-semanal" title="Entregas semanales (fecha/cantidad); la suma define la cantidad">Entregas</th>
                @endif
                @if ($ocMostrarPesoArticulo)
                    <th style="width: {{ $ocW['peso_unit'] }};" class="text-nowrap oc-col-peso" title="Peso unitario (precarga del ABM; editable)">Peso unit.</th>
                    <th style="width: {{ $ocW['peso_tot'] }};" class="text-nowrap oc-col-peso" title="Cantidad × peso unitario (se recalcula al editar)">Peso tot.</th>
                @endif
                <th style="width: {{ $ocW['cant_alt'] }};" class="text-nowrap" title="Cantidad en unidad alternativa (cantidad × unidades x envase) o conversión UM compra → stock">Cant. alt.</th>
                <th style="width: {{ $ocW['precio'] }};">Precio</th>
                <th style="width: {{ $ocW['moneda'] }};">Moneda</th>
                @if (! $ocCotizacionEnCabecera)
                    <th style="width: {{ $ocW['cotiz'] }};">Cotiz.</th>
                @endif
                <th class="oc-col-f-entrega" style="width: {{ $ocW['f_entrega'] }};">F. entrega línea</th>
                @if (! $ocCcDestinoEnCabecera)
                    <th style="width: {{ $ocW['cc'] }};">CC destino</th>
                @endif
                @if ($ocPedirPartidaCapex)
                    <th style="width: {{ $ocW['partida'] }};">Partida presupuesto</th>
                    <th style="width: {{ $ocW['capex'] }};">CAPEX</th>
                @endif
                <th style="width: {{ $ocW['det'] }};">Det. línea</th>
                <th style="width: {{ $ocW['origen'] }};" class="text-nowrap">Origen</th>
                @if (!$soloLectura)
                    <th style="width: {{ $ocW['acciones'] }};"></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php
                $oldArticuloIds = old('articulo_ids');
                if (is_array($oldArticuloIds) && count(array_filter($oldArticuloIds, static fn ($v) => $v !== null && $v !== '')) > 0) {
                    $idsArtOld = [];
                    foreach ($oldArticuloIds as $aidOld) {
                        if ($aidOld !== null && $aidOld !== '') {
                            $idsArtOld[] = (int) $aidOld;
                        }
                    }
                    $artsOldMap = $idsArtOld === []
                        ? collect()
                        : OcArticuloForm::query()
                            ->with(['unidadesdemedidasalternativas'])
                            ->whereIn('id', array_values(array_unique($idsArtOld)))
                            ->get()
                            ->keyBy('id');
                    $lineas = collect();
                    foreach ($oldArticuloIds as $iOld => $aidOld) {
                        if ($aidOld === null || $aidOld === '') {
                            continue;
                        }
                        $linOld = new Ordencompra_Articulo([
                            'id' => old('ordencompra_articulo_ids.'.$iOld) ?: null,
                            'articulo_id' => (int) $aidOld,
                            'cantidad' => old('cantidades.'.$iOld, 1),
                            'precio' => old('precios.'.$iOld, 0),
                            'moneda_id' => old('moneda_linea_ids.'.$iOld, 1),
                            'cotizacion' => old('cotizaciones_linea.'.$iOld, 1),
                            'fechaentrega' => old('fechaentrega_articulos.'.$iOld),
                            'centrocostodestino_id' => old('centrocostodestino_ids.'.$iOld),
                            'partidagasto_id' => old('partidagasto_ids.'.$iOld) ?: null,
                            'capex_id' => old('capex_ids.'.$iOld) ?: null,
                            'detalle' => old('detalle_articulos.'.$iOld),
                            'descuento' => old('descuentos_linea.'.$iOld),
                            'cantidadalternativa' => old('cantidadalternativas.'.$iOld),
                            'peso_unitario' => old('peso_unitarios.'.$iOld),
                            'peso_total' => old('peso_totales.'.$iOld),
                            'requisicion_articulo_id' => old('requisicion_articulo_ids.'.$iOld) ?: null,
                            'articulo_proveedor_id' => old('articulo_proveedor_ids.'.$iOld) ?: null,
                            'precio_origen_tipo' => old('precio_origen_tipos.'.$iOld),
                            'precio_origen_ref_id' => old('precio_origen_ref_ids.'.$iOld) ?: null,
                            'precio_origen_etiqueta' => old('precio_origen_etiquetas.'.$iOld),
                            'color_id' => old('colores_id.'.$iOld) ?: null,
                            'talle_id' => old('talles_id.'.$iOld) ?: null,
                        ]);
                        $artRel = $artsOldMap->get((int) $aidOld);
                        if ($artRel) {
                            $linOld->setRelation('articulos', $artRel);
                        }
                        $lineas->push($linOld);
                    }
                    if ($lineas->isEmpty()) {
                        $lineas = collect([new Ordencompra_Articulo()]);
                    }
                } else {
                    $lineas = (isset($data) && $data && $data->ordencompra_articulos && $data->ordencompra_articulos->count())
                        ? $data->ordencompra_articulos
                        : collect([new Ordencompra_Articulo()]);
                }
            @endphp
            @foreach ($lineas as $idx => $linea)
                @php
                    $feLineVal = old('fechaentrega_articulos.'.$idx);
                    if ($feLineVal === null || $feLineVal === '') {
                        if (! empty($linea->fechaentrega)) {
                            $feLineVal = substr($linea->fechaentrega, 0, 10);
                        } elseif ($idx === 0) {
                            $feLineVal = $fechaDocOc;
                        } else {
                            $feLineVal = $prevFeEntrega;
                        }
                    }
                    $prevFeEntrega = $feLineVal;
                    $_pgDesc = old('descripcionpartidagastos.'.$idx);
                    if ($_pgDesc === null || $_pgDesc === '') {
                        $_pgDesc = optional($linea->partidagastos?->articulos)->descripcion
                            ?? optional($linea->partidagastos)->detalle
                            ?? '';
                    }
                    $_pgId = old('partidagasto_ids.'.$idx, $linea->partidagasto_id ?? '');
                    if (! empty($_pgId) && trim((string) $_pgDesc) === '') {
                        $_pgDesc = '(Sin descripción en artículo — partida asignada)';
                    }
                    $_reqArtId = old('requisicion_articulo_ids.'.$idx, $linea->requisicion_articulo_id ?? '');
                    $_poTipo = old('precio_origen_tipos.'.$idx, $linea->precio_origen_tipo ?? '');
                    $_poRef = old('precio_origen_ref_ids.'.$idx, $linea->precio_origen_ref_id ?? '');
                    $_poEtiq = old('precio_origen_etiquetas.'.$idx, $linea->precio_origen_etiqueta ?? '');
                    $_artLinea = $linea->articulos;
                    $_uxenv = (float) ($_artLinea?->unidadesxenvase ?? 0);
                    $_umAltAbrev = optional($_artLinea?->unidadesdemedidasalternativas)->abreviatura ?? '';
                    $_cantLinea = (float) old('cantidades.'.$idx, $linea->cantidad ?? 1);
                    $_cantAltOld = old('cantidadalternativas.'.$idx, $linea->cantidadalternativa ?? '');
                    if ($_uxenv > 0 && $_cantLinea != 0.0) {
                        $_cantAltCalc = $_cantLinea * $_uxenv;
                        $_cantAltShow = rtrim(rtrim(number_format($_cantAltCalc, 4, '.', ''), '0'), '.');
                    } else {
                        $_cantAltShow = ($_cantAltOld !== null && $_cantAltOld !== '')
                            ? rtrim(rtrim(number_format((float) $_cantAltOld, 4, '.', ''), '0'), '.')
                            : '';
                    }
                    $_colorIdLin = (int) old('colores_id.'.$idx, $linea->color_id ?? 0);
                    $_talleIdLin = (int) old('talles_id.'.$idx, $linea->talle_id ?? 0);
                    $_manejaColorTalle = (bool) old(
                        'maneja_stock_color_talle.'.$idx,
                        optional($linea->articulos)->maneja_stock_color_talle ?? ($_colorIdLin > 0 || $_talleIdLin > 0)
                    );
                    $_ap = $linea->articulo_proveedor;
                    $_apId = (int) old('articulo_proveedor_ids.'.$idx, $linea->articulo_proveedor_id ?? 0);
                    $_apCodigo = old('linea_codigo_articulo_proveedor.'.$idx, optional($_ap)->codigo_articulo_proveedor ?? '');
                    $_apCoef = old('linea_coef_conversion.'.$idx, optional($_ap)->coeficiente_conversion ?? '');
                    $_apUm = old('linea_um_compra_abrev.'.$idx, optional(optional($_ap)->unidadesmedidacompra)->abreviatura ?? '');
                    $_provEtiq = '';
                    if ($_apId > 0 && $_ap) {
                        $_p = $_ap->proveedores;
                        $_provEtiq = trim((string) (optional($_p)->codigo ?? '').' '.(optional($_p)->nombre ?? ''));
                        if ($_apUm !== '') {
                            $_provEtiq = trim($_provEtiq.' · '.$_apUm);
                        }
                    }
                    $_descLineaOc = old('descripcionarticulos.'.$idx);
                    if ($_descLineaOc === null || $_descLineaOc === '') {
                        $_descLineaOc = trim((string) (optional($_ap)->nombre_articulo_proveedor ?? '')) !== ''
                            ? (string) $_ap->nombre_articulo_proveedor
                            : (optional($linea->articulos)->descripcion ?? '');
                    }
                    $_pesoUnit = old('peso_unitarios.'.$idx, $linea->peso_unitario ?? null);
                    if (($_pesoUnit === null || $_pesoUnit === '') && $ocMostrarPesoArticulo) {
                        $_pesoUnit = optional($linea->articulos)->peso ?? '';
                    }
                    $_pesoUnitShow = ($_pesoUnit !== null && $_pesoUnit !== '')
                        ? rtrim(rtrim(number_format((float) $_pesoUnit, 6, '.', ''), '0'), '.')
                        : '';
                    $_pesoTotalOld = old('peso_totales.'.$idx, $linea->peso_total ?? null);
                    if ($_pesoTotalOld !== null && $_pesoTotalOld !== '') {
                        $_pesoTotalShow = rtrim(rtrim(number_format((float) $_pesoTotalOld, 6, '.', ''), '0'), '.');
                    } elseif ($_pesoUnitShow !== '' && $_cantLinea > 0) {
                        $_pesoTotalShow = rtrim(rtrim(number_format((float) $_pesoUnitShow * $_cantLinea, 6, '.', ''), '0'), '.');
                    } else {
                        $_pesoTotalShow = '';
                    }
                    $_entregasJson = old('entregas_semanal_json.'.$idx);
                    if ($_entregasJson === null || $_entregasJson === '') {
                        $_entregasCol = $linea->relationLoaded('entregas')
                            ? $linea->entregas
                            : collect();
                        $_entregasArr = $_entregasCol->map(static function ($e) {
                            return [
                                'fecha' => $e->fecha ? substr((string) $e->fecha, 0, 10) : '',
                                'cantidad' => (float) $e->cantidad,
                            ];
                        })->filter(static function ($e) {
                            return $e['fecha'] !== '' && (float) $e['cantidad'] > 0;
                        })->values()->all();
                        $_entregasJson = json_encode($_entregasArr, JSON_UNESCAPED_UNICODE);
                    }
                    $_entregasCount = 0;
                    $_entregasDecoded = json_decode((string) $_entregasJson, true);
                    if (is_array($_entregasDecoded)) {
                        $_entregasCount = count($_entregasDecoded);
                    }
                    $_cantConEntregas = $ocEntregaSemanal && $_entregasCount > 0;
                    $_linIdCambioPrecio = (int) ($linea->id ?? 0);
                    $_lineaConRecepcion = $_linIdCambioPrecio > 0 && isset($ocLineasConRecepcionFlip[$_linIdCambioPrecio]);
                    $_cambioPrecioLin = $ocCambioPrecioPorLinea[$_linIdCambioPrecio] ?? null;
                    $_precioLineaActual = (float) old('precios.'.$idx, $linea->precio ?? 0);
                    $_precioOriginalLin = $_cambioPrecioLin['original'] ?? $_precioLineaActual;
                    $_precioModificadoLin = $_cambioPrecioLin !== null && (
                        ! empty($_cambioPrecioLin['modificado'])
                        || ! empty($_cambioPrecioLin['tuvo_cambio'])
                        || abs($_precioLineaActual - (float) $_precioOriginalLin) > 0.00005
                    );
                @endphp
                <tr class="item-ordencompra-articulo{{ $_precioModificadoLin ? ' oc-linea-precio-modificado' : '' }}" data-maneja-stock-color-talle="{{ $_manejaColorTalle ? '1' : '0' }}" data-precio-original="{{ $_cambioPrecioLin !== null ? $_precioOriginalLin : '' }}" data-oc-linea-con-recepcion="{{ ! empty($_lineaConRecepcion) ? '1' : '0' }}">
                    <td>
                        <input type="hidden" class="ordencompra_articulo_id" name="ordencompra_articulo_ids[]" value="{{ old('ordencompra_articulo_ids.'.$idx, $linea->id ?? '') }}">
                        <input type="hidden" class="articulo_id" name="articulo_ids[]" value="{{ old('articulo_ids.'.$idx, $linea->articulo_id ?? '') }}">
                        <input type="hidden" class="oc-requisicion-articulo-id" name="requisicion_articulo_ids[]" value="{{ $_reqArtId }}">
                        <input type="hidden" class="oc-precio-origen-tipo" name="precio_origen_tipos[]" value="{{ $_poTipo }}">
                        <input type="hidden" class="oc-precio-origen-ref-id" name="precio_origen_ref_ids[]" value="{{ $_poRef }}">
                        <input type="hidden" class="oc-precio-origen-etiqueta" name="precio_origen_etiquetas[]" value="{{ $_poEtiq }}">
                        @if ($ocAhorroActivo)
                            <input type="hidden" class="oc-ahorro-dato" name="preciooriginales[]" value="{{ old('preciooriginales.'.$idx, \App\Support\Compras\AhorroLineaSupport::precioAnteriorParaFormulario($linea)) }}">
                            <input type="hidden" class="oc-ahorro-dato" name="moneda_anterior_ids[]" value="{{ old('moneda_anterior_ids.'.$idx, $linea->moneda_anterior_id ?? '') }}">
                            <input type="hidden" class="oc-ahorro-dato" name="origen_anteriores[]" value="{{ old('origen_anteriores.'.$idx, $linea->origen_anterior ?? '') }}">
                            <input type="hidden" class="oc-ahorro-dato" name="referencia_anteriores[]" value="{{ old('referencia_anteriores.'.$idx, $linea->referencia_anterior ?? '') }}">
                            <input type="hidden" class="oc-ahorro-dato" name="tipoahorro_ids[]" value="{{ old('tipoahorro_ids.'.$idx, $linea->tipoahorro_id ?? '') }}">
                            <input type="hidden" class="oc-ahorro-dato" name="motivoahorros[]" value="{{ old('motivoahorros.'.$idx, $linea->motivoahorro ?? '') }}">
                        @endif
                        <input type="hidden" class="linea-articulo-proveedor-id" name="articulo_proveedor_ids[]" value="{{ $_apId > 0 ? $_apId : '' }}">
                        <input type="hidden" class="linea-codigo-articulo-proveedor" name="linea_codigo_articulo_proveedor[]" value="{{ $_apCodigo }}">
                        <input type="hidden" class="linea-coef-conversion" value="{{ $_apCoef !== '' && $_apCoef !== null ? $_apCoef : '' }}">
                        <input type="hidden" class="linea-um-compra-abrev" value="{{ $_apUm }}">
                        <input type="hidden" name="descuentos_linea[]" value="{{ old('descuentos_linea.'.$idx, $linea->descuento ?? '') }}">
                        <input type="hidden" name="cantidadalternativas[]" class="oc-cantidadalternativa" value="{{ $_cantAltShow }}">
                        @if ($ocCcDestinoEnCabecera)
                            <input type="hidden" class="oc-centrocostodestino-id" name="centrocostodestino_ids[]"
                                value="{{ (int) old('centrocosto_id', $centrocostoDefaultDestino) }}">
                        @endif
                        @if ($ocCotizacionEnCabecera)
                            <input type="hidden" class="oc-cotizacion-linea" name="cotizaciones_linea[]"
                                value="{{ old('cotizaciones_linea.'.$idx, old('oc_cotizacion_global', $linea->cotizacion ?? $ocCotizacionGlobalValor ?? 1)) }}">
                        @endif
                        @if ($ocEntregaSemanal)
                            <input type="hidden" class="oc-entregas-semanal-json" name="entregas_semanal_json[]" value="{{ $_entregasJson }}">
                        @endif
                        @if (! $ocPedirPartidaCapex)
                            <input type="hidden" class="partidagasto_id" name="partidagasto_ids[]" value="{{ old('partidagasto_ids.'.$idx, $linea->partidagasto_id ?? '') }}">
                            <input type="hidden" class="capex_id" name="capex_ids[]" value="{{ old('capex_ids.'.$idx, $linea->capex_id ?? '') }}">
                        @endif
                        <textarea name="detalle_articulos[]" class="d-none oc-ta-detalle-linea" aria-hidden="true">{{ old('detalle_articulos.'.$idx, $linea->detalle ?? '') }}</textarea>
                        <div class="form-group row celda-articulo-ordencompra mb-0 d-flex align-items-center flex-nowrap">
                            @if (!$soloLectura)
                                <button type="button" title="Consulta art&iacute;culos (F1)" style="padding:1;" class="btn-accion-tabla consultaarticulo tooltipsC flex-shrink-0">
                                    <i class="fa fa-search text-primary"></i>
                                </button>
                                <button type="button" title="Consultar listas de precios de compra (si no hay artículo, muestra las últimas listas vigentes del proveedor)" style="padding:1;" class="btn-accion-tabla consultalistasprecio tooltipsC flex-shrink-0">
                                    <i class="fa fa-tags text-info"></i>
                                </button>
                            @endif
                            <input type="text" class="codigoarticulo form-control flex-shrink-0" style="width: 140px; max-width: 15vw; height: 38px;"
                                name="codigoarticulos[]" value="{{ old('codigoarticulos.'.$idx, optional($linea->articulos)->sku ?? '') }}" {{ $soloLectura ? 'readonly' : '' }}>
                        </div>
                    </td>
                    <td class="oc-col-descripcion">
                        <input type="text" class="descripcionarticulo form-control" name="descripcionarticulos[]"
                            value="{{ $_descLineaOc }}" readonly title="{{ $_descLineaOc }}">
                        <small class="linea-proveedor-etiqueta d-none" title="{{ e($_provEtiq) }}">{{ $_provEtiq }}</small>
                        <div class="linea-conversion-hint{{ ($_apUm !== '' && (float) $_apCoef > 0) ? '' : ' d-none' }}">
                            @if ($_apUm !== '' && (float) $_apCoef > 0)
                                <small class="text-muted" title="Al recibir: stock = cantidad compra × coef">{{ $_apUm }} ×{{ rtrim(rtrim(number_format((float) $_apCoef, 6, '.', ''), '0'), '.') }} → stock</small>
                            @endif
                        </div>
                    </td>
                    @include('stock.movimientostock.partials.fila_color_talle', [
                        'colorId' => $_colorIdLin,
                        'talleId' => $_talleIdLin,
                        'manejaColorTalle' => $_manejaColorTalle,
                    ])
                    <td>
                        <input type="number" step="0.0001" name="cantidades[]" class="form-control cantidad-linea{{ $_cantConEntregas ? ' oc-cant-desde-entregas' : '' }}"
                            value="{{ old('cantidades.'.$idx, $linea->cantidad ?? '1') }}"
                            @if ($soloLectura || $_cantConEntregas)
                                readonly
                            @endif
                            title="{{ $_cantConEntregas ? 'Cantidad = suma de entregas semanales' : '' }}">
                        <input type="hidden" class="oc-unidadesxenvase" value="{{ $_uxenv > 0 ? $_uxenv : '' }}">
                        <input type="hidden" class="oc-um-alt-abrev" value="{{ $_umAltAbrev }}">
                    </td>
                    @if ($ocEntregaSemanal)
                        <td class="align-middle p-1 text-center oc-col-entrega-semanal">
                            <button type="button"
                                class="btn btn-sm btn-outline-info oc-abrir-entrega-semanal"
                                title="{{ $soloLectura ? 'Ver entregas semanales' : 'Cargar / consultar entregas semanales' }}">
                                <i class="fa fa-calendar"></i>
                                <span class="badge badge-secondary oc-entregas-count{{ $_entregasCount > 0 ? '' : ' d-none' }}">{{ $_entregasCount > 0 ? $_entregasCount : '' }}</span>
                            </button>
                        </td>
                    @endif
                    @if ($ocMostrarPesoArticulo)
                        <td class="oc-col-peso align-middle px-1">
                            <input type="number" step="0.000001" min="0" name="peso_unitarios[]" class="form-control form-control-sm oc-peso-unitario"
                                value="{{ $_pesoUnitShow }}"
                                title="Peso unitario (precarga del ABM; editable)"
                                {{ $soloLectura ? 'readonly' : '' }}>
                        </td>
                        <td class="oc-col-peso align-middle px-1">
                            <input type="number" step="0.000001" name="peso_totales[]" class="form-control form-control-sm oc-peso-total"
                                value="{{ $_pesoTotalShow }}" readonly title="Cantidad × peso unitario (recalculado)">
                        </td>
                    @endif
                    <td class="oc-cant-alt-celda text-right px-1">
                        <span class="oc-cant-alt-texto" title="Cantidad × unidades x envase">
                            @if ($_uxenv > 0 && $_cantAltShow !== '')
                                <span class="oc-cant-alt-valor">{{ $_cantAltShow }}</span>
                                @if ($_umAltAbrev !== '')
                                    <span class="oc-cant-alt-um">{{ $_umAltAbrev }}</span>
                                @endif
                            @else
                                <span class="oc-cant-alt-valor text-muted">—</span>
                                <span class="oc-cant-alt-um"></span>
                            @endif
                        </span>
                    </td>
                    <td class="oc-col-precio{{ $_precioModificadoLin ? ' oc-precio-modificado' : '' }}">
                        <input type="number" step="0.0001" name="precios[]" class="form-control precio-linea"
                            value="{{ old('precios.'.$idx, $linea->precio ?? '0') }}" {{ $soloLectura ? 'readonly' : '' }}
                            @if ($_cambioPrecioLin !== null)
                                data-precio-original="{{ $_precioOriginalLin }}"
                            @endif>
                        <small class="oc-precio-original-leyenda{{ $_precioModificadoLin ? '' : ' d-none' }}"
                            data-tuvo-cambio="{{ $_precioModificadoLin ? '1' : '0' }}"
                            title="Precio original de la l&iacute;nea">
                            Orig. {{ \App\Support\Compras\OrdencompraPrecioCambioSupport::formatearPrecio((float) $_precioOriginalLin) }}
                        </small>
                    </td>
                    <td>
                        <select name="moneda_linea_ids[]" class="form-control oc-moneda-linea" {{ $soloLectura ? 'disabled' : '' }}>
                            @foreach ($moneda_query as $moneda)
                                <option value="{{ $moneda->id }}" {{ (int) old('moneda_linea_ids.'.$idx, $linea->moneda_id ?? 1) === (int) $moneda->id ? 'selected' : '' }}>
                                    {{ $moneda->abreviatura }}
                                </option>
                            @endforeach
                        </select>
                    </td>
                    @if (! $ocCotizacionEnCabecera)
                        <td>
                            <input type="number" step="0.0001" min="0" name="cotizaciones_linea[]" class="form-control oc-cotizacion-linea"
                                value="{{ old('cotizaciones_linea.'.$idx, $linea->cotizacion ?? 1) }}" {{ $soloLectura ? 'readonly' : '' }}>
                        </td>
                    @endif
                    <td class="oc-col-f-entrega">
                        <input type="date" name="fechaentrega_articulos[]" class="form-control"
                            value="{{ $feLineVal }}" {{ $soloLectura ? 'readonly' : '' }}>
                    </td>
                    @if (! $ocCcDestinoEnCabecera)
                        <td>
                            <select name="centrocostodestino_ids[]" class="form-control" {{ $soloLectura ? 'disabled' : '' }}>
                                @foreach ($centrocosto_query as $cc)
                                    <option value="{{ $cc->id }}" {{ (int) old('centrocostodestino_ids.'.$idx, $linea->centrocostodestino_id ?? $centrocostoDefaultDestino) === (int) $cc->id ? 'selected' : '' }}>
                                        {{ $cc->codigo }}-{{ $cc->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                    @endif
                    @if ($ocPedirPartidaCapex)
                        <td class="align-middle">
                            <div class="celda-partidagasto d-flex align-items-center flex-nowrap">
                                <input type="hidden" class="partidagasto_id" name="partidagasto_ids[]" value="{{ old('partidagasto_ids.'.$idx, $linea->partidagasto_id ?? '') }}">
                                @if (!$soloLectura)
                                    <button type="button" title="Consulta partidas (F1, &uacute;ltimo presupuesto)" style="padding:1;" class="btn-accion-tabla consultapartidagasto tooltipsC flex-shrink-0">
                                        <i class="fa fa-search text-primary"></i>
                                    </button>
                                @endif
                                <input type="text" class="codigopartidagasto form-control form-control-sm ml-1" style="width: 4.25rem; flex: 0 0 auto;" name="codigopartidagastos[]"
                                    value="{{ old('codigopartidagastos.'.$idx, optional($linea->partidagastos)->codigo ?? '') }}" {{ $soloLectura ? 'readonly' : '' }}>
                                <input type="text" class="descripcionpartidagasto form-control form-control-sm ml-1 flex-grow-1" style="min-width: 0; font-size: 0.8rem;" name="descripcionpartidagastos[]"
                                    value="{{ $_pgDesc }}" readonly title="{{ $_pgDesc }}">
                            </div>
                        </td>
                        <td class="align-middle">
                            <div class="celda-capex d-flex align-items-center flex-nowrap">
                                <input type="hidden" class="capex_id" name="capex_ids[]" value="{{ old('capex_ids.'.$idx, $linea->capex_id ?? '') }}">
                                @if (!$soloLectura)
                                    <button type="button" title="Consulta CAPEX (F1, &uacute;ltimo presupuesto)" style="padding:1;" class="btn-accion-tabla consultacapex tooltipsC flex-shrink-0">
                                        <i class="fa fa-search text-primary"></i>
                                    </button>
                                @endif
                                <input type="text" class="codigocapex form-control form-control-sm ml-1" style="width: 4.25rem; flex: 0 0 auto;" name="codigocapexs[]" title="Número de proyecto"
                                    value="{{ old('codigocapexs.'.$idx, optional($linea->capexs)->codigo ?? '') }}" {{ $soloLectura ? 'readonly' : '' }}>
                                <input type="text" class="codigoproyectocapex form-control form-control-sm ml-1" style="width: 8.5rem; flex: 0 1 9rem; font-size: 0.75rem;" readonly tabindex="-1" title="Código de proyecto" placeholder="Cód. proyecto"
                                    value="{{ optional($linea->capexs)->codigoproyecto ?? '' }}">
                                <input type="text" class="descripcioncapex form-control form-control-sm ml-1 flex-grow-1" style="min-width: 0; font-size: 0.8rem;" name="descripcioncapexs[]"
                                    value="{{ old('descripcioncapexs.'.$idx, optional($linea->capexs)->nombre ?? '') }}" readonly title="{{ old('descripcioncapexs.'.$idx, optional($linea->capexs)->nombre ?? '') }}">
                            </div>
                        </td>
                    @endif
                    <td class="align-middle p-1 text-center">
                        @if (!$soloLectura)
                            <button type="button" title="Editar detalle de la línea" class="btn btn-sm btn-outline-secondary oc-abrir-detalle-linea">
                                <i class="fa fa-align-left"></i>
                            </button>
                        @else
                            <button type="button" title="Ver detalle de la línea" class="btn btn-sm btn-outline-secondary oc-abrir-detalle-linea">
                                <i class="fa fa-eye"></i>
                            </button>
                        @endif
                    </td>
                    <td class="align-middle p-1 text-center">
                        @if (!$soloLectura)
                            <button type="button" class="btn btn-sm btn-outline-primary oc-btn-origen-precio py-0 px-1" style="font-size: 0.7rem; line-height: 1.2;" title="Elegir origen del precio (lista, presupuesto o requisición)">
                                <i class="fa fa-tags" aria-hidden="true"></i><span class="sr-only"> Origen</span>
                            </button>
                        @endif
                    </td>
                    @if (!$soloLectura)
                        <td class="text-center">
                            @if (! empty($_lineaConRecepcion))
                                <button type="button" title="No se puede quitar: la l&iacute;nea ya est&aacute; en una recepci&oacute;n" class="btn-accion-tabla eliminar_ordencompra_articulo tooltipsC" disabled>
                                    <i class="fa fa-times-circle text-muted"></i>
                                </button>
                            @else
                                <button type="button" title="Eliminar línea" class="btn-accion-tabla eliminar_ordencompra_articulo tooltipsC">
                                    <i class="fa fa-times-circle text-danger"></i>
                                </button>
                            @endif
                        </td>
                    @endif
                </tr>
                @php
                    $_metaOrigenTxt = ($_poEtiq !== '' && $_poEtiq !== null) ? (string) $_poEtiq : '';
                    $_ahorroLineaRes = $ocAhorroActivo ? \App\Support\Compras\AhorroLineaSupport::resumen([$linea]) : null;
                    $_metaDetalleTxt = trim((string) old('detalle_articulos.'.$idx, $linea->detalle ?? ''));
                    $_ahorroPesos = $ocAhorroActivo ? ($linea->ahorro_total_pesos ?? null) : null;
                    $_ahorroPorc = $ocAhorroActivo ? ($linea->porc_ahorro ?? null) : null;
                    $_ahorroNeg = $_ahorroPesos !== null && (float) $_ahorroPesos < 0;
                    $_ahorroTipo = $ocAhorroActivo ? trim((string) optional($linea->tipoahorro)->nombre) : '';
                    $_metaVacia = $ocLayoutCompacto
                        && $_metaOrigenTxt === ''
                        && $_metaDetalleTxt === ''
                        && $_ahorroPesos === null;
                @endphp
                <tr class="item-ordencompra-articulo-sub{{ $_metaVacia ? ' oc-meta-vacia' : '' }}"
                    @if ($_ahorroLineaRes && $_ahorroLineaRes['lineas_con_ahorro'] > 0)
                        data-ahorro-pesos="{{ $_ahorroLineaRes['ahorro_pesos'] }}" data-ahorro-base="{{ $_ahorroLineaRes['base_pesos'] }}"
                    @endif>
                    <td colspan="{{ $ocColspanMetaArticulos }}" class="px-2 bg-light">
                        <div class="oc-meta-fila-una-linea">
                            <div class="oc-meta-bloque oc-meta-bloque-detalle">
                                <span class="font-weight-bold text-secondary small text-nowrap flex-shrink-0 mr-1">Detalle línea</span>
                                <div class="oc-detalle-linea-badge oc-linea-item-leyenda text-body"></div>
                            </div>
                            <div class="oc-meta-bloque oc-meta-bloque-origen border-left pl-2 ml-1">
                                <span class="font-weight-bold text-secondary small text-nowrap flex-shrink-0 mr-1">Origen precio</span>
                                <div class="oc-origen-precio-resumen oc-linea-item-leyenda text-body" title="{{ $_metaOrigenTxt }}">{{ $_metaOrigenTxt !== '' ? $_metaOrigenTxt : '—' }}</div>
                            </div>
                            @if ($ocAhorroActivo)
                                <div class="oc-meta-bloque oc-meta-bloque-ahorro border-left pl-2 ml-1">
                                    <span class="font-weight-bold text-secondary small text-nowrap flex-shrink-0 mr-1">{{ $_ahorroNeg ? 'Sobrecosto' : 'Ahorro' }}</span>
                                    <div class="oc-ahorro-resumen oc-linea-item-leyenda text-body">
                                        @if ($_ahorroPesos !== null)
                                            <span class="font-weight-bold {{ $_ahorroNeg ? 'text-danger' : 'text-success' }}">{{ $_ahorroNeg ? '-' : '' }}$ {{ number_format(abs((float) $_ahorroPesos), 0, ',', '.') }}@if ($_ahorroPorc !== null) &middot; {{ number_format((float) $_ahorroPorc, 1, ',', '.') }}%@endif</span>
                                            @if ($_ahorroTipo !== '')
                                                <span class="text-muted small ml-1">{{ $_ahorroTipo }}</span>
                                            @endif
                                        @else
                                            &mdash;
                                        @endif
                                    </div>
                                    @if (! $soloLectura && isset($data) && $data && $linea->id)
                                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 ml-2 oc-btn-guardar-ahorro"
                                            data-url="{{ route('ordencompra_guardar_ahorro', $data->id) }}"
                                            data-articulo="{{ trim((string) optional($linea->articulos)->sku.' '.optional($linea->articulos)->descripcion) }}"
                                            title="Carga el precio anterior y guarda el ahorro de esta l&iacute;nea, sin volver a aprobaci&oacute;n">
                                            Guardar ahorro
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
    @if (!$soloLectura)
        <button type="button" class="btn btn-danger btn-sm" id="agrega_renglon_ordencompra_articulo">+ Agregar renglón</button>
    @endif
    @if ($ocEntregaSemanal)
        <button type="button" class="btn btn-outline-info btn-sm ml-1 oc-abrir-entrega-semanal-resumen"
            title="Ver todas las entregas semanales de la orden">
            <i class="fa fa-calendar"></i> Entregas semanales (orden)
        </button>
    @endif

    <div class="modal fade" id="modalOcDetalleLinea" tabindex="-1" role="dialog" aria-labelledby="modalOcDetalleLineaLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="modalOcDetalleLineaLabel">Detalle de la línea</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Texto adicional guardado en la línea del ítem (orden de compra).</p>
                    <textarea id="oc_detalle_linea_editor" class="form-control" rows="7" placeholder="Observaciones específicas de esta línea…"></textarea>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                    @if (!$soloLectura)
                        <button type="button" class="btn btn-primary btn-sm" id="oc_detalle_linea_guardar">Guardar</button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalOcOrigenPrecio" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title">Origen del precio de la línea</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="modalOcOrigenPrecioSubtitulo"></p>
                    <div id="modalOcOrigenPrecioCargando" class="text-center text-muted py-3 d-none">Cargando opciones…</div>
                    <div id="modalOcOrigenPrecioError" class="alert alert-danger d-none"></div>
                    <div id="modalOcOrigenPrecioOpciones"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    @if ($ocEntregaSemanal)
        @include('compras.ordencompra.partials.modal_entrega_semanal', [
            'soloLectura' => $soloLectura,
        ])
        @include('compras.ordencompra.partials.modal_entrega_semanal_resumen')
    @endif

    @php
        $ocTot = $oc_totales_resumen ?? \App\Support\Compras\OrdencompraTotalesResumen::vacioParaVista();
        $fmtOc = static fn ($v) => number_format((float) $v, 2, ',', '.');
        $filasIvaOc = $ocTot['filas_iva'] ?? [];
        $ocConIva = array_key_exists('con_iva', $ocTot) ? (bool) $ocTot['con_iva'] : true;
    @endphp
    <div class="card border-secondary mt-3 mb-2" id="oc-panel-totales">
        <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center">
            <strong>Totales de la orden</strong>
            <small class="text-muted">Importes en moneda del primer ítem: <span id="oc-tot-mon-abrev">{{ $ocTot['moneda_abrev'] !== '' ? $ocTot['moneda_abrev'] : '—' }}</span></small>
        </div>
        <div class="card-body py-3">
            <div class="row">
                <div class="col-lg-4 mb-3 mb-lg-0">
                    @php
                        $ocDtoTipo = old(
                            'descuento_tipo',
                            (isset($data) && $data)
                                ? ($data->descuento_tipo ?? \App\Support\Compras\OrdencompraDescuentoSupport::TIPO_PORCENTAJE)
                                : \App\Support\Compras\OrdencompraDescuentoSupport::TIPO_PORCENTAJE
                        );
                        $ocDtoTipo = \App\Support\Compras\OrdencompraDescuentoSupport::normalizarTipo($ocDtoTipo);
                        $ocDtoEsImporte = $ocDtoTipo === \App\Support\Compras\OrdencompraDescuentoSupport::TIPO_IMPORTE;
                    @endphp
                    <label for="descuento" class="d-block font-weight-bold">Descuento general</label>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <select name="descuento_tipo" id="descuento_tipo" class="custom-select"
                                style="max-width: 7.5rem;" {{ $soloLectura ? 'disabled' : '' }}>
                                <option value="porcentaje" {{ $ocDtoTipo === 'porcentaje' ? 'selected' : '' }}>%</option>
                                <option value="importe" {{ $ocDtoTipo === 'importe' ? 'selected' : '' }}>Monto</option>
                            </select>
                            @if ($soloLectura)
                                <input type="hidden" name="descuento_tipo" value="{{ $ocDtoTipo }}">
                            @endif
                        </div>
                        <input type="number" step="0.01" min="0" name="descuento" id="descuento" class="form-control"
                            value="{{ old('descuento', (isset($data) && $data) ? ($data->descuento ?? '') : '') }}"
                            {{ $soloLectura ? 'readonly' : '' }}
                            placeholder="{{ $ocDtoEsImporte ? '0.00' : '0' }}">
                    </div>
                    <small class="text-muted" id="descuento_ayuda">
                        @if ($ocDtoEsImporte)
                            Monto fijo sobre el neto de ítems antes del IVA (en moneda del 1.er ítem).
                        @else
                            Porcentaje sobre el neto de ítems antes del IVA.
                        @endif
                    </small>
                </div>
                <div class="col-lg-8">
                    <table class="table table-sm table-borderless mb-0 oc-tabla-resumen-totales">
                        <tbody>
                            <tr>
                                <td class="text-muted pl-0">Subtotal ítems <span class="small">(sin IVA; cant. × precio × cotiz. por línea en moneda del 1.er ítem)</span></td>
                                <td class="text-right font-weight-bold text-nowrap" id="oc-tot-sub">{{ $fmtOc($ocTot['subtotal_bruto_sin_iva']) }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted pl-0">Descuento</td>
                                <td class="text-right text-nowrap" id="oc-tot-dto">-{{ $fmtOc($ocTot['importe_descuento']) }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted pl-0" id="oc-tot-neto-label">{{ $ocConIva ? 'Neto ítems' : 'Importe ítems' }} <span class="small" id="oc-tot-neto-hint">({{ $ocConIva ? 'sin impuesto' : 'sin IVA discriminado' }})</span></td>
                                <td class="text-right font-weight-bold text-nowrap" id="oc-tot-neto">{{ $fmtOc($ocTot['neto_sin_iva']) }}</td>
                            </tr>
                            @if ($ocConIva && count($filasIvaOc) > 1)
                                @foreach ($filasIvaOc as $fi)
                                    <tr class="oc-fila-iva-detalle">
                                        <td class="text-muted pl-0">IVA {{ rtrim(rtrim(number_format((float) $fi['tasa'], 2, ',', '.'), '0'), ',') }}%</td>
                                        <td class="text-right text-nowrap">{{ $fmtOc($fi['importe']) }}</td>
                                    </tr>
                                @endforeach
                            @endif
                            <tr id="oc-fila-iva-resumen" @if (! $ocConIva) style="display:none" @endif>
                                <td class="text-muted pl-0" id="oc-tot-iva-label">
                                    @if (count($filasIvaOc) === 1)
                                        @php $fi0 = $filasIvaOc[0]; @endphp
                                        IVA {{ rtrim(rtrim(number_format((float) $fi0['tasa'], 2, ',', '.'), '0'), ',') }}% <span class="small">(nacional)</span>
                                    @elseif (count($filasIvaOc) > 1)
                                        Total IVA <span class="small">(nacional)</span>
                                    @else
                                        IVA <span class="small">(nacional)</span>
                                    @endif
                                </td>
                                <td class="text-right text-nowrap" id="oc-tot-iva">
                                    @if (count($filasIvaOc) === 1)
                                        {{ $fmtOc($filasIvaOc[0]['importe']) }}
                                    @else
                                        {{ $fmtOc($ocTot['iva_total']) }}
                                    @endif
                                </td>
                            </tr>
                            <tr class="border-top">
                                <td class="pl-0 pt-2"><strong>Total orden</strong></td>
                                <td class="text-right pt-2 text-nowrap">
                                    <strong>
                                        <span id="oc-tot-final-moneda" class="text-muted mr-1">{{ $ocTot['moneda_abrev'] !== '' ? $ocTot['moneda_abrev'] : '—' }}</span><span id="oc-tot-final">{{ $fmtOc($ocTot['total']) }}</span>
                                    </strong>
                                </td>
                            </tr>
                            @if ($ocAhorroActivo)
                                @php
                                    $ocAhorroResumen = \App\Support\Compras\AhorroLineaSupport::resumen(
                                        (isset($data) && $data && $data->ordencompra_articulos) ? $data->ordencompra_articulos : []
                                    );
                                    $ocAhorroNeg = $ocAhorroResumen['ahorro_pesos'] < 0;
                                @endphp
                                <tr id="oc-tot-ahorro-fila" @if ($ocAhorroResumen['lineas_con_ahorro'] === 0) style="display:none;" @endif>
                                    <td class="pl-0 pt-1" title="Suma del ahorro de las l&iacute;neas, en pesos, con el TC de la fecha de la OC. Se actualiza al guardar el ahorro de una l&iacute;nea."><strong id="oc-tot-ahorro-etiqueta">{{ $ocAhorroNeg ? 'Sobrecosto' : 'Ahorro' }}</strong> <span class="small text-muted">(en pesos)</span></td>
                                    <td class="text-right pt-1 text-nowrap {{ $ocAhorroNeg ? 'text-danger' : 'text-success' }}" id="oc-tot-ahorro-celda">
                                        <strong id="oc-tot-ahorro-valor">{{ $ocAhorroNeg ? '-' : '' }}$ {{ number_format(abs($ocAhorroResumen['ahorro_pesos']), 0, ',', '.') }}@if ($ocAhorroResumen['porcentaje'] !== null) &middot; {{ number_format($ocAhorroResumen['porcentaje'], 1, ',', '.') }}%@endif</strong>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="oc-solapa-comprobantes" class="oc-solapa" style="display:none;">
    <div class="oc-solapa-head">
        <h5>Comprobantes a venir</h5>
        @if (!$soloLectura)
            <button type="button" class="btn btn-outline-primary btn-sm" id="oc_btn_agregar_comprobante"><i class="fa fa-plus"></i> Agregar comprobante</button>
        @endif
    </div>
    <p class="text-muted small">Agregue cada comprobante esperado, o genere varios iguales de una vez. Después puede ajustar las cuotas de cada fila.</p>

    @if (!$soloLectura)
        <div class="border rounded px-3 pt-3 pb-2 mb-3" id="oc-generar-comprobantes" style="background:#F8FBFD;">
            <div class="d-flex flex-wrap justify-content-between align-items-baseline mb-2">
                <strong>Generar N comprobantes iguales</strong>
                <span class="text-muted small">Un comprobante por cuota, en partes iguales</span>
            </div>
            <div class="form-row align-items-end">
                <div class="form-group col-6 col-md-1">
                    <label for="oc_gen_comp_cantidad">Cantidad</label>
                    <input type="number" min="1" max="60" id="oc_gen_comp_cantidad" class="form-control form-control-sm" placeholder="24" title="Cantidad de comprobantes a generar">
                </div>
                <div class="form-group col-6 col-md-2">
                    <label for="oc_gen_comp_fecha">Fecha 1.er vencimiento</label>
                    <input type="date" id="oc_gen_comp_fecha" class="form-control form-control-sm" title="Vencimiento del primer comprobante; en mensual los siguientes suman 1 mes">
                </div>
                <div class="form-group col-6 col-md-2">
                    <label for="oc_gen_comp_monto">Monto total</label>
                    <input type="number" step="0.01" min="0" id="oc_gen_comp_monto" class="form-control form-control-sm" title="Importe a repartir entre los N comprobantes">
                </div>
                <div class="form-group col-6 col-md-1">
                    <label for="oc_gen_comp_moneda">Moneda</label>
                    <select id="oc_gen_comp_moneda" class="form-control form-control-sm">
                        @foreach ($moneda_query as $moneda)
                            <option value="{{ $moneda->id }}">{{ $moneda->abreviatura }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-6 col-md-2">
                    <label for="oc_gen_comp_tipo">Tipo</label>
                    <select id="oc_gen_comp_tipo" class="form-control form-control-sm">
                        @foreach ($tipos_comprobante as $tc)
                            <option value="{{ $tc['valor'] }}">{{ $tc['nombre'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-6 col-md-2">
                    <label for="oc_gen_comp_formapago">Forma de pago</label>
                    <select id="oc_gen_comp_formapago" class="form-control form-control-sm" title="Forma de pago de la cuota única de cada comprobante">
                        @foreach ($formapago_query as $fp)
                            <option value="{{ $fp->id }}">{{ $fp->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-12 col-md-2">
                    <label for="oc_gen_comp_detalle">Detalle</label>
                    <input type="text" id="oc_gen_comp_detalle" class="form-control form-control-sm" maxlength="2000" placeholder="Opcional">
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center mb-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="oc_gen_comp_misma">Generar (misma fecha)</button>
                <button type="button" class="btn btn-outline-danger btn-sm ml-1" id="oc_gen_comp_mensual">Generar mensuales</button>
                <span class="text-muted small ml-2" id="oc_gen_comp_preview"></span>
            </div>
            <p class="text-muted small mb-2">Igual que al armar cuotas de un comprobante: el monto se parte en N importes iguales y cada parte es una factura con una sola cuota. <em>Mensual</em> suma un mes entre vencimientos. Los comprobantes pendientes se reemplazan; los ya cargados se conservan.</p>
        </div>
    @endif

    <div class="table-responsive mb-3">
        <table class="table table-bordered table-sm" id="oc_tabla_comprobantes_resumen">
            <thead style="background:#85C1E9;color:#17202A;">
                <tr>
                    <th>#</th>
                    <th>Tipo</th>
                    <th>Estado</th>
                    <th>Vencimiento</th>
                    <th class="text-right">Monto</th>
                    <th>Moneda</th>
                    <th style="max-width: 14rem;">Detalle</th>
                    <th>Cuotas</th>
                    <th class="text-nowrap" data-orderable="false"></th>
                </tr>
            </thead>
            <tbody id="oc_tabla_comprobantes_body"></tbody>
        </table>
    </div>

    @include('compras.ordencompra._modales_comprobantes')
    @if ($ocAhorroActivo && ! $soloLectura)
        @include('compras.ordencompra.partials.modal_ahorro_linea')
    @endif
</div>

<div id="oc-solapa-archivos" class="oc-solapa" style="display:none;">
    @include('compras.ordencompra.partials.solapa_archivos_ordencompra', [
        'data' => $data ?? null,
        'visualizar' => $visualizar ?? null,
    ])
</div>

@if (isset($data) && $data)
    <div id="oc-solapa-historia-legajo" class="oc-solapa" style="display:none;">
        <div class="oc-solapa-head"><h5>Historia del legajo (sectores)</h5></div>
        <table class="table table-bordered table-sm" id="tabla-historia-legajo">
            <thead style="background:#85C1E9;color:#17202A;"><tr><th>Fecha</th><th>Sector</th><th>Observación</th><th>Leyenda</th><th>Usuario</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>

    <div id="oc-solapa-historia-estados" class="oc-solapa" style="display:none;">
        <div class="oc-solapa-head"><h5>Historia de estados</h5></div>
        <table class="table table-bordered table-sm" id="tabla-historia-estados">
            <thead style="background:#85C1E9;color:#17202A;"><tr><th>Fecha y hora</th><th>Estado</th><th>Observación</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>

    <div id="oc-solapa-recepciones" class="oc-solapa" style="display:none;">
        <div id="oc-recepciones-resumen" class="alert alert-light border small mb-2 d-none"></div>
        <p class="small text-muted mb-2">
            Abrí la COM en la columna <strong>Artículos</strong> para ver cada ítem.
            En cada artículo, el botón <strong>TRA</strong> muestra las transferencias confirmadas de ese artículo
            desde el depósito de la recepción, desde la fecha de la COM hasta la siguiente COM del mismo artículo y depósito.
            Sirve para controlar costo, coeficiente y cambio de unidad de medida.
        </p>
        <div class="table-responsive">
            <table class="table table-bordered table-sm table-hover" id="tabla-recepciones-oc">
                <thead style="background-color:#85C1E9;color:#17202A;">
                    <tr>
                        <th style="width:3.2rem;" title="Abrir artículos de la COM y las TRA de cada artículo">Artículos</th>
                        <th>Documento</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Total</th>
                        <th>Mon.</th>
                        <th>Usuario</th>
                        <th>Diferencias</th>
                        <th style="min-width:14rem;">Acciones</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p id="oc-recepciones-vacio" class="text-muted small d-none mb-0">No hay recepciones ni devoluciones vinculadas a esta orden de compra.</p>
    </div>

    <div id="oc-solapa-historia-precios" class="oc-solapa" style="display:none;">
        <p class="small text-muted mb-2">
            Cambios de precio en ítems de la OC: edición de la orden, confirmación de recepción o aplicación manual desde Recepciones.
            Incluye los cambios anteriores al registro de historia, tomados de la auditoría. El precio original de cada ítem también se ve en la solapa Artículos.
        </p>
        <div class="table-responsive">
            <table class="table table-bordered table-sm" id="tabla-historia-precios-oc">
                <thead style="background-color:#85C1E9;color:#17202A;">
                    <tr>
                        <th>Fecha</th>
                        <th>SKU</th>
                        <th>Descripci&oacute;n</th>
                        <th class="text-right">Precio anterior</th>
                        <th class="text-right">Precio nuevo</th>
                        <th>Origen</th>
                        <th>Recepci&oacute;n</th>
                        <th>Usuario</th>
                        <th>Comentario</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p id="oc-historia-precios-vacio" class="text-muted small d-none mb-0">No hay cambios de precio registrados para esta orden de compra.</p>
    </div>

    <div id="oc-solapa-arbol" class="oc-solapa" style="display:none;">
        <div id="oc-aviso-arbol" class="alert alert-warning d-none"></div>
        <div id="oc-panel-ia-arbol-solapa" class="d-none mb-3"></div>
        <div class="oc-solapa-head"><h5>Movimientos árbol de aprobación</h5></div>
        <table class="table table-bordered table-sm" id="tabla-movimientos-arbol">
            <thead style="background:#85C1E9;color:#17202A;"><tr><th>Nivel</th><th>Estado mov.</th><th>Indicación OC</th><th>Obs.</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>

    @if (!empty($mostrar_solapa_ingresos))
        <div id="oc-solapa-ingresos" class="oc-solapa" style="display:none;">
            @include('seguridad.ingreso_proveedor.partials.solapa_vinculada', [
                'tickets' => $tickets_ingreso ?? collect(),
                'url_nuevo_ticket_ingreso' => $url_nuevo_ticket_ingreso ?? null,
                'ingresoContexto' => [
                    'empresa_id' => $data->empresa_id ?? null,
                    'proveedor_id' => $data->proveedor_id ?? null,
                    'ordencompra_id' => $data->id ?? null,
                ],
            ])
        </div>
    @endif
@endif
