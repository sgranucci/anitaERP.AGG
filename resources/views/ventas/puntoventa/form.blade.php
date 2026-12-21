@php
    $codigoSeleccionado = old('codigo', $data->codigo ?? '');
    $empresasArca = $empresasArca ?? collect();
    $puntosArca = $puntosArca ?? [];
    $empresaArcaId = (int) ($empresaArcaId ?? 0);
    $webserviceArcaEtiqueta = $webserviceArcaEtiqueta ?? '';
    $codigoNumericoSeleccionado = (int) preg_replace('/\D+/', '', (string) $codigoSeleccionado);
    $codigoFueraDeArca = $codigoSeleccionado !== '' && ! collect($puntosArca)->contains(function ($pv) use ($codigoNumericoSeleccionado) {
        return $codigoNumericoSeleccionado > 0
            && (int) ($pv['numero'] ?? $pv['codigo'] ?? 0) === $codigoNumericoSeleccionado;
    });
    $marcaCodigoInterno = old('codigo_interno');
    if ($marcaCodigoInterno === null) {
        $marcaCodigoInterno = $codigoFueraDeArca;
    } else {
        $marcaCodigoInterno = (string) $marcaCodigoInterno === '1';
    }
    $webserviceActual = old('webservice', $data->webservice ?? '');
    $modofacturacionActual = old('modofacturacion', $data->modofacturacion ?? '');
    $origenEmisionActual = old('origen_emision', $data->origen_emision ?? \App\Models\Ventas\Puntoventa::ORIGEN_EMISION_ERP);
    if ($origenEmisionActual === null || $origenEmisionActual === '') {
        $origenEmisionActual = \App\Models\Ventas\Puntoventa::ORIGEN_EMISION_ERP;
    }
    $origenEmisionEnum = $origenEmisionEnum ?? \App\Models\Ventas\Puntoventa::$enumOrigenEmision;
    $paisActual = (int) old('pais_id', $data->pais_id ?? config('puntoventa_anita.default_pais_id', 1));
    $esRemitoMarcado = old('es_remito');
    if ($esRemitoMarcado === null) {
        $esRemitoMarcado = isset($data) && (bool) ($data->es_remito ?? false);
    }
    $ivaVentasMarcado = old('iva_ventas');
    if ($ivaVentasMarcado === null) {
        $ivaVentasMarcado = isset($data)
            ? (bool) ($data->iva_ventas ?? false)
            : ($webserviceActual !== '');
    }
