@php
    use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
    $tiposRemito = $tiposRemito ?? RemitoInternoTiposSupport::opcionesSelect();
    $lineasExistentes = old('lineas');
    if (! is_array($lineasExistentes)) {
        $lineasExistentes = ($data->lineas ?? collect())->map(function ($l) {
            return [
                'id' => $l->id,
                'articulo_id' => $l->articulo_id,
                'articulo_codigo' => $l->articulo->sku ?? '',
                'descripcion' => $l->descripcion ?: ($l->articulo->descripcion ?? ''),
                'cantidad' => $l->cantidad,
                'precio' => $l->precio ?? 0,
                'importe' => $l->importe ?? 0,
                'talle_id' => $l->talle_id,
                'talle_label' => trim(($l->talle->nombre ?? '').' '.($l->talle->codigo ?? '')),
                'color_id' => $l->color_id,
                'combinacion_id' => $l->combinacion_id,
                'combinacion_label' => trim(($l->combinacion->codigo ?? '').' '.($l->combinacion->nombre ?? '')),
                'modulo_id' => $l->modulo_id,
            ];
        })->values()->all();
    }
    if ($lineasExistentes === []) {
        $lineasExistentes = [
            [
                'articulo_id' => '',
                'articulo_codigo' => '',
                'descripcion' => '',
                'cantidad' => 1,
                'precio' => '',
                'importe' => '',
                'talle_id' => '',
                'talle_label' => '',
                'color_id' => '',
                'combinacion_id' => '',
                'combinacion_label' => '',
            ],
        ];
    }
    $mediosExistentes = old('medios');
    if (! is_array($mediosExistentes)) {
        $mediosExistentes = ($data->medios ?? collect())->map(function ($m) {
            return [
                'id' => $m->id,
                'cuentacaja_id' => $m->cuentacaja_id,
                'cuentacaja_codigo' => $m->cuentacaja->codigo ?? '',
                'cuentacaja_nombre' => $m->cuentacaja->nombre ?? '',
                'moneda_id' => $m->moneda_id ?: 1,
                'monto' => $m->monto,
                'cotizacion' => $m->cotizacion ?: 1,
            ];
        })->values()->all();
    }
    if ($mediosExistentes === []) {
        $mediosExistentes = [
            [
                'cuentacaja_id' => '',
                'cuentacaja_codigo' => '',
                'cuentacaja_nombre' => '',
                'moneda_id' => 1,
                'monto' => '',
                'cotizacion' => 1,
            ],
        ];
    }
    $ro = ! ($editable ?? true);
    $tipoActual = old('tipo', $data->tipo ?? RemitoInternoTiposSupport::RIN);
    $esRex = RemitoInternoTiposSupport::normalizar((string) $tipoActual) === RemitoInternoTiposSupport::REX;
    $depositoTxt = trim((($data->deposito->codigo ?? '').' — '.($data->deposito->nombre ?? '')), ' —');
    if ($depositoTxt === '' && ($data->local_venta_id ?? null)) {
        foreach ($locales as $locDep) {
            if ((int) $locDep->id === (int) $data->local_venta_id && $locDep->deposito) {
                $depositoTxt = trim(($locDep->deposito->codigo ?? '').' — '.($locDep->deposito->nombre ?? ''), ' —');
                break;
            }
        }
    }
@endphp

@include('includes.tabs-activas-estilos')
<div class="tabs-activas">
    <ul class="nav nav-tabs" id="tabs-ri" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" data-toggle="tab" href="#tab-datos" role="tab">
                <i class="fa fa-info-circle"></i> Datos
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-toggle="tab" href="#tab-lineas" role="tab">
                <i class="fa fa-list"></i> Artículos
            </a>
        </li>
        <li class="nav-item ri-tab-cobro {{ $esRex ? '' : 'd-none' }}">
            <a class="nav-link" data-toggle="tab" href="#tab-cobro" role="tab">
                <i class="fa fa-money"></i> Cobro
            </a>
        </li>
    </ul>
</div>