@endphp
<div id="puntoventa-form-root"
     data-url-puntos="{{ route('puntoventa_arca_puntos_venta') }}"
     data-url-domicilio="{{ route('puntoventa_arca_domicilio_fiscal') }}"
     data-empresa-arca-id="{{ $empresaArcaId }}"
     data-es-alta="{{ isset($data) ? '0' : '1' }}">

    <div class="form-group row">
        <label for="nombre" class="col-lg-3 control-label text-right pr-2 requerido">Nombre</label>
        <div class="col-lg-6">
            <input type="text" name="nombre" id="nombre" class="form-control"
                   value="{{ old('nombre', $data->nombre ?? '') }}" required maxlength="255"
                   placeholder="Ej. Sucursal Centro"/>
        </div>
    </div>
    @include('includes.form-empresa-asignada', [
        'empresa_query' => $empresa_query,
        'empresa_id' => $data->empresa_id ?? null,
        'col_label' => 'col-lg-3 control-label text-right pr-2',
        'col_input' => 'col-lg-6',
    ])
    @if($empresasArca->isNotEmpty())
    <div class="form-group row">
        <div class="col-lg-3"></div>
        <div class="col-lg-6">
            <small class="form-text text-muted mb-0">
                Certificado ARCA disponible:
                @foreach($empresasArca as $empArca)
                    {{ $empArca->nombre }}@if(!$loop->last), @endif
                @endforeach
            </small>
        </div>
    </div>
    @endif

    <div class="card card-outline card-info mb-3" id="puntoventa-arca-panel">
        <div class="card-header py-2 d-flex flex-wrap align-items-center justify-content-between">
            <strong><i class="fa fa-university"></i> ARCA / Facturación</strong>
            <button type="button" id="btn-actualizar-ptos-arca" class="btn btn-outline-info btn-sm"
                    @if($empresasArca->isEmpty()) disabled @endif
                    title="Consultar puntos de venta habilitados en ARCA/AFIP">
                <i class="fa fa-refresh" id="btn-actualizar-ptos-arca-icono"></i>
                <i class="fa fa-spinner fa-spin d-none" id="btn-actualizar-ptos-arca-spinner" aria-hidden="true"></i>
                Actualizar códigos desde ARCA
            </button>
        </div>
        <div class="card-body pb-2">
            <div class="form-group row">
                <label for="codigo" class="col-lg-3 control-label text-right pr-2 requerido">Código</label>
                <div class="col-lg-6">
                    <select name="codigo" id="codigo" class="form-control" required data-fouc
                            @if($marcaCodigoInterno) disabled @endif
                            @if($empresasArca->isEmpty() && $codigoSeleccionado === '' && ! $marcaCodigoInterno) disabled @endif>
                        <option value="">-- Elija punto de venta (ARCA) --</option>
                        @foreach($puntosArca as $pv)
                            @php
                                $pvNumero = (int) ($pv['numero'] ?? $pv['codigo'] ?? 0);
                                $pvSeleccionado = $codigoNumericoSeleccionado > 0 && $pvNumero === $codigoNumericoSeleccionado;
                            @endphp
                            <option value="{{ $pv['codigo'] }}"
                                    @if($pvSeleccionado) selected @endif>
                                {{ $pv['descripcion'] }}
                            </option>
                        @endforeach
                        @if($codigoFueraDeArca)
                            <option value="{{ $codigoSeleccionado }}" selected>
                                {{ $codigoSeleccionado }} — valor actual (no figura en ARCA)
                            </option>
                        @endif
                    </select>
                    <input type="text" id="codigo_manual" class="form-control mt-2 @if(! $marcaCodigoInterno) d-none @endif"
                           inputmode="numeric" maxlength="5" placeholder="Ej. 2001" autocomplete="off"
                           value="{{ $codigoNumericoSeleccionado > 0 ? $codigoNumericoSeleccionado : '' }}"
                           @if($marcaCodigoInterno) name="codigo" required @else disabled @endif>
                    <div class="form-check mt-2">
                        <input type="hidden" name="codigo_interno" value="0">
                        <input type="checkbox" class="form-check-input" name="codigo_interno" id="codigo_interno" value="1"
                            @checked($marcaCodigoInterno)>
                        <label class="form-check-label" for="codigo_interno">Código interno (sin ARCA)</label>
                    </div>
                    <small class="form-text text-muted" id="codigo-ayuda">
                        Puntos habilitados en ARCA
                        @if($webserviceArcaEtiqueta !== '')
                            (<strong>{{ $webserviceArcaEtiqueta }}</strong>)
                        @endif
                        . Si el punto es interno (remito, sin código ARCA), tildá «Código interno», dejá el web service vacío y destildá IVA ventas.
                    </small>
                    <small id="puntoventa-webservice-arca" class="form-text text-muted d-none"></small>
                </div>
            </div>
            <div class="form-group row">
                <label for="actividad_arca_id" class="col-lg-3 control-label text-right pr-2">Actividad ARCA</label>
                <div class="col-lg-6">
                    <select name="actividad_arca_id" id="actividad_arca_id" data-placeholder="Actividad ARCA" class="form-control" data-fouc>
                        <option value="">Múltiples actividades</option>
                        @foreach($actividad_arca_query as $key => $value)
                            <option value="{{ $value->id }}"
                                @if((int) $value->id === (int) old('actividad_arca_id', $data->actividad_arca_id ?? '')) selected @endif>
                                {{ $value->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-group row">
                <label for="modofacturacion" class="col-lg-3 control-label text-right pr-2 requerido">Modo facturación</label>
                <div class="col-lg-4">
                    <select name="modofacturacion" id="modofacturacion" class="form-control" required>
                        <option value="">-- Elija modo --</option>
                        @foreach($modofacturacionEnum as $value => $modofacturacion)
                            <option value="{{ $value }}"
                                @if($value == old('modofacturacion', $data->modofacturacion ?? '')) selected @endif>
                                {{ $modofacturacion }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-group row">
                <label for="webservice" class="col-lg-3 control-label text-right pr-2">Web service</label>
                <div class="col-lg-4">
                    <select name="webservice" id="webservice" class="form-control" data-fouc>
                        <option value="">-- Seleccionar --</option>
                        @foreach($webserviceEnum as $value => $etiqueta)
                            <option value="{{ $value }}"
                                @if($value === $webserviceActual) selected @endif>
                                {{ $etiqueta }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if (\Illuminate\Support\Facades\Schema::hasColumn('puntoventa', 'origen_emision'))
            <div class="form-group row">
                <label for="origen_emision" class="col-lg-3 control-label text-right pr-2">Origen de emisión</label>
                <div class="col-lg-4">
                    <select name="origen_emision" id="origen_emision" class="form-control">
                        @foreach($origenEmisionEnum as $value => $etiqueta)
                            <option value="{{ $value }}"
                                @if($value === $origenEmisionActual) selected @endif>
                                {{ $etiqueta }}
                            </option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted">
                        Origen ERP: el comprobante lo emite anitaERP y entra al control de huecos ARCA.
                        Origen externo: lo emite otro sistema y el control de huecos no lo recorre.
                    </small>
                </div>
            </div>
            @endif
            @if (\Illuminate\Support\Facades\Schema::hasColumn('puntoventa', 'iva_ventas'))
            <div class="form-group row mb-0">
                <div class="col-lg-3"></div>
                <div class="col-lg-8">
                    <div class="form-check">
                        <input type="hidden" name="iva_ventas" value="0">
                        <input type="checkbox" class="form-check-input" name="iva_ventas" id="iva_ventas" value="1"
                            @checked($ivaVentasMarcado)>
                        <label class="form-check-label" for="iva_ventas">Va al IVA ventas</label>
                    </div>
                    <small class="form-text text-muted">
                        Si está tildado, los comprobantes de este punto de venta entran al listado IVA ventas.
                        En el alta se propone tildado cuando hay web service.
                    </small>
                </div>
            </div>
            @endif
            @if (\Illuminate\Support\Facades\Schema::hasColumn('puntoventa', 'es_remito'))
            <div class="form-group row mb-0 mt-2">
                <div class="col-lg-3"></div>
                <div class="col-lg-8">
                    <div class="form-check">
                        <input type="hidden" name="es_remito" value="0">
                        <input type="checkbox" class="form-check-input" name="es_remito" id="es_remito" value="1"
                            @checked($esRemitoMarcado)>
                        <label class="form-check-label" for="es_remito">Se usa para remitos</label>
                    </div>
                    <small class="form-text text-muted">
                        Solo estas sucursales aparecen al elegir el punto de venta del remito.
                        La sucursal de la factura electrónica no lleva este tilde.
                    </small>
                </div>
            </div>
            @endif
            <div id="puntoventa-arca-estado" class="alert alert-info py-2 px-3 mt-3 mb-0 d-none" role="status" aria-live="polite"></div>
        </div>
    </div>

    <div class="card card-outline card-secondary mb-3" id="puntoventa-domicilio-panel">
        <div class="card-header py-2 d-flex flex-wrap align-items-center justify-content-between">
            <div>
                <strong><i class="fa fa-map-marker"></i> Domicilio</strong>
                <span class="text-muted small ml-2">Domicilio fiscal de la CUIT (padrón ARCA)</span>
            </div>
            <button type="button" id="btn-traer-domicilio-arca" class="btn btn-outline-secondary btn-sm"
                    title="Consultar padrón ARCA con el CUIT de la empresa seleccionada">
                <i class="fa fa-download" id="btn-traer-domicilio-arca-icono"></i>
                <i class="fa fa-spinner fa-spin d-none" id="btn-traer-domicilio-arca-spinner" aria-hidden="true"></i>
                Traer domicilio desde ARCA
            </button>
        </div>
        <div class="card-body pb-2">
            <div class="form-group row">
                <label for="domicilio" class="col-lg-3 control-label text-right pr-2 requerido">Dirección</label>
                <div class="col-lg-6">
                    <input type="text" name="domicilio" id="domicilio" class="form-control"
                           value="{{ old('domicilio', $data->domicilio ?? '') }}" required
                           placeholder="Calle y número"/>
                </div>
            </div>
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label class="requerido" for="pais_id">País</label>
                        <select name="pais_id" id="pais_id" data-placeholder="País" class="form-control required" data-fouc>
                            <option value="">-- Seleccionar --</option>
                            @foreach($pais_query as $key => $value)
                                <option value="{{ $value->id }}"
                                    @if((int) $value->id === $paisActual) selected @endif>
                                    {{ $value->nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-3" id="prov">
                    <div class="form-group">
                        <label class="requerido" for="provincia_id">Provincia</label>
                        <select name="provincia_id" id="provincia_id" data-placeholder="Provincia" class="form-control required" data-fouc>
                            <option value="">-- Seleccionar --</option>
                            @foreach($provincia_query as $key => $value)
                                <option value="{{ $value->id }}"
                                    @if((int) $value->id === (int) old('provincia_id', $data->provincia_id ?? '')) selected @endif>
                                    {{ $value->nombre }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" id="desc_provincia" name="desc_provincia" value="{{ old('desc_provincia', $data->desc_provincia ?? '') }}">
                    </div>
                </div>
                <div class="col-md-3" id="loc">
                    <div class="form-group">
                        <label for="localidad_id">Localidad</label>
                        <select name="localidad_id" id="localidad_id" data-placeholder="Localidad" class="form-control" data-fouc>
                            @if($data->localidad_id ?? '')
                                <option value="{{ old('localidad_id', $data['localidad_id']) }}" selected>
                                    {{ $data['desc_localidad'] ?? '' }}
                                </option>
                            @endif
                        </select>
                        <input type="hidden" id="localidad_id_previa" name="localidad_id_previa" value="{{ old('localidad_id', $data->localidad_id ?? '') }}">
                        <input type="hidden" id="desc_localidad" name="desc_localidad" value="{{ old('desc_localidad', $data->desc_localidad ?? '') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="codigopostal">Código postal</label>
                        <input type="text" name="codigopostal" id="codigopostal"
                               value="{{ old('codigopostal', $data['codigopostal'] ?? '') }}"
                               class="form-control" placeholder="CP">
                    </div>
                </div>
            </div>
            <div id="puntoventa-domicilio-arca-estado" class="alert alert-info py-2 px-3 mb-0 d-none" role="status" aria-live="polite"></div>
        </div>
    </div>

    <div class="form-group row">
        <label for="telefono" class="col-lg-3 control-label text-right pr-2 requerido">Teléfono</label>
        <div class="col-lg-4">
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-phone"></i></span>
                <input type="text" name="telefono" id="telefono" class="form-control"
                       value="{{ old('telefono', $data->telefono ?? '') }}" required/>
            </div>
        </div>
    </div>
    <div class="form-group row mb-0">
        <label for="email" class="col-lg-3 control-label text-right pr-2">Email</label>
        <div class="col-lg-4">
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                <input type="text" name="email" id="email" class="form-control"
                       value="{{ old('email', $data->email ?? '') }}" placeholder="{{ \App\Support\Mail\EmailsMultiplesSupport::PLACEHOLDER }}" title="{{ \App\Support\Mail\EmailsMultiplesSupport::TITLE }}" autocomplete="off" maxlength="255">
            </div>
        </div>
    </div>

    <input type="hidden" id="estado" name="estado" value="{{ $data->estado ?? 'A' }}">
</div>