<div class="tab-content pt-3">
    <div class="tab-pane fade show active" id="tab-datos" role="tabpanel">
        @if ($data->id ?? false)
            <div class="form-group row">
                <label class="col-lg-4 control-label text-right pr-2">Nº / Estado</label>
                <div class="col-lg-6">
                    <p class="form-control-plaintext mb-0">
                        {{ RemitoInternoTiposSupport::normalizar((string) $data->tipo) }}
                        {{ $data->numero }} —
                        {{ RemitoInternoEstadosSupport::etiqueta($data->estado) }}
                    </p>
                </div>
            </div>
        @endif

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2 requerido" for="tipo">Tipo de remito</label>
            <div class="col-lg-3">
                <select name="tipo" id="tipo" class="form-control" {{ $ro ? 'disabled' : 'required' }}>
                    @foreach ($tiposRemito as $tipoKey => $tipoLabel)
                        <option value="{{ $tipoKey }}"
                            {{ $tipoActual === $tipoKey ? 'selected' : '' }}>
                            {{ $tipoLabel }}
                        </option>
                    @endforeach
                </select>
                @if ($ro)
                    <input type="hidden" name="tipo" value="{{ $tipoActual }}">
                @endif
            </div>
        </div>

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2 requerido" for="fecha">Fecha</label>
            <div class="col-lg-3">
                <input type="date" name="fecha" id="fecha" class="form-control"
                       value="{{ old('fecha', optional($data->fecha)->format('Y-m-d') ?: now()->format('Y-m-d')) }}"
                       {{ $ro ? 'readonly' : 'required' }}>
            </div>
        </div>

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2 requerido" for="local_venta_id">Local</label>
            <div class="col-lg-6">
                <select name="local_venta_id" id="local_venta_id" class="form-control" {{ $ro ? 'disabled' : 'required' }}>
                    <option value="">Seleccione…</option>
                    @foreach ($locales as $loc)
                        <option value="{{ $loc->id }}"
                            data-empresa="{{ $loc->empresa_id }}"
                            data-deposito="{{ $loc->deposito_id }}"
                            data-deposito-label="{{ trim(($loc->deposito->codigo ?? '').' — '.($loc->deposito->nombre ?? ''), ' —') }}"
                            {{ (int) old('local_venta_id', $data->local_venta_id) === (int) $loc->id ? 'selected' : '' }}>
                            {{ $loc->codigo }} — {{ $loc->nombre }}
                        </option>
                    @endforeach
                </select>
                @if ($ro)
                    <input type="hidden" name="local_venta_id" value="{{ $data->local_venta_id }}">
                @endif
            </div>
        </div>

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2" for="ri-deposito">Depósito</label>
            <div class="col-lg-6">
                <input type="text" id="ri-deposito" class="form-control" readonly
                       value="{{ $depositoTxt }}"
                       placeholder="Se toma del local">
                <small class="form-text text-muted">Salida de stock de este depósito. Se graba al confirmar el remito.</small>
            </div>
        </div>

        @if ($data->movimientostock_id ?? false)
            <div class="form-group row">
                <label class="col-lg-4 control-label text-right pr-2">Mov. stock</label>
                <div class="col-lg-6">
                    <input type="text" class="form-control" readonly
                           value="#{{ $data->movimientostock_id }}{{ $data->movimientoStock ? ' — '.$data->movimientoStock->codigo : '' }}">
                </div>
            </div>
        @endif

        @if ($data->caja_movimiento_id ?? false)
            <div class="form-group row">
                <label class="col-lg-4 control-label text-right pr-2">Mov. caja (cobro)</label>
                <div class="col-lg-6">
                    <input type="text" class="form-control" readonly
                           value="#{{ $data->caja_movimiento_id }}{{ $data->cajaMovimiento ? ' — '.$data->cajaMovimiento->numerotransaccion : '' }}">
                    <small class="form-text text-muted">Sin venta ni asiento contable.</small>
                </div>
            </div>
        @endif

        <div class="form-group row ri-bloque-total {{ $esRex ? '' : 'd-none' }}">
            <label class="col-lg-4 control-label text-right pr-2">Total REX</label>
            <div class="col-lg-3">
                <input type="text" id="ri-total" class="form-control text-right font-weight-bold" readonly
                       value="{{ number_format((float) ($data->total ?? 0), 2, '.', '') }}">
            </div>
        </div>

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2" for="destinatario">Destinatario</label>
            <div class="col-lg-6">
                <input type="text" name="destinatario" id="destinatario" class="form-control"
                       maxlength="160"
                       value="{{ old('destinatario', $data->destinatario) }}"
                       {{ $ro ? 'readonly' : '' }}
                       placeholder="Local / sector / persona destino">
            </div>
        </div>

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2" for="leyenda">Leyenda</label>
            <div class="col-lg-6">
                <input type="text" name="leyenda" id="leyenda" class="form-control"
                       maxlength="255"
                       value="{{ old('leyenda', $data->leyenda) }}"
                       {{ $ro ? 'readonly' : '' }}>
            </div>
        </div>

        <div class="form-group row">
            <label class="col-lg-4 control-label text-right pr-2" for="observacion">Observación</label>
            <div class="col-lg-6">
                <textarea name="observacion" id="observacion" class="form-control" rows="2"
                          {{ $ro ? 'readonly' : '' }}>{{ old('observacion', $data->observacion) }}</textarea>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-lineas" role="tabpanel">
        <p class="text-muted small mb-2">
            Cargue SKU (Enter), elija combinación/color y talle como en el POS. En REX el precio sale de la lista del local y se puede editar.
        </p>
        <div class="table-responsive">
            <table class="table table-sm table-bordered" id="ri-lineas-table">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th style="width:12%;">SKU</th>
                        <th style="width:22%;">Descripción</th>
                        <th style="width:18%;">Combinación / Color</th>
                        <th style="width:10%;">Talle</th>
                        <th style="width:8%;">Cantidad</th>
                        <th class="ri-col-precio" style="width:10%;">Precio</th>
                        <th class="ri-col-importe" style="width:10%;">Importe</th>
                        <th style="width:6%;"></th>
                    </tr>
                </thead>
                <tbody id="ri-lineas-tbody">
                    @foreach ($lineasExistentes as $idx => $linea)
                        @include('ventas.facturacion_local.remito_interno.partials.fila_linea', [
                            'idx' => $idx,
                            'linea' => $linea,
                            'ro' => $ro,
                        ])
                    @endforeach
                </tbody>
            </table>
        </div>
        @if (! $ro)
            <button type="button" class="btn btn-outline-primary btn-sm" id="ri-agregar-linea">
                <i class="fa fa-plus"></i> Agregar renglón
            </button>
        @endif
        <div class="text-right mt-2 ri-bloque-total {{ $esRex ? '' : 'd-none' }}">
            <strong>Total: $<span id="ri-total-lineas">{{ number_format((float) ($data->total ?? 0), 2, ',', '.') }}</span></strong>
        </div>
    </div>

    <div class="tab-pane fade ri-tab-cobro-pane {{ $esRex ? '' : 'd-none' }}" id="tab-cobro" role="tabpanel">
        <p class="text-muted small mb-2">
            Medios de pago del REX (cuentas de uso Local). La suma debe coincidir con el total al confirmar.
            El cobro entra a caja sin grabar venta ni asiento contable.
        </p>
        <div class="table-responsive">
            <table class="table table-sm table-bordered" id="ri-medios-table">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th style="width:70%;">Cuenta de caja</th>
                        <th style="width:22%;">Monto</th>
                        <th style="width:8%;"></th>
                    </tr>
                </thead>
                <tbody id="ri-medios-tbody">
                    @foreach ($mediosExistentes as $idx => $medio)
                        @include('ventas.facturacion_local.remito_interno.partials.fila_medio', [
                            'idx' => $idx,
                            'medio' => $medio,
                            'ro' => $ro,
                        ])
                    @endforeach
                </tbody>
            </table>
        </div>
        @if (! $ro)
            <button type="button" class="btn btn-outline-primary btn-sm" id="ri-agregar-medio">
                <i class="fa fa-plus"></i> Agregar medio
            </button>
        @endif
        <div class="mt-2 d-flex justify-content-between">
            <span class="text-muted small">Suma medios: $<span id="ri-suma-medios">0,00</span></span>
            <span class="small">Total REX: $<span id="ri-total-cobro">{{ number_format((float) ($data->total ?? 0), 2, ',', '.') }}</span></span>
        </div>
    </div>
</div>

@if (! $ro)
<template id="ri-template-linea">
    @include('ventas.facturacion_local.remito_interno.partials.fila_linea', [
        'idx' => '__IDX__',
        'linea' => [
            'articulo_id' => '',
            'articulo_codigo' => '',
            'descripcion' => '',
            'cantidad' => 1,
            'precio' => '',
            'importe' => '',
            'talle_id' => '',
            'talle_label' => '',
            'color_id' => '',
            'combinacion_id' => '',
            'combinacion_label' => '',
        ],
        'ro' => false,
    ])
</template>
<template id="ri-template-medio">
    @include('ventas.facturacion_local.remito_interno.partials.fila_medio', [
        'idx' => '__IDX__',
        'medio' => [
            'cuentacaja_id' => '',
            'cuentacaja_codigo' => '',
            'cuentacaja_nombre' => '',
            'moneda_id' => 1,
            'monto' => '',
            'cotizacion' => 1,
        ],
        'ro' => false,
    ])
</template>
@endif

@include('includes.caja.modalconsultacuentacaja')
